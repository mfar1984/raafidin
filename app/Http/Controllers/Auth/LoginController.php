<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Firm;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** A person has this long to type their code after the password. */
    private const CODE_MINUTES = 10;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter an email address like name@firm.com.',
            'password.required' => 'Enter your password.',
        ]);

        $email = Str::lower($data['email']);
        $remember = $request->boolean('remember');
        $max = config('firm.login_attempts');
        $pause = config('firm.login_pause_minutes');
        $key = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $this->paused($key);
        }

        $user = User::where('email', $email)->first();
        // The check is made even when nobody has that address, so the answer takes as long either way.
        $right = Hash::check($data['password'], $user?->password ?? '$2y$12$'.str_repeat('a', 53));

        if (! $user || ! $right) {
            RateLimiter::hit($key, $pause * 60);
            $left = RateLimiter::remaining($key, $max);

            if ($left <= 0) {
                ActivityLog::record('Sign-in', 'Sign-in paused', $max.' wrong passwords for '.$email);
                $this->paused($key);
            }

            throw ValidationException::withMessages([
                'login' => 'The email address or password is not right. You have '.$left.' '.Str::plural('attempt', $left)
                    .' left before sign-in is paused for '.$pause.' minutes.',
            ]);
        }

        RateLimiter::clear($key);

        if (! $user->active) {
            ActivityLog::record('Sign-in', 'Sign-in refused', 'The account is turned off', $user);
            throw ValidationException::withMessages(['login' => 'This account has been turned off. Ask an admin of the firm.']);
        }

        // With two-step verification the password is only the first half: nobody is signed in until the code is right.
        if ($user->hasTwoFactor()) {
            $request->session()->put('login.pending', ['id' => $user->id, 'remember' => $remember, 'at' => time()]);

            return redirect()->route('login.code');
        }

        return $this->enter($request, $user, $remember, '');
    }

    /**
     * The second step: the page that asks for the code.
     */
    public function code(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.code') : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);
        $user = $pending ? User::find($pending['id']) : null;
        if (! $user || ! $user->active || ! $user->hasTwoFactor()) {
            $request->session()->forget('login.pending');

            return redirect()->route('login')->with('status', 'That took too long. Sign in again.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Enter the code from your authenticator app.']);
        $max = config('firm.login_attempts');
        $pause = config('firm.login_pause_minutes');
        $key = 'code:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $request->session()->forget('login.pending');
            $this->paused($key);
        }

        $typed = strtoupper(preg_replace('/\s+/', '', $data['code']));
        $step = Totp::match($user->two_factor_secret, $typed, $user->two_factor_step);
        $how = 'With a code from the app';

        if ($step !== null) {
            $user->forceFill(['two_factor_step' => $step])->save();
        } else {
            // A recovery code works once. Typed with or without the dash.
            $codes = $user->two_factor_codes ?? [];
            $hit = array_search(str_replace('-', '', $typed), array_map(fn (string $c) => str_replace('-', '', $c), $codes), true);
            if ($hit === false) {
                RateLimiter::hit($key, $pause * 60);
                if (RateLimiter::remaining($key, $max) <= 0) {
                    ActivityLog::record('Sign-in', 'Sign-in paused', $max.' wrong codes', $user);
                }

                throw ValidationException::withMessages(['code' => 'That code is not right. Enter the 6 digits the app shows now, or one of your recovery codes.']);
            }
            unset($codes[$hit]);
            $user->forceFill(['two_factor_codes' => array_values($codes)])->save();
            $how = 'With a recovery code, '.count($codes).' left';
        }

        RateLimiter::clear($key);
        $request->session()->forget('login.pending');

        return $this->enter($request, $user, (bool) $pending['remember'], $how);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $reason = $request->input('reason');
        $idle = (int) Firm::get('security.timeout');

        [$notice, $detail] = match ($reason) {
            'idle' => ['You were signed out after '.$idle.' minutes without activity.', 'Idle for '.$idle.' minutes'],
            'everywhere' => ['You are signed out on every device.', 'Every device'],
            default => ['You have signed out.', 'This device'],
        };

        if ($reason === 'everywhere') {
            // End the sessions held by other browsers, and stop their "keep me signed in" cookies from working.
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        ActivityLog::record('Sign-in', 'Signed out', $detail, $user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $notice);
    }

    private function enter(Request $request, User $user, bool $remember, string $how): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        ActivityLog::record('Sign-in', 'Signed in', trim(($remember ? 'This device, kept signed in' : 'This device').($how ? '. '.$how : '')), $user);

        return redirect()->intended(route('home'));
    }

    /**
     * Who is half-way through signing in, if they are still within the time allowed.
     *
     * @return array{id: int, remember: bool, at: int}|null
     */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('login.pending');
        if (! is_array($pending) || time() - (int) ($pending['at'] ?? 0) > self::CODE_MINUTES * 60) {
            $request->session()->forget('login.pending');

            return null;
        }

        return $pending;
    }

    /**
     * @throws ValidationException
     */
    private function paused(string $key): never
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        throw ValidationException::withMessages([
            'login' => 'Too many attempts. Sign-in is paused. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.',
        ]);
    }
}

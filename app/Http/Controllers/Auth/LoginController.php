<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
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

        if (! Auth::attempt(['email' => $email, 'password' => $data['password']], $remember)) {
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
        $request->session()->regenerate();
        ActivityLog::record('Sign-in', 'Signed in', $remember ? 'This device, kept signed in' : 'This device', $request->user());

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $reason = $request->input('reason');
        $idle = config('firm.idle_minutes');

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

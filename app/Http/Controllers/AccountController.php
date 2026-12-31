<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\Firm;
use App\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * What a person changes about their own sign-in: the password and two-step verification.
 */
class AccountController extends Controller
{
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current', Password::min((int) Firm::get('security.pwlen'))],
        ], [
            'current.required' => 'Enter the password you use now.',
            'password.required' => 'Enter a new password.',
            'password.min' => 'Use at least :min characters.',
            'password.confirmed' => 'The two new passwords do not match.',
            'password.different' => 'Choose a password different from the one you use now.',
        ]);
        $this->confirm($request, $data['current'], 'current');

        $user->password = $data['password'];
        // Other browsers are signed out; this one stays.
        $user->setRememberToken(Str::random(60));
        $user->save();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        ActivityLog::record('Sign-in', 'Password changed', 'By the person', $user);

        return response()->json(['changed' => true]);
    }

    /**
     * First step of turning two-step verification on: a new key, shown as a QR code. Nothing is saved until a code from it is typed.
     */
    public function twoFactorStart(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-step verification is already on.'], 409);
        }

        $secret = Totp::secret();
        $request->session()->put('twofa.setup', $secret);

        return response()->json([
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'qr' => Totp::qr(Totp::uri($secret, $user->email, Firm::name())),
        ]);
    }

    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $user = $request->user();
        $secret = $request->session()->get('twofa.setup');
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Enter the 6-digit code from the app.']);
        if (! $secret) {
            throw ValidationException::withMessages(['code' => 'This took too long. Close this and turn two-step verification on again.']);
        }

        $step = Totp::match($secret, $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Enter the 6 digits the app shows now.']);
        }

        $codes = Totp::recoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_codes' => $codes, 'two_factor_at' => now(), 'two_factor_step' => $step])->save();
        $request->session()->forget('twofa.setup');
        ActivityLog::record('Sign-in', 'Turned on two-step verification', '', $user);

        return response()->json(['codes' => $codes]);
    }

    /**
     * Shows the recovery codes that are left, or makes eight new ones. Both ask for the password first.
     */
    public function twoFactorCodes(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['password' => ['required', 'string'], 'new' => ['sometimes', 'boolean']], ['password.required' => 'Enter your password.']);
        $this->confirm($request, $data['password'], 'password');
        abort_unless($user->hasTwoFactor(), 409, 'Two-step verification is not on.');

        if (! empty($data['new'])) {
            $user->forceFill(['two_factor_codes' => Totp::recoveryCodes()])->save();
            ActivityLog::record('Sign-in', 'Created new recovery codes', '8 codes', $user);
        }

        return response()->json(['codes' => $user->two_factor_codes ?? []]);
    }

    public function twoFactorOff(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['password' => ['required', 'string']], ['password.required' => 'Enter your password.']);
        $this->confirm($request, $data['password'], 'password');

        $user->clearTwoFactor();
        ActivityLog::record('Sign-in', 'Turned off two-step verification', '', $user);

        return response()->json(['off' => true]);
    }

    private function confirm(Request $request, string $password, string $field): void
    {
        if (! Hash::check($password, $request->user()->password)) {
            throw ValidationException::withMessages([$field => 'That password is not right.']);
        }
    }
}

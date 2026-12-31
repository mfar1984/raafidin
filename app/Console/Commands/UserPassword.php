<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserPassword extends Command
{
    protected $signature = 'user:password {email : The email address the person signs in with} {--no-2fa : Also turn off their two-step verification, for a lost phone}';

    protected $description = 'Set a new password for someone, and sign them out everywhere. Use this when a password is forgotten.';

    public function handle(): int
    {
        $user = User::where('email', Str::lower($this->argument('email')))->first();

        if (! $user) {
            $this->error('Nobody signs in with that email address.');

            return self::FAILURE;
        }

        $min = (int) \App\Support\Firm::get('security.pwlen');
        $password = (string) $this->secret('New password (at least '.$min.' characters)');

        if (Validator::make(['password' => $password], ['password' => ['required', Password::min($min)]])->fails()) {
            $this->error('Use at least '.$min.' characters. Nothing was changed.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        $user->password = $password;
        $user->setRememberToken(Str::random(60));
        $user->save();
        if ($this->option('no-2fa')) {
            $user->clearTwoFactor();
        }

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        ActivityLog::record('Sign-in', 'Password changed', 'From the server', $user);
        $this->info('Changed. '.$user->email.' is signed out everywhere and can sign in with the new password.');

        return self::SUCCESS;
    }
}

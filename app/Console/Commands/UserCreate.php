<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserCreate extends Command
{
    protected $signature = 'user:create {email : The email address the person signs in with} {--name= : Their name, as shown in the activity log} {--role= : admin, partner or staff. The first person added is an admin}';

    protected $description = 'Add a person who can sign in. The password is typed here and never shown.';

    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        $check = Validator::make(['email' => $email], ['email' => ['required', 'email', 'unique:users,email']], [
            'email.email' => 'That is not an email address.',
            'email.unique' => 'Someone already signs in with that email address. Use user:password to change their password.',
        ]);

        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }

        $password = $this->askPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        // The first person looks after the app, so there is always someone who can add the others.
        $role = $this->option('role') ?: (User::exists() ? 'staff' : 'admin');
        if (! isset(User::ROLES[$role])) {
            $this->error('The role is admin, partner or staff. Nothing was saved.');

            return self::FAILURE;
        }

        User::create([
            'name' => $this->option('name') ?: Str::before($email, '@'),
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ]);

        $this->info('Added. '.$email.' can now sign in as '.User::ROLES[$role].'.');

        return self::SUCCESS;
    }

    private function askPassword(): ?string
    {
        $min = (int) \App\Support\Firm::get('security.pwlen');
        $password = (string) $this->secret('Password (at least '.$min.' characters)');

        if (Validator::make(['password' => $password], ['password' => ['required', Password::min($min)]])->fails()) {
            $this->error('Use at least '.$min.' characters. Nothing was saved.');

            return null;
        }

        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('The two passwords do not match. Nothing was saved.');

            return null;
        }

        return $password;
    }
}

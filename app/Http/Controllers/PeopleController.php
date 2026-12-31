<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Firm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * The people who can sign in. Admins add them, set their role, and turn an account off when someone leaves.
 * Nobody is deleted: a person's name stays in the log and on the chats they wrote.
 */
class PeopleController extends Controller
{
    /**
     * Admins get everyone, with the details. Anyone else gets the names, for adding people to a case.
     */
    public function index(Request $request): JsonResponse
    {
        $admin = $request->user()->isAdmin();
        $people = User::query()->when(! $admin, fn ($q) => $q->where('active', true))->orderBy('name')->get();

        return response()->json($people->map(fn (User $u) => $admin ? $u->summary() : ['id' => $u->id, 'name' => $u->name, 'role' => $u->role])->values());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:200', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', 'string', Password::min((int) Firm::get('security.pwlen'))],
        ], $this->words());

        $person = User::create(['name' => trim($data['name']), 'email' => Str::lower($data['email']), 'role' => $data['role'], 'password' => $data['password']]);
        ActivityLog::record('Settings', 'Added a person', $person->name.' ('.User::ROLES[$person->role].')', $request->user());

        return response()->json($person->summary(), 201);
    }

    /**
     * Changes what is sent: the name, the role, whether the account is on, a new password, or two-step verification off.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:200', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', Rule::in(array_keys(User::ROLES))],
            'active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', Password::min((int) Firm::get('security.pwlen'))],
            'twofa_off' => ['sometimes', 'boolean'],
        ], $this->words());

        $role = $data['role'] ?? $user->role;
        $active = array_key_exists('active', $data) ? (bool) $data['active'] : $user->active;

        // The firm always keeps one admin who can sign in, or nobody could change anything again.
        if ($user->isAdmin() && $user->active && ($role !== 'admin' || ! $active)
            && ! User::where('role', 'admin')->where('active', true)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages(['role' => 'This is the only admin. Make someone else an admin first.']);
        }
        if ($user->is($request->user()) && ! $active) {
            throw ValidationException::withMessages(['active' => 'You cannot turn off your own account.']);
        }

        $did = [];
        if (isset($data['name']) && trim($data['name']) !== $user->name) {
            $user->name = trim($data['name']);
            $did[] = 'name';
        }
        if (isset($data['email']) && Str::lower($data['email']) !== $user->email) {
            $user->email = Str::lower($data['email']);
            $did[] = 'email address';
        }
        if ($role !== $user->role) {
            $user->role = $role;
            $did[] = 'role to '.User::ROLES[$role];
        }
        if ($active !== (bool) $user->active) {
            $user->active = $active;
            $did[] = $active ? 'account turned on' : 'account turned off';
        }
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            $did[] = 'new password';
        }
        $user->save();

        if (! empty($data['twofa_off']) && $user->hasTwoFactor()) {
            $user->clearTwoFactor();
            $did[] = 'two-step verification turned off';
        }

        // A new password or an account turned off ends that person's sessions everywhere.
        if (! empty($data['password']) || ! $active) {
            $user->setRememberToken(Str::random(60));
            $user->save();
            if (config('session.driver') === 'database' && ! $user->is($request->user())) {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        }

        if ($did) {
            ActivityLog::record('Settings', 'Changed a person', $user->name.': '.implode(', ', $did), $request->user());
        }

        return response()->json($user->fresh()->summary());
    }

    /**
     * @return array<string, string>
     */
    private function words(): array
    {
        return [
            'name.required' => 'Enter the person’s name.',
            'email.required' => 'Enter the email address they sign in with.',
            'email.email' => 'Enter an email address like name@firm.com.',
            'email.unique' => 'Someone already signs in with that email address.',
            'password.required' => 'Enter a password for them.',
            'password.min' => 'Use at least :min characters for the password.',
        ];
    }
}

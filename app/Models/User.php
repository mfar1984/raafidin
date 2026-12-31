<?php

namespace App\Models;

use App\Support\Firm;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'active'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = ['admin' => 'Admin', 'partner' => 'Partner', 'staff' => 'Staff'];

    protected $attributes = ['role' => 'staff', 'active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_codes' => 'encrypted:array',
            'two_factor_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * May this person change the firm's settings, read the log and run backups?
     */
    public function canManage(): bool
    {
        return $this->isAdmin() || ($this->role === 'partner' && Firm::get('security.admin') === 'partners');
    }

    /**
     * Admins and partners open every case, whatever the firm's rule for case folders.
     */
    public function seesEveryCase(): bool
    {
        return in_array($this->role, ['admin', 'partner'], true) || Firm::get('security.caseaccess') !== 'members';
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_at !== null && $this->two_factor_secret !== null;
    }

    public function clearTwoFactor(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_codes' => null, 'two_factor_at' => null, 'two_factor_step' => null])->save();
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, active: bool, twofa: bool, added: ?string}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'active' => (bool) $this->active,
            'twofa' => $this->hasTwoFactor(),
            'added' => $this->created_at?->toIso8601String(),
        ];
    }
}

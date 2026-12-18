<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'company_id', 'role_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    public function hasPermission(string $permission): bool
    {
        // Super Admin (the system role) always has every key, including ones added in later releases.
        if ($this->isSuperAdmin()) {
            return in_array($permission, \App\Support\Access::keys(), true);
        }

        return in_array($permission, $this->role?->permissions ?? [], true);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->is_system;
    }

    /** Higher rank manages lower rank: Super Admin 100, Admin 50, Employee 10. */
    public function rank(): int
    {
        return $this->isSuperAdmin() ? 100 : (int) ($this->role?->rank ?? 0);
    }

    /** How far this user reaches on a scoped branch: own, team, department or all. */
    public function scopeFor(string $branch): string
    {
        return $this->role?->scopeFor($branch) ?? 'own';
    }

    /** Every user in the company whose role grants $permission (system roles always qualify). */
    public static function withPermission(string $permission, int $companyId): \Illuminate\Support\Collection
    {
        $roleIds = Role::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('is_system', true)->orWhereJsonContains('permissions', $permission))
            ->pluck('id');

        return static::where('company_id', $companyId)->whereIn('role_id', $roleIds)->get();
    }
}

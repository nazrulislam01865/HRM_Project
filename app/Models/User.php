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
        // The built-in Admin role always has every permission, including ones added in later releases.
        if ($this->role?->is_system) {
            return array_key_exists($permission, config('permissions'));
        }

        return in_array($permission, $this->role?->permissions ?? [], true);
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

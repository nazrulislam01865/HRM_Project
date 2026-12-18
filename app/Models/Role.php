<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'slug', 'rank', 'is_system', 'permissions', 'scopes'];

    protected $attributes = ['rank' => 30];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'permissions' => 'array', 'scopes' => 'array', 'rank' => 'integer'];
    }

    protected static function booted(): void
    {
        // Old flat keys are translated, unknown keys dropped and "view" added where needed.
        static::saving(function (self $role) {
            $role->permissions = $role->is_system ? Access::keys() : Access::normalize($role->permissions ?? []);
        });
    }

    /** Create (or find) the built-in roles (Super Admin, Admin, Line Manager, Employee) for a company. Returns the Super Admin role. */
    public static function ensureDefaults(int $companyId): self
    {
        $super = null;
        foreach (config('access.roles') as $slug => $def) {
            $role = static::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $companyId, 'slug' => $slug],
                ['name' => $def['name'], 'rank' => $def['rank'], 'is_system' => $slug === 'super-admin', 'permissions' => $def['permissions'] ?? [], 'scopes' => $def['scopes'] ?? null],
            );
            $super ??= $slug === 'super-admin' ? $role : null;
        }

        return $super;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Built-in roles keep their name and cannot be deleted. */
    public function isBuiltIn(): bool
    {
        return $this->is_system || in_array($this->slug, array_keys(config('access.roles')), true);
    }

    public function scopeFor(string $branch): string
    {
        return $this->is_system ? 'all' : ($this->scopes[$branch] ?? 'all');
    }
}

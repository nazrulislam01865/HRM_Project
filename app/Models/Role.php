<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Role extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'slug', 'code', 'description', 'parent_id', 'rank', 'is_system', 'protect_delete', 'is_active', 'permissions', 'scopes', 'custom_scope'];

    protected $attributes = ['rank' => 30, 'is_active' => true, 'protect_delete' => false];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'protect_delete' => 'boolean', 'is_active' => 'boolean', 'permissions' => 'array', 'scopes' => 'array', 'custom_scope' => 'array', 'rank' => 'integer'];
    }

    protected static function booted(): void
    {
        // Old flat keys are translated, unknown keys dropped and "view" added where needed.
        static::saving(function (self $role) {
            $role->permissions = $role->is_system ? Access::keys() : Access::normalize($role->permissions ?? []);
            $role->code = $role->code ?: static::uniqueCode($role->name, $role->company_id, $role->id);
        });
        static::saved(fn () => User::$accessVersion++);
        static::deleted(fn () => User::$accessVersion++);
    }

    /** Create (or find) the built-in roles (config/access.php 'roles') for a company. Returns the Super Admin role. */
    public static function ensureDefaults(int $companyId): self
    {
        $super = null;
        foreach (config('access.roles') as $slug => $def) {
            // A company may already have its own role with this name or code.
            $taken = static::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $def['name'])->where(fn ($q) => $q->whereNull('slug')->orWhere('slug', '!=', $slug))->exists();
            $role = static::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $companyId, 'slug' => $slug],
                ['name' => $def['name'].($taken ? ' (built-in)' : ''), 'code' => static::uniqueCode($def['code'] ?? $def['name'], $companyId), 'description' => $def['description'] ?? null, 'rank' => $def['rank'],
                    'is_system' => $slug === 'super-admin', 'protect_delete' => true,
                    'permissions' => $def['permissions'] ?? [], 'scopes' => $def['scopes'] ?? null],
            );
            $super ??= $slug === 'super-admin' ? $role : null;
        }

        return $super;
    }

    /** ROLE_CODE made from a name, unique in the company. */
    public static function uniqueCode(string $name, ?int $companyId, ?int $ignoreId = null): string
    {
        $base = Str::upper(Str::limit(Str::slug($name, '_'), 30, '')) ?: 'ROLE';
        $code = $base;
        $n = 1;
        while (static::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $code = $base.'_'.(++$n);
        }

        return $code;
    }

    /** People whose main role this is. */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Extra and temporary assignments of this role (any status). */
    public function assignments(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    /** The role this one was copied from when it was created. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScopes();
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

    /** @return array<int, string> every key the role grants */
    public function grants(): array
    {
        return $this->is_system ? Access::keys() : ($this->permissions ?? []);
    }

    /**
     * What "Reset to default" goes back to: the shipped settings for a built-in role, the current settings of
     * the role it was copied from for a custom role, or nothing at all.
     *
     * @return array{permissions: array<int, string>, scopes: array<string, string>, from: ?string}
     */
    public function defaults(): array
    {
        if ($this->isBuiltIn() && ($def = config('access.roles')[$this->slug] ?? null)) {
            return ['permissions' => Access::normalize($def['permissions'] ?? []), 'scopes' => $def['scopes'] ?? [], 'from' => 'the built-in settings'];
        }
        if ($this->parent) {
            return ['permissions' => $this->parent->grants(), 'scopes' => $this->parent->scopes ?? [], 'from' => $this->parent->name];
        }

        return ['permissions' => [], 'scopes' => [], 'from' => null];
    }

    /** The widest reach this role has on any people-data menu it can open (own, team, department, all). */
    public function widestScope(): ?string
    {
        if ($this->is_system) {
            return 'all';
        }
        $scopes = collect(Access::branches())->filter(fn ($b, $k) => ($b['scoped'] ?? false) && in_array("$k.view", $this->permissions ?? [], true))
            ->keys()->map(fn ($k) => $this->scopeFor($k));

        return $scopes->isEmpty() ? null : Access::widest($scopes->all());
    }

    public function sensitiveKeys(): array
    {
        return array_values(array_intersect(array_keys(config('access.sensitive')), $this->grants()));
    }
}

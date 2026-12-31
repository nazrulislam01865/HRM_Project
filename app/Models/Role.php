<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Role extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'slug', 'code', 'description', 'parent_id', 'rank', 'is_system', 'protect_delete', 'is_active', 'permissions', 'scopes', 'custom_scope', 'grants', 'fields', 'version'];

    protected $attributes = ['rank' => 30, 'is_active' => true, 'protect_delete' => false];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'protect_delete' => 'boolean', 'is_active' => 'boolean', 'permissions' => 'array', 'scopes' => 'array', 'custom_scope' => 'array', 'grants' => 'array', 'fields' => 'array', 'version' => 'integer', 'rank' => 'integer'];
    }

    protected static function booted(): void
    {
        // The permission keys follow from the actions. A role saved as plain keys has them cleaned instead.
        static::saving(function (self $role) {
            if (! $role->is_system && $role->grants !== null && $role->isDirty('permissions') && ! $role->isDirty('grants')) {
                $role->grants = null;
            }
            $role->permissions = match (true) {
                $role->is_system => Access::keys(),
                $role->grants !== null => array_keys(Access::opened($role->grants, $role->fields ?? [])),
                default => Access::normalize($role->permissions ?? []),
            };
            $role->opened = null;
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
                    ...($slug === 'super-admin' ? [] : self::shipped($slug))],
            );
            $super ??= $slug === 'super-admin' ? $role : null;
        }

        return $super;
    }

    /** The setup of a built-in role; as plain keys while an older migration runs, before the columns of the actions exist. */
    private static function shipped(string $slug): array
    {
        $setup = Access::defaultGrants($slug);

        return Schema::hasColumn('roles', 'grants') ? $setup : ['permissions' => array_keys(Access::opened($setup['grants'], $setup['fields']))];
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
        if ($this->is_system) {
            return 'all';
        }

        return $this->grants !== null ? Access::widest(array_column($this->reachOf($branch), 'scope')) : ($this->scopes[$branch] ?? 'all');
    }

    /** @return array<int, string> every key the role grants */
    public function grants(): array
    {
        return $this->is_system ? Access::keys() : ($this->permissions ?? []);
    }

    /** @var array<string, array<int, array{scope: string, custom: array}>>|null */
    private ?array $opened = null;

    /**
     * The scopes at which this role opens a permission key ($also, or "view" of the branch). Empty = not at all.
     *
     * @return array<int, array{scope: string, custom: array}>
     */
    public function reachOf(string $branch, ?string $also = null): array
    {
        if ($this->grants !== null) {
            $this->opened ??= Access::opened($this->grants, $this->fields ?? []);

            return $this->opened[$also ?? "$branch.view"] ?? [];
        }
        $view = in_array('view', Access::branches()[$branch]['actions'] ?? [], true);
        foreach (array_filter([$view ? "$branch.view" : null, $also]) as $key) {
            if (! in_array($key, $this->permissions ?? [], true)) {
                return [];
            }
        }

        return [['scope' => $this->scopeFor($branch), 'custom' => $this->custom_scope ?? []]];
    }

    /** The actions of this role, whichever way it was saved. @return array{grants: array<string, array>, fields: array<string, array>} */
    public function configuration(): array
    {
        if ($this->is_system) {
            return Access::defaultGrants('super-admin');
        }

        return $this->grants !== null ? ['grants' => $this->grants, 'fields' => $this->fields ?? []]
            : Access::fromPermissions($this->permissions ?? [], $this->scopes ?? [], $this->custom_scope ?? []);
    }

    public function sensitiveKeys(): array
    {
        return array_values(array_intersect(array_keys(config('access.sensitive')), $this->grants()));
    }
}

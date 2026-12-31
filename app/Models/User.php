<?php

namespace App\Models;

use App\Support\Access;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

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

    protected static function booted(): void
    {
        static::saved(function (self $user) {
            if ($user->wasChanged('role_id')) {
                static::$accessVersion++;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    /** Every role assignment of this person (requests, active, ended). */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRole::class)->withoutGlobalScopes();
    }

    /** @var array<int, array{role: Role, scope: ?string, assignment: ?UserRole}>|null */
    private ?array $accessGrants = null;

    private int $accessGrantsVersion = -1;

    /** Bumped whenever a role or role assignment changes, so combined access is worked out again. */
    public static int $accessVersion = 0;

    /**
     * The roles that give this person access today: their main role plus every approved extra or temporary
     * role in its dates. Inactive roles give nothing. Access is combined: the highest permission wins.
     *
     * @return array<int, array{role: Role, scope: ?string, assignment: ?UserRole}>
     */
    public function accessGrants(): array
    {
        if ($this->accessGrants !== null && $this->accessGrantsVersion === static::$accessVersion) {
            return $this->accessGrants;
        }
        if ($this->accessGrantsVersion !== -1 && $this->accessGrantsVersion !== static::$accessVersion) {
            $this->unsetRelation('role');
        }
        $this->accessGrantsVersion = static::$accessVersion;
        $grants = [];
        if ($this->role) {
            $grants[] = ['role' => $this->role, 'scope' => null, 'assignment' => null];
        }
        if ($this->exists) {
            foreach (UserRole::withoutGlobalScopes()->with('role')->where('user_id', $this->id)->inEffect()->get() as $a) {
                if ($a->role && $a->role->is_active && ! $a->role->is_system) {
                    $grants[] = ['role' => $a->role, 'scope' => $a->scope, 'assignment' => $a];
                }
            }
        }

        return $this->accessGrants = $grants;
    }

    /** Forget the combined access worked out earlier in this request (after a role change). */
    public function forgetAccess(): static
    {
        $this->accessGrants = null;
        $this->unsetRelation('role');

        return $this;
    }

    /** @return Collection<int, Role> */
    public function activeRoles(): Collection
    {
        return collect($this->accessGrants())->pluck('role')->unique('id')->values();
    }

    public function hasPermission(string $permission): bool
    {
        // Super Admin (the system role) always has every key, including ones added in later releases.
        if ($this->isSuperAdmin()) {
            return in_array($permission, Access::keys(), true);
        }

        return collect($this->accessGrants())->contains(fn ($g) => $g['role']->is_active !== false && in_array($permission, $g['role']->permissions ?? [], true));
    }

    /**
     * May this person do an action of the catalogue ("leave_application.approve"), and for this employee when one is given?
     * Every action is checked at its own scope, narrowed by the scope set when the role was assigned.
     */
    public function may(string $action, ?Employee $employee = null): bool
    {
        if ($this->isSuperAdmin()) {
            return isset(Access::catalog()[$action]);
        }
        foreach ($this->accessGrants() as $g) {
            $grant = $g['role']->is_active !== false ? $g['role']->configuration()['grants'][$action] ?? null : null;
            if ($grant && ($employee === null || Access::covers($this->reach($grant, $g['assignment']), $employee))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{scope: string, as: User, custom: array, limit: ?array} */
    private function reach(array $grant, ?UserRole $assignment): array
    {
        return ['scope' => $grant['scope'], 'as' => $this, 'custom' => $grant['custom'] ?? [],
            'limit' => $assignment?->scope && $assignment->scope !== 'all' ? ['scope' => $assignment->scope, 'custom' => $assignment->scope_custom ?? []] : null];
    }

    /** Only a main role can be Super Admin; it is never given as an extra or temporary role. */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->is_system;
    }

    /** Higher rank manages lower rank: Super Admin 100, Admin 50, Employee 10. With several roles, the highest counts. */
    public function rank(): int
    {
        return $this->isSuperAdmin() ? 100 : (int) (collect($this->accessGrants())->max(fn ($g) => $g['role']->rank) ?? 0);
    }

    /**
     * How far this user reaches on a scoped branch. With several roles that open the branch, the widest reach wins;
     * the scope set when a role was assigned only narrows it.
     */
    public function scopeFor(string $branch): string
    {
        if ($this->isSuperAdmin()) {
            return 'all';
        }

        return Access::widest(array_map(fn ($r) => $r['limit'] ? $r['limit']['scope'] : $r['scope'], $this->reaches($branch)));
    }

    /**
     * Every reach this user has on a branch, one per action that opens it (or that opens $also, when given).
     *
     * @return array<int, array{scope: string, as: User, custom: array<string, array>, limit: ?array}>
     */
    public function reaches(string $branch, ?string $also = null): array
    {
        if ($this->isSuperAdmin()) {
            return [['scope' => 'all', 'as' => $this, 'custom' => [], 'limit' => null]];
        }

        return collect($this->accessGrants())->filter(fn ($g) => $g['role']->is_active !== false)
            ->flatMap(fn ($g) => array_map(fn ($r) => $this->reach($r, $g['assignment']), $g['role']->reachOf($branch, $also)))->values()->all();
    }

    /** Every user in the company who holds $permission through any role in effect (Super Admins always qualify). */
    public static function withPermission(string $permission, int $companyId): Collection
    {
        $roleIds = Role::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('is_system', true)->orWhere(fn ($w) => $w->where('is_active', true)->whereJsonContains('permissions', $permission)))
            ->pluck('id');
        $extra = UserRole::withoutGlobalScopes()->where('company_id', $companyId)->inEffect()->whereIn('role_id', $roleIds)->pluck('user_id');

        return static::where('company_id', $companyId)->where(fn ($q) => $q->whereIn('role_id', $roleIds)->orWhereIn('id', $extra))->get();
    }

    /**
     * Who is asked first. HR approvers (Admin and similar) handle day-to-day reviews; Super Admins are only asked
     * when no one else qualifies, so they are not woken for every routine request. They can still open the page.
     */
    public static function firstLine(Collection $people): Collection
    {
        $others = $people->reject(fn (User $u) => $u->isSuperAdmin())->values();

        return $others->isNotEmpty() ? $others : $people->values();
    }

    /** Active Super Admins of a company. */
    public static function superAdmins(int $companyId): Collection
    {
        return static::where('company_id', $companyId)->where('is_active', true)
            ->whereIn('role_id', Role::withoutGlobalScopes()->where('company_id', $companyId)->where('is_system', true)->select('id'))->get();
    }
}

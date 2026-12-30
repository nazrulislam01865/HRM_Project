<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Builder;

/** Reads the access tree in config/access.php. */
class Access
{
    /** @return array<string, array{label: string, branches: array}> */
    public static function modules(): array
    {
        return config('access.modules');
    }

    /** @return array<string, array> branch key => branch */
    public static function branches(): array
    {
        return collect(self::modules())->flatMap(fn ($m) => $m['branches'])->all();
    }

    /** @return array<int, string> every permission key */
    public static function keys(): array
    {
        return collect(self::branches())->flatMap(fn ($b, $key) => array_map(fn ($a) => "$key.$a", $b['actions']))->values()->all();
    }

    /** The widest of several scopes (own < team < department < all). */
    public static function widest(array $scopes): string
    {
        $order = array_keys(config('access.scopes'));
        $best = null;
        foreach ($scopes as $scope) {
            $i = array_search($scope, $order, true);
            if ($i !== false && ($best === null || $i > $best)) {
                $best = $i;
            }
        }

        return $best === null ? 'own' : $order[$best];
    }

    public static function isSensitive(string $key): bool
    {
        return array_key_exists($key, config('access.sensitive'));
    }

    /** The CRUD columns of the permission matrix; every other action of a branch is a special action. */
    public const CRUD = ['create', 'view', 'update', 'delete'];

    public static function isProtected(string $key): bool
    {
        return in_array($key, config('access.protected'), true);
    }

    public static function isScoped(string $branch): bool
    {
        return (bool) (self::branches()[$branch]['scoped'] ?? false);
    }

    /**
     * Clean a permission list: drop unknown keys, expand old flat keys and "branch.*",
     * and add "view" wherever another action of the branch is on.
     *
     * @param  array<int, string>  $keys
     * @return array<int, string>
     */
    public static function normalize(array $keys): array
    {
        $branches = self::branches();
        $out = [];
        $current = self::keys();
        foreach ($keys as $key) {
            // A current key is taken as it is; only retired flat keys ("employees.manage") are translated.
            $expand = in_array($key, $current, true) ? [$key] : (config('access.legacy')[$key] ?? [$key]);
            foreach ($expand as $k) {
                [$branch, $action] = array_pad(explode('.', $k, 2), 2, null);
                if (! isset($branches[$branch])) {
                    continue;
                }
                $actions = $action === '*' ? $branches[$branch]['actions'] : [$action];
                foreach ($actions as $a) {
                    if (in_array($a, $branches[$branch]['actions'], true)) {
                        $out[] = "$branch.$a";
                        if ($a !== 'view' && in_array('view', $branches[$branch]['actions'], true)) {
                            $out[] = "$branch.view";
                        }
                    }
                }
            }
        }
        $order = array_flip(self::keys());
        $out = array_values(array_unique($out));
        usort($out, fn ($a, $b) => $order[$a] <=> $order[$b]);

        return $out;
    }

    /**
     * Translate a role saved before the access tree. Unlike normalize(), names that exist in both
     * ("reports.view", "audit.view") keep their old meaning, which also covered export.
     *
     * @param  array<int, string>  $keys
     * @return array<int, string>
     */
    public static function fromLegacy(array $keys): array
    {
        $legacy = config('access.legacy');

        return self::normalize(collect($keys)->flatMap(fn ($k) => $legacy[$k] ?? [$k])->all());
    }

    /**
     * Limit an employee query to the records $user may reach on a scoped branch.
     * Every role that opens the branch adds its own reach (own, team, department, branch, custom, all);
     * they are added together, so a second role never narrows the first. Their own record is always included.
     * With $also, only roles that hold that key as well count.
     */
    public static function limit(Builder $query, User $user, string $branch, ?string $also = null): Builder
    {
        $reaches = $user->reaches($branch, $also);
        if (collect($reaches)->contains('scope', 'all')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user, $reaches) {
            $q->where('employees.user_id', $user->id);
            foreach ($reaches as $reach) {
                $q->orWhere(fn (Builder $w) => self::within($w, $reach));
            }
        });
    }

    /**
     * One reach as a condition on employees, seen from the person it belongs to (the approver, for a delegate).
     *
     * @param  array{scope: string, as: User, custom: array<string, array>}  $reach
     */
    private static function within(Builder $query, array $reach): void
    {
        $me = Employee::where('user_id', $reach['as']->id)->first();
        match ($reach['scope']) {
            'team' => $query->whereIn('employees.department_id', self::departmentIds($reach['as']) ?: [0])
                ->when($me, fn ($q) => $q->orWhere('employees.reporting_manager_id', $me->id)),
            'department' => $query->whereIn('employees.department_id', array_values(array_filter([$me?->department_id, ...self::departmentIds($reach['as'])])) ?: [0]),
            'branch' => $me?->office_city
                ? $query->where('employees.work_country', $me->work_country)->where('employees.office_city', $me->office_city)
                : $query->whereRaw('1 = 0'),
            'custom' => $query->whereIn('employees.department_id', $reach['custom']['departments'] ?? [])
                ->orWhereIn('employees.office_city', $reach['custom']['offices'] ?? [])
                ->orWhereIn('employees.id', $reach['custom']['employees'] ?? []),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** May $user see this group of fields (config 'field_access') on this employee? Always on their own record. */
    public static function seesFields(User $user, Employee $employee, string $group): bool
    {
        if ($employee->user_id === $user->id) {
            return true;
        }
        $key = $group === 'identity' ? 'employee_profiles.sensitive' : 'field_access.'.$group;

        return $user->hasPermission('employee_profiles.view') && $user->hasPermission($key) && self::reaches($user, $employee, 'employee_profiles', $key);
    }

    /**
     * May $user see the values of a change request item? Whoever decides profile changes must see what they decide,
     * except the NID or passport, which always needs its own permission.
     */
    public static function seesChange(User $user, Employee $employee, string $key): bool
    {
        $group = self::fieldGroup($key);

        return $group === null || self::seesFields($user, $employee, $group)
            || ($group !== 'identity' && $user->can('review', $employee));
    }

    /** The field group a profile field, section or change request item belongs to; null = basic, always shown. */
    public static function fieldGroup(string $key): ?string
    {
        return match (true) {
            $key === 'id_document' => 'identity',
            $key === 'attachments' => 'documents',
            in_array($key, ['education', 'employment'], true) => 'employment',
            in_array($key, ['full_legal_name', 'preferred_name'], true) => null,
            str_starts_with($key, 'emergency_') => 'emergency',
            in_array($key, ['personal_email', 'personal_phone', 'whatsapp', 'alt_phone'], true), str_starts_with($key, 'present_'), str_starts_with($key, 'perm_') => 'contact',
            default => 'employment',
        };
    }

    /** May $user open documents HR sent to this employee? Their own, with "Signed HR documents", or as HR handling them. */
    public static function seesHrDocuments(User $user, Employee $employee): bool
    {
        return self::seesFields($user, $employee, 'signed_docs')
            || ($user->hasPermission('tracking.update') && self::reaches($user, $employee, 'tracking', 'tracking.update'));
    }

    /**
     * Departments $user looks after beyond their own: ones they head (or back up), and ones chosen when a role was
     * given to them. Their team is their direct reports plus everyone in these departments.
     *
     * @return array<int, int>
     */
    public static function departmentIds(User $user): array
    {
        $employee = Employee::where('user_id', $user->id)->first(['id', 'department_id']);
        $me = $employee?->id;
        // A manager (a role that sees its team) leads their own department as well.
        $own = $employee?->department_id && collect($user->reaches('employee_profiles'))->contains(fn ($r) => $r['as']->id === $user->id && in_array($r['scope'], ['team', 'department'], true))
            ? [$employee->department_id] : [];
        $led = $me ? Department::withoutGlobalScopes()->where('company_id', $user->company_id)->where(fn ($q) => $q->where('head_id', $me)->orWhere('backup_head_id', $me))->pluck('id')->all() : [];
        $given = UserRole::withoutGlobalScopes()->where('user_id', $user->id)->whereNotNull('department_id')
            ->where(fn ($q) => $q->inEffect()->orWhere(fn ($m) => $m->where('kind', 'main')->where('status', 'applied')->where('role_id', $user->role_id)))
            ->pluck('department_id')->all();

        return array_values(array_unique([...$own, ...$led, ...$given]));
    }

    /** The people $user leads: direct reports and everyone in the departments they look after (never themself). */
    public static function teamQuery(User $user): Builder
    {
        $me = Employee::where('user_id', $user->id)->first();
        $departments = self::departmentIds($user);
        if (! $me && ! $departments) {
            return Employee::query()->whereRaw('1 = 0');
        }

        return Employee::query()->when($me, fn ($q) => $q->where('id', '!=', $me->id))
            ->where(fn ($q) => $q->when($me, fn ($w) => $w->where('reporting_manager_id', $me->id))->orWhereIn('department_id', $departments ?: [0]));
    }

    /**
     * Who counts as "my team" or "my department" in the directory. This only groups people for browsing;
     * what each person may open is still decided by limit() and the role's scope.
     *  - team: the people they lead, plus colleagues in the same position in the same department
     *    (all QA Engineers in Engineering).
     *  - department: everyone in their own department and in departments they look after.
     */
    public static function circle(User $user, string $circle): Builder
    {
        $me = Employee::where('user_id', $user->id)->first();
        if ($circle === 'department') {
            $departments = array_values(array_unique(array_filter([$me?->department_id, ...self::departmentIds($user)])));

            return Employee::query()->whereIn('department_id', $departments ?: [0]);
        }
        $led = self::teamQuery($user)->select('employees.id');
        if (! $me?->position_id) {
            return Employee::query()->whereIn('employees.id', $led);
        }

        // The people they lead, plus everyone doing the same job in the same department.
        return Employee::query()->where('employees.id', '!=', $me->id)->where(fn ($q) => $q
            ->whereIn('employees.id', $led)
            ->orWhere(fn ($peers) => $peers->where('department_id', $me->department_id)->where('position_id', $me->position_id)));
    }

    /** Does $user lead anyone (direct reports or a department)? */
    public static function leads(User $user): bool
    {
        return self::teamQuery($user)->exists();
    }

    /** Is this employee inside $user's reach on a scoped branch? */
    public static function reaches(User $user, Employee $employee, string $branch, ?string $also = null): bool
    {
        if (collect($user->reaches($branch, $also))->contains('scope', 'all')) {
            return true;
        }

        return self::limit(Employee::withoutGlobalScopes()->whereKey($employee->id), $user, $branch, $also)->exists();
    }
}

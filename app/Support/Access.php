<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What roles give. A role holds actions of the catalogue (config/access_catalog.php), each with its own data scope;
 * those open the permission keys of config/access.php that the pages check.
 */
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

    /** @var array<string, array{module: string, group: string, item: string, label: string, action: string, opens: array<int, string>}>|null */
    private static ?array $catalog = null;

    /** Every action a role can hold: "<item>.<action>" => what it is and which permission keys it opens. */
    public static function catalog(): array
    {
        if (self::$catalog === null) {
            self::$catalog = [];
            foreach (config('access_catalog') as $module => $groups) {
                foreach ($groups as $group => $items) {
                    foreach ($items as $item => [$label, $actions]) {
                        foreach ($actions as $action => $opens) {
                            self::$catalog[$item.'.'.Str::slug($action, '_')] = ['module' => $module, 'group' => $group, 'item' => $item, 'label' => $label,
                                'action' => $action, 'opens' => array_values(array_filter(explode(' ', $opens)))];
                        }
                    }
                }
            }
        }

        return self::$catalog;
    }

    /** Scopes that need a list of departments, offices or people. */
    public const PICKED = ['departments', 'branches', 'custom'];

    /**
     * The permission keys a set of actions opens, each with every scope it was given.
     *
     * @param  array<string, array{scope: string, custom?: array}>  $grants
     * @param  array<string, array{view?: bool, edit?: bool, self?: bool}>  $fields
     * @return array<string, array<int, array{scope: string, custom: array}>>
     */
    public static function opened(array $grants, array $fields): array
    {
        $out = [];
        $reach = fn (array $g) => ['scope' => $g['scope'], 'custom' => $g['custom'] ?? []];
        foreach (array_intersect_key($grants, self::catalog()) as $key => $grant) {
            foreach (self::catalog()[$key]['opens'] as $opens) {
                if (str_starts_with($opens, '~')) {
                    $out[substr($opens, 1)][] = $reach($grant);
                } elseif ($grant['scope'] !== 'own') {
                    $out[$opens][] = $reach($grant);
                }
            }
        }
        // Fields need the field itself and "View" of an item it belongs to, in this same role.
        $viewed = fn (string $item) => isset($grants["$item.view"]) && $grants["$item.view"]['scope'] !== 'own' ? $grants["$item.view"] : null;
        foreach (config('access.fields') as $field => $def) {
            $key = $field === 'identity' ? 'employee_profiles.sensitive' : 'field_access.'.$field;
            foreach ($def['items'] as $item) {
                if (in_array($key, self::keys(), true) && ($fields[$field]['view'] ?? false) && ! ($fields[$field]['self'] ?? false) && ($grant = $viewed($item))) {
                    $out[$key][] = $reach($grant);
                }
            }
        }
        if ($grant = $viewed('employee_uploads')) {
            $out['field_access.documents'][] = $reach($grant);
        }
        if (! ($fields['employment']['edit'] ?? false) || ($fields['employment']['self'] ?? false)) {
            unset($out['work_details.update']);
        }

        return $out;
    }

    /**
     * The shipped actions and field access of a built-in role.
     *
     * @return array{grants: array<string, array{scope: string, custom: array}>, fields: array<string, array{view: bool, edit: bool, self: bool}>}
     */
    public static function defaultGrants(string $slug): array
    {
        $admin = ['my_approvals', 'my_requests', 'approval_monitoring', 'approval_delegation', 'audit_history'];
        $led = ['leave_application', 'attendance_correction', 'attendance_regularization', 'employee_directory', 'employee_onboarding', 'personal_information',
            'employment_information', 'team_leave_calendar', 'attendance_records', 'my_approvals'];
        $self = ['employee_directory', 'personal_information', 'education_work_history', 'employee_uploads', 'my_hr_documents', 'my_team', 'notifications_sent_emails',
            'employee_entitlement', 'leave_application', 'leave_ledger_balance', 'attendance_records', 'attendance_correction', 'attendance_regularization', 'my_requests', 'my_approvals'];
        $grants = [];
        foreach (self::catalog() as $key => $c) {
            $control = $c['module'] === 'Access & Approval';
            $scope = match ($slug) {
                'super-admin' => 'all',
                'admin' => $control && ! in_array($c['item'], $admin, true) ? null : 'all',
                'hr-executive' => $control || in_array($c['action'], ['Publish', 'Approve', 'Reject', 'Finalize', 'Lock', 'Reopen', 'Override', 'Delete', 'Reverse'], true) ? null : 'all',
                'auditor' => $c['action'] === 'View' && ! in_array($c['item'], ['my_requests', 'my_approvals'], true) ? 'all' : null,
                'department-manager', 'line-manager' => in_array($c['item'], $led, true) && in_array($c['action'], ['View', 'Approve', 'Reject', 'Request information'], true)
                    ? ($slug === 'line-manager' ? 'direct' : 'department') : null,
                // Nobody adds an employee, or changes the directory, attendance or balances, for themself.
                'employee' => in_array($c['item'], $self, true) && in_array($c['action'], ['View', 'Apply', 'Edit', 'Withdraw', 'Cancel', 'Request change', 'Create', 'Upload', 'Download',
                    'Acknowledge', 'Sign', 'Check in', 'Check out', 'Take break', 'Resume work', 'Request', 'Submit', 'Resubmit'], true)
                    && ! (in_array($c['action'], ['Edit', 'Create'], true) && in_array($c['item'], ['employee_directory', 'attendance_records', 'leave_ledger_balance'], true)) ? 'own' : null,
                default => null,
            };
            if ($scope) {
                $grants[$key] = ['scope' => $scope, 'custom' => []];
            }
        }
        $fields = [];
        foreach (array_keys(config('access.fields')) as $i => $field) {
            $fields[$field] = match (true) {
                in_array($slug, ['super-admin', 'admin'], true) => ['view' => true, 'edit' => true, 'self' => false],
                $slug === 'employee' => ['view' => true, 'edit' => true, 'self' => true],
                default => ['view' => $i < 3 && isset(config('access.roles')[$slug]), 'edit' => false, 'self' => false],
            };
        }

        return ['grants' => $grants, 'fields' => $fields];
    }

    /**
     * Express a role saved as plain permission keys in actions of the catalogue. An action is held when the role had every key it opens.
     *
     * @param  array<int, string>  $permissions
     * @param  array<string, string>  $scopes
     * @return array{grants: array<string, array{scope: string, custom: array}>, fields: array<string, array{view: bool, edit: bool, self: bool}>}
     */
    public static function fromPermissions(array $permissions, array $scopes, array $custom = []): array
    {
        $grants = [];
        foreach (self::catalog() as $key => $c) {
            $own = array_filter($c['opens'], fn ($k) => str_starts_with($k, '~'));
            $wide = array_values(array_diff($c['opens'], $own));
            if ($wide && ! array_diff($wide, $permissions)) {
                $scope = $scopes[explode('.', $wide[0])[0]] ?? 'all';
                $scope = $scope === 'team' ? 'direct' : $scope;
                $grants[$key] = ['scope' => $scope, 'custom' => $scope === 'custom' ? $custom : []];
            } elseif ($own && ! array_diff(array_map(fn ($k) => substr($k, 1), $own), $permissions)) {
                $grants[$key] = ['scope' => 'own', 'custom' => []];
            }
        }
        foreach ($grants as $key => $grant) {
            if (str_ends_with($key, '.approve')) {
                foreach (['reject', 'request_information'] as $also) {
                    $grants[self::catalog()[$key]['item'].'.'.$also] = $grant;
                }
            }
        }
        $edits = in_array('work_details.update', $permissions, true);
        $fields = [];
        foreach (array_keys(config('access.fields')) as $field) {
            $key = $field === 'identity' ? 'employee_profiles.sensitive' : 'field_access.'.$field;
            $view = $field === 'basic' || in_array($key, $permissions, true);
            $fields[$field] = ['view' => $view, 'edit' => $view && $edits && $field === 'employment', 'self' => false];
        }

        return ['grants' => $grants, 'fields' => $fields];
    }

    /** The widest of several scopes. */
    public static function widest(array $scopes): string
    {
        $order = array_keys(config('access.scopes'));
        $at = fn (string $scope) => array_search($scope === 'team' ? 'reports' : $scope, $order, true);
        usort($scopes, fn ($a, $b) => $at($b) <=> $at($a));

        return $scopes[0] ?? 'own';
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
        if (collect($reaches)->contains(fn ($r) => self::isEveryone($r))) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user, $reaches) {
            $q->where('employees.user_id', $user->id);
            foreach ($reaches as $reach) {
                $q->orWhere(fn (Builder $w) => $w->where(fn (Builder $r) => self::within($r, $reach))
                    ->when($reach['limit'] ?? null, fn ($r, $limit) => $r->where(fn (Builder $l) => self::within($l, $limit + ['as' => $reach['as']]))));
            }
        });
    }

    /** @param  array{scope: string, limit?: ?array}  $reach */
    private static function isEveryone(array $reach): bool
    {
        return $reach['scope'] === 'all' && ($reach['limit']['scope'] ?? 'all') === 'all';
    }

    /**
     * One reach as a condition on employees, seen from the person it belongs to.
     *
     * @param  array{scope: string, as: User, custom: array<string, array>}  $reach
     */
    private static function within(Builder $query, array $reach): void
    {
        $me = Employee::withoutGlobalScopes()->where('user_id', $reach['as']->id)->first();
        $custom = $reach['custom'] ?? [];
        match ($reach['scope']) {
            'all' => $query->whereRaw('1 = 1'),
            'own' => $query->where('employees.user_id', $reach['as']->id),
            'direct' => $query->where('employees.reporting_manager_id', $me?->id ?? 0),
            'reports' => $query->whereIn('employees.id', self::reportIds($me)),
            // Roles saved before the catalogue: direct reports plus the departments they lead.
            'team' => $query->whereIn('employees.department_id', self::departmentIds($reach['as']) ?: [0])
                ->when($me, fn ($q) => $q->orWhere('employees.reporting_manager_id', $me->id)),
            'department' => $query->whereIn('employees.department_id', array_values(array_filter([$me?->department_id, ...self::departmentIds($reach['as'])])) ?: [0]),
            'branch' => $me?->office_city
                ? $query->where('employees.work_country', $me->work_country)->where('employees.office_city', $me->office_city)
                : $query->whereRaw('1 = 0'),
            'departments' => $query->whereIn('employees.department_id', $custom['departments'] ?? []),
            'branches' => $query->whereIn('employees.office_city', $custom['offices'] ?? []),
            'custom' => $query->whereIn('employees.department_id', $custom['departments'] ?? [])
                ->orWhereIn('employees.office_city', $custom['offices'] ?? [])
                ->orWhereIn('employees.id', $custom['employees'] ?? []),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Everyone below $me in the reporting line, however deep. @return array<int, int> */
    public static function reportIds(?Employee $me): array
    {
        $found = [];
        $level = $me ? [$me->id] : [];
        while ($level) {
            $level = Employee::withoutGlobalScopes()->whereIn('reporting_manager_id', $level)->whereNotIn('id', [...$found, $me->id])->pluck('id')->all();
            $found = [...$found, ...$level];
        }

        return $found;
    }

    /** Is this employee inside one reach (its scope, and the limit of the role assignment)? */
    public static function covers(array $reach, Employee $employee): bool
    {
        if (self::isEveryone($reach)) {
            return true;
        }
        $query = Employee::withoutGlobalScopes()->whereKey($employee->id)->where(fn (Builder $q) => self::within($q, $reach));
        if ($reach['limit'] ?? null) {
            $query->where(fn (Builder $q) => self::within($q, $reach['limit'] + ['as' => $reach['as']]));
        }

        return $query->exists();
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
        // A manager (a role that sees a department) leads their own department as well.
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
        if (collect($user->reaches($branch, $also))->contains(fn ($r) => self::isEveryone($r))) {
            return true;
        }

        return self::limit(Employee::withoutGlobalScopes()->whereKey($employee->id), $user, $branch, $also)->exists();
    }
}

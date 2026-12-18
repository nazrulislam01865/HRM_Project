<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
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
     * Own = their own record, team = people who report to them, department = their department.
     */
    public static function limit(Builder $query, User $user, string $branch): Builder
    {
        $scope = $user->scopeFor($branch);
        if ($scope === 'all') {
            return $query;
        }
        $me = Employee::where('user_id', $user->id)->first();
        if (! $me) {
            return $query->whereRaw('1 = 0');
        }

        return match ($scope) {
            'team' => $query->where(fn ($q) => $q->where('reporting_manager_id', $me->id)->orWhere('id', $me->id)),
            'department' => $me->department_id ? $query->where('department_id', $me->department_id) : $query->where('id', $me->id),
            default => $query->where('id', $me->id),
        };
    }

    /** Is this employee inside $user's reach on a scoped branch? */
    public static function reaches(User $user, Employee $employee, string $branch): bool
    {
        $scope = $user->scopeFor($branch);
        if ($scope === 'all') {
            return true;
        }

        return self::limit(Employee::query()->whereKey($employee->id), $user, $branch)->exists();
    }
}

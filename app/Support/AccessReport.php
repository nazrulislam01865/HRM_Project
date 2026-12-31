<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;

/** What a person may do, action by action, and why. Used by the access previews; with a draft role it answers before saving. */
class AccessReport
{
    /** The four checks shown as security validation. */
    public const CHECKS = ['employee_directory.view', 'employee_directory.export', 'leave_application.apply', 'attendance_records.view', 'users.assign_roles'];

    /** @param  array<int, array{role: string, grants: array, fields: array, limit: ?array}>  $sources */
    private function __construct(private User $user, private ?Employee $target, private array $sources) {}

    public static function of(User $user, ?Employee $target): self
    {
        return new self($user, $target, array_map(fn (array $g) => ['role' => $g['role']->name] + $g['role']->configuration()
            + ['limit' => $g['assignment']?->scope && $g['assignment']->scope !== 'all' ? ['scope' => $g['assignment']->scope, 'custom' => $g['assignment']->scope_custom ?? []] : null],
            array_filter($user->accessGrants(), fn ($g) => $g['role']->is_active)));
    }

    /** As if $user held only this role, saved or not. */
    public static function draft(User $user, ?Employee $target, Role $role, array $grants, array $fields): self
    {
        return new self($user, $target, [['role' => $role->name, 'grants' => $grants, 'fields' => $fields, 'limit' => null]]);
    }

    /** @return array{allowed: bool, scope: ?string, role: ?string} */
    public function action(string $key): array
    {
        $held = null;
        foreach ($this->sources as $source) {
            if (! ($grant = $source['grants'][$key] ?? null)) {
                continue;
            }
            $scope = config('access.scopes')[$grant['scope']].($source['limit'] ? ', limited to '.config('access.scopes')[$source['limit']['scope']] : '');
            $held = ['allowed' => $this->reaches($grant, $source), 'scope' => $scope, 'role' => $source['role']];
            if ($held['allowed']) {
                return $held;
            }
        }

        return $held ?? ['allowed' => false, 'scope' => null, 'role' => null];
    }

    private function reaches(array $grant, array $source): bool
    {
        return ! $this->target || Access::covers(['scope' => $grant['scope'], 'as' => $this->user, 'custom' => $grant['custom'] ?? [], 'limit' => $source['limit']], $this->target);
    }

    /** @return array<int, array{module: string, item: string, action: string, allowed: bool, scope: ?string, role: ?string}> */
    public function actions(string $module = '', string $search = ''): array
    {
        return collect(Access::catalog())->filter(fn ($c) => ($module === '' || $c['module'] === $module) && ($search === '' || str_contains(mb_strtolower($c['label'].' '.$c['action']), mb_strtolower($search))))
            ->map(fn ($c, $key) => ['module' => $c['module'], 'item' => $c['label'], 'action' => $c['action']] + $this->action($key))->values()->all();
    }

    /** @return array<string, array{label: string, example: string, view: bool, edit: bool}> */
    public function fields(): array
    {
        $own = $this->target && $this->target->user_id === $this->user->id;

        return collect(config('access.fields'))->map(function (array $def, string $field) use ($own) {
            $can = fn (string $what) => collect($this->sources)->contains(fn ($s) => ($s['fields'][$field][$what] ?? false) && (! ($s['fields'][$field]['self'] ?? false) || $own)
                && collect($def['items'])->contains(fn ($item) => ($g = $s['grants']["$item.view"] ?? null) && $this->reaches($g, $s)));

            // Everybody sees their own record.
            return ['label' => $def['label'], 'example' => $def['example'], 'view' => $own || $can('view'), 'edit' => ! ($def['read_only'] ?? false) && $can('edit')];
        })->all();
    }

    /** @return array<int, array{item: string, action: string, allowed: bool}> */
    public function checks(): array
    {
        return array_map(fn (string $key) => ['item' => Access::catalog()[$key]['label'], 'action' => Access::catalog()[$key]['action']] + $this->action($key), self::CHECKS);
    }
}

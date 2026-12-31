<?php

namespace App\Livewire\Concerns;

use App\Models\Department;
use App\Models\Employee;
use App\Support\Access;

/** The lists behind "Selected departments", "Selected branches" and "Custom scope". */
trait PicksScope
{
    /** @return array{departments: array<int, string>, offices: array<string, string>, employees: array<int, string>} */
    private function scopeLists(): array
    {
        return ['departments' => Department::orderBy('name')->pluck('name', 'id')->all(),
            'offices' => Employee::whereNotNull('office_city')->distinct()->orderBy('office_city')->pluck('office_city', 'office_city')->all(),
            'employees' => Employee::orderBy('display_name')->pluck('display_name', 'id')->all()];
    }

    /**
     * Keep only what the scope uses and what exists in this company.
     *
     * @return array<string, array<int, int|string>>
     */
    private function cleanCustom(string $scope, array $custom): array
    {
        $lists = $this->scopeLists();
        $kinds = ['departments' => ['departments'], 'branches' => ['offices'], 'custom' => ['departments', 'offices', 'employees']][$scope] ?? [];

        return array_filter(collect($kinds)->mapWithKeys(fn ($kind) => [$kind => array_values(array_filter(array_keys($lists[$kind]), fn ($id) => in_array((string) $id, array_map('strval', (array) ($custom[$kind] ?? [])), true)))])->all());
    }

    private function isIncomplete(string $scope, array $custom): bool
    {
        return in_array($scope, Access::PICKED, true) && $this->cleanCustom($scope, $custom) === [];
    }
}

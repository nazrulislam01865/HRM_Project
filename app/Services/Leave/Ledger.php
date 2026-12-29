<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\LeaveLedgerEntry;

/**
 * Append-only rows; a balance is their sum.
 * Allocated = grant + accrual + carry + adjust. Pending = reserve + release. Used = use + return.
 */
class Ledger
{
    public const ALLOCATED = ['grant', 'accrual', 'carry', 'adjust'];

    /** @return array{allocated: float, used: float, pending: float, available: float} */
    public function balance(int $employeeId, int $typeId, int $year): array
    {
        $sums = LeaveLedgerEntry::withoutGlobalScopes()->where(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'year' => $year])
            ->selectRaw('kind, sum(days) as total')->groupBy('kind')->pluck('total', 'kind');
        $sum = fn (array $kinds) => round((float) collect($kinds)->sum(fn ($k) => (float) ($sums[$k] ?? 0)), 1);
        [$allocated, $used, $pending] = [$sum(self::ALLOCATED), $sum(['use', 'return']), $sum(['reserve', 'release'])];

        return ['allocated' => $allocated, 'used' => $used, 'pending' => $pending, 'available' => round($allocated - $used - $pending, 1)];
    }

    /** Post one row. With a unique key, a second post of the same thing is ignored. Returns true when written. */
    public function post(Employee $employee, int $typeId, int $year, string $kind, float $days, array $extra = []): bool
    {
        $row = ['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'leave_type_id' => $typeId,
            'year' => $year, 'kind' => $kind, 'days' => $days, 'created_by' => auth()->id()] + $extra;
        if (isset($extra['unique_key'])) {
            return LeaveLedgerEntry::withoutGlobalScopes()->firstOrCreate(['unique_key' => $extra['unique_key']], $row)->wasRecentlyCreated;
        }
        LeaveLedgerEntry::withoutGlobalScopes()->create($row);

        return true;
    }
}

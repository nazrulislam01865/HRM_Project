<?php

namespace App\Services\Attendance;

use App\Models\AttendanceClosing;
use App\Models\Company;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** Which months are closed. A closed month takes no corrections, leave, penalties or terminal punches, and its days are never counted again. */
class Periods
{
    /** @return array<int, string> for example ['2026-11'] */
    public function closed(int $companyId): array
    {
        return AttendanceClosing::withoutGlobalScopes()->where('company_id', $companyId)->whereIn('action', ['lock', 'reopen'])->orderBy('id')->get()
            ->mapWithKeys(fn (AttendanceClosing $c) => [$c->month->format('Y-m') => $c->action])->filter(fn ($action) => $action === 'lock')->keys()->all();
    }

    public function isClosed(int $companyId, CarbonInterface $day): bool
    {
        return in_array($day->format('Y-m'), $this->closed($companyId), true);
    }

    /** Refuse a change that touches a closed month. Inside a transaction, the month cannot be closed until it ends. */
    public function guard(int $companyId, CarbonInterface $from, ?CarbonInterface $to = null, string $field = 'form'): void
    {
        Company::whereKey($companyId)->sharedLock()->value('id');
        foreach ($this->closed($companyId) as $month) {
            if ($month >= $from->format('Y-m') && $month <= ($to ?? $from)->format('Y-m')) {
                throw ValidationException::withMessages([$field => 'Attendance for this month is closed. Ask HR to reopen it first.']);
            }
        }
    }
}

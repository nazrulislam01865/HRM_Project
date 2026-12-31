<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\Company;
use App\Models\Holiday;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The clock of waiting approvals. Each level says after how many hours a request goes on to its escalation authority;
 * the approvers are reminded shortly before. Weekends and public holidays are left out, and the clock stops while an
 * approver waits for an answer. Requests on hold are looked at again, in case somebody can decide them by now.
 */
class SlaEngine
{
    public function __construct(private ApprovalRouting $routing) {}

    /** @return array{0: int, 1: int} [reminders sent, escalations made] */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        [$reminders, $escalations] = [0, 0];
        foreach (Company::all() as $company) {
            $this->routing->reassignPending(because: 'an approver is available now', companyId: $company->id);
            $clock = $this->clock($company);
            $waiting = ApprovalAssignment::withoutGlobalScopes()->with('employee', 'requester')->where('company_id', $company->id)->where('status', 'pending')->whereNotNull('process')->get();
            foreach ($waiting as $a) {
                if ($a->isBlocked() || $a->waitsForInfo() || $a->escalated_at || ! ($a->settings['escalate'] ?? true)) {
                    continue;
                }
                $hours = $this->hours($a, $now, $clock);
                $limit = $a->level()['hours'];
                if ($hours >= $limit) {
                    $this->routing->escalate($a, 'waited '.$hours.' hours, past the limit of '.$limit);
                    $escalations++;
                } elseif (! $a->reminded_at && $hours >= max(1, $limit - $clock['warn'])) {
                    $this->routing->remind($a);
                    $a->update(['reminded_at' => $now]);
                    $reminders++;
                }
            }
        }
        Cache::forever('sla.last_run', now()->toIso8601String());

        return [$reminders, $escalations];
    }

    /** @return array{weekends: bool, warn: int, holidays: array<int, string>} */
    public function clock(Company $company): array
    {
        $settings = $company->approvalSettings();

        return ['weekends' => (bool) $settings['skip_weekends'], 'warn' => (int) $settings['warn_before_hours'],
            'holidays' => [...(array) $settings['holidays'], ...Holiday::withoutGlobalScopes()->where('company_id', $company->id)->where('is_published', true)->whereNull('country')->get()->map(fn ($h) => $h->date->toDateString())->all()]];
    }

    /** How long the person who has it now has had it. */
    public function hours(ApprovalAssignment $a, Carbon $now, array $clock): int
    {
        return $this->waitedHours($a->escalated_at ?? $a->created_at, $now, $clock['weekends'], $clock['holidays']);
    }

    public function isOverdue(ApprovalAssignment $a, Carbon $now, array $clock): bool
    {
        return $a->status === 'pending' && ! $a->isBlocked() && ! $a->waitsForInfo() && $this->hours($a, $now, $clock) >= $a->level()['hours'];
    }

    public const STATES = ['pending' => 'Pending', 'overdue' => 'Overdue', 'blocked' => 'Blocked', 'clarification' => 'Clarification', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'draft' => 'Draft'];

    /** One of STATES. */
    public function state(ApprovalAssignment $a, array $clock): string
    {
        return match (true) {
            $a->status !== 'pending' => $a->status,
            $a->isBlocked() => 'blocked',
            $a->waitsForInfo() => 'clarification',
            $this->isOverdue($a, now(), $clock) => 'overdue',
            default => 'pending',
        };
    }

    /** Hours waited, leaving out Saturdays and Sundays when asked. */
    public function waitedHours(Carbon $from, Carbon $to, bool $skipWeekends, array $holidays = []): int
    {
        if (! $skipWeekends && ! $holidays) {
            return (int) $from->diffInHours($to);
        }
        $minutes = 0;
        for ($t = $from->copy(); $t->lt($to); $t->addHour()) {
            if (! ($skipWeekends && $t->isWeekend()) && ! in_array($t->toDateString(), $holidays, true)) {
                $minutes += min(60, $t->diffInMinutes($to));
            }
        }

        return intdiv((int) $minutes, 60);
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\SlaEvent;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Support\ApprovalChain;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Watches approvals that are still waiting. For each active policy: once an item has waited the reminder time the
 * people who can decide it are reminded; once it passes the SLA threshold it is escalated to the chosen level
 * (HOD, backup HOD or HR) and logged. Each step happens once per item. Weekends can be left out of the count.
 */
class SlaEngine
{
    /** @return array{0: int, 1: int} [reminders sent, escalations made] */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        $reminders = 0;
        $escalations = 0;
        foreach (Company::all() as $company) {
            $settings = $company->approvalSettings();
            foreach (SlaPolicy::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->get() as $policy) {
                $def = config("approvals.workflows.{$policy->workflow}");
                if (! $def) {
                    continue;
                }
                $query = $def['model']::withoutGlobalScopes()->where('company_id', $company->id);
                foreach ($def['pending'] as $column => $value) {
                    $query->whereIn($column, (array) $value);
                }
                $items = $query->get();
                // Published holidays of the leave calendar are left out of the clock as well.
                $holidays = [...(array) $settings['holidays'], ...Holiday::withoutGlobalScopes()->where('company_id', $company->id)
                    ->where('is_published', true)->whereNull('country')->get()->map(fn ($h) => $h->date->toDateString())->all()];
                foreach ($items as $item) {
                    $since = $item->{$def['since'] ?? 'created_at'} ?? $item->created_at;
                    $hours = $this->waitedHours($since, $now, (bool) $settings['skip_weekends'], $holidays);
                    $employee = $def['employee_column'] ? Employee::withoutGlobalScopes()->find($item->{$def['employee_column']}) : null;
                    $warnAt = $policy->threshold_hours - (int) $settings['warn_before_hours'];
                    $remindAt = $policy->reminder_hours ?? max($warnAt, 1);

                    if ($settings['warn_enabled'] && $hours >= $remindAt && $hours < $policy->threshold_hours && $this->once($policy, $item->id, 'reminder')) {
                        foreach ($this->deciders($employee, $policy->workflow, $company->id, $item->id) as $user) {
                            $this->notify($user, 'Approval waiting: '.$def['label'], 'This has waited '.$hours.' hours. It escalates after '.$policy->threshold_hours.' hours.', url($def['url']));
                        }
                        $reminders++;
                    }
                    if ($hours >= $policy->threshold_hours && $this->once($policy, $item->id, 'escalated')) {
                        $target = $employee && ! ($def['super_admin_only'] ?? false) ? ApprovalChain::escalationTarget($employee, $policy->workflow, $policy->escalate_to) : User::superAdmins($company->id)->first();
                        if ($target) {
                            $this->notify($target, 'Escalated: '.$def['label'], 'Waiting '.$hours.' hours, past the '.$policy->threshold_hours.'-hour limit ('.$policy->step.'). It was sent to you as '.config('approvals.escalate_to')[$policy->escalate_to].'.', url($def['url']));
                        }
                        SlaEvent::withoutGlobalScopes()->where(['policy_id' => $policy->id, 'workflow' => $policy->workflow, 'subject_id' => $item->id, 'type' => 'escalated'])->update(['to_user_id' => $target?->id]);
                        if ($settings['log_to_audit']) {
                            AuditLog::create(['company_id' => $company->id, 'actor_name' => 'System', 'event' => 'Approval escalated', 'record_type' => $def['label'],
                                'record_label' => '#'.$item->id, 'changes' => ['waited' => $hours.' hours', 'limit' => $policy->threshold_hours.' hours', 'sent to' => $target?->name ?? 'nobody available']]);
                        }
                        $escalations++;
                    }
                    // Nobody decided one more SLA period after the escalation: reject it (only when switched on), so it never hangs.
                    if ($settings['auto_reject'] && ($def['auto_reject'] ?? false) && $hours >= $policy->threshold_hours * 2 && $this->once($policy, $item->id, 'auto_rejected')) {
                        $keys = collect($item->getAttribute('changes'))->where('decision', 'pending')->pluck('key')->all();
                        if ($keys) {
                            app(ProfileChangeDecision::class)->decide($item, 'rejected', $keys,
                                'Automatically rejected: no one decided within '.($policy->threshold_hours * 2).' hours. You can send it again or ask for a second review.', null, true);
                        }
                    }
                }
            }
        }

        Cache::forever('sla.last_run', now()->toIso8601String());

        return [$reminders, $escalations];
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

        return intdiv($minutes, 60);
    }

    /** True the first time; the event row stops a second reminder or escalation for the same item. */
    private function once(SlaPolicy $policy, int $subject, string $type): bool
    {
        $event = SlaEvent::withoutGlobalScopes()->firstOrCreate(['policy_id' => $policy->id, 'workflow' => $policy->workflow, 'subject_id' => $subject, 'type' => $type], ['company_id' => $policy->company_id]);

        return $event->wasRecentlyCreated;
    }

    /** @return Collection<int, User> */
    private function deciders(?Employee $employee, string $workflow, int $companyId, int $subjectId)
    {
        // Whoever has it now, whatever step it is at.
        $routing = app(ApprovalRouting::class);
        if (($current = $routing->current($workflow, $subjectId)) && ($people = $routing->deciders($current))->isNotEmpty()) {
            return $people;
        }
        if (! $employee) {
            return User::superAdmins($companyId);
        }
        $chain = collect(ApprovalChain::for($employee, $workflow));

        return $chain->filter(fn ($s) => $s['user'] && in_array($s['role'], ['line_manager', 'delegate', 'hr'], true))->pluck('user')->unique('id')->values();
    }

    private function notify(User $user, string $title, string $body, string $url): void
    {
        DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => 'sla-alert', 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
            'data' => ['title' => $title, 'body' => $body, 'action_url' => $url]]);
    }
}

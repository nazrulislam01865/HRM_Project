<?php

namespace App\Livewire\Attendance;

use App\Livewire\Leave\SetupPage;
use App\Models\AttendanceAssignmentRule;
use App\Models\AttendancePolicy;
use App\Models\LeaveType;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\Penalties;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** LA-13: grace, required hours and the half-day minimum. */
class Policies extends SetupPage
{
    protected string $branch = 'attendance_policies';

    protected ?string $process = 'attendance_policy';

    protected string $record = 'attendance_policy';

    public ?int $tryId = null;

    public string $tryStart = '09:00';

    public string $tryIn = '09:11';

    public int|string|null $tryLate = 5;

    public function test(int $id): void
    {
        $this->tryId = AttendancePolicy::findOrFail($id)->id;
    }

    public function closeTest(): void
    {
        $this->tryId = null;
    }

    protected function template(): string
    {
        return 'livewire.attendance.policies';
    }

    /** One summary per policy, and the open try-out: one check-in and a month of late days. It changes nothing. */
    protected function extra(): array
    {
        $assigned = AttendanceAssignmentRule::where('is_active', true)->pluck('attendance_policy_id')->countBy();
        $cards = AttendancePolicy::orderBy('name')->get()->map(fn (AttendancePolicy $p) => [
            'policy' => $p,
            'facts' => ['Late after' => $p->late_grace_minutes.' min', 'Early exit after' => $p->early_grace_minutes.' min',
                'Full day' => $this->hours($p->required_minutes), 'Half day' => $this->hours($p->half_day_minutes)],
            'late' => $this->lateRule($p),
            'absent' => AttendancePolicy::ABSENCE_ACTIONS[$p->absence_action],
            'assigned' => ($count = $assigned[$p->id] ?? 0) ? $count.' assignment '.Str::plural('rule', $count) : 'Nobody yet',
            'unused' => array_filter([
                $p->status !== 'active' ? 'This policy is not active.' : null,
                $p->effective_from->isFuture() ? 'It starts on '.$p->effective_from->format('d M Y').'.' : null,
                $count ? null : 'No assignment rule gives it to anyone.',
            ]),
        ]);

        return ['cards' => $cards, 'test' => $this->tryId ? $this->tryOut(AttendancePolicy::findOrFail($this->tryId)) : null];
    }

    /** @return array<string, mixed> */
    private function tryOut(AttendancePolicy $policy): array
    {
        $clock = fn (string $v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? Carbon::parse('2026-01-01 '.$v) : null;
        [$start, $in] = [$clock($this->tryStart), $clock($this->tryIn)];
        $minutes = $start && $in ? (int) $start->diffInMinutes($in) : null;
        $late = $minutes === null ? null : $minutes > $policy->late_grace_minutes;
        $lateDays = max(0, (int) $this->tryLate);

        return [
            'name' => $policy->name, 'late' => $late,
            'day' => match (true) {
                $minutes === null => null,
                $minutes <= 0 => 'Checked in on time.',
                ! $late => "$minutes min after the start. Up to {$policy->late_grace_minutes} min is forgiven, so this day is not late.",
                default => "$minutes min after the start. Only {$policy->late_grace_minutes} min is forgiven, so this day counts as late.",
            },
            'month' => $this->monthOutcome($policy, $lateDays),
            'penalised' => Penalties::times($policy, $lateDays) > 0,
            'rule' => $this->lateRule($policy),
        ];
    }

    private function hours(int $minutes): string
    {
        return round($minutes / 60, 1).' h';
    }

    private function monthOutcome(AttendancePolicy $policy, int $lateDays): string
    {
        $times = Penalties::times($policy, $lateDays);
        $days = $times * $policy->late_days;
        $counted = $lateDays.' late '.Str::plural('day', $lateDays);

        return match (true) {
            $policy->late_action === 'none' => 'Being late has no penalty in this policy.',
            ! $times => "$counted in a month: nothing happens. A penalty starts at {$policy->late_threshold} late days.",
            $policy->late_action === 'warning' => "$counted in a month: a warning is proposed.",
            $policy->late_action === 'payroll' => "$counted in a month: a salary deduction of {$this->days($days)} is proposed.",
            default => "$counted in a month: {$this->days($days)} of {$this->leaveName($policy)} will be proposed for deduction.",
        };
    }

    /** The penalty of a policy in one line. */
    private function lateRule(AttendancePolicy $policy): string
    {
        if ($policy->late_action === 'none') {
            return 'No penalty';
        }
        $when = $policy->late_trigger === 'once' ? "Once a month, at {$policy->late_threshold} late days" : "Every {$policy->late_threshold} late days";

        return $when.': '.match ($policy->late_action) {
            'warning' => 'a warning',
            'payroll' => $this->days($policy->late_days).' off salary',
            default => $this->days($policy->late_days).' of '.$this->leaveName($policy),
        };
    }

    private function days(float $days): string
    {
        return $days.' '.($days == 1 ? 'day' : 'days');
    }

    private function leaveName(AttendancePolicy $policy): string
    {
        return LeaveType::find($policy->late_leave_type_id)?->name ?? 'leave';
    }

    protected function model(): string
    {
        return AttendancePolicy::class;
    }

    protected function title(): string
    {
        return 'Attendance policies';
    }

    protected function subtitle(): string
    {
        return 'What counts as late, leaving early or a short day. Then assign the policy to people.';
    }

    protected function fields(): array
    {
        $minutes = ['required', 'integer', 'min:0', 'max:240'];

        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100', $this->unique('attendance_policies', 'name')]],
            'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'default' => today()->toDateString(), 'rules' => ['required', 'date']],
            'late_grace_minutes' => ['label' => 'Late grace (minutes)', 'type' => 'number', 'default' => 10, 'rules' => $minutes],
            'early_grace_minutes' => ['label' => 'Early exit grace (minutes)', 'type' => 'number', 'default' => 10, 'rules' => $minutes],
            'required_minutes' => ['label' => 'Required net minutes a day', 'type' => 'number', 'default' => 480, 'rules' => ['required', 'integer', 'min:0', 'max:1440']],
            'half_day_minutes' => ['label' => 'Minimum minutes for a half day', 'type' => 'number', 'default' => 240, 'rules' => ['required', 'integer', 'min:0', 'max:1440', 'lte:form.required_minutes']],
            'late_action' => ['label' => 'After too many late days', 'type' => 'select', 'default' => 'none', 'options' => AttendancePolicy::LATE_ACTIONS, 'rules' => ['required', 'in:none,leave,payroll,warning'], 'hint' => 'Only a proposal. HR decides each one under Violations and adjustments.'],
            'late_threshold' => ['label' => 'Late days in a month', 'type' => 'number', 'rules' => ['nullable', 'required_unless:form.late_action,none', 'integer', 'min:1', 'max:31']],
            'late_trigger' => ['label' => 'How often', 'type' => 'select', 'default' => 'every', 'options' => AttendancePolicy::LATE_TRIGGERS, 'rules' => ['required', 'in:every,once']],
            'late_days' => ['label' => 'Days to deduct', 'type' => 'number', 'rules' => ['nullable', 'required_if:form.late_action,leave,payroll', 'numeric', 'min:0.5', 'max:31', 'multiple_of:0.5']],
            'late_leave_type_id' => ['label' => 'Leave type to deduct from', 'type' => 'select', 'options' => ['' => 'Choose…'] + LeaveType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable', 'required_if:form.late_action,leave', $this->inCompany('leave_types')]],
            'absence_action' => ['label' => 'For each absent day', 'type' => 'select', 'default' => 'none', 'options' => AttendancePolicy::ABSENCE_ACTIONS, 'rules' => ['required', 'in:none,warning,payroll']],
            'status' => ['label' => 'Status', 'type' => 'select', 'default' => 'draft', 'options' => ['draft' => 'Draft', 'active' => 'Active', 'inactive' => 'Inactive'], 'rules' => ['required', 'in:draft,active,inactive']],
        ];
    }

    protected function isLive(Model|array $row): bool
    {
        return $row['status'] === 'active';
    }

    /** The policies are shown as cards, not as a table. */
    protected function columns(): array
    {
        return [];
    }

    protected function saved(Model $row): void
    {
        app(DayBuilder::class)->catchUp($row->company_id);
    }
}

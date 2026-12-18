<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SlaEvent;
use App\Models\SlaPolicy;
use App\Services\SlaEngine;
use App\Support\RequiresPermission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** SLA deadlines per approval step, the reminder, where overdue items go, and the checker's settings. */
class SlaPolicies extends Component
{
    public bool $panel = false;

    public ?int $editingId = null;

    public string $workflow = 'profile_changes';

    public string $step = '';

    public int $thresholdHours = 48;

    public ?int $reminderHours = 24;

    public string $escalateTo = 'hod';

    public bool $isActive = true;

    public ?string $checkResult = null;

    #[RequiresPermission('sla.create', 'sla.update')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $p = $id ? SlaPolicy::findOrFail($id) : null;
        abort_unless($p ? auth()->user()->can('sla.update') : auth()->user()->can('sla.create'), 403);
        $this->editingId = $p?->id;
        $this->workflow = $p?->workflow ?? array_key_first(config('approvals.workflows'));
        $this->step = $p?->step ?? 'Level 1: Direct Line Manager';
        $this->thresholdHours = $p?->threshold_hours ?? 48;
        $this->reminderHours = $p ? $p->reminder_hours : 24;
        $this->escalateTo = $p?->escalate_to ?? 'hod';
        $this->isActive = $p?->is_active ?? true;
        $this->panel = true;
    }

    public function close(): void
    {
        $this->panel = false;
    }

    #[RequiresPermission('sla.create', 'sla.update')]
    public function save(): void
    {
        $p = $this->editingId ? SlaPolicy::findOrFail($this->editingId) : null;
        abort_unless($p ? auth()->user()->can('sla.update') : auth()->user()->can('sla.create'), 403);
        $this->validate([
            'workflow' => ['required', Rule::in(array_keys(config('approvals.workflows')))],
            'step' => ['required', 'string', 'max:120'],
            'thresholdHours' => ['required', 'integer', 'min:1', 'max:720'],
            'reminderHours' => ['nullable', 'integer', 'min:1', 'lt:thresholdHours'],
            'escalateTo' => ['required', Rule::in(array_keys(config('approvals.escalate_to')))],
        ], ['reminderHours.lt' => 'The reminder must come before the SLA limit.'], ['thresholdHours' => 'SLA limit', 'reminderHours' => 'reminder']);
        $data = ['workflow' => $this->workflow, 'step' => trim($this->step), 'threshold_hours' => $this->thresholdHours, 'reminder_hours' => $this->reminderHours ?: null,
            'escalate_to' => $this->escalateTo, 'is_active' => $this->isActive];
        $p ? $p->update($data) : $p = SlaPolicy::create($data);
        AuditLog::record($this->editingId ? 'SLA policy updated' : 'SLA policy created', 'SLA policy', config("approvals.workflows.{$p->workflow}.label").' – '.$p->step, [
            'limit' => $p->threshold_hours.' hours', 'escalates to' => config('approvals.escalate_to')[$p->escalate_to], 'status' => $p->is_active ? 'active' : 'off']);
        session()->flash('status', 'SLA policy saved.');
        $this->panel = false;
    }

    #[RequiresPermission('sla.update')]
    public function setting(string $key, bool $value): void
    {
        abort_unless(array_key_exists($key, config('approvals.defaults')) && is_bool(config("approvals.defaults.$key")), 422);
        $company = Company::findOrFail(auth()->user()->company_id);
        $company->update(['approval_settings' => [$key => $value] + ($company->approval_settings ?? [])]);
        AuditLog::record('SLA setting changed', 'Company', $company->name, [$key => $value ? 'on' : 'off']);
    }

    #[RequiresPermission('sla.update')]
    public function saveHolidays(string $text): void
    {
        $dates = collect(preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($d) => Carbon::hasFormat($d, 'Y-m-d') ? $d : null)->filter()->unique()->sort()->values()->all();
        $company = Company::findOrFail(auth()->user()->company_id);
        $company->update(['approval_settings' => ['holidays' => $dates] + ($company->approval_settings ?? [])]);
        AuditLog::record('SLA public holidays changed', 'Company', $company->name, ['holidays' => count($dates)]);
        $this->checkResult = count($dates).' public '.str('holiday')->plural(count($dates)).' saved. They are left out of the SLA clock.';
    }

    #[RequiresPermission('sla.update')]
    public function saveWarnHours(int $hours): void
    {
        abort_unless($hours >= 0 && $hours <= 72, 422);
        $company = Company::findOrFail(auth()->user()->company_id);
        $company->update(['approval_settings' => ['warn_before_hours' => $hours] + ($company->approval_settings ?? [])]);
    }

    #[RequiresPermission('sla.update')]
    public function runCheck(SlaEngine $engine): void
    {
        [$reminders, $escalations] = $engine->run();
        $this->checkResult = "Check finished: $reminders reminder(s), $escalations escalation(s).";
    }

    public function render()
    {
        $company = Company::findOrFail(auth()->user()->company_id);
        $policies = SlaPolicy::orderBy('workflow')->orderBy('threshold_hours')->get();
        $pending = 0;
        foreach ($policies->where('is_active', true)->pluck('workflow')->unique() as $w) {
            $def = config("approvals.workflows.$w");
            $pending += $def['model']::where($def['pending'])->count();
        }

        $lastRun = ($t = Cache::get('sla.last_run')) ? Carbon::parse($t) : null;

        return view('livewire.sla-policies', [
            'healthy' => $lastRun && $lastRun->gt(now()->subMinutes(30)),
            'policies' => $policies,
            'settings' => $company->approvalSettings(),
            'workflows' => config('approvals.workflows'),
            'targets' => config('approvals.escalate_to'),
            'stats' => [
                'active' => $policies->where('is_active', true)->count(),
                'pending' => $pending,
                'escalatedToday' => SlaEvent::where('type', 'escalated')->whereDate('created_at', today())->count(),
                'lastRun' => ($t = Cache::get('sla.last_run')) ? Carbon::parse($t) : null,
            ],
        ]);
    }
}

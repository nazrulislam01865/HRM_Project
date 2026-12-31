<?php

namespace App\Livewire;

use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Services\ApprovalRouting;
use App\Support\RequiresPermission;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The approval processes: whether each needs approval, and by which path. */
class ApprovalRules extends Component
{
    #[Url(except: '')]
    public string $state = '';

    #[Url(except: '')]
    public string $module = '';

    public const STATES = ['published' => 'Published', 'draft' => 'Draft', 'direct' => 'Direct processing', 'disabled' => 'Disabled'];

    #[RequiresPermission('approval_rules.update')]
    public function changeMode(string $process, string $mode, ApprovalRouting $routing): void
    {
        $def = config("approvals.processes.$process");
        abort_unless($def && isset(config('approvals.modes')[$mode]), 422);
        abort_if($def['locked'] ?? false, 403, 'This process always needs approval.');
        $rule = $routing->rule(auth()->user()->company_id, $process);
        $before = $rule->mode;
        if ($before === $mode) {
            return;
        }
        $rule->keep(['mode' => $mode]);
        AuditLog::record('Approval mode changed', 'Approval workflow', $def['label'], ['mode' => ['from' => config("approvals.modes.$before"), 'to' => config("approvals.modes.$mode")]]);
        session()->flash('status', $def['label'].': '.config("approvals.modes.$mode").'. Requests already sent keep their approval route.');
    }

    public static function stateOf(ApprovalRule $rule): string
    {
        return $rule->mode !== 'approval' ? $rule->mode : ($rule->is_published ? 'published' : 'draft');
    }

    public function render(ApprovalRouting $routing)
    {
        $rows = collect(config('approvals.processes'))->map(function (array $def, string $key) use ($routing) {
            $rule = $routing->rule(auth()->user()->company_id, $key);

            return (object) ['key' => $key, 'def' => $def, 'rule' => $rule, 'state' => self::stateOf($rule), 'path' => array_map(fn ($s) => $routing->stepLabel($s), $rule->definition()['steps'])];
        });

        return view('livewire.approval-rules', [
            'rows' => $rows->filter(fn ($r) => ($this->state === '' || $r->state === $this->state) && ($this->module === '' || $r->def['module'] === $this->module)),
            'modules' => $rows->pluck('def.module')->unique()->values(), 'canEdit' => auth()->user()->can('approval_rules.update'),
        ]);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request, routed to the person (or pool) who may decide it. */
class ApprovalAssignment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'subject_id', 'employee_id', 'approver_id', 'pool', 'role_id', 'resolved_as',
        'used_fallback', 'status', 'decided_by', 'decided_at', 'history', 'step', 'route', 'note', 'info_question', 'info_reply', 'info_asked_at',
        'process', 'requester_id', 'settings', 'approvals', 'escalated_at', 'reminded_at'];

    protected $attributes = ['step' => 1, 'status' => 'pending'];

    protected function casts(): array
    {
        return ['used_fallback' => 'boolean', 'decided_at' => 'datetime', 'history' => 'array', 'step' => 'integer', 'route' => 'array', 'info_asked_at' => 'datetime',
            'settings' => 'array', 'approvals' => 'array', 'escalated_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withoutGlobalScopes();
    }

    /** The level it waits at. @return array<string, mixed> */
    public function level(): array
    {
        return ApprovalRule::step($this->route[$this->step - 1] ?? []);
    }

    /** Nobody could be found for its level. */
    public function isBlocked(): bool
    {
        return $this->status === 'pending' && $this->resolved_as === 'nobody';
    }

    public function processLabel(): string
    {
        return config("approvals.processes.{$this->process}.label") ?? (string) $this->process;
    }

    /** Whom it is about, or who sent it when it is about no single employee. */
    public function about(): string
    {
        return $this->employee?->display_name ?? $this->requester?->name ?? 'Company';
    }

    /** The approver asked the employee something and has no answer yet. */
    public function waitsForInfo(): bool
    {
        return $this->status === 'pending' && $this->info_question !== null && $this->info_reply === null;
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id')->withoutGlobalScopes();
    }
}

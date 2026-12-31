<?php

namespace App\Services\Leave;

use App\Models\AuditLog;
use App\Models\BalanceAdjustment;
use App\Models\User;
use App\Services\ApprovalRouting;
use Illuminate\Support\Facades\DB;

class BalanceAdjustmentHandler
{
    public function decide(int $id, bool $approve, string $note, ?User $by, bool $override = false): void
    {
        DB::transaction(function () use ($id, $approve, $note, $by, $override) {
            $a = BalanceAdjustment::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
            abort_unless($a->status === 'pending', 409, 'This adjustment was already decided.');
            abort_if($by && ($by->id === $a->maker_id || $by->id === $a->employee->user_id), 403, 'Someone else must decide this.');
            $routing = app(ApprovalRouting::class);
            if ($by) {
                $routing->authorize('balance_adjustments', $a->id, $by, $override, $approve);
            }
            if ($approve && $routing->advance('balance_adjustments', $a->id, $by, $note, $override)) {
                return;
            }
            $a->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
            if ($approve) {
                app(Ledger::class)->post($a->employee, $a->leave_type_id, $a->year, 'adjust', $a->days, ['balance_adjustment_id' => $a->id, 'note' => $a->reason, 'unique_key' => "adjust:{$a->id}"]);
            }
            $routing->settle('balance_adjustments', $a->id, $a->status, $by, $note);
            AuditLog::record('Balance adjustment '.$a->status, 'Leave balance', $a->employee->employee_code.' '.$a->employee->display_name, ['days' => $a->days]);
            if ($a->maker_id) {
                Notify::user($a->maker_id, 'Balance adjustment '.$a->status, $a->employee->display_name.'. '.$note, route('leave.adjustments'));
            }
        });
    }

    /** @return array<int, array<string, string>> */
    public function cards(array $ids): array
    {
        return BalanceAdjustment::withoutGlobalScopes()->with('employee', 'type')->whereIn('id', $ids)->get()->mapWithKeys(fn (BalanceAdjustment $a) => [$a->id => [
            'Change' => ($a->days > 0 ? '+' : '').$a->days.' day(s) of '.$a->type->name.' for '.$a->year,
            'Available now' => (string) app(Ledger::class)->balance($a->employee_id, $a->leave_type_id, $a->year)['available'],
            'Reason' => $a->reason,
        ]])->all();
    }
}

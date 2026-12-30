<?php

namespace App\Services\Leave;

use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Turns ledger rows into what happened: one item per leave request (with its steps) and one per other change.
 * The rows stay the record; "reserve" and "release" are bookkeeping the reader does not need.
 */
class BalanceHistory
{
    /**
     * @param  Collection<int, LeaveLedgerEntry>  $entries  one employee's rows of one year, with their type
     * @return Collection<int, array{key: string, type_id: int, type: string, title: string, request: ?LeaveRequest, change: float, held: bool, after: float, note: ?string, at: Carbon, steps: array<int, array{label: string, at: mixed, by: ?string, tone: string}>}> newest first
     */
    public function items(Collection $entries): Collection
    {
        $entries = $entries->sortBy('id')->values();
        $requests = LeaveRequest::whereIn('id', $entries->pluck('leave_request_id')->filter()->unique())->get()->keyBy('id');
        $names = User::whereIn('id', $entries->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        // Available days of each type right after each row.
        $running = [];
        $after = [];
        foreach ($entries as $e) {
            $running[$e->leave_type_id] = round(($running[$e->leave_type_id] ?? 0) + $this->effect($e), 1);
            $after[$e->id] = $running[$e->leave_type_id];
        }

        return $entries->groupBy(fn ($e) => $e->leave_request_id ? 'r'.$e->leave_request_id : 'e'.$e->id)
            ->map(function (Collection $rows, string $key) use ($requests, $names, $after) {
                $last = $rows->last();
                $request = $requests->get($last->leave_request_id);
                $change = round($rows->sum(fn ($e) => $this->effect($e)), 1);

                return [
                    'key' => $key, 'type_id' => $last->leave_type_id, 'type' => $last->type->name,
                    'title' => $request ? $last->type->name : $this->title($last),
                    'request' => $request, 'change' => $change, 'held' => $request?->status === 'pending',
                    'after' => $after[$last->id], 'note' => $request ? $request->decision_note : $last->note,
                    'at' => $last->created_at, 'order' => $last->id,
                    'steps' => $request ? $this->steps($request, $rows, $names) : [['label' => 'Recorded', 'at' => $last->created_at, 'by' => $names[$last->created_by] ?? null, 'tone' => 'slate']],
                ];
            })->sortByDesc('order')->values();
    }

    /** What a row does to the available days. */
    private function effect(LeaveLedgerEntry $e): float
    {
        return in_array($e->kind, Ledger::ALLOCATED, true) ? $e->days : -$e->days;
    }

    private function title(LeaveLedgerEntry $e): string
    {
        return match (true) {
            $e->kind === 'grant' => 'Yearly allowance',
            $e->kind === 'accrual' => 'Monthly allowance',
            $e->kind === 'carry' => 'Carried over from last year',
            str_starts_with((string) $e->unique_key, 'violation-back:') => 'Attendance penalty taken back',
            str_starts_with((string) $e->unique_key, 'violation:') => 'Attendance penalty',
            $e->days < 0 => 'Days deducted by HR',
            default => 'Days added by HR',
        };
    }

    /**
     * @param  Collection<int, LeaveLedgerEntry>  $rows
     * @param  Collection<int, string>  $names
     * @return array<int, array{label: string, at: mixed, by: ?string, tone: string}>
     */
    private function steps(LeaveRequest $request, Collection $rows, Collection $names): array
    {
        $approved = $rows->contains('kind', 'use');
        $steps = [];
        foreach ($rows as $row) {
            // An approval releases the hold and takes the days at once: one step.
            if ($row->kind === 'release' && $approved) {
                continue;
            }
            [$label, $tone] = match ($row->kind) {
                'reserve' => ['Requested', 'slate'],
                'use' => ['Approved', 'emerald'],
                'return' => ['Cancellation approved, days returned', 'blue'],
                default => $request->status === 'withdrawn' ? ['Withdrawn, days released', 'slate'] : ['Rejected, days released', 'red'],
            };
            $steps[] = ['label' => $label, 'at' => $row->created_at, 'by' => $names[$row->created_by] ?? null, 'tone' => $tone];
        }
        if ($request->status === 'cancel_pending') {
            $steps[] = ['label' => 'Cancellation requested, waiting for approval', 'at' => null, 'by' => null, 'tone' => 'amber'];
        } elseif ($request->status === 'pending') {
            $steps[] = ['label' => 'Waiting for approval', 'at' => null, 'by' => null, 'tone' => 'amber'];
        }

        return $steps;
    }
}

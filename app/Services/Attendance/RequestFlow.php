<?php

namespace App\Services\Attendance;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Services\Leave\DayCounter;
use App\Services\Leave\Notify;
use App\Support\LineManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What corrections and work from home requests share: send, withdraw and decide, through the approval workflow of the same name. */
abstract class RequestFlow
{
    public function __construct(protected ApprovalRouting $routing, protected DayCounter $counter, protected DayBuilder $days, protected Periods $periods) {}

    /** Key in config/approvals.php and access branch. */
    abstract protected function workflow(): string;

    abstract protected function name(): string;

    abstract protected function dates(Model $request): string;

    abstract protected function ownUrl(): string;

    abstract protected function teamUrl(): string;

    /** @return array<string, string> what the approver sees: label => value */
    abstract protected function card(Model $request): array;

    /** Refuse an approval that is not possible any more. */
    protected function ensureOpen(Model $request): void {}

    /** What an approval changes besides the request itself. */
    protected function apply(Model $request): void {}

    /** @return class-string<Model> */
    private function model(): string
    {
        return config('approvals.workflows.'.$this->workflow().'.model');
    }

    /** @param  \Closure(): array<string, mixed>  $check  validates with the employee locked and returns the columns */
    protected function send(Employee $employee, \Closure $check): Model
    {
        return DB::transaction(function () use ($employee, $check) {
            // One request per employee at a time, so two cannot ask for the same day.
            Employee::withoutGlobalScopes()->whereKey($employee->id)->lockForUpdate()->first();
            $request = $this->model()::withoutGlobalScopes()->create($check() + ['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'status' => 'pending']);
            $assignment = $this->routing->assign($this->workflow(), $request->id, $employee);
            if (! $assignment) {
                $this->refuse('Nobody can approve this request yet. Ask HR to set your reporting manager.');
            }
            $this->log('requested', $request);
            if ($assignment->status === 'approved') {
                $this->decide($request->id, true, '', null);
            }

            return $request;
        });
    }

    public function withdraw(Model $request): void
    {
        DB::transaction(function () use ($request) {
            $request = $this->locked($request->id);
            abort_unless($request->status === 'pending', 409, 'Only a pending request can be withdrawn.');
            $request->update(['status' => 'withdrawn']);
            $this->routing->settle($this->workflow(), $request->id, 'withdrawn', auth()->user());
            $this->log('withdrawn', $request);
        });
    }

    /** Without $by the workflow needs no approval; $final is an override that skips the steps left. */
    public function decide(int $id, bool $approve, string $note, ?User $by, bool $final = false): void
    {
        DB::transaction(function () use ($id, $approve, $note, $by, $final) {
            $request = $this->locked($id);
            abort_unless($request->status === 'pending', 409, 'This request was already decided.');
            abort_if($by && $request->employee->user_id === $by->id, 403, 'Nobody decides their own request.');
            if ($by) {
                $this->routing->authorize($this->workflow(), $id, $by, $final);
            }
            if ($approve && $this->routing->advance($this->workflow(), $id, $by, $note, $final)) {
                return;
            }
            if ($approve) {
                $this->ensureOpen($request);
            }
            $outcome = $approve ? 'approved' : 'rejected';
            $request->update(['status' => $outcome, 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
            $this->routing->settle($this->workflow(), $id, $outcome, $by, $note);
            if ($approve) {
                $this->apply($request);
            }
            $this->log($outcome, $request);
            Notify::employee($request->employee, $this->name().' '.$outcome, trim($this->dates($request).'. '.$note), $this->ownUrl());
            if (LineManager::of($request->employee, $this->workflow())?->id !== $by?->id) {
                LineManager::inform($request->employee, $this->workflow(), $this->name().' '.$outcome.': '.$request->employee->display_name, $this->dates($request), $this->teamUrl());
            }
        });
    }

    /** @param array<int, int> $ids @return array<int, array<string, string>> */
    public function cards(array $ids): array
    {
        return $this->model()::withoutGlobalScopes()->with('employee')->whereIn('id', $ids)->get()->mapWithKeys(fn (Model $r) => [$r->id => $this->card($r)])->all();
    }

    protected function locked(int $id): Model
    {
        return $this->model()::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
    }

    protected function refuse(string $why, string $field = 'form'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    protected function log(string $what, Model $request): void
    {
        AuditLog::record($this->name().' '.$what, 'Attendance', $request->employee->employee_code.' '.$request->employee->display_name, ['dates' => $this->dates($request)]);
    }
}

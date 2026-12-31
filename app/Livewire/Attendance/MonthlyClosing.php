<?php

namespace App\Livewire\Attendance;

use App\Services\Attendance\Closing;
use App\Services\Attendance\Periods;
use App\Services\ProcessRequests;
use App\Support\RequiresPermission;
use Carbon\Carbon;
use Livewire\Component;

/** LA-23: close a month once nothing is waiting, or reopen it with a reason. */
class MonthlyClosing extends Component
{
    use PicksMonth;

    public string $note = '';

    private function usualMonth(): Carbon
    {
        return today()->startOfMonth()->subMonth();
    }

    private function reason(): string
    {
        $this->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Write a note first.']);

        return trim($this->note);
    }

    #[RequiresPermission('attendance_closing.update')]
    public function lock(Closing $closing): void
    {
        $note = $this->reason();
        $closing->ensureReady(auth()->user()->company_id, $this->start());
        $request = app(ProcessRequests::class)->submit('closing', 'Close '.$this->start()->format('F Y'), null, ['note' => $note], $this->start()->toDateString());
        $this->note = '';
        session()->flash('status', $request->status === 'approved' ? 'The month is closed. It can be exported for payroll now.' : 'Sent for approval. The month closes once it is approved.');
    }

    #[RequiresPermission('attendance_closing.override')]
    public function reopen(Closing $closing): void
    {
        $closing->reopen(auth()->user()->company_id, $this->start(), $this->reason(), auth()->user());
        $this->note = '';
        session()->flash('status', 'The month is open again. Close it once more when you are done.');
    }

    public function render()
    {
        $closing = app(Closing::class);
        [$company, $start] = [auth()->user()->company_id, $this->start()];

        return view('livewire.attendance.closing', [
            'start' => $start, 'asked' => app(ProcessRequests::class)->waiting('closing', $start->toDateString()), 'closed' => app(Periods::class)->isClosed($company, $start), 'over' => $closing->isOver($start),
            'waiting' => $closing->waiting($company, $start), 'overview' => $closing->overview($company, $start), 'history' => $closing->history($company, $start),
        ]);
    }
}

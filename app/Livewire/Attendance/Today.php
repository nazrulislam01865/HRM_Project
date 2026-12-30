<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Services\Attendance\DayBuilder;
use App\Services\Attendance\PolicyResolver;
use App\Services\Attendance\Punches;
use App\Services\Leave\DayCounter;
use App\Support\RequiresPermission;
use Illuminate\Support\Collection;
use Livewire\Component;

/** LA-17: check in, break and check out for today. */
class Today extends Component
{
    public string $mode = '';

    #[RequiresPermission('my_attendance.create')]
    public function punch(string $kind, Punches $punches): void
    {
        $me = Employee::where('user_id', auth()->id())->first();
        abort_unless($me && array_key_exists($kind, AttendanceEvent::KINDS), 403);
        $this->resetErrorBag();
        $event = $punches->punch($me, $kind, $this->mode ?: $punches->modes($me, $punches->today($me))[0]);
        session()->flash('status', match ($event->kind) {
            'in' => 'You are checked in.',
            'break' => 'Your break has started.',
            'resume' => 'You are back at work.',
            default => 'You are checked out.',
        });
    }

    /** The last punch that says what they are doing; a terminal scan only says they are here. */
    private function last(Collection $events): ?AttendanceEvent
    {
        return $events->where('kind', '!=', 'scan')->last();
    }

    /** Seconds worked so far, without breaks. */
    private function worked(Collection $events): int
    {
        if ($events->isEmpty()) {
            return 0;
        }
        $last = $this->last($events);
        $until = in_array($last?->kind, ['break', 'out'], true) ? $last->at : now();
        // An open break is not in the total yet, because the clock stopped when it began.
        [$in, , $break] = app(DayBuilder::class)->times($events);

        return max(0, (int) $in->diffInSeconds($until) - $break * 60);
    }

    public function render()
    {
        $punches = app(Punches::class);
        $me = Employee::where('user_id', auth()->id())->first();
        $date = $me ? $punches->today($me) : today()->toDateString();
        $events = $me ? $punches->events($me, $date) : collect();
        $modes = $me ? $punches->modes($me, $date) : [];
        if (! in_array($this->mode, $modes, true)) {
            $this->mode = $modes[0] ?? '';
        }

        return view('livewire.attendance.today', [
            'me' => $me, 'date' => $date, 'events' => $events, 'modes' => $modes, 'allowed' => $punches->allowed($events),
            'schedule' => $me ? app(DayCounter::class)->scheduleFor($me) : null, 'rule' => $me ? app(PolicyResolver::class)->ruleFor($me) : null,
            'worked' => $this->worked($events), 'state' => $state = $events->isEmpty() ? null : ($this->last($events)?->kind ?? 'in'), 'running' => in_array($state, ['in', 'resume'], true),
            'location' => $location = $me ? $punches->location($me) : null, 'refusal' => $location?->refusal(request()->ip()),
        ]);
    }
}

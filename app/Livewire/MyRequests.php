<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\Employee;
use App\Services\ApprovalDecision;
use App\Services\ApprovalRouting;
use Illuminate\Support\Collection;
use Livewire\Component;

/** What the signed-in employee asked for, where each request is now, and any question from the approver. */
class MyRequests extends Component
{
    /** @var array<int, string> assignment id => answer being typed */
    public array $reply = [];

    /** @return array<int, string> workflows an employee sends themself */
    private function workflows(): array
    {
        return array_keys(array_filter(config('approvals.workflows'), fn ($def) => $def['own'] ?? false));
    }

    public function answer(int $id, ApprovalRouting $routing): void
    {
        $a = ApprovalAssignment::whereIn('workflow', $this->workflows())->findOrFail($id);
        $reply = trim($this->reply[$id] ?? '');
        if ($reply === '' || mb_strlen($reply) > 1000) {
            $this->addError("reply.$id", 'Write your answer (at most 1000 characters).');

            return;
        }
        $routing->replyInfo($a, $reply, auth()->user());
        unset($this->reply[$id]);
        $this->resetErrorBag();
        session()->flash('status', 'Answer sent. The approver has been told.');
    }

    /** @return Collection<int, array{workflow: string, subject: int, rows: Collection, next: array<int, array>}> */
    private function requests(Employee $me): Collection
    {
        $routing = app(ApprovalRouting::class);

        return ApprovalAssignment::where('employee_id', $me->id)->whereIn('workflow', $this->workflows())->latest('id')->get(['id', 'workflow', 'subject_id'])
            ->unique(fn ($a) => $a->workflow.$a->subject_id)->take(50)->map(function ($a) use ($routing, $me) {
                $rows = $routing->trail($a->workflow, $a->subject_id);
                $last = $rows->last();

                return ['workflow' => $a->workflow, 'subject' => $a->subject_id, 'rows' => $rows, 'last' => $last,
                    // Steps still to come, only while it is moving.
                    'next' => $last->status === 'pending' ? $routing->preview($me, $a->workflow, array_slice($last->route ?? [], $last->step)) : []];
            })->values();
    }

    public function render()
    {
        $me = Employee::where('user_id', auth()->id())->first();
        $requests = $me ? $this->requests($me) : collect();
        $decision = app(ApprovalDecision::class);

        return view('livewire.my-requests', [
            'me' => $me,
            'requests' => $requests,
            'cards' => $requests->groupBy('workflow')->map(fn ($g, $w) => $decision->cards($w, $g->pluck('subject')->all())),
            'routing' => app(ApprovalRouting::class),
        ]);
    }
}

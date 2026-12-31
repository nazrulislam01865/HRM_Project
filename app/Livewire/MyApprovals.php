<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\ProfileChangeRequest;
use App\Services\ApprovalDecision;
use App\Services\ApprovalRouting;
use App\Services\SlaEngine;
use Livewire\Component;

/** One inbox for everything waiting on the signed-in person: sent to them, or to someone they are covering for. */
class MyApprovals extends Component
{
    /** @var array<string, string> reason or question per item, keyed "a5" (assignment) */
    public array $comment = [];

    public function approve(int $id): void
    {
        $this->decide($id, true);
    }

    public function reject(int $id): void
    {
        $this->decide($id, false);
    }

    private function decide(int $id, bool $approve): void
    {
        $a = $this->mine($id);
        if (($reason = $this->reason($id, 'Write the reason for your decision first.')) === null) {
            return;
        }
        app(ApprovalDecision::class)->decide($a, $approve, $reason, auth()->user());
        $this->done($id);
        $further = $approve && app(ApprovalRouting::class)->current($a->workflow, $a->subject_id);
        session()->flash('status', $further ? 'Approved. It goes on to the next level.' : ($approve ? 'Approved. The requester has been told.' : 'Rejected. The requester has been told why.'));
    }

    /** Ask the requester something before deciding. The clock stops until they send it again. */
    public function askInfo(int $id): void
    {
        $a = $this->mine($id);
        if (($question = $this->reason($id, 'Write your question first.')) === null) {
            return;
        }
        app(ApprovalRouting::class)->askInfo($a, $question, auth()->user());
        $this->done($id);
        session()->flash('status', 'Question sent. The request comes back once they answer.');
    }

    private function reason(int $id, string $missing): ?string
    {
        $text = trim($this->comment['a'.$id] ?? '');
        if ($text === '' || mb_strlen($text) > 1000) {
            $this->addError("comment.a$id", $text === '' ? $missing : 'Use at most 1000 characters.');

            return null;
        }

        return $text;
    }

    private function done(int $id): void
    {
        unset($this->comment['a'.$id]);
        $this->resetErrorBag();
    }

    /** The backend check: the signed-in user must be the valid assigned approver and the request must still be pending. */
    private function mine(int $id): ApprovalAssignment
    {
        $a = ApprovalAssignment::withoutGlobalScopes()->findOrFail($id);
        abort_unless(app(ApprovalRouting::class)->canDecide(auth()->user(), $a), 403, 'This request is not assigned to you, or it was already decided.');

        return $a;
    }

    public function render(ApprovalRouting $routing, SlaEngine $sla)
    {
        $me = auth()->user();
        $approvals = $routing->waitingFor($me)->load('requester', 'approver');
        $clock = $sla->clock($me->company);

        return view('livewire.my-approvals', [
            'approvals' => $approvals, 'routing' => $routing, 'me' => $me,
            'states' => $approvals->mapWithKeys(fn ($a) => [$a->id => $sla->state($a, $clock)]),
            'trails' => $approvals->mapWithKeys(fn ($a) => [$a->id => $routing->trail($a->workflow, $a->subject_id)]),
            'requests' => ProfileChangeRequest::withoutGlobalScopes()->whereIn('id', $approvals->where('workflow', 'profile_changes')->pluck('subject_id'))->get()->keyBy('id'),
            'cards' => $approvals->groupBy('workflow')->map(fn ($group, $workflow) => $workflow === 'profile_changes' ? [] : app(ApprovalDecision::class)->cards($workflow, $group->pluck('subject_id')->all())),
        ]);
    }
}

<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\ProfileChangeRequest;
use App\Models\RoleChange;
use App\Models\UserRole;
use App\Services\AccessApprovals;
use App\Services\ApprovalDecision;
use App\Services\ApprovalRouting;
use Livewire\Component;

/**
 * One inbox for everything waiting on the signed-in person, whatever the workflow. Open to every employee:
 * - requests routed to them by an approver rule (or to someone they are covering for);
 * - for a Super Admin, role requests and role permission changes made by someone else.
 */
class MyApprovals extends Component
{
    /** @var array<string, string> rejection reason per item, keyed "a5" (assignment), "r5" (role request) */
    public array $comment = [];

    public function approve(int $id): void
    {
        app(ApprovalDecision::class)->decide($this->mine($id), true, trim($this->comment['a'.$id] ?? ''), auth()->user());
        unset($this->comment['a'.$id]);
        $this->resetErrorBag();
        session()->flash('status', 'Approved. The employee has been told.');
    }

    public function reject(int $id): void
    {
        $a = $this->mine($id);
        $comment = trim($this->comment['a'.$id] ?? '');
        if ($comment === '') {
            $this->addError("comment.a$id", 'Say why, so the employee knows what to fix.');

            return;
        }
        app(ApprovalDecision::class)->decide($a, false, $comment, auth()->user());
        unset($this->comment['a'.$id]);
        $this->resetErrorBag();
        session()->flash('status', 'Rejected. The employee has been told why.');
    }

    /** A role request (Super Admin only). The service enforces who may decide; this only collects the reason. */
    public function decideRole(int $id, bool $approve, AccessApprovals $approvals): void
    {
        $item = UserRole::with('role', 'user')->findOrFail($id);
        $note = trim($this->comment['r'.$id] ?? '');
        if (! $approve && $note === '') {
            $this->addError("comment.r$id", 'Say why, so the requester knows.');

            return;
        }
        $approvals->decide($item, auth()->user(), $approve, $note ?: null);
        unset($this->comment['r'.$id]);
        $item->refresh();
        session()->flash('status', match (true) {
            $approve && $item->status === 'rejected' => 'Not applied: '.$item->decision_note,
            $approve => $item->role->name.' approved for '.$item->user->name.'.',
            default => 'Role request rejected.',
        });
    }

    /** The backend check: the signed-in user must be the valid assigned approver and the request must still be pending. */
    private function mine(int $id): ApprovalAssignment
    {
        $a = ApprovalAssignment::withoutGlobalScopes()->findOrFail($id);
        abort_unless(app(ApprovalRouting::class)->canDecide(auth()->user(), $a), 403, 'This request is not assigned to you, or it was already decided.');

        return $a;
    }

    /** Ask the employee something before deciding. The request stays here. */
    public function askInfo(int $id): void
    {
        $a = $this->mine($id);
        $question = trim($this->comment['a'.$id] ?? '');
        if ($question === '' || mb_strlen($question) > 1000) {
            $this->addError("comment.a$id", 'Write your question first (at most 1000 characters).');

            return;
        }
        app(ApprovalRouting::class)->askInfo($a, $question, auth()->user());
        unset($this->comment['a'.$id]);
        $this->resetErrorBag();
        session()->flash('status', 'Question sent. You will be told when they answer.');
    }

    public function render()
    {
        $me = auth()->user();
        $approvals = app(ApprovalRouting::class)->waitingFor($me);
        $requests = ProfileChangeRequest::withoutGlobalScopes()->whereIn('id', $approvals->where('workflow', 'profile_changes')->pluck('subject_id'))->get()->keyBy('id');

        // Other workflows describe their own requests: subject id => [line label => value].
        $cards = $approvals->groupBy('workflow')->map(fn ($group, $workflow) => ($handler = config("approvals.workflows.$workflow.handler"))
            ? app($handler)->cards($group->pluck('subject_id')->all()) : []);

        // Role requests and role changes wait for a Super Admin other than the person who asked (and never for the person it is about).
        $roleRequests = $me->isSuperAdmin()
            ? UserRole::with('role', 'user', 'requester')->where('status', 'pending')->where('requested_by', '!=', $me->id)->where('user_id', '!=', $me->id)->oldest()->get()
            : collect();
        $roleChanges = $me->isSuperAdmin()
            ? RoleChange::with('role', 'requester')->where('status', 'pending')->where('requested_by', '!=', $me->id)->oldest()->get()
            : collect();

        return view('livewire.my-approvals', [
            'approvals' => $approvals,
            'trails' => $approvals->mapWithKeys(fn ($a) => [$a->id => app(ApprovalRouting::class)->trail($a->workflow, $a->subject_id)->where('status', 'approved')]),
            'requests' => $requests,
            'cards' => $cards,
            'roleRequests' => $roleRequests,
            'roleChanges' => $roleChanges,
            'total' => $approvals->count() + $roleRequests->count() + $roleChanges->count(),
        ]);
    }
}

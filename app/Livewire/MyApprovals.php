<?php

namespace App\Livewire;

use App\Models\ApprovalAssignment;
use App\Models\ProfileChangeRequest;
use App\Services\ApprovalRouting;
use App\Services\ProfileChangeDecision;
use Livewire\Component;

/** Everything waiting for the signed-in person's decision, whatever the workflow. Open to every employee. */
class MyApprovals extends Component
{
    /** @var array<int, string> assignment id => rejection comment being typed */
    public array $comment = [];

    public function approve(int $id): void
    {
        $a = $this->mine($id);
        $this->decideSubject($a, 'approved', '');
        session()->flash('status', 'Approved.');
    }

    public function reject(int $id): void
    {
        $a = $this->mine($id);
        $comment = trim($this->comment[$id] ?? '');
        if ($comment === '') {
            $this->addError("comment.$id", 'A rejection comment is required.');

            return;
        }
        $this->decideSubject($a, 'rejected', $comment);
        unset($this->comment[$id]);
        session()->flash('status', 'Rejected.');
    }

    /** The backend check: the signed-in user must be the valid assigned approver and the request must still be pending. */
    private function mine(int $id): ApprovalAssignment
    {
        $a = ApprovalAssignment::withoutGlobalScopes()->findOrFail($id);
        abort_unless(app(ApprovalRouting::class)->canDecide(auth()->user(), $a), 403, 'This request is not assigned to you, or it was already decided.');

        return $a;
    }

    private function decideSubject(ApprovalAssignment $a, string $decision, string $comment): void
    {
        if ($a->workflow === 'profile_changes') {
            $request = ProfileChangeRequest::withoutGlobalScopes()->findOrFail($a->subject_id);
            $keys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
            abort_if($keys === [], 409, 'This request was already decided.');
            app(ProfileChangeDecision::class)->decide($request, $decision, $keys, $comment, auth()->user());
        }
    }

    public function render()
    {
        return view('livewire.my-approvals', ['approvals' => app(ApprovalRouting::class)->waitingFor(auth()->user())]);
    }
}

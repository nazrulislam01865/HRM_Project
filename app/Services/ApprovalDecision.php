<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Passes a decision on an assignment to the module the request belongs to. Each module checks again who may decide. */
class ApprovalDecision
{
    /** $override: a Super Administrator approves the current level in place of its approver. */
    public function decide(ApprovalAssignment $a, bool $approve, string $note, User $by, bool $override = false): void
    {
        try {
            $this->pass($a, $approve, $note, $by, $override);
        } catch (ValidationException $e) {
            // What the module refuses ("only 2 days are left") has no field on the approver's screen.
            throw ValidationException::withMessages(['process' => collect($e->errors())->flatten()->first()]);
        }
    }

    /** The process needs no approval: carry the request out. */
    public function apply(ApprovalAssignment $a): void
    {
        $this->pass($a, true, '', null, false);
    }

    private function pass(ApprovalAssignment $a, bool $approve, string $note, ?User $by, bool $override): void
    {
        if ($a->workflow === 'profile_changes') {
            $request = ProfileChangeRequest::withoutGlobalScopes()->findOrFail($a->subject_id);
            $keys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
            abort_if($keys === [], 409, 'This request was already decided.');
            app(ProfileChangeDecision::class)->decide($request, $approve ? 'approved' : 'rejected', $keys, $note, $by, $by === null, $override);

            return;
        }
        app(config("approvals.workflows.{$a->workflow}.handler"))->decide($a->subject_id, $approve, $note, $by, $override);
    }

    /**
     * What each request of a workflow is about, for lists: subject id => [label => value].
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, string>>
     */
    public function cards(string $workflow, array $ids): array
    {
        return $workflow === 'profile_changes'
            ? ProfileChangeRequest::withoutGlobalScopes()->whereIn('id', $ids)->get()->mapWithKeys(fn ($r) => [$r->id => [
                'Request' => 'Change '.collect($r->changes)->pluck('label')->unique()->implode(', ')]])->all()
            : app(config("approvals.workflows.$workflow.handler"))->cards($ids);
    }
}

<?php

namespace App\Services;

use App\Models\ApprovalAssignment;
use App\Models\ProfileChangeRequest;
use App\Models\User;

/** Passes a decision on an assignment to the module the request belongs to. Each module checks again who may decide. */
class ApprovalDecision
{
    /** $final ends the request here, whatever steps are left (an override). */
    public function decide(ApprovalAssignment $a, bool $approve, string $note, User $by, bool $final = false): void
    {
        if ($a->workflow === 'profile_changes') {
            $request = ProfileChangeRequest::withoutGlobalScopes()->findOrFail($a->subject_id);
            $keys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
            abort_if($keys === [], 409, 'This request was already decided.');
            app(ProfileChangeDecision::class)->decide($request, $approve ? 'approved' : 'rejected', $keys, $note, $by, final: $final);

            return;
        }
        if ($handler = config("approvals.workflows.{$a->workflow}.handler")) {
            app($handler)->decide($a->subject_id, $approve, $note, $by, $final);
        }
    }

    /**
     * What each request of a workflow is about, for lists: subject id => [label => value].
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, string>>
     */
    public function cards(string $workflow, array $ids): array
    {
        if ($handler = config("approvals.workflows.$workflow.handler")) {
            return app($handler)->cards($ids);
        }

        return $workflow === 'profile_changes'
            ? ProfileChangeRequest::withoutGlobalScopes()->whereIn('id', $ids)->get()->mapWithKeys(fn ($r) => [$r->id => [
                'Request' => 'Change '.collect($r->changes)->pluck('label')->unique()->implode(', ')]])->all()
            : [];
    }
}

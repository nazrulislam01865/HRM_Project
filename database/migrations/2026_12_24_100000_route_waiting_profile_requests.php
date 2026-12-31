<?php

use App\Models\ApprovalAssignment;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Services\ApprovalRouting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
| Profile change requests sent before dynamic approval routing existed have no approver assigned, so they never
| appeared in My approvals. Route every one still waiting, with each company's current rule (HR by default).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Routing needs columns added later: on a new install 2026_12_31_120000 does this instead.
        if (! Schema::hasColumn('approval_assignments', 'process')) {
            return;
        }
        $routing = app(ApprovalRouting::class);
        $routed = ApprovalAssignment::withoutGlobalScopes()->where('workflow', 'profile_changes')->pluck('subject_id');
        $waiting = ProfileChangeRequest::withoutGlobalScopes()->where('status', 'pending')->whereNotIn('id', $routed)->get();
        foreach ($waiting as $request) {
            $employee = Employee::withoutGlobalScopes()->find($request->employee_id);
            if ($employee) {
                $routing->assign('profile_changes', $request->id, $employee);
            }
        }
    }

    public function down(): void
    {
        // Assignments made here are kept: removing them would hide waiting requests from My approvals again.
    }
};

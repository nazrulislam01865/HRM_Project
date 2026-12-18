<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Rejections made before the follow-up flow existed now ask the employee to act too. */
    public function up(): void
    {
        foreach (DB::table('profile_change_requests')->whereIn('status', ['rejected', 'partial'])->whereNull('follow_up')->get() as $r) {
            $changes = json_decode($r->changes, true) ?: [];
            $rejected = collect($changes)->where('decision', 'rejected');
            if ($rejected->isEmpty()) {
                continue;
            }
            // Settled already when the same fields were sent again afterwards.
            $later = DB::table('profile_change_requests')->where('employee_id', $r->employee_id)->where('id', '>', $r->id)->pluck('changes')
                ->flatMap(fn ($c) => collect(json_decode($c, true) ?: [])->pluck('key'))->all();
            $state = $rejected->pluck('key')->diff($later)->isEmpty() ? 'fixed' : 'open';
            DB::table('profile_change_requests')->where('id', $r->id)->update(['follow_up' => $state]);
        }
    }

    public function down(): void {}
};

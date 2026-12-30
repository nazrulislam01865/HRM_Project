<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* A delegation that follows approved leave has no last day of its own. HR can export leave requests and balances. */
return new class extends Migration
{
    private const KEYS = ['leave_requests.export', 'leave_balances.export'];

    public function up(): void
    {
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->date('ends_on')->nullable()->change();
        });
        foreach (DB::table('roles')->where('slug', 'admin')->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...self::KEYS])))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->where('slug', 'admin')->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_diff(json_decode($role->permissions ?? '[]', true), self::KEYS)))]);
        }
        DB::table('approval_delegations')->whereNull('ends_on')->update(['ends_on' => DB::raw('starts_on')]);
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->date('ends_on')->nullable(false)->change();
        });
    }
};

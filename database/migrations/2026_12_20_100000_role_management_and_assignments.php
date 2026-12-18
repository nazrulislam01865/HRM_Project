<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Role management and multi-role assignment.
| - roles get a code, a description, the role they were copied from, a deletion guard and an active switch.
| - user_roles holds every role assignment request: extra permanent roles, temporary (acting) roles with an
|   end date, and main-role changes. Each one waits for a Super Admin, and keeps who asked, who decided and why.
| A person's main role stays in users.role_id, so nobody's access changes when this runs.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->after('slug');
            $table->text('description')->nullable()->after('code');
            $table->foreignId('parent_id')->nullable()->after('description')->constrained('roles')->nullOnDelete();
            $table->boolean('protect_delete')->default(false)->after('is_system');
            $table->boolean('is_active')->default(true)->after('protect_delete');
        });

        $codes = ['super-admin' => 'SUPER_ADMIN', 'admin' => 'ADMIN', 'line-manager' => 'LINE_MGR', 'employee' => 'EMPLOYEE'];
        foreach (DB::table('roles')->get() as $role) {
            $base = $codes[$role->slug] ?? Str::upper(Str::limit(Str::slug($role->name, '_'), 30, ''));
            $code = $base ?: 'ROLE';
            $n = 1;
            while (DB::table('roles')->where('company_id', $role->company_id)->where('code', $code)->exists()) {
                $code = $base.'_'.(++$n);
            }
            DB::table('roles')->where('id', $role->id)->update([
                'code' => $code,
                'protect_delete' => isset($codes[$role->slug]),
            ]);
        }

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);              // main, permanent, temporary
            $table->string('status', 20);            // pending, active, applied, rejected, withdrawn, revoked, expired
            $table->date('starts_on');
            $table->date('ends_on')->nullable();     // last day of a temporary role (inclusive)
            $table->string('scope', 20)->nullable(); // override for every people-data menu of the role
            $table->text('reason');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->boolean('compensating')->default(false); // applied without a second Super Admin (only one exists)
            $table->timestamp('warned_week_at')->nullable();
            $table->timestamp('warned_day_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        // A change to a role's permissions waits for a second Super Admin (or is applied at once and flagged when there is only one).
        Schema::create('role_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);           // pending, applied, rejected, withdrawn
            $table->json('before');
            $table->json('after');
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->boolean('compensating')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_changes');
        Schema::dropIfExists('user_roles');
        Schema::table('roles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['code', 'description', 'protect_delete', 'is_active']);
        });
    }
};

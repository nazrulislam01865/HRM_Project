<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Daily attendance: policies and who gets them, raw punches (never changed), the processed day, corrections and work from home. */
return new class extends Migration
{
    private const BRANCHES = ['my_attendance', 'attendance_records', 'attendance_corrections', 'wfh_requests', 'attendance_setup'];

    public function up(): void
    {
        $company = fn (Blueprint $t) => $t->foreignId('company_id')->constrained()->cascadeOnDelete();
        $decision = function (Blueprint $t) {
            $t->string('reason', 1000);
            $t->string('status', 15)->default('pending');
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 1000)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status']);
        };

        Schema::create('attendance_policies', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('name', 100);
            $t->date('effective_from');
            $t->unsignedSmallInteger('late_grace_minutes')->default(10);
            $t->unsignedSmallInteger('early_grace_minutes')->default(10);
            $t->unsignedSmallInteger('required_minutes')->default(480);
            $t->unsignedSmallInteger('half_day_minutes')->default(240);
            $t->string('status', 10)->default('draft');
            $t->timestamps();
        });

        Schema::create('attendance_assignment_rules', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('attendance_policy_id')->constrained()->cascadeOnDelete();
            $t->foreignId('work_schedule_id')->nullable()->constrained()->restrictOnDelete(); // null = the schedule of their country
            $t->unsignedSmallInteger('priority')->default(0);
            $t->string('employment_type')->nullable();
            $t->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('country')->nullable();
            $t->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('effective_from');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('attendance_events', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');           // the day in the employee's own time zone
            $t->string('kind', 10);          // in, break, resume, out
            $t->timestamp('at');             // server time, UTC
            $t->string('mode', 10);          // office or remote
            $t->string('source', 15)->default('web');
            $t->string('ip', 45)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'work_date']);
        });

        Schema::create('attendance_corrections', function (Blueprint $t) use ($company, $decision) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->string('type', 20);
            $t->timestamp('proposed_in');
            $t->timestamp('proposed_out');
            $t->json('original')->nullable(); // the day as it was when the correction was asked for
            $decision($t);
            $t->index(['employee_id', 'work_date']);
        });

        Schema::create('wfh_requests', function (Blueprint $t) use ($company, $decision) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->unsignedSmallInteger('days');
            $decision($t);
            $t->index(['employee_id', 'start_date']);
        });

        Schema::create('attendance_days', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->string('status', 20);
            $t->timestamp('check_in')->nullable();
            $t->timestamp('check_out')->nullable();
            $t->unsignedSmallInteger('break_minutes')->default(0);
            $t->unsignedSmallInteger('net_minutes')->nullable();
            $t->unsignedSmallInteger('late_minutes')->default(0);
            $t->unsignedSmallInteger('early_minutes')->default(0);
            $t->string('mode', 10)->nullable();
            $t->string('source', 15)->nullable();
            $t->string('note')->nullable();
            $t->string('timezone', 50);
            $t->json('rules');               // the shift and policy the day was counted under
            $t->foreignId('attendance_policy_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('attendance_correction_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
            $t->index(['company_id', 'work_date', 'status']);
        });

        // Companies that already exist: give their built-in roles the new keys, with the reach that goes with them.
        $ours = fn (string $key) => in_array(strtok($key, '.'), self::BRANCHES, true);
        foreach (config('access.roles') as $slug => $def) {
            $new = array_filter($def['permissions'] ?? [], $ours);
            $scopes = array_intersect_key($def['scopes'] ?? [], array_flip(self::BRANCHES));
            foreach ($new ? DB::table('roles')->where('slug', $slug)->get() : [] as $role) {
                $merged = (json_decode($role->scopes ?? 'null', true) ?: []) + $scopes;
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...$new]))),
                    'scopes' => $merged ? json_encode($merged) : null,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['attendance_days', 'wfh_requests', 'attendance_corrections', 'attendance_events', 'attendance_assignment_rules', 'attendance_policies'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('approval_assignments')->whereIn('workflow', ['attendance_corrections', 'wfh_requests'])->delete();
        foreach (DB::table('roles')->get() as $role) {
            $keys = array_filter(json_decode($role->permissions ?? '[]', true) ?: [], fn ($k) => ! in_array(strtok($k, '.'), self::BRANCHES, true));
            $scopes = array_diff_key(json_decode($role->scopes ?? 'null', true) ?: [], array_flip(self::BRANCHES));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($keys)), 'scopes' => $scopes ? json_encode($scopes) : null]);
        }
    }
};

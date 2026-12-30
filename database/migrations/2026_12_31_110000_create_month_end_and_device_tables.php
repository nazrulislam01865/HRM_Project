<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Month end (penalty proposals, closing) and where punches come from (locations, attendance terminals and their CSV files). */
return new class extends Migration
{
    private const BRANCHES = ['attendance_violations', 'attendance_closing', 'payroll_handoff', 'attendance_imports'];

    private const POLICY = ['late_threshold', 'late_trigger', 'late_action', 'late_days', 'absence_action'];

    public function up(): void
    {
        $company = fn (Blueprint $t) => $t->foreignId('company_id')->constrained()->cascadeOnDelete();

        // No rule until HR sets one: nothing is proposed by default.
        Schema::table('attendance_policies', function (Blueprint $t) {
            $t->string('late_action', 10)->default('none');     // none, leave, payroll, warning
            $t->unsignedSmallInteger('late_threshold')->nullable();
            $t->string('late_trigger', 10)->default('every');   // every, once
            $t->decimal('late_days', 4, 1)->nullable();
            $t->foreignId('late_leave_type_id')->nullable()->constrained('leave_types')->noActionOnDelete();
            $t->string('absence_action', 10)->default('none');  // none, warning, payroll
        });

        Schema::create('attendance_violations', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('month');               // first day of the month
            $t->string('rule', 10);          // late, absent
            $t->json('dates');               // the days it is about; no later proposal counts them again
            $t->string('action', 10);        // leave, payroll, warning
            $t->decimal('days', 5, 1)->default(0);
            $t->foreignId('leave_type_id')->nullable()->constrained()->noActionOnDelete();
            $t->json('terms');               // the policy it was proposed under
            $t->string('status', 10)->default('pending');
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 1000)->nullable();
            $t->string('reversal_note', 1000)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'month', 'status']);
        });
        // Running the rules twice never proposes the same thing twice.
        DB::statement("create unique index attendance_violations_one_waiting on attendance_violations (employee_id, month, rule) where status = 'pending'");

        // Rows are only added. The last lock or reopen says whether a month is closed.
        Schema::create('attendance_closings', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->date('month');
            $t->string('action', 10);        // lock, reopen, export
            $t->string('note', 1000);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'month']);
        });

        Schema::create('attendance_locations', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('name', 100);
            $t->string('city', 100)->nullable();
            $t->string('method', 10)->default('web'); // web, network, device
            $t->string('networks', 1000)->nullable(); // addresses or CIDR ranges, separated by commas
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::table('attendance_assignment_rules', function (Blueprint $t) {
            $t->foreignId('attendance_location_id')->nullable()->constrained()->noActionOnDelete(); // null = anywhere
        });

        Schema::create('attendance_devices', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->string('name', 100);
            $t->string('model', 150)->nullable();
            $t->foreignId('attendance_location_id')->nullable()->constrained()->noActionOnDelete();
            $t->string('timezone', 50);      // of the clock in the terminal
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('attendance_device_users', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $t->string('terminal_id', 50);
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['attendance_device_id', 'terminal_id']);
        });

        Schema::create('attendance_imports', function (Blueprint $t) use ($company) {
            $t->id();
            $company($t);
            $t->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $t->string('file_name');
            $t->string('status', 10)->default('preview'); // preview, completed, cancelled
            $t->json('rows')->nullable();    // the file as read, until it is imported or cancelled
            $t->unsignedInteger('added')->default(0);
            $t->unsignedInteger('duplicates')->default(0);
            $t->unsignedInteger('refused')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('attendance_events', function (Blueprint $t) {
            $t->foreignId('attendance_device_id')->nullable()->constrained()->noActionOnDelete();
            $t->unique(['attendance_device_id', 'employee_id', 'at'], 'attendance_events_terminal_unique');
        });

        // Companies that already exist: give their built-in roles the new keys, with the reach that goes with them.
        $ours = fn (string $key) => in_array(strtok($key, '.'), self::BRANCHES, true);
        foreach (config('access.roles') as $slug => $def) {
            $new = array_filter($def['permissions'] ?? [], $ours);
            foreach ($new ? DB::table('roles')->where('slug', $slug)->get() : [] as $role) {
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_unique([...json_decode($role->permissions ?? '[]', true), ...$new]))),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('attendance_events', function (Blueprint $t) {
            $t->dropUnique('attendance_events_terminal_unique');
            $t->dropConstrainedForeignId('attendance_device_id');
        });
        Schema::table('attendance_assignment_rules', fn (Blueprint $t) => $t->dropConstrainedForeignId('attendance_location_id'));
        foreach (['attendance_imports', 'attendance_device_users', 'attendance_devices', 'attendance_locations', 'attendance_closings', 'attendance_violations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('attendance_policies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('late_leave_type_id');
            $t->dropColumn(self::POLICY);
        });
        foreach (DB::table('roles')->get() as $role) {
            $keys = array_filter(json_decode($role->permissions ?? '[]', true) ?: [], fn ($k) => ! in_array(strtok($k, '.'), self::BRANCHES, true));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($keys))]);
        }
    }
};

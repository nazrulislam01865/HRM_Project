<?php

namespace App\Console\Commands;

use App\Models\AttendanceCorrection;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\ProfileChangeRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WfhRequest;
use App\Services\ApprovalRouting;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\WfhRequests;
use App\Services\Leave\DayCounter;
use App\Services\Leave\Entitlements;
use App\Services\Leave\LeaveRequests;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * For reviewing the features on the live server: adds the review logins of the newer roles next to the existing
 * review.* ones, and a few waiting requests of review.employee. Nobody else's records are changed.
 */
class ReviewExamples extends Command
{
    private const EMPLOYEE = 'review.employee@example.com';

    /** email => [role slug, name, position] */
    private const NEW_LOGINS = [
        'review.hrexecutive@example.com' => ['hr-executive', 'Review HR Executive', 'HR Executive'],
        'review.deptmanager@example.com' => ['department-manager', 'Review Department Manager', 'Department Manager'],
        'review.auditor@example.com' => ['auditor', 'Review Auditor', 'Auditor'],
    ];

    protected $signature = 'hrm:review-examples';

    protected $description = 'Add the HR Executive, Department Manager and Auditor review logins and sample requests';

    public function handle(): int
    {
        $admin = User::where('email', 'review.superadmin@example.com')->first();
        if (! $admin) {
            $this->error('review.superadmin@example.com does not exist here, so the review company is unknown.');

            return self::FAILURE;
        }
        $company = $admin->company;
        if (! $this->confirm("Add the review logins and sample requests to the company \"{$company->name}\"?")) {
            return self::FAILURE;
        }
        $missing = array_diff_key(self::NEW_LOGINS, array_flip(User::whereIn('email', array_keys(self::NEW_LOGINS))->pluck('email')->all()));
        $password = null;
        if ($missing) {
            $password = (string) $this->secret('Password for the new logins (at least 12 characters)');
            if (strlen($password) < 12 || $password !== $this->secret('Repeat the password')) {
                $this->error('The password must be at least 12 characters and both entries must match.');

                return self::FAILURE;
            }
        }

        // Making the samples sends no email.
        config(['mail.default' => 'array', 'queue.default' => 'sync']);
        $employee = $this->employee(self::EMPLOYEE, $company->id);
        Auth::setUser($admin);

        try {
            DB::transaction(function () use ($missing, $password, $company, $employee) {
                Role::ensureDefaults($company->id);
                foreach ($missing as $email => [$slug, $name, $position]) {
                    $this->login($company->id, $email, $slug, $name, $position, $password, $employee);
                    $this->info("Added $email");
                }
            });
            $this->samples($employee);
        } finally {
            Carbon::setTestNow();
            Auth::forgetUser();
        }

        return self::SUCCESS;
    }

    private function employee(string $email, int $companyId): ?Employee
    {
        $userId = User::where('email', $email)->where('company_id', $companyId)->value('id');

        return $userId ? Employee::withoutGlobalScopes()->where('user_id', $userId)->first() : null;
    }

    private function login(int $companyId, string $email, string $slug, string $name, string $position, string $password, ?Employee $like): void
    {
        $role = Role::withoutGlobalScopes()->where('company_id', $companyId)->where('slug', $slug)->firstOrFail();
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'company_id' => $companyId, 'role_id' => $role->id]);
        // Their own leave, attendance and profile come from the Employee role.
        UserRole::create(['company_id' => $companyId, 'user_id' => $user->id, 'role_id' => Role::withoutGlobalScopes()->where('company_id', $companyId)->where('slug', 'employee')->value('id'),
            'kind' => 'permanent', 'status' => 'active', 'starts_on' => today(), 'reason' => 'Review login']);
        $department = $like?->department_id ?? Department::withoutGlobalScopes()->firstOrCreate(['company_id' => $companyId, 'name' => 'Review'])->id;
        Employee::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'employee_code' => Employee::nextCode($companyId), 'display_name' => $name, 'work_email' => $email,
            'department_id' => $department,
            'position_id' => Position::withoutGlobalScopes()->firstOrCreate(['company_id' => $companyId, 'department_id' => $department, 'name' => $position])->id,
            'join_date' => today()->subYear()->toDateString(), 'work_country' => $like?->work_country ?? 'Bangladesh', 'office_city' => $like?->office_city ?? 'Dhaka',
            'employment_type' => 'Permanent', 'work_arrangement' => 'Office', 'status' => 'active', 'user_id' => $user->id,
        ]);
    }

    /** One waiting request of each kind from the review employee. Running it again adds none twice. */
    private function samples(?Employee $employee): void
    {
        if (! $employee) {
            $this->warn(self::EMPLOYEE.' has no employee record, so no sample requests were made.');

            return;
        }
        $manager = $this->employee('review.manager@example.com', $employee->company_id);
        if (! $employee->reporting_manager_id && $manager) {
            $employee->forceFill(['reporting_manager_id' => $manager->id])->save();
        }
        $pending = fn (string $model) => $model::withoutGlobalScopes()->where('employee_id', $employee->id)->where('status', 'pending')->exists();
        $next = $this->workingDay($employee, 1);
        $later = $this->workingDay($employee, 3);

        $this->sample('Leave request', $pending(LeaveRequest::class), $employee, function () use ($employee, $next) {
            // Next year's days are normally posted in January.
            Carbon::setTestNow(Carbon::parse($next)->year > today()->year ? Carbon::parse($next)->startOfYear() : null);
            app(Entitlements::class)->run(only: $employee);
            Carbon::setTestNow();
            $problem = 'No leave type is set up.';
            foreach (LeaveType::withoutGlobalScopes()->where('company_id', $employee->company_id)->where('is_active', true)->orderBy('id')->pluck('id') as $type) {
                $data = ['type' => $type, 'from' => $next, 'to' => $next, 'half' => false, 'reason' => 'Sample: family event', 'path' => null, 'file' => null];
                $errors = app(LeaveRequests::class)->preview($employee, $type, $next, $next, false)['errors'];
                if (! $errors) {
                    return app(LeaveRequests::class)->submit($employee, $data);
                }
                $problem = $errors[0];
            }
            throw ValidationException::withMessages(['form' => $problem]);
        });
        $this->sample('Work from home request', $pending(WfhRequest::class), $employee, fn () => app(WfhRequests::class)
            ->submit($employee, ['from' => $later, 'to' => $later, 'reason' => 'Sample: internet installation at home']));
        $this->sample('Attendance correction', $pending(AttendanceCorrection::class), $employee, fn () => app(Corrections::class)
            ->submit($employee, ['date' => $this->workingDay($employee, -1), 'type' => 'device', 'in' => '09:00', 'out' => '18:00', 'reason' => 'Sample: the card reader did not work']));
        $this->sample('Profile correction', $pending(ProfileChangeRequest::class), $employee, function () use ($employee) {
            $request = ProfileChangeRequest::withoutGlobalScopes()->create([
                'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'reason' => 'Sample: I moved to a new address.',
                'changes' => [['key' => 'present_street', 'label' => 'Present Address / Street address', 'current' => $employee->profile?->data['present_street'] ?? '', 'requested' => '24 Sample Avenue', 'decision' => 'pending']],
            ]);
            if (! app(ApprovalRouting::class)->assign('profile_changes', $request->id, $employee)) {
                throw ValidationException::withMessages(['form' => 'Nobody can approve this yet.']);
            }
        });
    }

    private function sample(string $label, bool $exists, Employee $employee, \Closure $make): void
    {
        if ($exists) {
            $this->line("$label: one is already waiting.");

            return;
        }
        Auth::setUser($employee->user);
        try {
            DB::transaction($make);
            $this->info("$label: added.");
        } catch (ValidationException $e) {
            $this->warn("$label: skipped. ".$e->validator->errors()->first());
        }
    }

    /** The $steps-th working day of this employee after today, or before it when negative. */
    private function workingDay(Employee $employee, int $steps): string
    {
        $day = CarbonImmutable::today();
        for ($left = abs($steps), $tries = 0; $left > 0 && $tries < 60; $tries++) {
            $day = $day->addDays($steps <=> 0);
            if (app(DayCounter::class)->charged($employee, $day, $day)) {
                $left--;
            }
        }

        return $day->toDateString();
    }
}

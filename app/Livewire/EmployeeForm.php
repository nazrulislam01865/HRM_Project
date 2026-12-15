<?php

namespace App\Livewire;

use App\Mail\EmployeeInvited;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Models\Department;
use App\Models\Employee;
use App\Models\HrDocument;
use App\Models\Position;
use Illuminate\Validation\Rule;
use Livewire\Component;

class EmployeeForm extends Component
{
    public string $firstName = '';

    public string $lastName = '';

    public string $workEmail = '';

    public ?int $departmentId = null;

    public ?int $positionId = null;

    public string $joinDate = '';

    public string $workCountry = '';

    public string $officeCity = '';

    public string $employmentType = 'Probation';

    public ?int $reportingManagerId = null;

    public string $officeSite = '';

    public string $workArrangement = 'Office';

    public string $workPhone = '';

    public string $deadlineChoice = 'policy';

    public ?int $customDays = null;

    /** @var array<int, int|string> */
    public array $documentIds = [];

    public bool $createLogin = true;

    /** The saved draft this form was opened from, if any. */
    public ?int $draftId = null;

    /** Form fields kept in a draft. */
    private const DRAFT_FIELDS = [
        'firstName', 'lastName', 'workEmail', 'departmentId', 'positionId', 'joinDate', 'workCountry', 'officeCity',
        'employmentType', 'reportingManagerId', 'officeSite', 'workArrangement', 'workPhone', 'deadlineChoice',
        'customDays', 'documentIds', 'createLogin',
    ];

    public function mount(): void
    {
        // Continue a saved draft: /employees/create?draft=3
        $id = (int) request()->query('draft');
        if ($id && auth()->user()->can('employees.manage')) {
            $draft = \App\Models\EmployeeDraft::findOrFail($id);
            $this->draftId = $draft->id;
            foreach (self::DRAFT_FIELDS as $field) {
                if (array_key_exists($field, $draft->data)) {
                    $this->{$field} = $draft->data[$field];
                }
            }
            if ($this->deadlineChoice === '5') {
                $this->deadlineChoice = 'policy'; // the old "5 days" option equals the policy
            }
        }
    }

    /** Keep what has been typed so far, without checking it, so the employee can be finished later. */
    public function saveDraft()
    {
        $this->resetErrorBag();
        $data = [];
        foreach (self::DRAFT_FIELDS as $field) {
            $data[$field] = $this->{$field};
        }

        $label = trim($this->firstName.' '.$this->lastName) ?: (trim($this->workEmail) ?: 'Untitled employee');
        $draft = $this->draftId ? \App\Models\EmployeeDraft::find($this->draftId) : null;

        if ($draft) {
            $draft->update(['label' => $label, 'data' => $data]);
        } else {
            $draft = \App\Models\EmployeeDraft::create(['label' => $label, 'data' => $data, 'created_by' => auth()->id()]);
            $this->draftId = $draft->id;
        }

        \App\Models\AuditLog::record('Employee draft saved', 'EmployeeDraft', $label);
        session()->flash('status', "Draft saved for {$label}. Open it from Add employee > Saved drafts to finish later.");

        return $this->redirectRoute('employees.create', ['draft' => $draft->id], navigate: true);
    }

    public function deleteDraft(int $id): void
    {
        $draft = \App\Models\EmployeeDraft::findOrFail($id);
        \App\Models\AuditLog::record('Employee draft deleted', 'EmployeeDraft', $draft->label);
        $draft->delete();
        if ($this->draftId === $id) {
            $this->draftId = null;
        }
    }

    /** Positions follow the chosen department, so a stale selection is cleared. */
    public function updatedDepartmentId(): void
    {
        $this->positionId = null;
    }

    public function save()
    {
        $companyId = auth()->user()->company_id;

        $this->validate([
            'firstName' => 'required|string|max:100',
            'lastName' => 'required|string|max:100',
            'workEmail' => [
                'required', 'email', 'max:190',
                Rule::unique('employees', 'work_email')->where('company_id', $companyId),
            ],
            'departmentId' => [
                'required',
                Rule::exists('departments', 'id')->where('company_id', $companyId)->where('is_active', true),
            ],
            'positionId' => [
                'required',
                Rule::exists('positions', 'id')
                    ->where('company_id', $companyId)
                    ->where('department_id', $this->departmentId)
                    ->where('is_active', true),
            ],
            'joinDate' => 'required|date',
            'workCountry' => ['required', Rule::in(Employee::COUNTRIES)],
            'officeCity' => 'required|string|max:100',
            'employmentType' => ['required', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'reportingManagerId' => [
                'nullable',
                Rule::exists('employees', 'id')->where('company_id', $companyId),
            ],
            'officeSite' => 'nullable|string|max:150',
            'workArrangement' => ['required', Rule::in(Employee::ARRANGEMENTS)],
            'workPhone' => 'required|string|max:30',
            'deadlineChoice' => ['required', Rule::in(['policy', '3', '5', '7', '10', '14', 'custom'])],
            'customDays' => ['exclude_unless:deadlineChoice,custom', 'required', 'integer', 'between:1,60'],
            'documentIds' => ['array'],
            'documentIds.*' => [Rule::exists('hr_documents', 'id')->where('company_id', $companyId)->whereNull('archived_at')],
        ], [], [
            'firstName' => 'first name', 'lastName' => 'last name', 'workPhone' => 'work phone', 'workEmail' => 'work email', 'departmentId' => 'department',
            'positionId' => 'position', 'joinDate' => 'join date', 'workCountry' => 'work country',
            'officeCity' => 'office city', 'employmentType' => 'employment type',
            'workArrangement' => 'work arrangement', 'customDays' => 'custom days',
        ]);

        $days = match ($this->deadlineChoice) {
            'policy', '5' => 5,
            '3', '7', '10', '14' => (int) $this->deadlineChoice,
            default => (int) $this->customDays,
        };

        $employee = Employee::create([
            'employee_code' => Employee::nextCode($companyId),
            'first_name' => trim($this->firstName),
            'last_name' => trim($this->lastName),
            'display_name' => trim($this->firstName).' '.trim($this->lastName),
            'work_email' => strtolower(trim($this->workEmail)),
            'department_id' => $this->departmentId,
            'position_id' => $this->positionId,
            'join_date' => $this->joinDate,
            'work_country' => $this->workCountry,
            'office_city' => trim($this->officeCity),
            'employment_type' => $this->employmentType,
            'reporting_manager_id' => $this->reportingManagerId,
            'office_site' => $this->officeSite ?: null,
            'work_arrangement' => $this->workArrangement,
            'work_phone' => trim($this->workPhone),
            'profile_deadline_days' => $days,
            'status' => $this->joinDate > now()->toDateString() ? 'pre_join' : 'active',
        ]);

        \App\Models\AuditLog::record('Employee added', 'Employee', $employee->employee_code.' '.$employee->display_name);
        $message = 'Employee added.';
        if ($this->createLogin) {
            $password = Str::password(12, symbols: false);
            $user = User::create([
                'name' => $employee->display_name, 'email' => $employee->work_email,
                'password' => $password, 'company_id' => $companyId,
                'role_id' => Role::where('company_id', $companyId)->where('name', 'Employee')->value('id'),
            ]);
            $employee->update(['user_id' => $user->id]);
            if (app()->isLocal()) {
                // Local development has no real mail, so show the login once on screen.
                session()->flash('credentials', ['email' => $employee->work_email, 'password' => $password]);
            }
            try {
                Mail::to($employee->work_email)->send(new EmployeeInvited($employee->fresh('company'), $password));
                $message .= ' Login details were emailed to '.$employee->work_email.'.';
            } catch (\Throwable $e) {
                $message .= ' The login was created but the email could not be sent.';
            }
        }

        foreach (HrDocument::assignable()->whereIn('id', $this->documentIds)->get() as $document) {
            $document->assignTo($employee->fresh());
        }

        // The employee now exists, so the draft it came from is no longer needed.
        if ($this->draftId) {
            \App\Models\EmployeeDraft::whereKey($this->draftId)->delete();
        }

        session()->flash('status', $message);

        return $this->redirectRoute('employees', navigate: true);
    }

    public function render()
    {
        return view('livewire.employee-form', [
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
            'positions' => $this->departmentId
                ? Position::where('department_id', $this->departmentId)->where('is_active', true)->orderBy('name')->get()
                : collect(),
            'managers' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'templates' => HrDocument::assignable()->orderBy('title')->get(),
            'countries' => Employee::COUNTRIES,
            'types' => Employee::EMPLOYMENT_TYPES,
            'arrangements' => Employee::ARRANGEMENTS,
            'drafts' => \App\Models\EmployeeDraft::with('author')->latest('updated_at')->get(),
        ]);
    }
}

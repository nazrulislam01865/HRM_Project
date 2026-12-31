<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDraft;
use App\Models\HrDocument;
use App\Models\Position;
use App\Models\User;
use App\Rules\PersonName;
use App\Rules\PhoneNumber;
use App\Services\ApprovalRouting;
use App\Services\DocumentService;
use App\Services\ProcessRequests;
use App\Support\Access;
use App\Support\RequiresPermission;
use App\Support\SafeHtml;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    /**
     * What HR checked for each ticked document before the employee is added, by template id:
     * typed (values HR entered or changed), due, signature, wording (null = template text), reviewed.
     */
    public array $docReview = [];

    /** The document open in the review window. */
    public ?int $reviewingId = null;

    public array $reviewValues = [];

    public string $reviewDue = '';

    public bool $reviewSignature = true;

    public ?string $reviewWording = null;

    /** Editing an existing employee's work details (HR); null when adding a new one. */
    public ?int $editingId = null;

    /** The saved draft this form was opened from, if any. */
    public ?int $draftId = null;

    /** Form fields kept in a draft. */
    private const DRAFT_FIELDS = [
        'firstName', 'lastName', 'workEmail', 'departmentId', 'positionId', 'joinDate', 'workCountry', 'officeCity',
        'employmentType', 'reportingManagerId', 'officeSite', 'workArrangement', 'workPhone', 'deadlineChoice',
        'customDays', 'documentIds', 'createLogin', 'docReview',
    ];

    public function mount(?Employee $employee = null): void
    {
        if ($employee?->exists) {
            // HR corrects work details after the employee was added (name, email, job, location...).
            $this->editingId = $employee->id;
            $this->fill([
                'firstName' => (string) $employee->first_name, 'lastName' => (string) $employee->last_name, 'workEmail' => (string) $employee->work_email,
                'departmentId' => $employee->department_id, 'positionId' => $employee->position_id, 'joinDate' => $employee->join_date?->format('Y-m-d') ?? '',
                'workCountry' => (string) $employee->work_country, 'officeCity' => (string) $employee->office_city, 'employmentType' => (string) $employee->employment_type,
                'reportingManagerId' => $employee->reporting_manager_id, 'officeSite' => (string) $employee->office_site,
                'workArrangement' => (string) $employee->work_arrangement, 'workPhone' => (string) $employee->work_phone,
            ]);
            $days = (int) $employee->profile_deadline_days;
            [$this->deadlineChoice, $this->customDays] = match (true) {
                $days === 5 => ['policy', null],
                in_array($days, [3, 7, 10, 14], true) => [(string) $days, null],
                default => ['custom', $days ?: null],
            };
            $this->createLogin = false;

            return;
        }
        // Continue a saved draft: /employees/create?draft=3
        $id = (int) request()->query('draft');
        if ($id && auth()->user()->can('add_employee.create')) {
            $draft = EmployeeDraft::findOrFail($id);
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
    #[RequiresPermission('add_employee.create')]
    public function saveDraft()
    {
        $this->resetErrorBag();
        $data = [];
        foreach (self::DRAFT_FIELDS as $field) {
            $data[$field] = $this->{$field};
        }

        $label = trim($this->firstName.' '.$this->lastName) ?: (trim($this->workEmail) ?: 'Untitled employee');
        $draft = $this->draftId ? EmployeeDraft::find($this->draftId) : null;

        if ($draft) {
            $draft->update(['label' => $label, 'data' => $data]);
        } else {
            $draft = EmployeeDraft::create(['label' => $label, 'data' => $data, 'created_by' => auth()->id()]);
            $this->draftId = $draft->id;
        }

        AuditLog::record('Employee draft saved', 'EmployeeDraft', $label);
        session()->flash('status', "Draft saved for {$label}. Open it from Add employee > Saved drafts to finish later.");

        return $this->redirectRoute('employees.create', ['draft' => $draft->id], navigate: true);
    }

    #[RequiresPermission('add_employee.create')]
    public function deleteDraft(int $id): void
    {
        $draft = EmployeeDraft::findOrFail($id);
        AuditLog::record('Employee draft deleted', 'EmployeeDraft', $draft->label);
        $draft->delete();
        if ($this->draftId === $id) {
            $this->draftId = null;
        }
    }

    /** Work email must be unique: no two employees (or logins) may share one. */
    /** Rules for the work details (adding and editing an employee). */
    private function workRules(): array
    {
        $companyId = auth()->user()->company_id;

        return [
            'firstName' => ['required', 'string', 'max:100', new PersonName],
            'lastName' => ['required', 'string', 'max:100', new PersonName],
            'workEmail' => $this->emailRules(),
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
            'officeCity' => ['required', 'string', 'max:100', ...(Employee::citiesFor($this->workCountry) ? [Rule::in(Employee::citiesFor($this->workCountry))] : [])],
            'employmentType' => ['required', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'reportingManagerId' => [
                'nullable',
                // A line manager comes from the employee's own department.
                Rule::exists('employees', 'id')->where('company_id', $companyId)->where('department_id', $this->departmentId),
                ...($this->editingId ? [Rule::notIn([$this->editingId])] : []),
            ],
            'officeSite' => 'nullable|string|max:150',
            'workArrangement' => ['required', Rule::in(Employee::ARRANGEMENTS)],
            'workPhone' => ['required', 'string', new PhoneNumber],
            'deadlineChoice' => ['required', Rule::in(['policy', '3', '5', '7', '10', '14', 'custom'])],
            'customDays' => ['exclude_unless:deadlineChoice,custom', 'required', 'integer', 'between:1,60'],
        ];
    }

    private function workAttributes(): array
    {
        return [
            'firstName' => 'first name', 'lastName' => 'last name', 'workPhone' => 'work phone', 'workEmail' => 'work email', 'departmentId' => 'department',
            'positionId' => 'position', 'joinDate' => 'join date', 'workCountry' => 'work country',
            'officeCity' => 'office city', 'employmentType' => 'employment type',
            'workArrangement' => 'work arrangement', 'customDays' => 'custom days',
        ];
    }

    private function emailRules(): array
    {
        $companyId = auth()->user()->company_id;

        return [
            'required', 'email', 'max:190',
            function ($attribute, $value, $fail) use ($companyId) {
                $email = strtolower(trim((string) $value));
                $existing = Employee::withArchived()->where('company_id', $companyId)->whereRaw('lower(work_email) = ?', [$email])->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))->first();
                if ($existing) {
                    $fail("This work email already belongs to {$existing->display_name} ({$existing->employee_code}). Each employee needs their own work email.");

                    return;
                }
                $ownLogin = $this->editingId ? Employee::find($this->editingId)?->user_id : null;
                if ($ownLogin && User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->whereKeyNot($ownLogin)->exists()) {
                    $fail('Another login already uses this email.');

                    return;
                }
                if ($this->createLogin && User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    $fail('A login with this email already exists. Use a different work email, or untick "Create login".');
                }
            },
        ];
    }

    /** Check names and the work email as soon as the field is left, not only on save. */
    public function updated(string $property): void
    {
        if ($property === 'workCountry' && ($cities = Employee::citiesFor($this->workCountry)) && ! in_array($this->officeCity, $cities, true)) {
            $this->officeCity = ''; // the old city belongs to another country
        }
        $rules = [
            'firstName' => ['required', 'string', 'max:100', new PersonName],
            'lastName' => ['required', 'string', 'max:100', new PersonName],
            'workEmail' => $this->emailRules(),
        ];
        if (isset($rules[$property])) {
            $this->validateOnly($property, [$property => $rules[$property]], [], [
                'firstName' => 'first name', 'lastName' => 'last name', 'workEmail' => 'work email',
            ]);
        }
    }

    /** Positions follow the chosen department, so a stale selection is cleared. */
    public function updatedDepartmentId(): void
    {
        $this->positionId = null;
        if ($this->reportingManagerId && Employee::whereKey($this->reportingManagerId)->value('department_id') != $this->departmentId) {
            $this->reportingManagerId = null;
        }
    }

    /** The employee as typed so far (not saved), so documents can be previewed with their details. */
    private function draftEmployee(): Employee
    {
        $companyId = auth()->user()->company_id;
        $name = trim(trim($this->firstName).' '.trim($this->lastName));

        return (new Employee)->forceFill([
            'company_id' => $companyId, 'employee_code' => Employee::nextCode($companyId),
            'first_name' => trim($this->firstName), 'last_name' => trim($this->lastName), 'display_name' => $name,
            'work_email' => strtolower(trim($this->workEmail)), 'department_id' => $this->departmentId, 'position_id' => $this->positionId,
            'join_date' => $this->joinDate ?: null, 'work_country' => $this->workCountry, 'office_city' => trim($this->officeCity),
            'employment_type' => $this->employmentType, 'reporting_manager_id' => $this->reportingManagerId,
            'office_site' => $this->officeSite ?: null, 'work_arrangement' => $this->workArrangement, 'work_phone' => trim($this->workPhone),
        ]);
    }

    private function reviewTemplate(): HrDocument
    {
        return HrDocument::assignable()->findOrFail($this->reviewingId);
    }

    /** Variables of the document under review (its wording and its footer). */
    private function reviewKeys(HrDocument $template): array
    {
        $service = app(DocumentService::class);
        if ($template->source !== 'text') {
            return [];
        }

        return array_values(array_unique([...$service->keys($this->reviewWording ?? (string) $template->content), ...$service->footerKeys($template->footer)]));
    }

    /** Fill every variable from the employee being added; what HR typed stays. */
    private function fillReviewValues(HrDocument $template, array $typed): void
    {
        $keys = $this->reviewKeys($template);
        $defaults = app(DocumentService::class)->defaults($this->draftEmployee(), $keys);
        $this->reviewValues = array_merge($defaults, array_intersect_key($typed, $defaults));
    }

    /** Open a ticked document to check its details, wording, due date and signing before the employee is added. */
    #[RequiresPermission('add_employee.create')]
    public function reviewDocument(int $id): void
    {
        $template = HrDocument::assignable()->findOrFail($id);
        if (! in_array((string) $id, array_map('strval', $this->documentIds), true)) {
            $this->documentIds[] = (string) $id;
        }
        $saved = $this->docReview[$id] ?? [];
        $this->resetErrorBag();
        $this->reviewingId = $id;
        $this->reviewWording = $saved['wording'] ?? null;
        $this->reviewDue = $saved['due'] ?? now()->addDays(7)->toDateString();
        $this->reviewSignature = $saved['signature'] ?? true;
        $this->fillReviewValues($template, (array) ($saved['typed'] ?? []));
    }

    public function customizeReviewWording(): void
    {
        $template = $this->reviewTemplate();
        $this->reviewWording = $template->is_html ? SafeHtml::clean($template->content) : SafeHtml::fromText($template->content);
    }

    public function resetReviewWording(): void
    {
        $this->reviewWording = null;
        $this->fillReviewValues($this->reviewTemplate(), $this->reviewValues);
    }

    /** New {{tags}} typed into the wording get fields; removed ones go. */
    public function updatedReviewWording(): void
    {
        $this->fillReviewValues($this->reviewTemplate(), $this->reviewValues);
    }

    public function closeReview(): void
    {
        $this->reset('reviewingId', 'reviewValues', 'reviewDue', 'reviewWording');
        $this->reviewSignature = true;
    }

    /** Keep what HR checked; the document is sent with these details when the employee is added. */
    #[RequiresPermission('add_employee.create')]
    public function confirmReview(): void
    {
        $this->resetErrorBag();
        $template = $this->reviewTemplate();
        $service = app(DocumentService::class);
        $errors = [];
        $waiting = $service->waitingKeys(null, $this->reviewValues);
        foreach ($this->reviewValues as $key => $value) {
            if (trim((string) $value) === '' && ! in_array($key, $waiting, true)) {
                $errors['reviewValues.'.$key] = 'Enter the '.strtolower($service->label($key)).'.';
            }
        }
        if ($this->reviewWording !== null && trim(strip_tags(str_replace('&nbsp;', ' ', $this->reviewWording))) === '') {
            $errors['reviewWording'] = 'The document text cannot be empty.';
        }
        if (! $this->reviewDue || $this->reviewDue < now()->toDateString()) {
            $errors['reviewDue'] = 'Choose a due date from today onwards.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $defaults = $service->defaults($this->draftEmployee(), array_keys($this->reviewValues));
        $this->docReview[$template->id] = [
            // Only what HR typed or changed is kept; details from the employee record are filled in again on sending.
            'typed' => array_filter($this->reviewValues, fn ($v, $k) => trim((string) $v) !== trim((string) ($defaults[$k] ?? '')), ARRAY_FILTER_USE_BOTH),
            'due' => $this->reviewDue, 'signature' => $this->reviewSignature,
            'wording' => $this->reviewWording !== null ? SafeHtml::clean($this->reviewWording) : null,
            'reviewed' => true,
            'waits' => $waiting !== [],
        ];
        $this->closeReview();
        $this->dispatch('toast', title: 'Document reviewed', message: ! $this->createLogin
            ? "“{$template->title}” is kept on hold until you invite the employee to the portal."
            : ($waiting
            ? "“{$template->title}” will be sent once the employee submits their profile."
            : "“{$template->title}” will be sent when you add the employee."), type: 'success');
    }

    /** Save corrected work details of an existing employee. */
    #[RequiresPermission('work_details.update')]
    public function update()
    {
        abort_unless($this->editingId && auth()->user()->can('work_details.update'), 403);
        $employee = Employee::findOrFail($this->editingId);
        abort_unless(Access::reaches(auth()->user(), $employee, 'work_details', 'work_details.update'), 403);
        $this->workEmail = strtolower(trim($this->workEmail));
        $this->validate($this->workRules(), ['reportingManagerId.exists' => 'The reporting manager must be in the same department.'], $this->workAttributes());

        $attributes = [
            'first_name' => trim($this->firstName), 'last_name' => trim($this->lastName),
            'display_name' => trim($this->firstName).' '.trim($this->lastName),
            'work_email' => $this->workEmail, 'department_id' => $this->departmentId, 'position_id' => $this->positionId,
            'join_date' => $this->joinDate, 'work_country' => $this->workCountry, 'office_city' => trim($this->officeCity),
            'employment_type' => $this->employmentType, 'reporting_manager_id' => $this->reportingManagerId,
            'office_site' => $this->officeSite ?: null, 'work_arrangement' => $this->workArrangement, 'work_phone' => trim($this->workPhone),
            'profile_deadline_days' => match ($this->deadlineChoice) {
                'policy', '5' => 5,
                '3', '7', '10', '14' => (int) $this->deadlineChoice,
                default => (int) $this->customDays,
            },
        ];
        $employee->fill($attributes);
        $changes = $this->workChanges($employee);
        $employee->refresh();
        if (! $changes) {
            session()->flash('status', 'Nothing changed.');
        } else {
            // Kept until it is approved, or made at once when this process needs no approval.
            $request = app(ProcessRequests::class)->submit('employment_change', 'Work details of '.$employee->display_name, $employee, ['attributes' => $attributes, 'changes' => $changes], $employee->id);
            session()->flash('status', $request->status === 'approved' ? 'Work details updated.' : 'Sent for approval. The work details change once it is approved.');
        }

        return $this->redirectRoute('employees.show', $employee, navigate: true);
    }

    /** What the form changes, in words, for the approver. @return array<int, array{label: string, from: string, to: string}> */
    private function workChanges(Employee $employee): array
    {
        $names = ['department_id' => Department::class, 'position_id' => Position::class, 'reporting_manager_id' => Employee::class];
        $say = fn (string $field, $value) => match (true) {
            $value === null || $value === '' => '',
            isset($names[$field]) => (string) ($names[$field]::withoutGlobalScopes()->find($value)?->{$field === 'reporting_manager_id' ? 'display_name' : 'name'}),
            $value instanceof \DateTimeInterface => $value->format('d M Y'),
            default => (string) $value,
        };

        return collect(array_keys($employee->getDirty()))->reject(fn ($f) => $f === 'display_name')->map(fn ($f) => ['label' => ucfirst(str_replace(['_id', '_'], ['', ' '], $f)),
            'from' => $say($f, $employee->getOriginal($f)), 'to' => $say($f, $employee->{$f})])->values()->all();
    }

    #[RequiresPermission('add_employee.create')]
    public function save()
    {
        abort_if($this->editingId, 403);
        $companyId = auth()->user()->company_id;
        app(ApprovalRouting::class)->ensureOpen($companyId, 'onboarding');

        $this->workEmail = strtolower(trim($this->workEmail));

        $this->validate($this->workRules() + [
            'documentIds' => ['array'],
            'documentIds.*' => [Rule::exists('hr_documents', 'id')->where('company_id', $companyId)->whereNull('archived_at')->where('status', 'active')],
        ], [
            'reportingManagerId.exists' => 'The reporting manager must be in the same department.',
            'documentIds.*.exists' => 'One of the ticked documents is no longer available (archived or back in draft). Untick it and try again.',
        ], $this->workAttributes());

        $unreviewed = collect($this->documentIds)->map(fn ($id) => (int) $id)->reject(fn ($id) => $this->docReview[$id]['reviewed'] ?? false)->values();
        if ($unreviewed->isNotEmpty()) {
            $this->reviewDocument($unreviewed->first());
            $this->addError('documentIds', $unreviewed->count() === 1
                ? 'Review the ticked document before adding the employee.'
                : 'Review each of the '.$unreviewed->count().' ticked documents before adding the employee.');

            return null;
        }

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

        AuditLog::record('Employee added', 'Employee', $employee->employee_code.' '.$employee->display_name);
        $message = 'Employee added.';
        if ($this->createLogin) {
            $message .= ' '.app(ProcessRequests::class)->onboard($employee);
        }

        // Ticked documents were reviewed in this form (details, wording, due date, signing); they go out now.
        $sent = [];
        $waiting = [];
        $drafted = [];
        $failed = [];
        $service = app(DocumentService::class);
        foreach (HrDocument::assignable()->whereIn('id', array_map('intval', $this->documentIds))->orderBy('title')->get() as $document) {
            $review = $this->docReview[$document->id];
            try {
                $options = ['due_at' => $review['due'], 'requires_signature' => (bool) $review['signature'], 'remind_before_due' => true]
                    + ($review['wording'] !== null ? ['is_html' => true] : []);
                $keys = array_values(array_unique([...$service->keys($review['wording'] ?? (string) $document->content), ...$service->footerKeys($document->footer)]));
                $fresh = $employee->fresh();
                if (! $fresh->user_id) {
                    // No login yet, so they could not open it: held until HR invites them to the portal.
                    $service->hold($document, $fresh, (array) $review['typed'], $review['wording'], $options);
                    $drafted[] = $document->title;

                    continue;
                }
                if ($document->source === 'text' && $service->waitingKeys($fresh, (array) $review['typed'] + $service->defaults($fresh, $keys))) {
                    // Needs details only the employee can give: sent once they submit their profile.
                    $service->hold($document, $fresh, (array) $review['typed'], $review['wording'], $options);
                    $waiting[] = $document->title;

                    continue;
                }
                [$assignment] = $service->assign($document, $fresh, (array) $review['typed'], $review['wording'], $options);
                if ($assignment) {
                    $sent[] = $document->title;
                }
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $document->title;
            }
        }
        if ($sent) {
            $message .= ' '.count($sent).' '.Str::plural('document', count($sent)).' sent for acknowledgment: '.implode(', ', $sent).'.';
        }
        if ($waiting) {
            $message .= ' '.implode(', ', $waiting).' will be sent automatically once '.$employee->first_name.' submits their profile, because '.(count($waiting) === 1 ? 'it needs' : 'they need').' details only they can give.';
        }
        if ($drafted) {
            $message .= ' '.implode(', ', $drafted).' '.(count($drafted) === 1 ? 'is' : 'are').' on hold because '.$employee->first_name.' has no login yet. '.(count($drafted) === 1 ? 'It goes' : 'They go').' out when the login is created.';
        }
        if ($failed) {
            $message .= ' Could not send: '.implode(', ', $failed).'. Assign '.(count($failed) === 1 ? 'it' : 'them').' from HR Document Library > Assign Document.';
        }
        // The employee now exists, so the draft it came from is no longer needed.
        if ($this->draftId) {
            EmployeeDraft::whereKey($this->draftId)->delete();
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
            'managers' => $this->departmentId
                ? Employee::where('department_id', $this->departmentId)->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->orderBy('display_name')->get(['id', 'display_name', 'employee_code'])
                : collect(),
            'templates' => HrDocument::assignable()->orderBy('title')->get(),
            'countries' => Employee::COUNTRIES,
            'types' => Employee::EMPLOYMENT_TYPES,
            'arrangements' => Employee::ARRANGEMENTS,
            'drafts' => $this->editingId ? collect() : EmployeeDraft::with('author')->latest('updated_at')->get(),
            'editing' => $this->editingId ? Employee::find($this->editingId) : null,
        ] + $this->reviewData());
    }

    /** What the review window shows: the document filled for this employee, field labels and which came from the record. */
    private function reviewData(): array
    {
        if (! $this->reviewingId || ! ($template = HrDocument::assignable()->find($this->reviewingId))) {
            return ['reviewing' => null];
        }
        $service = app(DocumentService::class);
        $keys = array_keys($this->reviewValues);
        $auto = array_filter($service->defaults($this->draftEmployee(), $keys), fn ($v) => trim((string) $v) !== '');
        $isHtml = $this->reviewWording !== null || $template->is_html;

        return [
            'reviewing' => $template,
            'reviewName' => trim(trim($this->firstName).' '.trim($this->lastName)) ?: 'the new employee',
            'reviewLabels' => collect($keys)->mapWithKeys(fn ($k) => [$k => $service->label($k)])->all(),
            'reviewAuto' => array_keys($auto),
            // Filled from the employee record (this form), as opposed to a custom variable's default value.
            'reviewRecord' => array_keys(DocumentService::employeeFields() + DocumentService::ALIASES),
            'reviewWaiting' => $service->waitingKeys(null, $this->reviewValues),
            'reviewPreview' => $template->source === 'text' ? $service->previewHtml($this->reviewWording ?? (string) $template->content, $this->reviewValues, $isHtml) : null,
            'reviewFooter' => $service->fillFooter($template->footer, $this->reviewValues, $template->title, $template->version, true),
        ];
    }
}

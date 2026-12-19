<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeProfile;
use App\Models\ProfileChangeRequest;
use App\Rules\PersonName;
use App\Rules\PhoneNumber;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class ProfileEdit extends Component
{
    use Concerns\ProfilePage;
    use WithFileUploads;

    /** Tabs that hold a form; the last two only show information. */
    private const FORM_TABS = ['personal', 'education', 'employment', 'documents'];

    private const TABS = ['personal', 'education', 'employment', 'documents', 'history', 'hrdocs'];

    private const EDU_ROW = ['degree' => '', 'institution' => '', 'field' => '', 'start_year' => '', 'end_year' => '', 'location' => '', 'grade' => '', 'activities' => '', 'files' => []];

    /** International phone number: + then the country code and number, 7 to 15 digits in all. */
    public const PHONE_PATTERN = '/^\+[1-9]\d{6,14}$/';

    private const EMP_ROW = ['company' => '', 'title' => '', 'employment_type' => '', 'start_date' => '', 'end_date' => '', 'country' => '', 'city' => '', 'industry' => '', 'description' => '', 'achievements' => '', 'files' => []];

    /** NID or Passport. */
    public string $idType = '';

    public string $idNumber = '';

    /** @var array<string, array<int, array<string, string>>> résumé, proof of address, additional */
    public array $attachments = [];

    /** New files waiting to be stored, keyed by row index (education / employment) or slot. */
    public array $eduFile = [];

    public array $eduKind = [];

    public array $empFile = [];

    public array $empKind = [];

    public array $attachmentFile = [];

    public Employee $employee;

    #[Url]
    public string $tab = 'personal';

    /** @var array<string, string> */
    public array $data = [];

    /** @var array<int, array<string, string>> */
    public array $education = [];

    /** @var array<int, array<string, string>> */
    public array $employment = [];

    public string $reason = '';

    /** "I have no education / previous employment to add": lets the employee finish the tab with no entries. */
    public bool $noEducation = false;

    public bool $noEmployment = false;

    public $idDocument = null;

    public $photo = null;

    /** Photo rules shown next to the uploader and enforced on save. */
    public const PHOTO_HINT = 'JPG or PNG, up to 2 MB. Square image recommended: 400 × 400 px (minimum 200 × 200, maximum 2000 × 2000 px).';

    public function savePhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048', 'dimensions:min_width=200,min_height=200,max_width=2000,max_height=2000'],
        ], [
            'photo.max' => 'The photo must be 2 MB or smaller.',
            'photo.dimensions' => 'The photo must be between 200 × 200 and 2000 × 2000 pixels.',
            'photo.mimes' => 'The photo must be a JPG or PNG file.',
        ]);

        if ($this->employee->photo_path) {
            Storage::disk('local')->delete($this->employee->photo_path);
        }
        $this->employee->update(['photo_path' => $this->photo->store('photos/'.$this->employee->company_id, 'local')]);
        $this->reset('photo');
        session()->flash('status', 'Profile photo updated.');
    }

    public function removePhoto(): void
    {
        if ($this->employee->photo_path) {
            Storage::disk('local')->delete($this->employee->photo_path);
            $this->employee->update(['photo_path' => null]);
        }
        session()->flash('status', 'Profile photo removed.');
    }

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()->can('update', $employee), 403);

        $this->employee = $employee;
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'personal';
        }
        $profile = $employee->profileRecord();

        foreach (config('profile.sections') as $fields) {
            foreach (array_keys($fields) as $key) {
                $this->data[$key] = (string) ($profile->data[$key] ?? '');
            }
        }
        // Convenience: start the full legal name from the display name.
        if ($this->data['full_legal_name'] === '' && ! $profile->submitted_at) {
            $this->data['full_legal_name'] = $employee->display_name;
        }
        $this->education = self::normaliseRows($profile->education, self::EDU_ROW);
        $this->employment = self::normaliseRows($profile->employment, self::EMP_ROW);
        $this->noEducation = $this->education === [] && $profile->isSectionSaved('education');
        $this->noEmployment = $this->employment === [] && $profile->isSectionSaved('employment');
        $this->idType = (string) $profile->id_document_type;
        $this->idNumber = (string) $profile->id_document_number;
        $this->attachments = $this->normaliseAttachments($profile->attachments);
    }

    /** Older rows have fewer columns: give every row the full set so edits compare cleanly. */
    private static function normaliseRows(?array $rows, array $defaults): array
    {
        return array_values(array_map(
            fn ($row) => array_intersect_key(array_merge($defaults, (array) $row), $defaults),
            $rows ?? [],
        ));
    }

    /** @var array<string, array>|null document slots for this request (see EmployeeProfile::documentSlots) */
    private ?array $slotCache = null;

    /** The documents this employee is asked for (by their role), plus any slot that already has files. */
    private function slots(): array
    {
        return $this->slotCache ??= EmployeeProfile::documentSlots($this->employee, $this->profile()->attachments);
    }

    private function normaliseAttachments(?array $attachments): array
    {
        $out = [];
        $keys = array_unique([...array_keys(EmployeeProfile::ATTACHMENT_SLOTS), ...array_keys($this->slots()), ...array_keys($attachments ?? [])]);
        foreach ($keys as $slot) {
            $out[$slot] = array_values($attachments[$slot] ?? []);
        }

        return $out;
    }

    private function fileRules(): array
    {
        return ['file', 'mimes:'.EmployeeProfile::FILE_MIMES, 'max:'.EmployeeProfile::FILE_MAX_KB];
    }

    private const FILE_MESSAGES = [
        'mimes' => 'Upload a PDF, Word document or JPG/PNG image.',
        'max' => 'The file must be 10 MB or smaller.',
    ];

    /** Store an uploaded file under this employee and describe it. */
    private function storeFile($upload, string $kind = ''): array
    {
        return array_filter([
            'path' => $upload->store('employee-files/'.$this->employee->company_id.'/'.$this->employee->id, 'local'),
            'name' => $upload->getClientOriginalName(),
            'kind' => $kind,
            'uploaded_at' => now()->toDateString(),
        ], fn ($v) => $v !== '');
    }

    /** Certificates are stored as soon as they are chosen and kept with the row (saved with the tab). */
    public function updatedEduFile($value, $key): void
    {
        $i = (int) $key;
        $this->validate(["eduFile.$i" => $this->fileRules()], self::messagesFor("eduFile.$i"));
        if (isset($this->education[$i], $this->eduFile[$i])) {
            $this->education[$i]['files'][] = $this->storeFile($this->eduFile[$i], $this->pickKind($this->eduKind[$i] ?? '', EmployeeProfile::EDUCATION_FILE_KINDS));
        }
        unset($this->eduFile[$i]);
    }

    /** Payslips, resignation and recognition letters for a previous job. */
    public function updatedEmpFile($value, $key): void
    {
        $i = (int) $key;
        $this->validate(["empFile.$i" => $this->fileRules()], self::messagesFor("empFile.$i"));
        if (isset($this->employment[$i], $this->empFile[$i])) {
            $this->employment[$i]['files'][] = $this->storeFile($this->empFile[$i], $this->pickKind($this->empKind[$i] ?? '', EmployeeProfile::EMPLOYMENT_FILE_KINDS));
        }
        unset($this->empFile[$i]);
    }

    public function updatedAttachmentFile($value, $key): void
    {
        $slot = $this->slots()[$key] ?? null;
        if (! $slot) {
            unset($this->attachmentFile[$key]);

            return;
        }
        $this->validate(["attachmentFile.$key" => $this->fileRules()], self::messagesFor("attachmentFile.$key"));
        if (! $slot['multiple']) {
            $this->attachments[$key] = []; // one file per document (résumé, proof of address, …): a new file replaces it
        }
        $this->attachments[$key][] = $this->storeFile($this->attachmentFile[$key]);
        unset($this->attachmentFile[$key]);
    }

    private function pickKind(string $kind, array $allowed): string
    {
        return in_array($kind, $allowed, true) ? $kind : $allowed[0];
    }

    private static function messagesFor(string $field): array
    {
        return collect(self::FILE_MESSAGES)->mapWithKeys(fn ($m, $rule) => ["$field.$rule" => $m])->all();
    }

    /** Take a file off a row or a document slot (the saved record changes when the tab is saved). */
    public function removeFile(string $list, string $index, int $file): void
    {
        match ($list) {
            'education' => array_splice($this->education[(int) $index]['files'], $file, 1),
            'employment' => array_splice($this->employment[(int) $index]['files'], $file, 1),
            'attachments' => isset($this->attachments[$index]) ? array_splice($this->attachments[$index], $file, 1) : null,
            default => null,
        };
    }

    /** The employee is editing their own profile (not HR editing it for them). */
    private function isSelf(): bool
    {
        return $this->employee->user_id !== null && $this->employee->user_id === auth()->id();
    }

    /** Once an employee has submitted their profile, their own changes go to HR. HR's edits apply directly. */
    private function needsReview(EmployeeProfile $profile): bool
    {
        return $profile->submitted_at !== null && $this->isSelf();
    }

    private function profile(): EmployeeProfile
    {
        return $this->employee->profileRecord();
    }

    private function dataRules(bool $requireFields): array
    {
        $rules = [];
        foreach (config('profile.sections') as $fields) {
            foreach ($fields as $key => [$label, $required, $type]) {
                $r = ['nullable', 'string', $type === 'textarea' ? 'max:2000' : 'max:255'];
                if ($type === 'email') {
                    $r[] = 'email';
                }
                if ($type === 'url') {
                    $r[] = 'url';
                }
                if ($type === 'phone') {
                    $r[] = new PhoneNumber;
                }
                if (in_array($key, ['full_legal_name', 'preferred_name', 'emergency_name'], true)) {
                    $r[] = new PersonName;
                }
                if ($requireFields && $required) {
                    $r[0] = 'required';
                }
                $rules["data.$key"] = $r;
            }
        }

        return $rules;
    }

    private function labels(): array
    {
        $labels = [];
        foreach (config('profile.sections') as $fields) {
            foreach ($fields as $key => [$label]) {
                $labels["data.$key"] = strtolower($label);
            }
        }

        return $labels;
    }

    /** Copy the present address into the permanent address (it can still be edited afterwards). */
    public function copyPresentAddress(): void
    {
        foreach (['street', 'line2', 'city', 'state', 'postal', 'country'] as $part) {
            $this->data['perm_'.$part] = (string) ($this->data['present_'.$part] ?? '');
        }
        $this->dispatch('toast', title: 'Address copied', message: 'Permanent address now matches the present address. Change it if it is different.', type: 'success');
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->resetErrorBag();
            $this->tab = $tab;
        }
    }

    public function addEducation(): void
    {
        $this->education[] = self::EDU_ROW;
    }

    public function addEmployment(): void
    {
        $this->employment[] = self::EMP_ROW;
    }

    public function removeEducation(int $i): void
    {
        unset($this->education[$i]);
        $this->education = array_values($this->education);
        $this->reset('eduFile', 'eduKind');
    }

    public function removeEmployment(int $i): void
    {
        unset($this->employment[$i]);
        $this->employment = array_values($this->employment);
        $this->reset('empFile', 'empKind');
    }

    public function saveDraft(): void
    {
        $this->persist(false, false);
    }

    public function saveAndContinue(): void
    {
        $profile = $this->profile();
        // Each tab's change is independent once the profile is submitted: no
        // need to work through every other tab too, so don't auto-advance.
        $this->persist(true, ! $profile->submitted_at);
    }

    private function persist(bool $strict, bool $advance): void
    {
        if (! in_array($this->tab, self::FORM_TABS, true)) {
            return;
        }
        $profile = $this->profile();
        $submitted = $this->needsReview($profile);
        $before = array_keys($profile->files());

        match ($this->tab) {
            'personal' => $this->savePersonal($profile, $strict, $submitted),
            'education' => $this->saveEducation($profile, $strict),
            'employment' => $this->saveEmployment($profile, $strict),
            'documents' => $this->saveDocument($profile, $strict),
        };

        if (! $submitted) {
            // Replaced or removed files are deleted for good once the new version is saved.
            $profile->refresh()->pruneFiles($before);
            if ($profile->submitted_at) {
                AuditLog::record('Profile edited by HR', 'Employee', $this->employee->employee_code.' '.$this->employee->display_name, ['section' => EmployeeProfile::SECTIONS[$this->tab]]);
            }
        }

        if ($advance) {
            $order = ['personal', 'education', 'employment', 'documents'];
            $this->tab = $order[min(array_search($this->tab, $order) + 1, 3)];
        }
    }

    private function savePersonal(EmployeeProfile $profile, bool $strict, bool $submitted): void
    {
        $rules = $this->dataRules($strict);
        $rules['reason'] = $submitted ? ['required', 'string', 'max:500'] : ['nullable'];
        $this->validate($rules, [], $this->labels());

        $clean = array_map(fn ($v) => trim((string) $v), $this->data);

        if ($submitted) {
            // After submission the employee cannot overwrite the record: HR reviews each change.
            $changes = [];
            foreach (config('profile.sections') as $section => $fields) {
                foreach ($fields as $key => [$label]) {
                    $current = (string) ($profile->data[$key] ?? '');
                    if ($clean[$key] !== $current) {
                        $changes[] = [
                            'key' => $key, 'label' => "$section / $label",
                            'current' => $current, 'requested' => $clean[$key], 'decision' => 'pending',
                        ];
                    }
                }
            }
            if ($changes === []) {
                throw ValidationException::withMessages(['reason' => 'You have not changed anything.']);
            }
            ProfileChangeRequest::create([
                'employee_id' => $this->employee->id, 'reason' => trim($this->reason), 'changes' => $changes,
            ]);
            $this->reset('reason');
            session()->flash('status', 'Change request sent to '.$this->employee->approverLabel().' for review.');

            return;
        }

        $profile->data = $clean;
        if ($strict) {
            $profile->markSaved('personal');
        }
        $profile->save();
        session()->flash('status', $strict ? 'Personal information saved.' : 'Draft saved.');
    }

    private function saveEducation(EmployeeProfile $profile, bool $strict): void
    {
        $this->validate([
            'education.*.institution' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'education.*.degree' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'education.*.field' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'education.*.start_year' => [$strict ? 'required' : 'nullable', 'integer', 'between:1950,'.now()->year],
            'education.*.end_year' => [$strict ? 'required' : 'nullable', 'integer', 'between:1950,'.(now()->year + 6), function ($attribute, $value, $fail) {
                $start = $this->education[(int) explode('.', $attribute)[1]]['start_year'] ?? '';
                if (ctype_digit((string) $start) && ctype_digit((string) $value) && (int) $value < (int) $start) {
                    $fail('The completion year cannot be before the start year.');
                }
            }],
            'education.*.location' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'education.*.grade' => [$strict ? 'required' : 'nullable', 'string', 'max:50'],
            'education.*.activities' => ['nullable', 'string', 'max:1000'],
        ], [
        ], [
            'education.*.institution' => 'institution', 'education.*.degree' => 'qualification',
            'education.*.start_year' => 'start year', 'education.*.end_year' => 'completion year', 'education.*.field' => 'field of study',
            'education.*.location' => 'institution location', 'education.*.grade' => 'grade or result', 'education.*.activities' => 'activities or achievements',
        ]);
        $rows = self::normaliseRows($this->education, self::EDU_ROW);
        if ($strict && $rows === [] && ! $this->noEducation) {
            throw ValidationException::withMessages(['noEducation' => 'Add your education, or tick “I have no education to add”.']);
        }
        $saved = self::normaliseRows($profile->education, self::EDU_ROW);
        if ($this->needsReview($profile)) {
            $this->queueRequest([[
                'key' => 'education', 'label' => 'Education',
                'current' => $this->summarise($saved, 'institution', 'degree'),
                'requested' => $this->summarise($rows, 'institution', 'degree'),
                'payload' => $rows, 'decision' => 'pending',
            ]], $rows == $saved);

            return;
        }
        $profile->education = $rows;
        if ($strict) {
            $profile->markSaved('education');
        }
        $profile->save();
        session()->flash('status', 'Education saved.');
    }

    private function saveEmployment(EmployeeProfile $profile, bool $strict): void
    {
        $this->validate([
            'employment.*.company' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'employment.*.title' => [$strict ? 'required' : 'nullable', 'string', 'max:150'],
            'employment.*.start_date' => [$strict ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            'employment.*.end_date' => ['nullable', 'date', 'after_or_equal:employment.*.start_date'],
            'employment.*.description' => ['nullable', 'string', 'max:1000'],
            'employment.*.achievements' => ['nullable', 'string', 'max:1000'],
            'employment.*.employment_type' => ['nullable', 'string', 'max:50'],
            'employment.*.country' => ['nullable', 'string', 'max:100'],
            'employment.*.city' => ['nullable', 'string', 'max:100'],
            'employment.*.industry' => ['nullable', 'string', 'max:100'],
        ], [
            'employment.*.end_date.after_or_equal' => 'The end date cannot be before the start date.',
        ], [
            'employment.*.company' => 'employer', 'employment.*.title' => 'position', 'employment.*.start_date' => 'start date', 'employment.*.end_date' => 'end date',
        ]);
        $rows = self::normaliseRows($this->employment, self::EMP_ROW);
        if ($strict && $rows === [] && ! $this->noEmployment) {
            throw ValidationException::withMessages(['noEmployment' => 'Add your previous jobs, or tick “I have no previous employment to add”.']);
        }
        $saved = self::normaliseRows($profile->employment, self::EMP_ROW);
        if ($this->needsReview($profile)) {
            $this->queueRequest([[
                'key' => 'employment', 'label' => 'Employment History',
                'current' => $this->summarise($saved, 'title', 'company'),
                'requested' => $this->summarise($rows, 'title', 'company'),
                'payload' => $rows, 'decision' => 'pending',
            ]], $rows == $saved);

            return;
        }
        $profile->employment = $rows;
        if ($strict) {
            $profile->markSaved('employment');
        }
        $profile->save();
        session()->flash('status', 'Employment history saved.');
    }

    private function saveDocument(EmployeeProfile $profile, bool $strict): void
    {
        $this->idNumber = strtoupper(trim($this->idNumber));
        $this->validate([
            'idType' => [$strict ? 'required' : 'nullable', Rule::in(array_keys(EmployeeProfile::ID_TYPES))],
            'idNumber' => [$strict ? 'required' : 'nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\- ]+$/'],
            'idDocument' => [$strict && ! $profile->submitted_at && ! $profile->id_document_path ? 'required' : 'nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
        ], [
            'idDocument.required' => 'Upload a copy of your NID or passport to continue.',
            'idNumber.regex' => 'The ID number may only contain letters, numbers, spaces and hyphens.',
            'idType.required' => 'Choose whether this is an NID or a passport.',
        ], ['idType' => 'ID document type', 'idNumber' => 'NID / passport number', 'idDocument' => 'NID / passport file']);

        $attachments = $this->normaliseAttachments($this->attachments);
        // Documents marked mandatory for the employee's role (Master Data → Document requirements).
        if ($strict) {
            $missing = collect($this->slots())->filter(fn ($s, $key) => $s['level'] === 'mandatory' && empty($attachments[$key]));
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages($missing->mapWithKeys(fn ($s, $key) => ["attachmentFile.$key" => "Upload your {$s['label']}: it is mandatory for your role."])->all());
            }
        }

        if ($this->needsReview($profile)) {
            $changes = [];
            $typeOrNumber = $this->idType !== (string) $profile->id_document_type || $this->idNumber !== (string) $profile->id_document_number;
            if ($this->idDocument || $typeOrNumber) {
                $payload = ['type' => $this->idType, 'number' => $this->idNumber];
                if ($this->idDocument) {
                    $payload += ['path' => $this->idDocument->store('id-documents/'.$this->employee->company_id, 'local'), 'name' => $this->idDocument->getClientOriginalName()];
                }
                $changes[] = [
                    'key' => 'id_document', 'label' => 'Documents / NID or passport',
                    'current' => trim(($profile->id_document_type ?: '').' '.($profile->id_document_number ?: '').' '.($profile->id_document_name ? '· '.$profile->id_document_name : '')) ?: 'None',
                    'requested' => trim($this->idType.' '.$this->idNumber.' '.($this->idDocument ? '· '.$payload['name'] : '')),
                    'payload' => $payload, 'decision' => 'pending',
                ];
            }
            if ($attachments != $this->normaliseAttachments($profile->attachments)) {
                $changes[] = [
                    'key' => 'attachments', 'label' => 'Documents / Uploaded documents',
                    'current' => $this->summariseAttachments($profile->attachments),
                    'requested' => $this->summariseAttachments($attachments),
                    'payload' => $attachments, 'decision' => 'pending',
                ];
            }
            $this->queueRequest($changes, $changes === []);
            $this->reset('idDocument');

            return;
        }

        $replaced = null;
        if ($this->idDocument) {
            $replaced = $profile->id_document_path;
            $profile->id_document_path = $this->idDocument->store('id-documents/'.$this->employee->company_id, 'local');
            $profile->id_document_name = $this->idDocument->getClientOriginalName();
            $this->reset('idDocument');
        }
        $profile->id_document_type = $this->idType ?: null;
        $profile->id_document_number = $this->idNumber ?: null;
        $profile->attachments = $attachments;
        if ($strict) {
            if (! $profile->id_document_path) {
                throw ValidationException::withMessages(['idDocument' => 'Upload a copy of your NID or passport to continue.']);
            }
            $profile->markSaved('documents');
        }
        $profile->save();
        // The replaced NID / passport copy is no longer needed.
        if ($replaced && $replaced !== $profile->id_document_path) {
            Storage::disk('local')->delete($replaced);
        }
        session()->flash('status', 'Documents saved.');
    }

    private function summariseAttachments(?array $attachments): string
    {
        $parts = [];
        foreach ($this->slots() + array_map(fn ($l) => ['label' => $l], EmployeeProfile::ATTACHMENT_SLOTS) as $slot => ['label' => $label]) {
            $names = array_column($attachments[$slot] ?? [], 'name');
            if ($names) {
                $parts[] = $label.': '.implode(', ', $names);
            }
        }

        return $parts ? implode('; ', $parts) : 'None';
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function summarise(?array $rows, string $a, string $b): string
    {
        $parts = array_map(function ($r) use ($a, $b) {
            $text = trim(($r[$a] ?? '').' · '.($r[$b] ?? ''), ' ·');
            $files = count($r['files'] ?? []);

            return $files ? $text.' ('.$files.' '.($files === 1 ? 'file' : 'files').')' : $text;
        }, $rows ?? []);

        return $parts === [] ? 'None' : implode('; ', $parts);
    }

    /** After submission every change goes to HR for review instead of editing the record. */
    private function queueRequest(array $changes, bool $unchanged): void
    {
        $this->validate(['reason' => ['required', 'string', 'max:500']]);
        if ($unchanged) {
            throw ValidationException::withMessages(['reason' => 'You have not changed anything.']);
        }

        ProfileChangeRequest::create([
            'employee_id' => $this->employee->id, 'reason' => trim($this->reason), 'changes' => $changes,
        ]);
        $this->reset('reason');
        session()->flash('status', 'Change request sent to '.$this->employee->approverLabel().' for review.');
    }

    /** Last step: save the Documents tab and submit the whole profile in one go. */
    public function saveAndSubmit()
    {
        $this->persist(true, false);

        return $this->submitProfile();
    }

    /** The first submission is one review item for HR covering everything the employee entered. */
    private function sendInitialReview(EmployeeProfile $profile): void
    {
        $item = fn (string $key, string $label, string $requested, $payload = null) => array_filter([
            'key' => $key, 'label' => $label, 'current' => $payload === null ? '' : 'None', 'requested' => $requested,
            'payload' => $payload, 'decision' => 'pending', 'initial' => true,
        ], fn ($v) => $v !== null);

        $changes = [];
        foreach (config('profile.sections') as $section => $fields) {
            foreach ($fields as $key => [$label]) {
                $value = trim((string) ($profile->data[$key] ?? ''));
                if ($value !== '') {
                    $changes[] = $item($key, "$section / $label", $value);
                }
            }
        }
        if ($rows = self::normaliseRows($profile->education, self::EDU_ROW)) {
            $changes[] = $item('education', 'Education', $this->summarise($rows, 'institution', 'degree'), $rows);
        }
        if ($rows = self::normaliseRows($profile->employment, self::EMP_ROW)) {
            $changes[] = $item('employment', 'Employment History', $this->summarise($rows, 'title', 'company'), $rows);
        }
        if ($profile->id_document_path || $profile->id_document_number) {
            $changes[] = $item('id_document', 'Documents / NID or passport',
                trim($profile->id_document_type.' '.$profile->id_document_number.($profile->id_document_name ? ' · '.$profile->id_document_name : '')),
                array_filter(['type' => $profile->id_document_type, 'number' => $profile->id_document_number, 'path' => $profile->id_document_path, 'name' => $profile->id_document_name]));
        }
        $attachments = $this->normaliseAttachments($profile->attachments);
        if (array_filter($attachments)) {
            $changes[] = $item('attachments', 'Documents / Uploaded documents', $this->summariseAttachments($attachments), $attachments);
        }

        if ($changes) {
            ProfileChangeRequest::create([
                'employee_id' => $this->employee->id, 'reason' => 'New profile submitted for HR verification.', 'changes' => $changes,
            ]);
        }
    }

    public function submitProfile()
    {
        $profile = $this->profile();

        if ($profile->submitted_at) {
            throw ValidationException::withMessages(['submit' => 'Your profile is already submitted.']);
        }

        $missing = collect(EmployeeProfile::SECTIONS)
            ->reject(fn ($label, $key) => $profile->isSectionSaved($key))
            ->values();
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['submit' => 'Save these sections first: '.$missing->implode(', ').'.']);
        }
        $docs = collect($this->slots())->filter(fn ($s, $key) => $s['level'] === 'mandatory' && empty($profile->attachments[$key] ?? []))->pluck('label');
        if ($docs->isNotEmpty()) {
            throw ValidationException::withMessages(['submit' => 'Upload these mandatory documents on the Documents tab first: '.$docs->implode(', ').'.']);
        }

        $profile->update(['submitted_at' => now()]);
        if ($this->isSelf()) {
            $this->sendInitialReview($profile);
        }
        // Documents waiting for the employee's own details go out now, unless HR first checks what was submitted.
        if (! $this->employee->changeRequests()->where('status', 'pending')->exists()) {
            app(DocumentService::class)->releaseWaiting($this->employee);
        }
        AuditLog::record('Profile submission', 'Employee', $this->employee->employee_code.' '.$this->employee->display_name, ['status' => ['from' => 'Draft', 'to' => 'Submitted']]);
        session()->flash('status', $this->isSelf() ? 'Profile submitted. '.ucfirst($this->employee->approverLabel()).' has been notified to review it; later changes also need their approval.' : 'Profile marked as submitted.');

        return $this->redirectRoute('employees.show', $this->employee, navigate: true);
    }

    public function render()
    {
        $profile = $this->profile();

        return view('livewire.profile-edit', [
            'profile' => $profile,
            'sections' => config('profile.sections'),
            'submitted' => $this->needsReview($profile),
            'everSubmitted' => (bool) $profile->submitted_at,
            'isSelf' => $this->isSelf(),
            'pendingRequests' => $this->employee->changeRequests()->where('status', 'pending')->count(),
            'pendingIdFile' => $this->employee->changeRequests()->where('status', 'pending')->latest()->get()
                ->flatMap(fn ($r) => $r->changes)->first(fn ($c) => $c['key'] === 'id_document' && $c['decision'] === 'pending' && ! empty($c['payload']['name']))['payload']['name'] ?? null,
            'formTab' => in_array($this->tab, self::FORM_TABS, true),
            'docSlots' => $this->slots(),
        ] + $this->profilePageData($this->employee));
    }
}

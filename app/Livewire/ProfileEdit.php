<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\EmployeeProfile;
use App\Models\ProfileChangeRequest;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class ProfileEdit extends Component
{
    use WithFileUploads;

    public Employee $employee;

    #[\Livewire\Attributes\Url]
    public string $tab = 'personal';

    /** @var array<string, string> */
    public array $data = [];

    /** @var array<int, array<string, string>> */
    public array $education = [];

    /** @var array<int, array<string, string>> */
    public array $employment = [];

    public string $reason = '';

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
            \Illuminate\Support\Facades\Storage::disk('local')->delete($this->employee->photo_path);
        }
        $this->employee->update(['photo_path' => $this->photo->store('photos/'.$this->employee->company_id, 'local')]);
        $this->reset('photo');
        session()->flash('status', 'Profile photo updated.');
    }

    public function removePhoto(): void
    {
        if ($this->employee->photo_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($this->employee->photo_path);
            $this->employee->update(['photo_path' => null]);
        }
        session()->flash('status', 'Profile photo removed.');
    }

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()->can('update', $employee), 403);

        $this->employee = $employee;
        if (! in_array($this->tab, ['personal', 'education', 'employment', 'documents'], true)) {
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
        $this->education = $profile->education ?: [];
        $this->employment = $profile->employment ?: [];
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

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'education', 'employment', 'documents'], true)) {
            $this->tab = $tab;
        }
    }

    public function addEducation(): void
    {
        $this->education[] = ['institution' => '', 'degree' => '', 'field' => '', 'start_year' => '', 'end_year' => ''];
    }

    public function addEmployment(): void
    {
        $this->employment[] = ['company' => '', 'title' => '', 'start_date' => '', 'end_date' => '', 'description' => ''];
    }

    public function removeEducation(int $i): void
    {
        unset($this->education[$i]);
        $this->education = array_values($this->education);
    }

    public function removeEmployment(int $i): void
    {
        unset($this->employment[$i]);
        $this->employment = array_values($this->employment);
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
        $profile = $this->profile();
        $submitted = (bool) $profile->submitted_at;

        match ($this->tab) {
            'personal' => $this->savePersonal($profile, $strict, $submitted),
            'education' => $this->saveEducation($profile, $strict),
            'employment' => $this->saveEmployment($profile, $strict),
            'documents' => $this->saveDocument($profile, $strict),
        };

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
            session()->flash('status', 'Change request sent to HR for review.');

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
            'education.*.field' => ['nullable', 'string', 'max:150'],
            'education.*.start_year' => ['nullable', 'digits:4'],
            'education.*.end_year' => ['nullable', 'digits:4'],
        ]);
        $rows = array_values($this->education);
        if ($profile->submitted_at) {
            $this->queueRequest([[
                'key' => 'education', 'label' => 'Education',
                'current' => $this->summarise($profile->education, 'institution', 'degree'),
                'requested' => $this->summarise($rows, 'institution', 'degree'),
                'payload' => $rows, 'decision' => 'pending',
            ]], $rows == $profile->education);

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
            'employment.*.start_date' => ['nullable', 'date'],
            'employment.*.end_date' => ['nullable', 'date', 'after_or_equal:employment.*.start_date'],
            'employment.*.description' => ['nullable', 'string', 'max:1000'],
        ]);
        $rows = array_values($this->employment);
        if ($profile->submitted_at) {
            $this->queueRequest([[
                'key' => 'employment', 'label' => 'Employment History',
                'current' => $this->summarise($profile->employment, 'title', 'company'),
                'requested' => $this->summarise($rows, 'title', 'company'),
                'payload' => $rows, 'decision' => 'pending',
            ]], $rows == $profile->employment);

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
        $this->validate(['idDocument' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240']]);

        if ($profile->submitted_at) {
            if (! $this->idDocument) {
                throw ValidationException::withMessages(['idDocument' => 'Choose the new file to upload.']);
            }
            $this->validate(['reason' => ['required', 'string', 'max:500']]);
            $path = $this->idDocument->store('id-documents/'.$this->employee->company_id, 'local');
            $name = $this->idDocument->getClientOriginalName();
            $this->queueRequest([[
                'key' => 'id_document', 'label' => 'Documents / ID document',
                'current' => $profile->id_document_name ?: 'None', 'requested' => $name,
                'payload' => ['path' => $path, 'name' => $name], 'decision' => 'pending',
            ]], false);
            $this->reset('idDocument');

            return;
        }

        if ($this->idDocument) {
            $path = $this->idDocument->store('id-documents/'.$this->employee->company_id, 'local');
            $profile->id_document_path = $path;
            $profile->id_document_name = $this->idDocument->getClientOriginalName();
            $this->reset('idDocument');
        }
        if ($strict) {
            if (! $profile->id_document_path) {
                throw ValidationException::withMessages(['idDocument' => 'Upload your ID document to continue.']);
            }
            $profile->markSaved('documents');
        }
        $profile->save();
        session()->flash('status', 'Documents saved.');
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function summarise(?array $rows, string $a, string $b): string
    {
        $parts = array_map(fn ($r) => trim(($r[$a] ?? '').' · '.($r[$b] ?? ''), ' ·'), $rows ?? []);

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
        session()->flash('status', 'Change request sent to HR for review.');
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

        $profile->update(['submitted_at' => now()]);
        \App\Models\AuditLog::record('Profile submission', 'Employee', $this->employee->employee_code.' '.$this->employee->display_name, ['status' => ['from' => 'Draft', 'to' => 'Submitted']]);
        session()->flash('status', 'Profile submitted. Further changes need HR approval.');

        return $this->redirectRoute('employees.show', $this->employee, navigate: true);
    }

    public function render()
    {
        $profile = $this->profile();

        return view('livewire.profile-edit', [
            'profile' => $profile,
            'sections' => config('profile.sections'),
            'submitted' => (bool) $profile->submitted_at,
            'steps' => $this->employee->onboardingSteps(),
            'percent' => $this->employee->onboardingPercent(),
        ]);
    }
}

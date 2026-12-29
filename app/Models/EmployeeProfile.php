<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class EmployeeProfile extends Model
{
    use BelongsToCompany;

    public const SECTIONS = ['personal' => 'Personal Information', 'education' => 'Education', 'employment' => 'Employment History', 'documents' => 'Documents'];

    /** The ID document must be one of these. */
    public const ID_TYPES = ['NID' => 'National ID card (NID)', 'Passport' => 'Passport'];

    /** Optional files on the Documents tab: slot => label. */
    public const ATTACHMENT_SLOTS = ['resume' => 'Résumé / CV', 'address_proof' => 'Proof of address', 'additional' => 'Additional documents'];

    /** What an uploaded education file is. */
    public const EDUCATION_FILE_KINDS = ['Certificate', 'Transcript / mark sheet', 'Other'];

    /** What an uploaded previous-employment file is. */
    public const EMPLOYMENT_FILE_KINDS = ['Payslip', 'Resignation / release letter', 'Experience certificate', 'Recognition letter', 'Other'];

    /** Accepted upload types and size (KB) for every profile file. */
    public const FILE_MIMES = 'pdf,png,jpg,jpeg,doc,docx';

    public const FILE_MAX_KB = 10240;

    /** Files inside a change-request payload (rows, an attachment list or an ID document): path => name. */
    public static function filesIn(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }
        if (isset($payload['path'], $payload['name']) && is_string($payload['path'])) {
            return [$payload['path'] => $payload['name']];
        }
        $files = [];
        foreach ($payload as $item) {
            if (is_array($item)) {
                $files += self::filesIn(isset($item['files']) ? $item['files'] : $item);
            }
        }

        return $files;
    }

    /** Every stored file this profile points at: path => original name. */
    public function files(): array
    {
        $files = [];
        if ($this->id_document_path) {
            $files[$this->id_document_path] = $this->id_document_name;
        }
        foreach ([...($this->education ?? []), ...($this->employment ?? [])] as $row) {
            foreach ($row['files'] ?? [] as $file) {
                $files[$file['path']] = $file['name'];
            }
        }
        foreach ($this->attachments ?? [] as $slotFiles) {
            foreach ($slotFiles as $file) {
                $files[$file['path']] = $file['name'];
            }
        }

        return $files;
    }

    /**
     * Delete stored files that were in $before but are no longer used: not on the profile and not
     * in a change request still waiting for HR. Call after the profile has been saved.
     *
     * @param  array<int, string>  $before  paths that may now be unused
     */
    public function pruneFiles(array $before): void
    {
        $keep = array_keys($this->files());
        $pending = ProfileChangeRequest::withoutGlobalScopes()->where('employee_id', $this->employee_id)->where('status', 'pending')->get();
        foreach ($pending as $request) {
            foreach (($request->getAttribute('changes') ?? []) as $change) {
                if (($change['decision'] ?? '') === 'pending') {
                    $keep = [...$keep, ...array_keys(self::filesIn($change['payload'] ?? null))];
                }
            }
        }
        foreach (array_diff(array_unique($before), $keep) as $path) {
            Storage::disk('local')->delete($path);
        }
    }

    protected $fillable = [
        'company_id', 'employee_id', 'data', 'education', 'employment',
        'id_document_path', 'id_document_name', 'id_document_type', 'id_document_number', 'attachments',
        'saved_sections', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'education' => 'array', 'employment' => 'array',
            'saved_sections' => 'array', 'submitted_at' => 'datetime', 'attachments' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('archived');
    }

    /**
     * The document slots on an employee's Documents tab: key => label, level (mandatory | optional |
     * not_needed), instructions and whether several files are allowed. Which documents appear, and which
     * are mandatory, comes from Master Data → Document requirements for the employee's role. Files already
     * uploaded for a document no longer asked for stay listed so nothing disappears.
     *
     * @return array<string, array{label: string, level: string, instructions: ?string, multiple: bool}>
     */
    public static function documentSlots(Employee $employee, ?array $attachments = null): array
    {
        $slots = [];
        foreach (EmployeeDocumentType::forEmployee($employee) as ['type' => $type, 'level' => $level]) {
            $slots[$type->key] = ['label' => $type->name, 'level' => $level, 'instructions' => $type->instructions, 'multiple' => $type->allows_multiple];
        }
        foreach ($attachments ?? [] as $key => $files) {
            if ($key !== 'additional' && ! empty($files) && ! isset($slots[$key])) {
                $type = EmployeeDocumentType::withoutGlobalScopes()->where('company_id', $employee->company_id)->where('key', $key)->first();
                $slots[$key] = ['label' => $type?->name ?? (self::ATTACHMENT_SLOTS[$key] ?? $key), 'level' => 'not_needed', 'instructions' => null, 'multiple' => (bool) $type?->allows_multiple];
            }
        }
        $slots['additional'] = ['label' => self::ATTACHMENT_SLOTS['additional'], 'level' => 'optional', 'instructions' => 'Anything else you want to share with HR.', 'multiple' => true];

        return $slots;
    }

    public function isSectionSaved(string $section): bool
    {
        return in_array($section, $this->saved_sections ?? [], true);
    }

    public function markSaved(string $section): void
    {
        $this->saved_sections = array_values(array_unique([...($this->saved_sections ?? []), $section]));
    }
}

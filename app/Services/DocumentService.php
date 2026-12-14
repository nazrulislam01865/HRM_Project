<?php

namespace App\Services;

use App\Mail\DocumentAssigned;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class DocumentService
{
    /** Placeholders HR can use in a text template, filled from the employee record. */
    public const KNOWN = [
        'employee_name' => 'Employee name',
        'employee_code' => 'Employee ID',
        'position' => 'Position',
        'department' => 'Department',
        'join_date' => 'Join date',
        'work_email' => 'Work email',
        'work_country' => 'Work country',
        'office_city' => 'Office city',
        'employment_type' => 'Employment type',
        'manager_name' => 'Reporting manager',
        'company_name' => 'Company name',
        'today' => 'Today\'s date',
    ];

    private const PATTERN = '/\{\{\s*([A-Za-z0-9_ ]+?)\s*\}\}/';

    public static function normalize(string $key): string
    {
        return Str::snake(strtolower(trim($key)));
    }

    /** @return array<int, string> unique placeholder keys in order of appearance */
    public function keys(?string $content): array
    {
        preg_match_all(self::PATTERN, (string) $content, $m);

        return array_values(array_unique(array_map([self::class, 'normalize'], $m[1])));
    }

    public function label(string $key): string
    {
        return self::KNOWN[$key] ?? Str::headline($key);
    }

    /** @param array<int, string> $keys @return array<string, string> */
    public function defaults(Employee $employee, array $keys): array
    {
        $employee->loadMissing(['department', 'position', 'manager', 'company']);
        $known = [
            'employee_name' => $employee->display_name,
            'employee_code' => $employee->employee_code,
            'position' => $employee->position?->name ?? '',
            'department' => $employee->department?->name ?? '',
            'join_date' => $employee->join_date?->format('j F Y') ?? '',
            'work_email' => $employee->work_email,
            'work_country' => $employee->work_country,
            'office_city' => $employee->office_city,
            'employment_type' => $employee->employment_type,
            'manager_name' => $employee->manager?->display_name ?? '',
            'company_name' => $employee->company?->name ?? '',
            'today' => now()->format('j F Y'),
        ];

        return collect($keys)->mapWithKeys(fn ($k) => [$k => $known[$k] ?? ''])->all();
    }

    /** Plain text with the given values filled in; unfilled placeholders become a blank line. */
    public function fill(string $content, array $values): string
    {
        return preg_replace_callback(self::PATTERN, function ($m) use ($values) {
            $value = trim((string) ($values[self::normalize($m[1])] ?? ''));

            return $value !== '' ? $value : '________';
        }, $content);
    }

    /** Safe HTML for the on-screen preview: filled values are shown, empty ones are highlighted. */
    public function previewHtml(string $content, array $values): HtmlString
    {
        $escaped = e($content);
        $html = preg_replace_callback(self::PATTERN, function ($m) use ($values) {
            $key = self::normalize(html_entity_decode($m[1]));
            $value = trim((string) ($values[$key] ?? ''));

            return $value !== ''
                ? '<span class="rounded bg-blue-50 px-0.5 font-medium text-blue-900">'.e($value).'</span>'
                : '<mark class="rounded bg-amber-200 px-0.5">['.e($this->label($key)).']</mark>';
        }, $escaped);

        return new HtmlString(nl2br($html));
    }

    public function pdf(string $title, string $version, string $body, Employee $employee, ?EmployeeDocument $signed = null): string
    {
        $employee->loadMissing('company');

        return Pdf::loadView('pdf.document', [
            'title' => $title, 'version' => $version, 'body' => $body, 'employee' => $employee,
            'company' => $employee->company?->name, 'signed' => $signed,
        ])->setPaper('a4')->output();
    }

    /**
     * Assign a template to an employee: snapshot the filled text, notify them in the app and by email.
     *
     * @param  array<string, string>|null  $values  null = fill from the employee record only
     * @return array{0: ?EmployeeDocument, 1: bool} the assignment (null if it already existed) and whether the email was sent
     */
    public function assign(HrDocument $template, Employee $employee, ?array $values = null, ?string $text = null): array
    {
        $content = null;
        if ($template->source === 'text') {
            $source = $text ?? $template->content;
            $keys = $this->keys($source);
            $content = $this->fill($source, ($values ?? []) + $this->defaults($employee, $keys));
        }

        $assignment = EmployeeDocument::withoutGlobalScopes()->firstOrCreate(
            ['employee_id' => $employee->id, 'hr_document_id' => $template->id],
            [
                'company_id' => $employee->company_id, 'title' => $template->title, 'version' => $template->version,
                'source' => $template->source, 'content' => $content, 'file_path' => $template->file_path,
                'file_name' => $template->file_name, 'assigned_at' => now(),
            ]
        );
        if (! $assignment->wasRecentlyCreated) {
            return [null, false];
        }

        \App\Models\AuditLog::record('Document assigned', 'Employee', $employee->employee_code.' '.$employee->display_name, ['document' => $template->title.' v'.$template->version]);
        $employee->loadMissing('user');
        if ($employee->user) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'document-assigned',
                'notifiable_type' => $employee->user::class, 'notifiable_id' => $employee->user->id,
                'data' => ['title' => 'Document to review: '.$template->title, 'body' => 'Open your HR Documents tab to read and accept it.'],
            ]);
        }

        return [$assignment, $this->email($assignment, $employee)];
    }

    public function email(EmployeeDocument $assignment, Employee $employee): bool
    {
        try {
            Mail::to($employee->work_email)->send(new DocumentAssigned($assignment, $employee, $this));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Document email failed: '.$e->getMessage());

            return false;
        }
    }

    /** Raw bytes and file name of the assigned document as a PDF (or the uploaded original). */
    public function fileFor(EmployeeDocument $assignment, Employee $employee): array
    {
        if ($assignment->source === 'file') {
            return [\Illuminate\Support\Facades\Storage::disk('local')->get($assignment->file_path), $assignment->file_name];
        }

        return [
            $this->pdf($assignment->title, $assignment->version, (string) $assignment->content, $employee, $assignment->accepted_at ? $assignment : null),
            Str::slug($assignment->title.' '.$employee->employee_code).'.pdf',
        ];
    }
}

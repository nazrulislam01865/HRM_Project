<?php

namespace App\Services;

use App\Mail\DocumentAssigned;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrDocument;
use App\Support\DocxWriter;
use App\Support\SafeHtml;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class DocumentService
{
    /** Placeholders HR can use in a template, filled from the employee record. */
    public const KNOWN = [
        'employee_name' => 'Employee name',
        'employee_code' => 'Employee ID',
        'job_title' => 'Job title',
        'position' => 'Position',
        'department' => 'Department',
        'join_date' => 'Join date',
        'start_date' => 'Start date',
        'work_email' => 'Work email',
        'work_country' => 'Work country',
        'office_city' => 'Office city',
        'employment_type' => 'Employment type',
        'manager_name' => 'Reporting manager',
        'company_name' => 'Company name',
        'current_date' => 'Current date',
        'today' => 'Today\'s date',
    ];

    /** Shown as one-click chips in the template builder. */
    public const SUGGESTED = ['employee_name', 'job_title', 'salary_amount', 'start_date', 'department', 'manager_name', 'company_name', 'current_date'];

    private const PATTERN = '/\{\{\s*([A-Za-z0-9_ ]+?)\s*\}\}/';

    public static function normalize(string $key): string
    {
        return Str::snake(strtolower(trim($key)));
    }

    /** Variables HR picks a date for (shown with a date picker, printed as "1 January 2027"). */
    public static function isDate(string $key): bool
    {
        return str_ends_with($key, '_date') || $key === 'date' || $key === 'deadline';
    }

    /** @return array<int, string> unique placeholder keys in order of appearance */
    public function keys(?string $content): array
    {
        preg_match_all(self::PATTERN, html_entity_decode((string) $content), $m);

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
        $join = $employee->join_date?->format('Y-m-d') ?? '';
        $known = [
            'employee_name' => $employee->display_name,
            'employee_code' => $employee->employee_code,
            'job_title' => $employee->position?->name ?? '',
            'position' => $employee->position?->name ?? '',
            'department' => $employee->department?->name ?? '',
            'join_date' => $join,
            'start_date' => $join,
            'work_email' => $employee->work_email,
            'work_country' => $employee->work_country,
            'office_city' => $employee->office_city,
            'employment_type' => $employee->employment_type,
            'manager_name' => $employee->manager?->display_name ?? '',
            'company_name' => $employee->company?->name ?? '',
            'current_date' => now()->format('Y-m-d'),
            'today' => now()->format('Y-m-d'),
        ];

        return collect($keys)->mapWithKeys(fn ($k) => [$k => (string) ($known[$k] ?? '')])->all();
    }

    /** How a value is printed: dates as "1 January 2027", everything else as typed. */
    public function display(string $key, ?string $value): string
    {
        $value = trim((string) $value);
        if ($value !== '' && self::isDate($key) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            try {
                return Carbon::parse($value)->format('j F Y');
            } catch (\Throwable) {
            }
        }

        return $value;
    }

    /** The template with the values filled in; unfilled placeholders become a blank line. */
    public function fill(string $content, array $values, bool $html = false): string
    {
        $source = $html ? SafeHtml::clean($content) : $content;

        return preg_replace_callback(self::PATTERN, function ($m) use ($values, $html) {
            $key = self::normalize(html_entity_decode($m[1]));
            $value = $this->display($key, $values[$key] ?? '');
            $value = $value !== '' ? $value : '________';

            return $html ? e($value) : $value;
        }, $source);
    }

    /** Safe HTML of stored document text (rich editor HTML or old plain text). */
    public function bodyHtml(?string $content, bool $isHtml): HtmlString
    {
        return new HtmlString($isHtml ? SafeHtml::clean($content) : SafeHtml::fromText($content));
    }

    /** Safe HTML for the on-screen preview: filled values are highlighted, empty ones flagged. */
    public function previewHtml(string $content, array $values, bool $isHtml = false): HtmlString
    {
        $html = $isHtml ? SafeHtml::clean($content) : SafeHtml::fromText($content);
        $html = preg_replace_callback(self::PATTERN, function ($m) use ($values) {
            $key = self::normalize(html_entity_decode($m[1]));
            $value = $this->display($key, $values[$key] ?? '');

            return $value !== ''
                ? '<span class="rounded bg-amber-100 px-0.5">'.e($value).'</span>'
                : '<mark class="rounded bg-amber-200 px-0.5">['.e($this->label($key)).']</mark>';
        }, $html);

        return new HtmlString($html);
    }

    public function pdf(string $title, string $version, string $body, Employee $employee, ?EmployeeDocument $signed = null, bool $isHtml = false): string
    {
        $employee->loadMissing('company');

        return Pdf::loadView('pdf.document', [
            'title' => $title, 'version' => $version, 'body' => $this->bodyHtml($body, $isHtml), 'employee' => $employee,
            'company' => $employee->company?->name, 'signed' => $signed,
        ])->setPaper('a4')->output();
    }

    public function docx(string $title, string $body, bool $isHtml, ?Employee $employee = null, ?EmployeeDocument $signed = null): string
    {
        $company = $employee?->company?->name ?? auth()->user()?->company?->name ?? config('app.name');
        $footer = $signed?->accepted_at
            ? "Signed electronically\n".$signed->signature_name.' · '.$signed->accepted_at->format('j F Y, H:i')
            : "Signature: ______________________\n".($employee?->display_name ?? 'Employee name')."\nDate: ______________";

        return DocxWriter::make(strtoupper($company).'  |  '.strtoupper($title), $title, (string) $this->bodyHtml($body, $isHtml), $footer);
    }

    /**
     * Assign a template to an employee: snapshot the filled text, notify them in the app and by email.
     *
     * @param  array<string, string>|null  $values  null = fill from the employee record only
     * @param  array{status?: string, due_at?: ?string, requires_signature?: bool, remind_before_due?: bool, is_html?: bool, file_path?: string, file_name?: string, values?: array}  $options
     * @return array{0: ?EmployeeDocument, 1: bool} the assignment (null if it was already sent) and whether the email was sent
     */
    public function assign(HrDocument $template, Employee $employee, ?array $values = null, ?string $text = null, array $options = []): array
    {
        $status = $options['status'] ?? 'sent';
        // Wording rewritten for this assignment comes from the rich editor, so it is HTML.
        $isHtml = $options['is_html'] ?? (bool) $template->is_html;
        $content = null;
        $filled = [];
        if ($template->source === 'text') {
            $source = $text ?? (string) $template->content;
            $filled = ($values ?? []) + $this->defaults($employee, $this->keys($source));
            $content = $this->fill($source, $filled, $isHtml);
        }

        $attributes = [
            'company_id' => $employee->company_id, 'title' => $template->title, 'version' => $template->version,
            'status' => $status, 'source' => $template->source, 'content' => $content, 'is_html' => $isHtml,
            'values' => ($options['values'] ?? null) ?: ($filled ?: null),
            'file_path' => $options['file_path'] ?? $template->file_path, 'file_name' => $options['file_name'] ?? $template->file_name,
            'assigned_at' => now(), 'due_at' => $options['due_at'] ?? null,
            'requires_signature' => $options['requires_signature'] ?? true,
            'remind_before_due' => $options['remind_before_due'] ?? false,
            'assigned_by' => auth()->id(),
        ];

        $assignment = EmployeeDocument::withoutGlobalScopes()->where('employee_id', $employee->id)->where('hr_document_id', $template->id)->first();
        if ($assignment && $assignment->status === 'sent') {
            return [null, false];
        }
        // A draft or revoked assignment is reused: there is one row per employee and template.
        $assignment
            ? $assignment->update($attributes + ['accepted_at' => null, 'signature_name' => null, 'reminded_at' => null])
            : $assignment = EmployeeDocument::withoutGlobalScopes()->create($attributes + ['employee_id' => $employee->id, 'hr_document_id' => $template->id]);

        if ($status !== 'sent') {
            return [$assignment, false];
        }

        \App\Models\AuditLog::record('Document assigned', 'Employee', $employee->employee_code.' '.$employee->display_name, ['document' => $template->title.' v'.$template->version]);
        $this->notify($assignment, $employee, 'Document to review: '.$template->title, 'Open it to read and '.($assignment->requires_signature ? 'sign' : 'accept').' it.');

        return [$assignment, $this->email($assignment, $employee)];
    }

    public function notify(EmployeeDocument $assignment, Employee $employee, string $title, string $body): void
    {
        $employee->loadMissing('user');
        if (! $employee->user) {
            return;
        }
        DatabaseNotification::forceCreate([
            'id' => (string) Str::uuid(), 'type' => 'document-assigned',
            'notifiable_type' => $employee->user::class, 'notifiable_id' => $employee->user->id,
            'data' => [
                'title' => $title, 'body' => $body,
                'action_url' => route('my-documents.review', $assignment),
                'subject_type' => 'document', 'subject_id' => $assignment->id,
            ],
        ]);
    }

    /** Tell the HR person who sent it (or every document manager) what the employee did. */
    public function notifyHr(EmployeeDocument $assignment, string $title, string $body, bool $declined = false): void
    {
        $recipients = $assignment->assigner
            ? collect([$assignment->assigner])
            : \App\Models\User::where('company_id', $assignment->company_id)->get()->filter->can('documents.manage');

        foreach ($recipients as $user) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'document-response',
                'notifiable_type' => $user::class, 'notifiable_id' => $user->id,
                'data' => [
                    'title' => $title, 'body' => $body,
                    'action_url' => $declined ? route('documents.respond', $assignment) : route('documents.tracking', ['employee' => $assignment->employee_id]),
                    'subject_type' => 'document_response', 'subject_id' => $assignment->id, 'declined' => $declined,
                ],
            ]);
        }
    }

    /**
     * HR answers a clarification request or decline.
     *  reply     – answer the question; the document reopens for signing as it is.
     *  revised   – new wording (and a new minor version); the employee reviews it again.
     *  withdrawn – the document is revoked; the employee no longer has to sign it.
     * Returns whether the email went out.
     */
    public function respond(EmployeeDocument $assignment, string $kind, string $text, ?string $content = null): bool
    {
        $employee = $assignment->employee;
        $text = trim($text);

        \App\Models\DocumentMessage::create([
            'employee_document_id' => $assignment->id, 'user_id' => auth()->id(), 'author' => 'hr', 'kind' => $kind,
            'body' => $text !== '' ? $text : ($kind === 'revised' ? 'The document was updated.' : ''),
        ]);

        $reset = ['declined_at' => null, 'response_type' => null];
        match ($kind) {
            'withdrawn' => $assignment->update($reset + ['status' => 'revoked']),
            'revised' => $assignment->update($reset + [
                'content' => SafeHtml::clean((string) $content), 'is_html' => true,
                'version' => self::nextVersion((string) $assignment->version),
                'viewed_at' => null, 'reminded_at' => null, 'assigned_at' => now(),
            ]),
            default => $assignment->update($reset + ['reminded_at' => now()]),
        };

        \App\Models\AuditLog::record(match ($kind) {
            'withdrawn' => 'Document withdrawn after employee response',
            'revised' => 'Document revised after employee response',
            default => 'Document clarification answered',
        }, 'Employee', $employee->employee_code.' '.$employee->display_name, ['document' => $assignment->title]);

        if ($kind !== 'withdrawn') {
            $this->notify($assignment, $employee,
                ($kind === 'revised' ? 'Updated document to review: ' : 'HR replied about: ').$assignment->title,
                ($text !== '' ? '“'.Str::limit($text, 140).'” ' : '').'Open it to read and '.($assignment->requires_signature ? 'sign' : 'accept').' it.');
        } else {
            $employee->loadMissing('user');
            if ($employee->user) {
                DatabaseNotification::forceCreate([
                    'id' => (string) Str::uuid(), 'type' => 'document-withdrawn',
                    'notifiable_type' => $employee->user::class, 'notifiable_id' => $employee->user->id,
                    'data' => ['title' => 'Document withdrawn: '.$assignment->title, 'body' => $text !== '' ? $text : 'HR withdrew this document. You do not need to sign it.'],
                ]);
            }
        }

        try {
            Mail::to($employee->work_email)->send(new \App\Mail\DocumentResponse($assignment->fresh(), $employee, $kind, $text));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Document response email failed: '.$e->getMessage());

            return false;
        }
    }

    /** 1.0 → 1.1, 2 → 2.1, 1.9 → 1.10 */
    public static function nextVersion(string $version): string
    {
        $parts = explode('.', $version !== '' ? $version : '1.0');
        $parts[1] = (int) ($parts[1] ?? 0) + 1;

        return $parts[0].'.'.$parts[1];
    }

    /** Email the employee again and drop a reminder in their notifications. */
    public function remind(EmployeeDocument $assignment): bool
    {
        $employee = $assignment->employee;
        $due = $assignment->due_at ? ' It is due on '.$assignment->due_at->format('j M Y').'.' : '';
        $this->notify($assignment, $employee, 'Reminder: '.$assignment->title, 'This document is still waiting for you.'.$due);
        $assignment->update(['reminded_at' => now()]);

        return $this->email($assignment, $employee);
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
            $this->pdf($assignment->title, $assignment->version, (string) $assignment->content, $employee, $assignment->accepted_at ? $assignment : null, $assignment->is_html),
            Str::slug($assignment->title.' '.$employee->employee_code).'.pdf',
        ];
    }
}

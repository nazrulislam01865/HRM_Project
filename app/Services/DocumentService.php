<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use App\Models\Company;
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

    /** Shown as one-click chips in the template builder when the document type has no list of its own. */
    public const SUGGESTED = ['employee_name', 'job_title', 'salary_amount', 'start_date', 'department', 'manager_name', 'company_name', 'current_date'];

    /**
     * Default variables for each kind of document, matched on words in the category name
     * (so HR's own categories such as "Offer letter - Intern" get them too). First match wins.
     */
    public const CATEGORY_DEFAULTS = [
        'offer|appointment' => ['employee_name', 'job_title', 'department', 'start_date', 'salary_amount', 'employment_type', 'manager_name', 'company_name', 'current_date'],
        'contract' => ['employee_name', 'employee_code', 'job_title', 'department', 'start_date', 'employment_type', 'salary_amount', 'probation_period', 'work_country', 'office_city', 'present_address', 'id_number', 'company_name', 'current_date'],
        'promot' => ['employee_name', 'employee_code', 'job_title', 'new_position', 'effective_date', 'salary_amount', 'manager_name', 'company_name', 'current_date'],
        'salary|revision|increment' => ['employee_name', 'employee_code', 'job_title', 'current_salary', 'new_salary', 'effective_date', 'company_name', 'current_date'],
        'legal|agreement|nda' => ['employee_name', 'employee_code', 'id_number', 'present_address', 'job_title', 'effective_date', 'company_name', 'current_date'],
        'policy|acknowledg|handbook' => ['employee_name', 'employee_code', 'department', 'job_title', 'effective_date', 'company_name', 'current_date'],
    ];

    /** Fields of the employee's own record and profile, filled in automatically (besides KNOWN). */
    public const RECORD_FIELDS = [
        'first_name' => 'First name', 'last_name' => 'Last name', 'grade' => 'Grade', 'work_phone' => 'Work phone',
        'work_arrangement' => 'Work arrangement', 'office_site' => 'Office / site',
        'present_address' => 'Present address (full)', 'permanent_address' => 'Permanent address (full)',
        'id_type' => 'ID type (NID / Passport)', 'id_number' => 'NID / passport number',
    ];

    /** Other names people type for the same field. */
    public const ALIASES = [
        'nid_number' => 'id_number', 'nid' => 'id_number', 'passport_number' => 'id_number', 'national_id' => 'id_number',
        'phone' => 'personal_phone', 'mobile' => 'personal_phone', 'phone_number' => 'personal_phone', 'mobile_number' => 'personal_phone',
        'address' => 'present_address', 'current_address' => 'present_address', 'home_address' => 'permanent_address',
        'email' => 'work_email', 'designation' => 'job_title', 'joining_date' => 'join_date', 'date_of_joining' => 'join_date',
        'full_name' => 'full_legal_name', 'legal_name' => 'full_legal_name', 'supervisor' => 'manager_name', 'line_manager' => 'manager_name',
    ];

    /** Every field that is filled in from the employee, key => label (record, then the profile form). */
    public static function employeeFields(): array
    {
        $profile = [];
        foreach (config('profile.sections') as $fields) {
            foreach ($fields as $key => [$label]) {
                $profile[$key] = $label;
            }
        }

        return self::KNOWN + self::RECORD_FIELDS + $profile;
    }

    /** Default variables for a document category. */
    public static function defaultsForCategory(?string $category): array
    {
        foreach (self::CATEGORY_DEFAULTS as $pattern => $keys) {
            if (preg_match('/'.$pattern.'/i', (string) $category)) {
                return $keys;
            }
        }

        return self::SUGGESTED;
    }

    /** The company's saved custom variables, keyed by variable key. */
    public function library(): \Illuminate\Support\Collection
    {
        return once(fn () => \App\Models\DocumentVariable::orderBy('label')->get()->keyBy('key'));
    }

    /**
     * Add variables found in a template to the library so they can be reused. Keys filled in from the
     * employee are left out; existing entries are not changed.
     */
    public function register(array $keys): void
    {
        $fields = self::employeeFields();
        foreach ($keys as $key) {
            $key = self::normalize($key);
            if ($key === '' || isset($fields[$key]) || isset(self::ALIASES[$key]) || strlen($key) > 60) {
                continue;
            }
            \App\Models\DocumentVariable::firstOrCreate(['key' => $key], ['label' => Str::headline($key), 'source' => 'input', 'created_by' => auth()->id()]);
        }
    }

    private const PATTERN = '/\{\{\s*([A-Za-z0-9_ ]+?)\s*\}\}/';

    /** Footer used until HR designs one: company on the left, page numbers on the right. */
    public const FOOTER_DEFAULT = ['left' => '{{company_name}}', 'center' => '', 'right' => 'Page {{page}} of {{pages}}'];

    /** Footer-only tokens: filled by the page (numbers) or the document itself, never asked of HR. */
    public const FOOTER_TOKENS = ['page' => 'Page number', 'pages' => 'Total pages', 'document_title' => 'Document title', 'document_version' => 'Version'];

    /** The three footer slots, always present; null (never designed) gives the default. */
    public static function footerOf(?array $footer): array
    {
        $footer ??= self::FOOTER_DEFAULT;

        return ['left' => trim((string) ($footer['left'] ?? '')), 'center' => trim((string) ($footer['center'] ?? '')), 'right' => trim((string) ($footer['right'] ?? ''))];
    }

    /** Variables a footer needs from the employee or HR (page numbers and document details excluded). */
    public function footerKeys(?array $footer): array
    {
        return array_values(array_diff($this->keys(implode(' ', self::footerOf($footer))), array_keys(self::FOOTER_TOKENS)));
    }

    /** Fill a footer's variables for one assignment; page numbers stay as {{page}} / {{pages}} for the renderer. */
    public function fillFooter(?array $footer, array $values, string $title = '', string $version = '', bool $keepEmpty = false): array
    {
        $values += ['document_title' => $title, 'document_version' => $version];

        return array_map(fn ($text) => preg_replace_callback(self::PATTERN, function ($m) use ($values, $keepEmpty) {
            $key = self::normalize(html_entity_decode($m[1]));
            if (in_array($key, ['page', 'pages'], true)) {
                return '{{'.$key.'}}';
            }

            $value = $this->display($key, $values[$key] ?? '');

            // A preview keeps what is still empty as {{key}}, so it shows as a highlighted label.
            return $value === '' && $keepEmpty ? $m[0] : $value;
        }, $text), self::footerOf($footer));
    }

    /**
     * Safe HTML of the three footer slots. Page numbers become counters in the PDF and "1" on screen;
     * variables still unfilled (a template, not an assignment) show as highlighted labels.
     *
     * @return array{left: HtmlString, center: HtmlString, right: HtmlString}
     */
    public function footerHtml(?array $footer, string $mode = 'screen'): array
    {
        return array_map(fn ($text) => new HtmlString(preg_replace_callback(self::PATTERN, function ($m) use ($mode) {
            $key = self::normalize(html_entity_decode($m[1]));

            return match (true) {
                $key === 'page' => $mode === 'pdf' ? '<span class="pageno"></span>' : '1',
                $key === 'pages' => $mode === 'pdf' ? '<span class="pagecount"></span>' : '1',
                default => '<mark class="rounded bg-amber-100 px-0.5">['.e(self::FOOTER_TOKENS[$key] ?? $this->label($key)).']</mark>',
            };
        }, e($text))), self::footerOf($footer));
    }

    /** Company branding for documents: name, theme colour and logo file (from Company setup). */
    public function brand(?Company $company): array
    {
        $company ??= auth()->user()?->company;
        $logo = $company?->logo_path && Storage::disk('public')->exists($company->logo_path) ? $company->logo_path : null;
        $ext = $logo ? strtolower(pathinfo($logo, PATHINFO_EXTENSION)) : null;

        return [
            'name' => $company?->name ?? config('app.name'),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $company?->theme_primary) ? strtoupper($company->theme_primary) : '#3B6FE0',
            // Word and the PDF engine both understand PNG, JPEG and GIF.
            'logo' => $logo && in_array($ext, ['png', 'jpg', 'jpeg', 'gif'], true) ? Storage::disk('public')->get($logo) : null,
            'logo_type' => $ext === 'jpg' ? 'jpeg' : $ext,
        ];
    }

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
        return self::employeeFields()[$key] ?? self::employeeFields()[self::ALIASES[$key] ?? ''] ?? $this->library()->get($key)?->label ?? Str::headline($key);
    }

    /** Where a variable's value comes from: 'employee' (filled in automatically) or 'input' (HR types it). */
    public function sourceOf(string $key): string
    {
        $fields = self::employeeFields();
        if (isset($fields[$key]) || isset(self::ALIASES[$key])) {
            return 'employee';
        }
        $custom = $this->library()->get($key);

        return $custom?->source === 'profile' && $custom->profile_field ? 'employee' : 'input';
    }

    /** Status of an assignment held back until the employee has completed their own profile. */
    public const WAITING = 'scheduled';

    /**
     * Whether a variable is something only the employee supplies, in their own profile (personal phone,
     * addresses, NID, emergency contact…). HR cannot know these when the employee is added.
     */
    public function fromEmployeeProfile(string $key): bool
    {
        $key = self::ALIASES[$key] ?? $key;
        $custom = $this->library()->get($key);
        if ($custom?->source === 'profile' && $custom->profile_field) {
            $key = self::ALIASES[$custom->profile_field] ?? $custom->profile_field;
        }
        if (in_array($key, ['present_address', 'permanent_address', 'id_type', 'id_number'], true)) {
            return true;
        }
        foreach (config('profile.sections') as $fields) {
            if (isset($fields[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Empty values the employee will supply themself: only while their profile is not yet submitted.
     *
     * @param  array<string, string>  $values  the values as they stand (typed + from the record)
     */
    public function waitingKeys(?Employee $employee, array $values): array
    {
        if ($employee?->exists && $employee->profile()->whereNotNull('submitted_at')->exists()) {
            return [];
        }

        return array_values(array_filter(array_keys($values), fn ($k) => trim((string) $values[$k]) === '' && $this->fromEmployeeProfile($k)));
    }

    /**
     * Keep an assignment until the employee can receive it: they have no portal login yet, or it needs details
     * from their profile. It is sent filled in once both are there.
     * What HR typed, the wording and the time allowed for signing are kept for then.
     */
    public function hold(HrDocument $template, Employee $employee, array $typed, ?string $wording, array $options): ?EmployeeDocument
    {
        $due = $options['due_at'] ?? null;
        $days = $due ? max(1, (int) now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($due)->startOfDay())) : 7;
        if ($template->source === 'text') {
            // Keep the wording as HR reviewed it: editing the template later must not change what this employee gets.
            $wording ??= $template->is_html ? SafeHtml::clean((string) $template->content) : SafeHtml::fromText((string) $template->content);
            $options['is_html'] = true;
        }
        [$assignment] = $this->assign($template, $employee, $typed, $wording, [
            'status' => self::WAITING,
            'values' => array_filter(['__typed' => $typed, '__wording' => $wording, '__due_days' => $days], fn ($v) => $v !== null && $v !== []) ?: ['__due_days' => $days],
        ] + $options);

        return $assignment;
    }

    /**
     * The employee completed their profile: send what was waiting for it. A document still missing a
     * value (the employee left it out, or HR rejected it) becomes a draft and HR is told what to fill in.
     *
     * @return array{0: list<string>, 1: list<string>} titles sent, titles turned into drafts
     */
    public function releaseWaiting(Employee $employee): array
    {
        $sent = $drafted = [];
        if (! $employee->user_id) {
            // No login yet: they could not open anything. Sent when HR invites them to the portal.
            return [$sent, $drafted];
        }
        $waiting = EmployeeDocument::withoutGlobalScopes()->where('employee_id', $employee->id)->where('status', self::WAITING)->get();
        foreach ($waiting as $doc) {
            $template = HrDocument::withoutGlobalScopes()->find($doc->hr_document_id);
            if (! $template) {
                // The template was deleted: nothing to build it from. HR decides what to do with it.
                $doc->update(['status' => 'draft']);
                $drafted[] = $doc->title;

                continue;
            }
            $meta = (array) $doc->values;
            $typed = (array) ($meta['__typed'] ?? []);
            $wording = $meta['__wording'] ?? null;
            $keys = array_values(array_unique([...$this->keys($wording ?? (string) $template->content), ...$this->footerKeys($template->footer)]));
            $values = $typed + $this->defaults($employee->fresh(), $keys);
            if ($template->source === 'text' && $this->waitingKeys($employee->fresh(), $values)) {
                // Still needs details from the profile, which is not submitted yet: keep waiting for it.
                continue;
            }
            $missing = array_keys(array_filter($values, fn ($v) => trim((string) $v) === ''));
            $options = [
                'due_at' => now()->addDays((int) ($meta['__due_days'] ?? 7))->toDateString(),
                'requires_signature' => $doc->requires_signature, 'remind_before_due' => $doc->remind_before_due,
            ] + ($wording !== null ? ['is_html' => true] : []);

            if ($template->archived_at) {
                [$draft] = $this->assign($template, $employee, $typed, $wording, $options + ['status' => 'draft', 'values' => $values + array_filter(['__wording' => $wording])]);
                $this->notifyHr($draft, 'Not sent: '.$template->title.' was archived',
                    $employee->display_name.' can now receive it, but this template was archived meanwhile, so it was kept as a draft. Send it from Tracking if it still applies, or remove it.');
                $drafted[] = $template->title;
            } elseif ($missing) {
                [$draft] = $this->assign($template, $employee, $typed, $wording, $options + ['status' => 'draft', 'values' => $values + array_filter(['__wording' => $wording])]);
                $this->notifyHr($draft, 'Document needs details: '.$template->title,
                    $employee->display_name.' completed their profile but these are still empty: '.implode(', ', array_map(fn ($k) => $this->label($k), $missing)).'. Open the draft to fill them in and send it.');
                $drafted[] = $template->title;
            } else {
                $this->assign($template, $employee, $typed, $wording, $options);
                $sent[] = $template->title;
            }
        }

        return [$sent, $drafted];
    }

    /** Every value that can be read from the employee: record, profile form and ID document. */
    public function employeeValues(Employee $employee): array
    {
        $employee->loadMissing(['department', 'position', 'manager', 'company', 'grade', 'profile']);
        $data = (array) ($employee->profile?->data ?? []);
        $address = fn (string $p) => collect([$data[$p.'_street'] ?? '', $data[$p.'_line2'] ?? '', $data[$p.'_city'] ?? '', $data[$p.'_state'] ?? '', $data[$p.'_postal'] ?? '', $data[$p.'_country'] ?? ''])
            ->map(fn ($v) => trim((string) $v))->filter()->implode(', ');
        $record = [
            'first_name' => (string) $employee->first_name, 'last_name' => (string) $employee->last_name,
            'grade' => (string) $employee->grade?->name, 'work_phone' => (string) $employee->work_phone,
            'work_arrangement' => (string) $employee->work_arrangement, 'office_site' => (string) $employee->office_site,
            'present_address' => $address('present'), 'permanent_address' => $address('perm'),
            'id_type' => (string) $employee->profile?->id_document_type, 'id_number' => (string) $employee->profile?->id_document_number,
        ];

        return array_map(fn ($v) => trim((string) $v), $record + array_filter($data, fn ($v) => is_scalar($v)));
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

        $all = $known + $this->employeeValues($employee);
        $library = $this->library();

        return collect($keys)->mapWithKeys(function ($k) use ($all, $library) {
            $value = (string) ($all[$k] ?? $all[self::ALIASES[$k] ?? ''] ?? '');
            $custom = $library->get($k);
            if ($value === '' && $custom?->source === 'profile' && $custom->profile_field) {
                $value = (string) ($all[$custom->profile_field] ?? '');
            }
            if ($value === '' && $custom?->default_value) {
                $value = (string) $custom->default_value;
            }

            return [$k => $value];
        })->all();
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

    /** @param  array|null  $footer  the filled footer of an assignment (null: the default, filled for this employee) */
    public function pdf(string $title, string $version, string $body, Employee $employee, ?EmployeeDocument $signed = null, bool $isHtml = false, ?array $footer = null): string
    {
        $employee->loadMissing('company');
        $brand = $this->brand($employee->company);
        $footer ??= $this->fillFooter(null, ['company_name' => $brand['name']], $title, $version);

        return Pdf::loadView('pdf.document', [
            'title' => $title, 'version' => $version, 'body' => $this->bodyHtml($body, $isHtml), 'employee' => $employee,
            'company' => $brand['name'], 'brand' => $brand, 'footer' => $this->footerHtml($footer, 'pdf'), 'signed' => $signed,
        ])->setPaper('a4')->output();
    }

    /** @param  array|null  $footer  footer slots (filled for an assignment, or a template's design with labels left in) */
    public function docx(string $title, string $body, bool $isHtml, ?Employee $employee = null, ?EmployeeDocument $signed = null, ?array $footer = null, string $version = ''): string
    {
        $brand = $this->brand($employee?->company);
        $signature = $signed?->accepted_at
            ? "Signed electronically\n".$signed->signature_name.' · '.$signed->accepted_at->format('j F Y, H:i')
            : "Signature: ______________________\n".($employee?->display_name ?? 'Employee name')."\nDate: ______________";
        $footer = $this->fillFooter($footer, ($employee ? $this->defaults($employee, $this->footerKeys($footer)) : []) + ['company_name' => $brand['name']], $title, $version);
        // Anything still unfilled (a template being designed) shows as [Label], like the preview.
        $footer = array_map(fn ($t) => preg_replace_callback(self::PATTERN, fn ($m) => in_array($k = self::normalize($m[1]), ['page', 'pages'], true) ? $m[0] : '['.$this->label($k).']', $t), $footer);

        return DocxWriter::make(strtoupper($brand['name']).'  |  '.strtoupper($title), $title, (string) $this->bodyHtml($body, $isHtml), $signature, $brand + ['footer' => $footer]);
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
            $filled = ($values ?? []) + $this->defaults($employee, array_unique([...$this->keys($source), ...$this->footerKeys($template->footer)]));
            $content = $this->fill($source, $filled, $isHtml);
        }
        $footerValues = $filled + ($values ?? []) + $this->defaults($employee, $this->footerKeys($template->footer));

        $attributes = [
            'company_id' => $employee->company_id, 'title' => $template->title, 'version' => $template->version,
            'status' => $status, 'source' => $template->source, 'content' => $content, 'is_html' => $isHtml,
            'footer' => $this->fillFooter($template->footer, $footerValues, $template->title, $template->version),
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
                'version' => $newVersion = self::nextVersion((string) $assignment->version),
                'footer' => $this->fillFooter($assignment->template?->footer ?? null,
                    array_filter((array) $assignment->values, 'is_scalar') + $this->defaults($employee, $this->footerKeys($assignment->template?->footer)), $assignment->title, $newVersion),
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

    /**
     * HR took a sent document back (revoked, or moved to draft to change it): the employee is told in the
     * app, and by email when it is revoked for good.
     */
    public function notifyTakenBack(EmployeeDocument $assignment, bool $revoked): void
    {
        $employee = $assignment->employee;
        $employee?->loadMissing('user');
        if (! $employee) {
            return;
        }
        $body = $revoked ? 'HR withdrew this document. You do not need to sign it.' : 'HR is updating this document. You will be notified when it is sent again.';
        if ($employee->user) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'document-withdrawn',
                'notifiable_type' => $employee->user::class, 'notifiable_id' => $employee->user->id,
                'data' => ['title' => ($revoked ? 'Document withdrawn: ' : 'Document taken back for changes: ').$assignment->title, 'body' => $body],
            ]);
        }
        if ($revoked) {
            try {
                Mail::to($employee->work_email)->send(new \App\Mail\DocumentResponse($assignment->fresh(), $employee, 'withdrawn', ''));
            } catch (\Throwable $e) {
                Log::warning('Document withdrawal email failed: '.$e->getMessage());
            }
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
            $this->pdf($assignment->title, $assignment->version, (string) $assignment->content, $employee, $assignment->accepted_at ? $assignment : null, $assignment->is_html, $assignment->footer),
            Str::slug($assignment->title.' '.$employee->employee_code).'.pdf',
        ];
    }
}

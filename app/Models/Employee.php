<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\ApprovalRouting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    use BelongsToCompany;

    public const COUNTRIES = ['Bangladesh', 'China', 'India', 'United States', 'United Kingdom', 'Other'];

    /** Office cities offered for each work country. "Other" has no list: the city is typed in. */
    public const CITIES = [
        'Bangladesh' => ['Dhaka', 'Chattogram', 'Gazipur', 'Narayanganj', 'Khulna', 'Rajshahi', 'Sylhet', 'Barishal', 'Rangpur', 'Mymensingh', 'Cumilla'],
        'China' => ['Beijing', 'Shanghai', 'Guangzhou', 'Shenzhen', 'Hangzhou', 'Chengdu', 'Nanjing', 'Wuhan', "Xi'an", 'Tianjin'],
        'India' => ['Bengaluru', 'Mumbai', 'Delhi', 'Gurugram', 'Noida', 'Hyderabad', 'Chennai', 'Pune', 'Kolkata', 'Ahmedabad'],
        'United States' => ['New York', 'San Francisco', 'Seattle', 'Los Angeles', 'Chicago', 'Austin', 'Boston', 'Washington, D.C.', 'Dallas', 'Atlanta'],
        'United Kingdom' => ['London', 'Manchester', 'Birmingham', 'Edinburgh', 'Glasgow', 'Leeds', 'Bristol', 'Liverpool', 'Cambridge', 'Oxford'],
    ];

    /** @return array<int, string> cities for a country, or [] when the city is typed freely */
    public static function citiesFor(?string $country): array
    {
        return self::CITIES[$country] ?? [];
    }

    public const EMPLOYMENT_TYPES = ['Probation', 'Permanent', 'Contract', 'Intern'];

    public const ARRANGEMENTS = ['Office', 'Hybrid', 'Remote'];

    protected $fillable = [
        'company_id', 'employee_code', 'display_name', 'work_email', 'department_id', 'position_id', 'grade_id',
        'join_date', 'work_country', 'office_city', 'employment_type', 'reporting_manager_id', 'secondary_manager_id', 'reporting_effective_date',
        'office_site', 'work_arrangement', 'work_phone', 'profile_deadline_days', 'status', 'user_id', 'photo_path', 'first_name', 'last_name',
    ];

    protected function casts(): array
    {
        return ['join_date' => 'date', 'reporting_effective_date' => 'date', 'archived_at' => 'datetime', 'archived_login' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Archived people are left out of every list, picker and count. Relations from their own records
        // (a document's employee, a manager) still find them, and so does withArchived().
        static::addGlobalScope('archived', fn (Builder $q) => $q->whereNull($q->getModel()->getTable().'.archived_at'));

        // Keep first/last name filled for records created with only a display name.
        static::saving(function (self $e) {
            if ($e->first_name === null && $e->display_name) {
                $parts = preg_split('/\s+/', trim($e->display_name), 2);
                $e->first_name = $parts[0];
                $e->last_name = $parts[1] ?? '';
            }
        });
    }

    /** Everyone in the company, archived people included. */
    public static function withArchived(): Builder
    {
        return static::query()->withoutGlobalScope('archived');
    }

    /** Only archived people. */
    public static function onlyArchived(): Builder
    {
        return static::withArchived()->whereNotNull('employees.archived_at');
    }

    /** An archived employee's page still opens, so they can be looked up and restored. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->withoutGlobalScope('archived');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function secondaryManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'secondary_manager_id')->withoutGlobalScope('archived');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id')->withoutGlobalScope('archived');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function profile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function documents(): HasMany
    {
        // Only what was actually sent: drafts and revoked assignments are HR-side only.
        return $this->hasMany(EmployeeDocument::class)->where('status', 'sent');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(ProfileChangeRequest::class);
    }

    public function profileRecord(): EmployeeProfile
    {
        return $this->profile()->firstOrCreate(
            ['employee_id' => $this->id],
            ['company_id' => $this->company_id, 'data' => [], 'education' => [], 'employment' => [], 'saved_sections' => []]
        );
    }

    public function deadline(): Carbon
    {
        return $this->created_at->copy()->addDays($this->profile_deadline_days)->startOfDay();
    }

    /**
     * Who will review this person's profile changes, in words for the page ("HR", "Li Wei (your reporting manager)").
     * It follows the approver rule, so the screen never says "HR" when the request goes somewhere else.
     * Nobody approves their own request, so a Super Admin's profile goes to an Admin, or to another Super Admin.
     */
    public function approverLabel(): string
    {
        $route = app(ApprovalRouting::class)->resolve($this, 'profile_changes');
        if (! $route) {
            return 'your administrator';
        }
        $type = config('approvals.approver_types')[$route['resolved_as']] ?? null;

        return match (true) {
            $route['approver'] !== null && $route['resolved_as'] === 'super_admin' => 'a Super Admin',
            $route['approver'] !== null => $route['approver']->name.($type ? ' ('.strtolower($type).')' : ''),
            $route['pool'] === 'role' => 'the '.(Role::withoutGlobalScopes()->find($route['role_id'])?->name ?? 'approving').' role',
            // The HR pool. Nobody approves their own request, so a Super Admin's profile goes to someone else with approve rights.
            $this->user?->isSuperAdmin() => 'another administrator',
            $this->user && $this->user->can('profile_changes.approve') => 'a Super Admin',
            default => 'HR',
        };
    }

    /** @return array<string, bool> step label => done */
    /**
     * HR documents are handed out by HR, not to HR. Anyone who can assign documents (HR admin, Super Admin)
     * does not get them, accept them, or see the HR documents tab.
     */
    public function receivesHrDocuments(): bool
    {
        return ! ($this->user_id && $this->user && $this->user->can('assign.create'));
    }

    /**
     * How far each part of the profile is filled in, from what is saved: section key => label, done, total,
     * percent and a short note. Each section is measured on its own, so a half-filled Personal Information
     * stays below 100% even when the employee moved on to Education.
     *
     * @return array<string, array{label: string, done: int, total: int, percent: int, note: ?string}>
     */
    public function sectionProgress(): array
    {
        $profile = $this->profile;
        $filled = fn ($value) => trim((string) $value) !== '';
        $entry = fn (string $label, int $done, int $total, ?string $note = null) => [
            'label' => $label, 'done' => $done, 'total' => $total, 'percent' => $total > 0 ? (int) floor($done / $total * 100) : 0, 'note' => $note,
        ];

        // Personal Information: every required field of the profile form.
        $required = collect(config('profile.sections'))->flatMap(fn ($fields) => collect($fields)->filter(fn ($f) => $f[1])->keys())->values();
        $data = $profile?->data ?? [];
        $sections['personal'] = $entry('Personal Information', $required->filter(fn ($key) => $filled($data[$key] ?? ''))->count(), $required->count(),
            null);

        // Education and Employment: the required fields of every entry. Saved with no entries = "nothing to add" (complete).
        foreach (['education' => ['Education', ['institution', 'degree', 'field', 'start_year', 'end_year', 'location', 'grade']],
            'employment' => ['Employment History', ['company', 'title', 'start_date']]] as $key => [$label, $keys]) {
            $rows = array_values(array_filter($profile?->{$key} ?? [], fn ($row) => collect($row)->except('files')->filter(fn ($v) => $filled(is_array($v) ? '' : $v))->isNotEmpty()));
            if ($rows === []) {
                $sections[$key] = $profile?->isSectionSaved($key)
                    ? $entry($label, 1, 1, 'Nothing to add')
                    : $entry($label, 0, count($keys), 'Not started');

                continue;
            }
            $done = collect($rows)->sum(fn ($row) => collect($keys)->filter(fn ($k) => $filled($row[$k] ?? ''))->count());
            $total = count($rows) * count($keys);
            $sections[$key] = $entry($label, $done, $total, $done >= $total ? count($rows).' '.str('entry')->plural(count($rows)).', complete' : null);
        }

        // Documents: the NID/passport (type, number, file) and every document marked mandatory for the role.
        $mandatory = collect(EmployeeProfile::documentSlots($this, $profile?->attachments))->filter(fn ($s) => $s['level'] === 'mandatory');
        $attachments = $profile?->attachments ?? [];
        $done = collect([$profile?->id_document_type, $profile?->id_document_number, $profile?->id_document_path])->filter($filled)->count()
            + $mandatory->filter(fn ($s, $key) => ! empty($attachments[$key]))->count();
        $sections['documents'] = $entry('Documents', $done, 3 + $mandatory->count());

        // HR documents: only counts once HR has assigned something; nothing assigned is not "done".
        if ($this->receivesHrDocuments()) {
            $assigned = $this->documents()->count() + $this->hasMany(EmployeeDocument::class)->where('status', 'scheduled')->count();
            $accepted = $this->documents()->whereNotNull('accepted_at')->count();
            $sections['hr_documents'] = $assigned === 0
                ? $entry('HR documents', 0, 0, 'None assigned yet')
                : $entry('HR documents', $accepted, $assigned, $accepted.' of '.$assigned.' accepted');
        }

        return $sections;
    }

    public function onboardingSteps(): array
    {
        $profile = $this->profile;
        $sections = $this->sectionProgress();
        $complete = fn (string $key) => ($sections[$key]['total'] ?? 0) > 0 && $sections[$key]['done'] >= $sections[$key]['total'];

        return [
            'Activate account' => $this->user_id !== null,
            'Personal Information' => $complete('personal'),
            'Education' => $complete('education'),
            'Employment History' => $complete('employment'),
            'Documents' => $complete('documents'),
            'Submit profile' => (bool) $profile?->submitted_at,
            // Done only when HR has assigned documents and every one is accepted. Nothing assigned is not done.
        ] + ($this->receivesHrDocuments() ? ['Accept HR documents' => $complete('hr_documents')] : [])
            + ($this->changeRequests()->whereIn('follow_up', ProfileChangeRequest::UNRESOLVED)->exists()
            // A rejected change keeps the profile below 100% until it is fixed, kept or decided on second review.
            ? ['Fix rejected profile changes' => false] : []);
    }

    public function onboardingPercent(): int
    {
        $steps = $this->onboardingSteps();

        return (int) round(count(array_filter($steps)) / count($steps) * 100);
    }

    public function profileStatus(): string
    {
        if ($this->changeRequests()->where('status', 'pending')->exists()) {
            return 'Change awaiting approval';
        }
        if ($this->profile?->submitted_at) {
            return 'Profile submitted';
        }

        return $this->user_id ? 'Profile in progress' : 'Not invited yet';
    }

    public static function nextCode(int $companyId): string
    {
        $max = static::withoutGlobalScopes()->where('company_id', $companyId)->count();

        do {
            $code = 'EMP-'.str_pad((string) ++$max, 3, '0', STR_PAD_LEFT);
        } while (static::withoutGlobalScopes()->where('company_id', $companyId)->where('employee_code', $code)->exists());

        return $code;
    }
}

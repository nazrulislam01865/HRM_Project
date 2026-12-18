<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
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

    public const EMPLOYMENT_TYPES = ['Probation', 'Permanent', 'Intern'];

    public const ARRANGEMENTS = ['Office', 'Hybrid', 'Remote'];

    protected $fillable = [
        'company_id', 'employee_code', 'display_name', 'work_email', 'department_id', 'position_id', 'grade_id',
        'join_date', 'work_country', 'office_city', 'employment_type', 'reporting_manager_id', 'secondary_manager_id', 'reporting_effective_date',
        'office_site', 'work_arrangement', 'work_phone', 'profile_deadline_days', 'status', 'user_id', 'photo_path', 'first_name', 'last_name',
    ];

    protected function casts(): array
    {
        return ['join_date' => 'date', 'reporting_effective_date' => 'date'];
    }

    protected static function booted(): void
    {
        // Keep first/last name filled for records created with only a display name.
        static::saving(function (self $e) {
            if ($e->first_name === null && $e->display_name) {
                $parts = preg_split('/\s+/', trim($e->display_name), 2);
                $e->first_name = $parts[0];
                $e->last_name = $parts[1] ?? '';
            }
        });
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
        return $this->belongsTo(Employee::class, 'secondary_manager_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id');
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

    /** @return array<string, bool> step label => done */
    /**
     * HR documents are handed out by HR, not to HR. Anyone who can assign documents (HR admin, Super Admin)
     * does not get them, accept them, or see the HR documents tab.
     */
    public function receivesHrDocuments(): bool
    {
        return ! ($this->user_id && $this->user && $this->user->can('assign.create'));
    }

    public function onboardingSteps(): array
    {
        $profile = $this->profile;

        return [
            'Activate account' => $this->user_id !== null,
            'Personal Information' => (bool) $profile?->isSectionSaved('personal'),
            'Education' => (bool) $profile?->isSectionSaved('education'),
            'Employment History' => (bool) $profile?->isSectionSaved('employment'),
            'Documents' => (bool) $profile?->isSectionSaved('documents'),
            'Submit profile' => (bool) $profile?->submitted_at,
            // Done when every assigned HR document is accepted (nothing assigned counts as done); documents
            // still waiting for the profile check count as not done yet.
        ] + ($this->receivesHrDocuments() ? ['Accept HR documents' => ! $this->documents()->whereNull('accepted_at')->exists()
                && ! $this->hasMany(EmployeeDocument::class)->where('status', 'scheduled')->exists()] : []) + ($this->changeRequests()->whereIn('follow_up', ProfileChangeRequest::UNRESOLVED)->exists()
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
            return 'Change awaiting HR';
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

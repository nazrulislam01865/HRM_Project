<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A document employees can be asked to upload on the Documents tab of their profile.
 *
 * Which ones an employee sees, and which are mandatory, is decided per role in Master Data →
 * Document requirements. The most specific rule wins: job position, then access role, then the
 * "All employees" default, then the type's built-in default (built-in types optional, new ones not needed).
 * The NID / passport is not part of this: every employee must always provide it.
 */
class EmployeeDocumentType extends Model
{
    use BelongsToCompany;

    /** Built-in types: their key is the slot their files are stored under on the profile. */
    public const SYSTEM = [
        'resume' => ['Résumé / CV', 'Your latest CV.'],
        'address_proof' => ['Proof of address', 'A recent utility bill, bank statement or rental agreement showing your present address.'],
    ];

    protected $fillable = ['company_id', 'name', 'key', 'instructions', 'allows_multiple', 'is_active', 'is_system', 'sort'];

    protected function casts(): array
    {
        return ['allows_multiple' => 'boolean', 'is_active' => 'boolean', 'is_system' => 'boolean'];
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(DocumentRequirement::class);
    }

    /** Make sure the company has the built-in types (first use of the setup or of a profile). */
    public static function ensureDefaults(int $companyId): void
    {
        $sort = 0;
        foreach (self::SYSTEM as $key => [$name, $instructions]) {
            static::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $companyId, 'key' => $key],
                ['name' => $name, 'instructions' => $instructions, 'is_system' => true, 'sort' => $sort++],
            );
        }
    }

    /** The built-in level when no rule says otherwise. */
    public function defaultLevel(): string
    {
        return $this->is_system ? 'optional' : 'not_needed';
    }

    /**
     * Active document types that apply to the employee, each with its 'level' (mandatory | optional)
     * and 'source' (which rule decided it). Not-needed types are left out.
     *
     * @return Collection<int, array{type: self, level: string, source: string}>
     */
    public static function forEmployee(Employee $employee): Collection
    {
        static::ensureDefaults($employee->company_id);
        $roleId = $employee->user?->role_id;
        $types = static::withoutGlobalScopes()->where('company_id', $employee->company_id)
            ->where('is_active', true)->orderBy('sort')->orderBy('name')->get();
        $rules = DocumentRequirement::withoutGlobalScopes()->where('company_id', $employee->company_id)
            ->where(fn ($q) => $q->where('scope_type', 'all')
                ->orWhere(fn ($q) => $q->where('scope_type', 'role')->where('scope_id', $roleId))
                ->orWhere(fn ($q) => $q->where('scope_type', 'position')->where('scope_id', $employee->position_id)))
            ->get()->groupBy('employee_document_type_id');

        return $types->map(function (self $type) use ($rules) {
            $mine = $rules->get($type->id, collect())->keyBy('scope_type');
            foreach (['position' => 'Job position', 'role' => 'Access role', 'all' => 'All employees'] as $scope => $label) {
                if ($rule = $mine->get($scope)) {
                    return ['type' => $type, 'level' => $rule->requirement, 'source' => $label];
                }
            }

            return ['type' => $type, 'level' => $type->defaultLevel(), 'source' => 'Default'];
        })->reject(fn ($r) => $r['level'] === 'not_needed')->values();
    }

    /** Where this type's files are kept in the profile's attachments. */
    public function slot(): string
    {
        return $this->key;
    }
}

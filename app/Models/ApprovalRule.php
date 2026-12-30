<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How a workflow is approved: one or more steps, each an approver type and who is asked when that type finds nobody,
 * and special cases with steps of their own. The approver_* and fallback_* columns hold the first step.
 */
class ApprovalRule extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'approver_type', 'approver_employee_id', 'approver_role_id',
        'fallback_type', 'fallback_employee_id', 'fallback_role_id', 'reassign_pending',
        'steps', 'cases', 'required', 'skip_duplicate', 'draft', 'version'];

    protected $attributes = ['required' => true, 'skip_duplicate' => true, 'reassign_pending' => true, 'version' => 1];

    protected function casts(): array
    {
        return ['reassign_pending' => 'boolean', 'steps' => 'array', 'cases' => 'array', 'required' => 'boolean', 'skip_duplicate' => 'boolean', 'draft' => 'array', 'version' => 'integer'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ApprovalRuleVersion::class)->latest('version');
    }

    /** @return array{steps: array<int, array>, cases: array<int, array>, required: bool, skip_duplicate: bool, reassign_pending: bool} */
    public function definition(): array
    {
        return [
            'steps' => array_map(self::step(...), $this->steps ?: [[
                'type' => $this->approver_type, 'employee_id' => $this->approver_employee_id, 'role_id' => $this->approver_role_id,
                'fallback_type' => $this->fallback_type, 'fallback_employee_id' => $this->fallback_employee_id, 'fallback_role_id' => $this->fallback_role_id,
            ]]),
            'cases' => array_map(fn (array $case) => ['steps' => array_map(self::step(...), $case['steps'])] + $case, $this->cases ?? []),
            'required' => $this->required, 'skip_duplicate' => $this->skip_duplicate, 'reassign_pending' => $this->reassign_pending ?? true,
        ];
    }

    /** One step with every key present, and ids only where the type needs them. */
    public static function step(array $step): array
    {
        $of = fn (string $prefix) => [
            $prefix.'type' => ($step[$prefix.'type'] ?? null) ?: null,
            $prefix.'employee_id' => ($step[$prefix.'type'] ?? null) === 'specific_employee' ? (int) ($step[$prefix.'employee_id'] ?? 0) ?: null : null,
            $prefix.'role_id' => ($step[$prefix.'type'] ?? null) === 'system_role' ? (int) ($step[$prefix.'role_id'] ?? 0) ?: null : null,
        ];

        return $of('') + $of('fallback_');
    }

    /** Make a definition the live one and keep it in the version history. */
    public function publish(array $definition, ?string $note = null): void
    {
        $first = self::step($definition['steps'][0]);
        $this->fill($definition + ['draft' => null, 'version' => $this->exists ? $this->version + 1 : 1,
            'approver_type' => $first['type'], 'approver_employee_id' => $first['employee_id'], 'approver_role_id' => $first['role_id'],
            'fallback_type' => $first['fallback_type'], 'fallback_employee_id' => $first['fallback_employee_id'], 'fallback_role_id' => $first['fallback_role_id']])->save();
        $this->versions()->create(['company_id' => $this->company_id, 'version' => $this->version, 'definition' => $definition, 'note' => $note, 'published_by' => auth()->id()]);
    }
}

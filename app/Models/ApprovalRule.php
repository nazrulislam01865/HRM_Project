<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The approval setup of one process (config/approvals.php; the key is in "workflow"): its mode, its levels, special cases
 * with levels of their own and its safeguards. The approver_* and fallback_* columns repeat the first level.
 */
class ApprovalRule extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'workflow', 'approver_type', 'approver_employee_id', 'approver_role_id',
        'fallback_type', 'fallback_employee_id', 'fallback_role_id', 'steps', 'cases', 'draft', 'version', 'mode', 'is_published', 'settings'];

    protected $attributes = ['version' => 1, 'mode' => 'approval', 'is_published' => true];

    protected function casts(): array
    {
        return ['steps' => 'array', 'cases' => 'array', 'draft' => 'array', 'version' => 'integer', 'is_published' => 'boolean', 'settings' => 'array'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ApprovalRuleVersion::class)->latest('version');
    }

    /** What a process ships with, until it is edited. */
    public static function shipped(int $companyId, string $process): self
    {
        $def = config("approvals.processes.$process");

        return new self(['company_id' => $companyId, 'workflow' => $process, 'steps' => $def['steps'], 'cases' => [], 'is_published' => ! ($def['draft'] ?? false)]);
    }

    /** @return array{steps: array<int, array>, cases: array<int, array>, settings: array<string, mixed>} */
    public function definition(): array
    {
        return self::clean(['steps' => $this->steps, 'cases' => $this->cases, 'settings' => $this->settings]);
    }

    /** A definition with every key present. */
    public static function clean(array $definition): array
    {
        return [
            'steps' => array_map(self::step(...), array_values($definition['steps'] ?? [])),
            'cases' => array_map(fn (array $case) => ['name' => $case['name'] ?? '', 'field' => $case['field'], 'value' => $case['value'], 'action' => $case['action'] ?? 'replace',
                'steps' => array_map(self::step(...), array_values($case['steps']))], array_values($definition['cases'] ?? [])),
            'settings' => array_intersect_key($definition['settings'] ?? [], config('approvals.settings')) + config('approvals.settings'),
        ];
    }

    /** One level with every key present, and ids only where the type needs them. */
    public static function step(array $step): array
    {
        $of = fn (string $prefix) => [
            $prefix.'type' => ($step[$prefix.'type'] ?? null) ?: null,
            $prefix.'employee_id' => ($step[$prefix.'type'] ?? null) === 'specific_employee' ? (int) ($step[$prefix.'employee_id'] ?? 0) ?: null : null,
            $prefix.'role_id' => ($step[$prefix.'type'] ?? null) === 'system_role' ? (int) ($step[$prefix.'role_id'] ?? 0) ?: null : null,
            $prefix.'group' => ($step[$prefix.'type'] ?? null) === 'group' ? ($step[$prefix.'group'] ?? null) ?: config('approvals.level.group') : null,
        ];

        return $of('') + $of('fallback_') + [
            'group_mode' => $step['group_mode'] ?? config('approvals.level.group_mode'),
            'hours' => max(1, (int) ($step['hours'] ?? config('approvals.level.hours'))),
            'escalate_to' => $step['escalate_to'] ?? config('approvals.level.escalate_to'),
        ];
    }

    /** Make a definition the live one and keep it in the version history. */
    public function publish(array $definition, ?string $note = null): void
    {
        $definition = self::clean($definition);
        $first = $definition['steps'][0];
        $this->fill($definition + ['draft' => null, 'is_published' => true, 'version' => $this->exists && $this->versions()->exists() ? $this->version + 1 : 1,
            'approver_type' => $first['type'], 'approver_employee_id' => $first['employee_id'], 'approver_role_id' => $first['role_id'],
            'fallback_type' => $first['fallback_type'], 'fallback_employee_id' => $first['fallback_employee_id'], 'fallback_role_id' => $first['fallback_role_id']])->save();
        $this->versions()->create(['company_id' => $this->company_id, 'version' => $this->version, 'definition' => $definition, 'note' => $note, 'published_by' => auth()->id()]);
    }

    /** Store a rule that is still the shipped one, so that its mode or draft can be kept. */
    public function keep(array $values): void
    {
        $this->fill($values + ['approver_type' => $this->steps[0]['type']])->save();
    }

    /** The definition in force today: one that starts later leaves the version before it in place. */
    public function inForce(): array
    {
        $live = $this->definition();
        if (! $live['settings']['from'] || $live['settings']['from'] <= today()->toDateString()) {
            return $live;
        }
        $before = $this->exists ? $this->versions()->get()->map(fn ($v) => self::clean($v->definition))
            ->first(fn ($d) => ! $d['settings']['from'] || $d['settings']['from'] <= today()->toDateString()) : null;

        return $before ?? self::shipped($this->company_id, $this->workflow)->definition();
    }
}

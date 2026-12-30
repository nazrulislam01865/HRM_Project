<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change to a role's settings (permissions, reach, name, guardrails), kept with its before and after. */
class RoleChange extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'role_id', 'status', 'before', 'after', 'reason', 'requested_by', 'decided_by', 'decided_at', 'decision_note', 'compensating'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'decided_at' => 'datetime', 'compensating' => 'boolean'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** A setting as text: on / off, or how much a custom selection holds. */
    public static function show(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'on' : 'off',
            is_array($value) => collect($value)->filter()->map(fn ($ids, $kind) => count($ids).' '.$kind)->implode(', ') ?: 'nothing selected',
            default => (string) $value,
        };
    }

    /** @return array{added: array, removed: array, scopes: array, fields: array} what the change does */
    public function diff(): array
    {
        $b = $this->before;
        $a = $this->after;
        $scopes = collect(($a['scopes'] ?? []) + ($b['scopes'] ?? []))->keys()
            ->filter(fn ($k) => ($a['scopes'][$k] ?? null) !== ($b['scopes'][$k] ?? null))
            ->mapWithKeys(fn ($k) => [$k => ['from' => $b['scopes'][$k] ?? null, 'to' => $a['scopes'][$k] ?? null]])->all();
        $fields = collect(['name', 'description', 'rank', 'is_active', 'protect_delete', 'custom_scope'])
            ->filter(fn ($k) => array_key_exists($k, $a) && ($a[$k] ?? null) !== ($b[$k] ?? null))
            ->mapWithKeys(fn ($k) => [$k => ['from' => $b[$k] ?? null, 'to' => $a[$k] ?? null]])->all();

        return [
            'added' => array_values(array_diff($a['permissions'] ?? [], $b['permissions'] ?? [])),
            'removed' => array_values(array_diff($b['permissions'] ?? [], $a['permissions'] ?? [])),
            'scopes' => $scopes,
            'fields' => $fields,
        ];
    }
}

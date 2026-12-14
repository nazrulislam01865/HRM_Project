<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Append-only record of who did what. Rows are never updated or deleted by the application. */
class AuditLog extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'actor_id', 'actor_name', 'event', 'record_type', 'record_label', 'changes', 'ip_address'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(string $event, ?string $recordType = null, ?string $recordLabel = null, array $changes = []): void
    {
        $user = auth()->user();
        if (! $user?->company_id) {
            return;
        }

        static::create([
            'company_id' => $user->company_id, 'actor_id' => $user->id, 'actor_name' => $user->name,
            'event' => $event, 'record_type' => $recordType, 'record_label' => $recordLabel,
            'changes' => $changes ?: null, 'ip_address' => request()->ip(),
        ]);
    }
}

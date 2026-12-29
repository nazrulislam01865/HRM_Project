<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use BelongsToCompany, GeneratesCode;

    protected $fillable = ['company_id', 'parent_id', 'code', 'name', 'description', 'location', 'head_id', 'backup_head_id', 'sync_approvals', 'is_active'];

    protected string $codePrefix = 'DEP';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sync_approvals' => 'boolean'];
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function employees(): HasMany
    {
        // Archived people still hold their place, so it cannot be deleted from under them.
        return $this->hasMany(Employee::class)->withoutGlobalScope('archived');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_id')->withoutGlobalScopes();
    }

    public function backupHead(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'backup_head_id')->withoutGlobalScopes();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Ids of every department below this one, used to stop a department becoming its own ancestor. */
    public function descendantIds(): array
    {
        $ids = [];
        $queue = [$this->id];
        while ($queue) {
            $children = static::withoutGlobalScopes()->whereIn('parent_id', $queue)->pluck('id')->all();
            $children = array_values(array_diff($children, $ids));
            $ids = array_merge($ids, $children);
            $queue = $children;
        }

        return $ids;
    }
}

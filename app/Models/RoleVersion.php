<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a role looked after one save. */
class RoleVersion extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'role_id', 'version', 'definition', 'created_by'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'version' => 'integer'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

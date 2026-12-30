<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A published state of an approval workflow, kept so it can be looked up and put back. */
class ApprovalRuleVersion extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'approval_rule_id', 'version', 'definition', 'note', 'published_by'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'version' => 'integer'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by')->withoutGlobalScopes();
    }
}

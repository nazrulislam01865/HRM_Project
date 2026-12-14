<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A copy of every email the system sends, so HR can confirm what went out and to whom. */
class SentEmail extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'to_address', 'subject', 'html', 'attachments', 'mailer', 'sent_at'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'sent_at' => 'datetime'];
    }
}

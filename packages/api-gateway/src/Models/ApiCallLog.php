<?php

namespace Itqan\ApiGateway\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One call to an outside API, or one retry of it (standard items 8, 22, 33).
 * No keys, and not the text that was sent: only what happened.
 */
class ApiCallLog extends Model
{
    public const UPDATED_AT = null;

    public const SUCCESS = 'success';

    public const RETRYING = 'retrying';

    public const FAILED = 'failed';

    public const BLOCKED = 'blocked';

    protected $fillable = [
        'integration_key',
        'operation',
        'correlation_id',
        'attempt',
        'outcome',
        'http_status',
        'error_category',
        'error_message',
        'duration_ms',
        'model',
        'input_tokens',
        'cached_input_tokens',
        'output_tokens',
        'cost_usd',
        'reference',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'decimal:6',
        ];
    }
}

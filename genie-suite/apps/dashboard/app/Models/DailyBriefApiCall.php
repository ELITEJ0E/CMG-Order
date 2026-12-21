<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One call to the AI Engine's /business-brief/generate, successful or not.
 */
class DailyBriefApiCall extends Model
{
    public const TRIGGER_MANUAL = 'manual';

    public const TRIGGER_SYNC = 'sync';

    protected $fillable = [
        'tenant_id',
        'trigger_type',
        'closing_date',
        'request_payload',
        'status_code',
        'success',
        'error_message',
        'response_payload',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'success' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function dailyBrief(): HasOne
    {
        return $this->hasOne(DailyBrief::class);
    }
}

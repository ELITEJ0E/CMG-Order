<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatbotApiCall extends Model
{
    protected $fillable = [
        'chatbot_chat_id',
        'trigger_type',
        'filters',
        'request_payload',
        'bearer_token',
        'status_code',
        'success',
        'error_message',
        'response_payload',
        'response_body',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'filters' => 'array',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'success' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(ChatbotChat::class, 'chatbot_chat_id', 'id');
    }
}

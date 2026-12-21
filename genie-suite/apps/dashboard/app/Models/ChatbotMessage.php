<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatbotMessage extends Model
{
    public const ROLE_USER = 'user';

    public const ROLE_ASSISTANT = 'assistant';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETE = 'complete';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'chatbot_chat_id',
        'role',
        'content',
        'attachment',
        'answer',
        'status',
        'error_message',
    ];

    protected $casts = [
        'attachment' => 'array',
        'answer' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(ChatbotChat::class, 'chatbot_chat_id', 'id');
    }
}

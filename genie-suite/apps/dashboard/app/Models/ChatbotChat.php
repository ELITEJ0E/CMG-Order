<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChatbotChat extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'browser_session_id',
        'status',
        'conversation_token',
        'filters',
        'ended_at',
    ];

    protected $casts = [
        'filters' => 'array',
        'ended_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatbotMessage::class, 'chatbot_chat_id', 'id');
    }

    /** The chat's first question: what History lists it by. */
    public function firstQuestion(): HasOne
    {
        return $this->hasOne(ChatbotMessage::class, 'chatbot_chat_id', 'id')
            ->ofMany(['id' => 'min'], fn ($query) => $query->where('role', ChatbotMessage::ROLE_USER));
    }

    public function apiCalls(): HasMany
    {
        return $this->hasMany(ChatbotApiCall::class, 'chatbot_chat_id', 'id');
    }
}

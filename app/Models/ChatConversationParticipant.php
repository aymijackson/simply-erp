<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatConversationParticipant extends Model
{
    protected $fillable = ['conversation_id', 'user_id', 'last_read_message_id', 'joined_at', 'typing_at'];

    protected $casts = [
        'joined_at' => 'datetime',
        'typing_at' => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

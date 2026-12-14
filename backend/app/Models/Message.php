<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $primaryKey = 'message_id';

    protected $fillable = ['sender_id', 'receiver_id', 'booking_id', 'content', 'sent_at', 'is_read'];

    protected $casts = [
        'sent_at' => 'datetime',
        'is_read' => 'boolean',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id', 'id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id', 'id');
    }

    public function toApiArray(): array
    {
        return [
            'message_id' => $this->message_id,
            'sender_id' => $this->sender_id,
            'receiver_id' => $this->receiver_id,
            'booking_id' => $this->booking_id,
            'content' => $this->content,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'is_read' => $this->is_read,
        ];
    }
}

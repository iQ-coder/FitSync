<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutComment extends Model
{
    protected $primaryKey = 'comment_id';

    protected $fillable = ['session_id', 'user_id', 'content'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApiArray(): array
    {
        return [
            'comment_id' => $this->comment_id,
            'user_id' => $this->user_id,
            'author' => $this->user?->name,
            'author_photo_url' => $this->user?->photoUrl(),
            'by_trainer' => $this->user?->role === User::ROLE_TRAINER,
            'content' => $this->content,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    protected $table = 'user_notifications';

    protected $primaryKey = 'notification_id';

    protected $fillable = ['user_id', 'title', 'message', 'type', 'link', 'is_read', 'delivery_status', 'pushed_at'];

    protected $hidden = ['pushed_at'];

    protected $casts = ['is_read' => 'boolean', 'pushed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}

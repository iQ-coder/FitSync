<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationDocument extends Model
{
    protected $primaryKey = 'document_id';

    protected $fillable = ['request_id', 'document_type', 'file_url', 'file_type', 'original_name', 'uploaded_at'];

    // The storage path is internal; documents are downloaded through an authorized endpoint.
    protected $hidden = ['file_url'];

    protected $casts = ['uploaded_at' => 'datetime'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(VerificationRequest::class, 'request_id', 'request_id');
    }
}

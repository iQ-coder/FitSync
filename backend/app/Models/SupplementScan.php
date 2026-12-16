<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplementScan extends Model
{
    protected $primaryKey = 'scan_id';

    protected $fillable = ['athlete_id', 'supplement_id', 'scanned_code', 'product_name', 'product_brand', 'scan_date', 'verification_result'];

    protected $casts = ['scan_date' => 'datetime'];

    public function supplement(): BelongsTo
    {
        return $this->belongsTo(Supplement::class, 'supplement_id', 'supplement_id');
    }
}

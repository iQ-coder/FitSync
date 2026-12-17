<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplement extends Model
{
    protected $primaryKey = 'supplement_id';

    protected $fillable = [
        'distributor_id', 'registered_by_user_id', 'name', 'brand', 'category',
        'batch_number', 'qr_code', 'barcode', 'expiry_date',
    ];

    protected $casts = ['expiry_date' => 'date:Y-m-d'];

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class, 'distributor_id', 'distributor_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(SupplementScan::class, 'supplement_id', 'supplement_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(SupplementPackage::class, 'supplement_id', 'supplement_id');
    }

    public function toApiArray(bool $withCode = false): array
    {
        $data = [
            'supplement_id' => $this->supplement_id,
            'name' => $this->name,
            'brand' => $this->brand,
            'category' => $this->category,
            'batch_number' => $this->batch_number,
            'expiry_date' => $this->expiry_date?->format('Y-m-d'),
            'distributor' => $this->distributor ? [
                'distributor_id' => $this->distributor->distributor_id,
                'name' => $this->distributor->name,
                'approval_status' => $this->distributor->approval_status,
            ] : null,
        ];

        if ($withCode) {
            $data['qr_code'] = $this->qr_code;
            $data['barcode'] = $this->barcode;
        }

        return $data;
    }
}

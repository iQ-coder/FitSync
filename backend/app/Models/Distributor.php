<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Distributor extends Model
{
    protected $primaryKey = 'distributor_id';

    protected $fillable = ['name', 'contact_info', 'approval_status'];

    public function supplements(): HasMany
    {
        return $this->hasMany(Supplement::class, 'distributor_id', 'distributor_id');
    }
}

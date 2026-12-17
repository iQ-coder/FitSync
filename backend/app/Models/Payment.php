<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Payment extends Model
{
    protected $primaryKey = 'payment_id';

    protected $fillable = [
        'athlete_id', 'booking_id', 'membership_id', 'confirmed_by_user_id', 'amount', 'refunded_amount', 'method',
        'status', 'transaction_id', 'card_last4', 'card_brand', 'payment_date', 'confirmed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'payment_date' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(GymMembership::class, 'membership_id', 'membership_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'payment_id', 'payment_id');
    }

    /** Payments where the provider received money and kept at least a part of it. */
    public function scopeEarned(Builder $query): Builder
    {
        return $query->whereIn('status', ['paid', 'partially_refunded']);
    }

    /** What the provider keeps of the payments in the query. */
    public static function earnedSum(Builder $query): float
    {
        return round((float) $query->earned()->sum(DB::raw('amount - refunded_amount')), 2);
    }

    /** The same for one payment. */
    public function keptAmount(): float
    {
        return in_array($this->status, ['paid', 'partially_refunded'], true) ? round($this->amount - $this->refunded_amount, 2) : 0.0;
    }

    public function description(): string
    {
        if ($this->membership_id) {
            $m = $this->membership;

            return match (true) {
                $m?->upgraded_from !== null => 'VIP upgrade - ',
                $m?->tier === 'vip' => 'VIP '.$m->membership_type.' membership - ',
                default => ucfirst((string) $m?->membership_type).' membership - ',
            }.$m?->gym?->name;
        }

        $b = $this->booking;

        return match ($b?->session_type) {
            'training' => 'Training session - '.$b->providerName(),
            'consultation' => 'Nutrition consultation - '.$b->providerName(),
            'gym_session' => 'Gym session - '.$b->providerName(),
            default => 'Payment',
        };
    }

    public function toApiArray(): array
    {
        return [
            'payment_id' => $this->payment_id,
            'booking_id' => $this->booking_id,
            'membership_id' => $this->membership_id,
            'description' => $this->description(),
            'amount' => (float) $this->amount,
            'refunded_amount' => (float) $this->refunded_amount,
            'currency' => config('fitsync.currency'),
            'method' => $this->method,
            'status' => $this->status,
            'transaction_id' => $this->transaction_id,
            'card_last4' => $this->card_last4,
            'card_brand' => $this->card_brand,
            'payment_date' => $this->payment_date?->toIso8601String(),
            'invoice' => $this->invoice ? [
                'invoice_id' => $this->invoice->invoice_id,
                'invoice_number' => $this->invoice->invoice_number,
                'amount' => (float) $this->invoice->amount,
                'issued_at' => $this->invoice->issued_at?->toIso8601String(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

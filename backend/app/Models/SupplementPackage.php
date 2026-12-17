<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One physical package with its own code. */
class SupplementPackage extends Model
{
    /** A wrong tap can be taken back for this long. */
    public const UNDO_HOURS = 24;

    protected $primaryKey = 'package_id';

    protected $fillable = ['supplement_id', 'code', 'claimed_by_athlete_id', 'claimed_at', 'warnings'];

    protected $casts = ['claimed_at' => 'datetime', 'warnings' => 'integer'];

    public function supplement(): BelongsTo
    {
        return $this->belongsTo(Supplement::class, 'supplement_id', 'supplement_id');
    }

    // claimed_at, not the athlete id, decides: the id is emptied when an account is removed.
    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    public function isClaimedBy(Athlete $athlete): bool
    {
        return $this->isClaimed() && $this->claimed_by_athlete_id === $athlete->athlete_id;
    }

    public static function newCode(): string
    {
        do {
            $code = 'FS-TUB-'.strtoupper(Str::random(16));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** What an athlete may know about it. Never who the owner is. */
    public function toScanArray(Athlete $athlete): array
    {
        $mine = $this->isClaimedBy($athlete);

        return [
            'code' => $this->code,
            'mine' => $mine,
            'claimed_at' => $this->claimed_at?->toIso8601String(),
            'can_claim' => ! $this->isClaimed(),
            'can_undo' => $mine && $this->claimed_at->gt(now()->subHours(self::UNDO_HOURS)),
            'other_checks' => SupplementScan::where('scanned_code', $this->code)->where('athlete_id', '!=', $athlete->athlete_id)
                ->distinct()->count('athlete_id'),
        ];
    }
}

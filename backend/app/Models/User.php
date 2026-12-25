<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ATHLETE = 'athlete';
    public const ROLE_TRAINER = 'trainer';
    public const ROLE_NUTRITIONIST = 'nutritionist';
    public const ROLE_GYM_OWNER = 'gym_owner';
    public const ROLE_ADMIN = 'admin';

    /** Roles a visitor may pick when registering (admins are created by seeding). */
    public const SELF_REGISTER_ROLES = [
        self::ROLE_ATHLETE,
        self::ROLE_TRAINER,
        self::ROLE_NUTRITIONIST,
        self::ROLE_GYM_OWNER,
    ];

    /** Roles that offer bookable sessions. */
    public const PROVIDER_ROLES = [
        self::ROLE_TRAINER,
        self::ROLE_NUTRITIONIST,
        self::ROLE_GYM_OWNER,
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function athlete(): HasOne
    {
        return $this->hasOne(Athlete::class, 'user_id', 'id');
    }

    public function trainer(): HasOne
    {
        return $this->hasOne(Trainer::class, 'user_id', 'id');
    }

    public function nutritionist(): HasOne
    {
        return $this->hasOne(Nutritionist::class, 'user_id', 'id');
    }

    public function gymOwner(): HasOne
    {
        return $this->hasOne(GymOwner::class, 'user_id', 'id');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'user_id', 'id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'user_id', 'id');
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** On the public demo site everybody shares these accounts, so nobody may lock the others out. */
    public function isSharedDemoAccount(): bool
    {
        return app()->environment('demo') && preg_match('/@(example|fitsync)\.test$/', (string) $this->email) === 1;
    }

    public function isProvider(): bool
    {
        return $this->hasRole(...self::PROVIDER_ROLES);
    }

    /** The trainer / nutritionist profile, if this user is one of them. */
    public function certifiableProfile(): Trainer|Nutritionist|null
    {
        return match ($this->role) {
            self::ROLE_TRAINER => $this->trainer,
            self::ROLE_NUTRITIONIST => $this->nutritionist,
            default => null,
        };
    }

    public function passwordExpired(): bool
    {
        $maxAge = (int) config('fitsync.password.max_age_days');

        if ($maxAge <= 0) {
            return false;
        }

        $changedAt = $this->password_changed_at ?? $this->created_at;

        return $changedAt !== null && $changedAt->lt(now()->subDays($maxAge));
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /** Public, safe representation used across the API. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'photo_url' => $this->photoUrl(),
        ];
    }
}

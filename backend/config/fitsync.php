<?php

return [
    // Wall-clock timezone of the platform (reminders, "today", reports).
    'timezone' => env('FITSYNC_TIMEZONE', 'Asia/Damascus'),

    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        // Two-factor login. Can be disabled for local demos only.
        'login_enabled' => env('FITSYNC_OTP_LOGIN', true),
        // When true, the OTP is echoed in the API response (local/testing only,
        // so the demo works without a mail/SMS server). Never enabled in production.
        'expose_in_response' => env('FITSYNC_OTP_EXPOSE', false),
    ],

    'password' => [
        // Users must change their password after this many days.
        'max_age_days' => (int) env('FITSYNC_PASSWORD_MAX_AGE_DAYS', 180),
    ],

    'verification' => [
        // First submission + one corrected re-upload (use case 3).
        'max_attempts' => 2,
        'max_file_kb' => 10240,
    ],

    'check_in' => [
        // The member QR code rotates every N seconds (use case 4).
        'window_seconds' => 30,
    ],

    'video' => [
        // Rooms are created on this Jitsi Meet server (free, no API key).
        'base_url' => env('FITSYNC_VIDEO_BASE_URL', 'https://meet.jit.si'),
        // Users may join this many minutes before the scheduled start.
        'early_join_minutes' => 10,
    ],

    'membership_months' => [
        'monthly' => 1,
        'quarterly' => 3,
        'yearly' => 12,
    ],

    // Currency label shown in invoices.
    'currency' => env('FITSYNC_CURRENCY', 'SYP'),
];

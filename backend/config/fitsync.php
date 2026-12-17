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

    // Card payments, when the athlete cancels. If the provider cancels, everything goes back.
    'cancellation' => [
        'free_hours' => (int) env('FITSYNC_FREE_CANCEL_HOURS', 12),
        'late_refund_percent' => (int) env('FITSYNC_LATE_REFUND_PERCENT', 50),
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

    // "Gyms near me": real gyms come from OpenStreetMap through the free
    // Overpass API (no key). Results are cached per area to stay polite.
    'places' => [
        // Main source: Nominatim (fast). Its policy: max 1 request/second and a
        // User-Agent; results are cached, so a class project stays far below that.
        'nominatim_url' => env('FITSYNC_NOMINATIM_URL', 'https://nominatim.openstreetmap.org/search'),
        // Backup source. Public Overpass servers are often busy: each is tried in turn.
        'overpass_urls' => array_values(array_filter(array_map('trim', explode(',', env(
            'FITSYNC_OVERPASS_URLS',
            'https://overpass-api.de/api/interpreter,https://overpass.private.coffee/api/interpreter'
        ))))),
        'max_radius_km' => 25,
        'cache_minutes' => 360,
        // Per request; keeps the whole search under ~25 s even when every server is busy.
        'timeout_seconds' => 8,
    ],

    // Supplement barcodes: free public product databases, no key needed.
    'products' => [
        'open_food_facts_url' => env('FITSYNC_OPEN_FOOD_FACTS_URL', 'https://world.openfoodfacts.org/api/v2/product'),
        'pictures_url' => env('FITSYNC_PRODUCT_PICTURES_URL', 'https://openfoodfacts-images.s3.eu-west-3.amazonaws.com/data'),
        'dsld_url' => env('FITSYNC_DSLD_URL', 'https://api.ods.od.nih.gov/dsld/v9/search-filter'),
        'timeout_seconds' => 18, // both are asked at the same time
    ],

    // Web Push. Contact for the push services (https://... or mailto:...); empty = APP_URL.
    'push' => [
        'contact' => env('FITSYNC_PUSH_CONTACT'),
    ],

    'membership_months' => [
        'monthly' => 1,
        'quarterly' => 3,
        'yearly' => 12,
    ],

    // Currency label shown in invoices.
    'currency' => env('FITSYNC_CURRENCY', 'SYP'),
];

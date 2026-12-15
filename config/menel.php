<?php

return [
    'bbox' => [
        'min_lat' => 51.15,
        'max_lat' => 51.26,
        'min_lng' => 16.05,
        'max_lng' => 16.28,
    ],

    'map_marker_limit' => 500,

    'heatmap_point_limit' => 5000,

    'comments_per_page' => 15,

    'staff_reports_per_page' => 25,

    'stats_cache_ttl' => 10 * 60,

    'admin_users_per_page' => 15,

    'admin_categories_per_page' => 15,

    'audit_logs_per_page' => 15,

    'my_reports_per_page' => 15,

    'notifications_per_page' => 15,

    'nearby' => [
        'default_radius_m' => 100,
        'max_radius_m' => 500,
        'limit' => 5,
    ],

    'photos' => [
        'max_per_report' => 3,
        'max_size_kb' => 5 * 1024,
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'jpeg_quality' => 85,
    ],

    'seed_admin' => [
        'email' => env('SEED_ADMIN_EMAIL', 'admin@menel.local'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    'seed_demo' => [
        'password' => env('SEED_DEMO_PASSWORD'),
    ],

    'login_attempts_per_minute' => 5,

    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'google_frontend_callback_path' => '/auth/google/callback',

    'password_reset_path' => '/reset-password',

    'municipal_alert_email' => env('MUNICIPAL_ALERT_EMAIL'),

    'report_path' => '/reports/{id}',
    'password_reset_attempts_per_minute' => 5,
];

<?php

return [
    /*
     * Bounding box of Legnica (WGS 84 / SRID 4326). Reports must lie inside it.
     * Used for validation, factories and seeders.
     */
    'bbox' => [
        'min_lat' => 51.15,
        'max_lat' => 51.26,
        'min_lng' => 16.05,
        'max_lng' => 16.28,
    ],

    /*
     * Maximum number of markers returned by GET /api/v1/reports (map, not paginated).
     */
    'map_marker_limit' => 500,

    /*
     * Maximum number of points returned by GET /api/v1/admin/stats/heatmap (not paginated).
     */
    'heatmap_point_limit' => 5000,

    /*
     * Page size of the public comment list (GET /api/v1/reports/{report}/comments).
     */
    'comments_per_page' => 15,

    /*
     * Page size of the staff report list (GET /api/v1/staff/reports).
     */
    'staff_reports_per_page' => 25,

    /*
     * Public statistics (GET /api/v1/stats) are cached per period for this many seconds.
     */
    'stats_cache_ttl' => 10 * 60,

    /*
     * Page size of the admin user list (GET /api/v1/admin/users).
     */
    'admin_users_per_page' => 15,

    /*
     * Page size of the admin category list (GET /api/v1/admin/categories).
     */
    'admin_categories_per_page' => 15,

    /*
     * Page size of the audit log (GET /api/v1/admin/audit-logs).
     */
    'audit_logs_per_page' => 15,

    /*
     * Page size of the signed-in user's own report list (GET /api/v1/me/reports).
     */
    'my_reports_per_page' => 15,

    /*
     * Page size of the signed-in user's notification list (GET /api/v1/me/notifications).
     */
    'notifications_per_page' => 15,

    /*
     * Possible duplicates (GET /api/v1/reports/nearby): open reports of the same category
     * within `radius` metres of the new report's location.
     */
    'nearby' => [
        'default_radius_m' => 100,
        'max_radius_m' => 500,
        'limit' => 5,
    ],

    /*
     * Report photos (POST /api/v1/reports, `photos[]`). Every upload is re-encoded to JPEG
     * (strips EXIF incl. GPS) and stored on the `public` disk under reports/{report_id}/.
     */
    'photos' => [
        'max_per_report' => 3,
        'max_size_kb' => 5 * 1024,
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'jpeg_quality' => 85,
    ],

    /*
     * Test admin created by AdminSeeder. Set SEED_ADMIN_PASSWORD outside local/testing;
     * without it the seeder falls back to "password" only on local/testing and skips elsewhere.
     */
    'seed_admin' => [
        'email' => env('SEED_ADMIN_EMAIL', 'admin@menel.local'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    /*
     * Demo officers and residents created by DemoSeeder (B070). One shared password, kept in a private
     * note (never in the repo); without it the seeder falls back to "password" only on local/testing
     * and skips elsewhere. The demo admin is AdminSeeder's account (SEED_ADMIN_*).
     */
    'seed_demo' => [
        'password' => env('SEED_DEMO_PASSWORD'),
    ],

    /*
     * Login rate limit (POST /api/v1/auth/login), per e-mail + IP.
     */
    'login_attempts_per_minute' => 5,

    /*
     * SPA page the Google sign-in callback redirects to, with `?status=success`
     * or `?status=error&reason=<code>` (see GoogleAuthController).
     */
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'google_frontend_callback_path' => '/auth/google/callback',

    /*
     * SPA page linked from the password reset e-mail (`?token=...&email=...`), and the rate limit
     * of POST /api/v1/auth/forgot-password and /reset-password, per IP.
     */
    'password_reset_path' => '/reset-password',

    /*
     * Mailbox of the city office that gets an e-mail about every new report (B053). Use a test
     * mailbox only (locally Mailpit catches everything); empty = no new-report alerts.
     */
    'municipal_alert_email' => env('MUNICIPAL_ALERT_EMAIL'),

    /*
     * SPA page with the report details, linked from status-change notifications ({id} = report ID).
     */
    'report_path' => '/reports/{id}',
    'password_reset_attempts_per_minute' => 5,
];

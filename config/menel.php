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
];

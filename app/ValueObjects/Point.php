<?php

namespace App\ValueObjects;

use InvalidArgumentException;

/**
 * A WGS 84 (SRID 4326) coordinate. Always constructed as (lat, lng).
 */
final readonly class Point
{
    public function __construct(
        public float $lat,
        public float $lng,
    ) {
        if ($lat < -90.0 || $lat > 90.0) {
            throw new InvalidArgumentException("Latitude must be between -90 and 90, got {$lat}.");
        }

        if ($lng < -180.0 || $lng > 180.0) {
            throw new InvalidArgumentException("Longitude must be between -180 and 180, got {$lng}.");
        }
    }

    /**
     * WKT in longitude-latitude order; use only with ST_GeomFromText(?, 4326, 'axis-order=long-lat').
     */
    public function toWkt(): string
    {
        return sprintf('POINT(%.7F %.7F)', $this->lng, $this->lat);
    }
}

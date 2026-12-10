<?php

namespace App\Casts;

use App\ValueObjects\Point;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Maps a MySQL `POINT SRID 4326` column to a Point value object.
 *
 * MySQL's internal geometry format is: SRID (uint32 LE) + WKB. For SRID 4326 the
 * stored WKB point is X = longitude, Y = latitude (unlike ST_AsBinary(), which uses
 * the SRS lat-long order). Encoding/decoding it here avoids raw SQL in model code.
 *
 * @implements CastsAttributes<Point, mixed>
 */
class PointCast implements CastsAttributes
{
    private const SRID = 4326;

    private const WKB_LITTLE_ENDIAN = 1;

    private const WKB_POINT = 1;

    /** SRID (4) + byte order (1) + type (4) + X (8) + Y (8). */
    private const LENGTH = 25;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Point
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || strlen($value) !== self::LENGTH) {
            throw new InvalidArgumentException("Attribute [{$key}] is not a MySQL POINT value.");
        }

        /** @var array{srid: int, order: int, type: int, lng: float, lat: float} $data */
        $data = unpack('Vsrid/Corder/Vtype/elng/elat', $value);

        if ($data['srid'] !== self::SRID || $data['order'] !== self::WKB_LITTLE_ENDIAN || $data['type'] !== self::WKB_POINT) {
            throw new InvalidArgumentException("Attribute [{$key}] must be a little-endian POINT with SRID 4326.");
        }

        return new Point($data['lat'], $data['lng']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof Point) {
            throw new InvalidArgumentException("Attribute [{$key}] must be an instance of ".Point::class.'.');
        }

        return pack('VCVee', self::SRID, self::WKB_LITTLE_ENDIAN, self::WKB_POINT, $value->lng, $value->lat);
    }
}

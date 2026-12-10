<?php

namespace Tests\Unit\Casts;

use App\Casts\PointCast;
use App\Models\Report;
use App\ValueObjects\Point;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PointCastTest extends TestCase
{
    public function test_point_round_trips_through_the_cast(): void
    {
        $cast = new PointCast;
        $point = new Point(51.2101234, 16.1612345);

        $stored = $cast->set(new Report, 'location', $point, []);
        $restored = $cast->get(new Report, 'location', $stored, []);

        $this->assertInstanceOf(Point::class, $restored);
        $this->assertSame(51.2101234, $restored->lat);
        $this->assertSame(16.1612345, $restored->lng);
    }

    public function test_encodes_mysql_internal_format_with_longitude_first(): void
    {
        // Bytes produced by MySQL 8.4 for:
        // ST_GeomFromText('POINT(16.1612345 51.2101234)', 4326, 'axis-order=long-lat')
        $mysql = hex2bin('E61000000101000000A67C08AA46293040EA8FD552E59A4940');

        $this->assertSame($mysql, (new PointCast)->set(new Report, 'location', new Point(51.2101234, 16.1612345), []));
    }

    public function test_null_stays_null(): void
    {
        $cast = new PointCast;

        $this->assertNull($cast->set(new Report, 'location', null, []));
        $this->assertNull($cast->get(new Report, 'location', null, []));
    }

    public function test_rejects_non_point_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PointCast)->set(new Report, 'location', [51.2, 16.1], []);
    }

    public function test_rejects_a_point_with_another_srid(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $srid0 = pack('VCVee', 0, 1, 1, 16.16, 51.21);
        (new PointCast)->get(new Report, 'location', $srid0, []);
    }

    public function test_point_validates_coordinate_ranges(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Point(91.0, 16.0);
    }

    public function test_point_wkt_is_longitude_latitude(): void
    {
        $this->assertSame('POINT(16.1612345 51.2101234)', (new Point(51.2101234, 16.1612345))->toWkt());
    }
}

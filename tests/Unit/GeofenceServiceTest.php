<?php

namespace Tests\Unit;

use App\Services\GeofenceService;
use PHPUnit\Framework\TestCase;

class GeofenceServiceTest extends TestCase
{
    public function test_haversine_distance_is_zero_for_identical_coordinates(): void
    {
        $service = new GeofenceService;

        $distance = $service->calculateDistanceMeters(-6.18648600, 106.82299500, -6.18648600, 106.82299500);

        $this->assertSame(0, $distance);
    }

    public function test_haversine_distance_matches_expected_meters_for_short_and_long_distances(): void
    {
        $service = new GeofenceService;

        // ~0.001 degree latitude ≈ 111 meters
        $shortDistance = $service->calculateDistanceMeters(-6.18648600, 106.82299500, -6.18748600, 106.82299500);
        $this->assertGreaterThanOrEqual(108, $shortDistance);
        $this->assertLessThanOrEqual(114, $shortDistance);

        // Jakarta HQ to Bandung Branch ≈ 117 km
        $longDistance = $service->calculateDistanceMeters(-6.18648600, 106.82299500, -6.89034200, 107.61314400);
        $this->assertGreaterThanOrEqual(115000, $longDistance);
        $this->assertLessThanOrEqual(120000, $longDistance);
    }
}

<?php

namespace App\Services;

use App\Models\OfficeLocation;
use App\Models\User;

class GeofenceService
{
    private const float EARTH_RADIUS_METERS = 6371000.0;

    /**
     * Calculate great-circle distance between two coordinates in meters using the Haversine formula.
     */
    public function calculateDistanceMeters(
        float $fromLat,
        float $fromLng,
        float $toLat,
        float $toLng
    ): int {
        $latFromRad = deg2rad($fromLat);
        $latToRad = deg2rad($toLat);
        $deltaLatRad = deg2rad($toLat - $fromLat);
        $deltaLngRad = deg2rad($toLng - $fromLng);

        $a = sin($deltaLatRad / 2) ** 2
            + cos($latFromRad) * cos($latToRad) * sin($deltaLngRad / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return (int) round(self::EARTH_RADIUS_METERS * $c);
    }

    /**
     * Evaluate whether a user is within an office geofence or permitted via flexible location.
     *
     * @return array{distance_meters: int, radius_meters: int, within_radius: bool, allowed: bool}
     */
    public function evaluate(User $user, OfficeLocation $office, float $latitude, float $longitude): array
    {
        $distanceMeters = $this->calculateDistanceMeters(
            $latitude,
            $longitude,
            (float) $office->latitude,
            (float) $office->longitude
        );

        $withinRadius = $distanceMeters <= $office->radius_meters;

        return [
            'distance_meters' => $distanceMeters,
            'radius_meters' => $office->radius_meters,
            'within_radius' => $withinRadius,
            'allowed' => $withinRadius || $user->is_flexible_location,
        ];
    }
}

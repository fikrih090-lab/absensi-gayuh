<?php

namespace App\Services;

use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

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

    /**
     * Evaluate GPS coordinates against 1 or more allowed office geofence locations.
     * Selects the closest location within radius when available, otherwise the closest allowed location overall.
     *
     * @param  Collection<int, OfficeLocation>  $offices
     * @return array{
     *     office: OfficeLocation,
     *     distance_meters: int,
     *     radius_meters: int,
     *     within_radius: bool,
     *     allowed: bool,
     *     candidates: list<array{office: OfficeLocation, distance_meters: int, radius_meters: int, within_radius: bool}>
     * }
     */
    public function evaluateMultiple(User $user, Collection $offices, float $latitude, float $longitude): array
    {
        if ($offices->isEmpty()) {
            throw new InvalidArgumentException('Minimal satu lokasi kantor harus diberikan untuk evaluasi geofence.');
        }

        $candidates = [];
        foreach ($offices as $office) {
            $single = $this->evaluate($user, $office, $latitude, $longitude);
            $candidates[] = [
                'office' => $office,
                'distance_meters' => $single['distance_meters'],
                'radius_meters' => $single['radius_meters'],
                'within_radius' => $single['within_radius'],
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['within_radius'] !== $b['within_radius']) {
                return $a['within_radius'] ? -1 : 1;
            }

            return $a['distance_meters'] <=> $b['distance_meters'];
        });

        $best = $candidates[0];

        return [
            'office' => $best['office'],
            'distance_meters' => $best['distance_meters'],
            'radius_meters' => $best['radius_meters'],
            'within_radius' => $best['within_radius'],
            'allowed' => $best['within_radius'] || $user->is_flexible_location,
            'candidates' => $candidates,
        ];
    }
}

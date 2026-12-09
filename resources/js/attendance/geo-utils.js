const EARTH_RADIUS_METERS = 6371000;

export const MAX_GPS_ACCURACY_METERS = 100;

function toRad(degrees) {
    return (degrees * Math.PI) / 180;
}

export function haversineDistanceMeters(lat1, lng1, lat2, lng2) {
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));

    return Math.round(EARTH_RADIUS_METERS * c);
}

export function evaluateOfficeLocations(offices, fallbackOffice, lat, lng) {
    if (Array.isArray(offices) && offices.length > 0) {
        const evaluations = offices.map((loc) => {
            const dist = haversineDistanceMeters(
                lat,
                lng,
                Number(loc.latitude),
                Number(loc.longitude)
            );
            return {
                ...loc,
                distanceMeters: dist,
                withinRadius: dist <= Number(loc.radiusMeters),
            };
        });

        const sorted = [...evaluations].sort((a, b) => {
            if (a.withinRadius !== b.withinRadius) {
                return a.withinRadius ? -1 : 1;
            }
            return a.distanceMeters - b.distanceMeters;
        });

        return {
            evaluations,
            nearestOffice: sorted[0],
            distanceMeters: sorted[0].distanceMeters,
        };
    }

    if (fallbackOffice) {
        return {
            evaluations: [],
            nearestOffice: fallbackOffice,
            distanceMeters: haversineDistanceMeters(
                lat,
                lng,
                Number(fallbackOffice.latitude),
                Number(fallbackOffice.longitude)
            ),
        };
    }

    return {
        evaluations: [],
        nearestOffice: fallbackOffice,
        distanceMeters: null,
    };
}

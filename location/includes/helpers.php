<?php

if (!function_exists('mhnz_fetch_latest_location_boundary')) {
    function mhnz_fetch_latest_location_boundary(PDO $pdo, int $locationId): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT *
             FROM locations_boundaries
             WHERE location_id = ?
             ORDER BY updated_at DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([$locationId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_fetch_location_with_latest_boundary')) {
    function mhnz_fetch_location_with_latest_boundary(PDO $pdo, int $locationId): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT
                l.*,
                lb.id AS boundary_id,
                lb.polygon_json,
                lb.geojson,
                lb.area_sqkm,
                lb.perimeter_km,
                lb.updated_at AS boundary_updated_at
             FROM locations l
             LEFT JOIN locations_boundaries lb
               ON lb.id = (
                    SELECT lb2.id
                    FROM locations_boundaries lb2
                    WHERE lb2.location_id = l.location_id
                    ORDER BY lb2.updated_at DESC, lb2.id DESC
                    LIMIT 1
               )
             WHERE l.location_id = ?
             LIMIT 1"
        );
        $stmt->execute([$locationId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('mhnz_is_valid_polygon_points')) {
    function mhnz_is_valid_polygon_points($polygon): bool
    {
        if (!is_array($polygon) || count($polygon) < 3) {
            return false;
        }

        foreach ($polygon as $point) {
            if (!is_array($point) || !isset($point['lat'], $point['lng'])) {
                return false;
            }

            if (!is_numeric($point['lat']) || !is_numeric($point['lng'])) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('mhnz_calculate_polygon_center')) {
    function mhnz_calculate_polygon_center(array $polygon): array
    {
        $latSum = 0.0;
        $lngSum = 0.0;
        $count = count($polygon);

        foreach ($polygon as $point) {
            $latSum += (float) $point['lat'];
            $lngSum += (float) $point['lng'];
        }

        if ($count === 0) {
            return ['lat' => null, 'lng' => null];
        }

        return [
            'lat' => $latSum / $count,
            'lng' => $lngSum / $count,
        ];
    }
}

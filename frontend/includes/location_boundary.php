<?php

require_once __DIR__ . '/../../location/includes/helpers.php';

if (!defined('MHNZ_GEOCODER_USER_AGENT')) {
    define('MHNZ_GEOCODER_USER_AGENT', 'MahinzoApp/1.0 (+https://mahinzo.com)');
}

if (!function_exists('mhnz_calculate_distance_km')) {
    function mhnz_calculate_distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }
}

if (!function_exists('mhnz_delivery_point_in_polygon')) {
    function mhnz_delivery_point_in_polygon(float $lat, float $lng, array $polygon): bool
    {
        $inside = false;
        $vertices = count($polygon);

        for ($i = 0, $j = $vertices - 1; $i < $vertices; $j = $i++) {
            $xi = (float) ($polygon[$i]['lat'] ?? 0);
            $yi = (float) ($polygon[$i]['lng'] ?? 0);
            $xj = (float) ($polygon[$j]['lat'] ?? 0);
            $yj = (float) ($polygon[$j]['lng'] ?? 0);

            $intersect = (($yi > $lng) !== ($yj > $lng))
                && ($lat < ($xj - $xi) * ($lng - $yi) / (($yj - $yi) ?: 0.0000001) + $xi);

            if ($intersect) {
                $inside = !$inside;
            }
        }

        return $inside;
    }
}

if (!function_exists('mhnz_validate_coordinate_range')) {
    function mhnz_validate_coordinate_range(?float $lat, ?float $lng): bool
    {
        if ($lat === null || $lng === null) {
            return false;
        }

        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
    }
}

if (!function_exists('mhnz_unique_address_parts')) {
    function mhnz_unique_address_parts(array $parts): array
    {
        $unique = [];
        $seen = [];

        foreach ($parts as $part) {
            $part = trim(preg_replace('/\s+/', ' ', (string) $part) ?? '');
            if ($part === '') {
                continue;
            }

            $key = strtolower($part);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $unique[] = $part;
        }

        return $unique;
    }
}

if (!function_exists('mhnz_address_component')) {
    function mhnz_address_component(array $address, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($address[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

if (!function_exists('mhnz_geocode_result_to_address_payload')) {
    function mhnz_geocode_result_to_address_payload(array $item): array
    {
        $address = is_array($item['address'] ?? null) ? $item['address'] : [];
        $displayName = trim((string) ($item['display_name'] ?? $item['displayName'] ?? ''));
        $latitude = isset($item['lat']) ? (float) $item['lat'] : (isset($item['latitude']) ? (float) $item['latitude'] : null);
        $longitude = isset($item['lon']) ? (float) $item['lon'] : (isset($item['lng']) ? (float) $item['lng'] : (isset($item['longitude']) ? (float) $item['longitude'] : null));

        $locationName = mhnz_address_component($address, [
            'suburb',
            'neighbourhood',
            'quarter',
            'hamlet',
            'city',
            'town',
            'village',
            'county',
            'state_district',
        ]);

        if ($locationName === '' && $displayName !== '') {
            $locationName = trim((string) preg_split('/,/', $displayName)[0]);
        }

        $flatFloor = mhnz_address_component($address, [
            'house_number',
            'unit',
            'level',
        ]);

        $buildingName = mhnz_address_component($address, [
            'building',
            'house_name',
            'apartment',
        ]);

        $streetAddress = implode(', ', mhnz_unique_address_parts([
            $address['house_number'] ?? '',
            $address['house_name'] ?? '',
            $address['building'] ?? '',
            $address['road'] ?? '',
            $address['pedestrian'] ?? '',
            $address['residential'] ?? '',
            $address['suburb'] ?? '',
            $address['neighbourhood'] ?? '',
        ]));

        if ($streetAddress === '') {
            $streetAddress = implode(', ', mhnz_unique_address_parts([
                $address['road'] ?? '',
                $address['pedestrian'] ?? '',
                $address['residential'] ?? '',
                $address['suburb'] ?? '',
                $address['neighbourhood'] ?? '',
                $locationName,
            ]));
        }

        $fullAddress = implode(', ', mhnz_unique_address_parts([
            $address['house_number'] ?? '',
            $address['house_name'] ?? '',
            $address['building'] ?? '',
            $address['road'] ?? '',
            $address['pedestrian'] ?? '',
            $address['residential'] ?? '',
            $address['suburb'] ?? '',
            $address['neighbourhood'] ?? '',
            $address['quarter'] ?? '',
            $address['hamlet'] ?? '',
            $address['city'] ?? '',
            $address['town'] ?? '',
            $address['village'] ?? '',
            $address['state_district'] ?? '',
            $address['county'] ?? '',
            $address['state'] ?? '',
            $address['postcode'] ?? '',
        ]));

        return [
            'display_name' => $displayName !== '' ? $displayName : $fullAddress,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_name' => $locationName,
            'flat_floor' => $flatFloor,
            'building_name' => $buildingName,
            'street_address' => $streetAddress !== '' ? $streetAddress : $fullAddress,
            'area' => mhnz_address_component($address, ['suburb', 'neighbourhood', 'quarter', 'hamlet']),
            'city' => mhnz_address_component($address, ['city', 'town', 'village', 'state_district', 'county']),
            'state' => mhnz_address_component($address, ['state']),
            'pincode' => preg_replace('/\D+/', '', (string) ($address['postcode'] ?? '')) ?? '',
            'landmark' => mhnz_address_component($address, [
                'building',
                'amenity',
                'shop',
                'office',
                'tourism',
                'leisure',
                'mall',
                'house_name',
                'apartment',
            ]),
            'address' => $address,
        ];
    }
}

if (!function_exists('mhnz_http_json_get')) {
    function mhnz_http_json_get(string $url, array $headers = [], int $timeoutSeconds = 10): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_USERAGENT, MHNZ_GEOCODER_USER_AGENT);

        if ($headers !== []) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $curlError !== '') {
            throw new RuntimeException('Request failed: ' . ($curlError !== '' ? $curlError : 'unknown network error'));
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException('Request failed with status ' . $httpCode);
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid geocoding response');
        }

        return $decoded;
    }
}

if (!function_exists('mhnz_geocode_search_candidates')) {
    function mhnz_geocode_search_candidates(string $query, int $limit = 5): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $limit = max(1, min($limit, 6));
        $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&countrycodes=in&limit='
            . $limit
            . '&q='
            . rawurlencode($query);

        $results = mhnz_http_json_get($url, [
            'Accept-Language: en',
        ]);

        $candidates = [];
        foreach ($results as $item) {
            if (!is_array($item)) {
                continue;
            }

            $candidate = mhnz_geocode_result_to_address_payload($item);
            if (!mhnz_validate_coordinate_range($candidate['latitude'], $candidate['longitude'])) {
                continue;
            }

            $candidates[] = $candidate;
        }

        return $candidates;
    }
}

if (!function_exists('mhnz_reverse_geocode_coordinates')) {
    function mhnz_reverse_geocode_coordinates(float $lat, float $lng): array
    {
        if (!mhnz_validate_coordinate_range($lat, $lng)) {
            throw new RuntimeException('Invalid coordinates');
        }

        $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=18&lat='
            . rawurlencode((string) $lat)
            . '&lon='
            . rawurlencode((string) $lng);

        $result = mhnz_http_json_get($url, [
            'Accept-Language: en',
        ]);

        $payload = mhnz_geocode_result_to_address_payload($result);
        if (!mhnz_validate_coordinate_range($payload['latitude'], $payload['longitude'])) {
            $payload['latitude'] = $lat;
            $payload['longitude'] = $lng;
        }

        return $payload;
    }
}

if (!function_exists('mhnz_load_active_service_locations')) {
    function mhnz_load_active_service_locations(PDO $pdo): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        $stmt = $pdo->query("
            SELECT
                l.location_id,
                l.location_name,
                l.location_type,
                l.geo_lat,
                l.geo_lng,
                l.delivery_radius_km,
                l.polygon_center_lat,
                l.polygon_center_lng,
                lb.polygon_json
            FROM locations l
            LEFT JOIN locations_boundaries lb
              ON lb.id = (
                    SELECT lb2.id
                    FROM locations_boundaries lb2
                    WHERE lb2.location_id = l.location_id
                    ORDER BY lb2.updated_at DESC, lb2.id DESC
                    LIMIT 1
               )
            WHERE l.status = 1
              AND l.location_name != 'Mahinzo'
            ORDER BY l.location_id
        ");

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $polygon = json_decode((string) ($row['polygon_json'] ?? ''), true);
            $rows[] = [
                'location_id' => (int) ($row['location_id'] ?? 0),
                'location_name' => trim((string) ($row['location_name'] ?? '')),
                'location_type' => trim((string) ($row['location_type'] ?? '')),
                'geo_lat' => ($row['geo_lat'] ?? null) !== null ? (float) $row['geo_lat'] : null,
                'geo_lng' => ($row['geo_lng'] ?? null) !== null ? (float) $row['geo_lng'] : null,
                'delivery_radius_km' => ($row['delivery_radius_km'] ?? null) !== null ? (float) $row['delivery_radius_km'] : null,
                'polygon_center_lat' => ($row['polygon_center_lat'] ?? null) !== null ? (float) $row['polygon_center_lat'] : null,
                'polygon_center_lng' => ($row['polygon_center_lng'] ?? null) !== null ? (float) $row['polygon_center_lng'] : null,
                'polygon_points' => mhnz_is_valid_polygon_points($polygon) ? $polygon : null,
            ];
        }

        $cache = $rows;

        return $cache;
    }
}

if (!function_exists('mhnz_pick_location_center')) {
    function mhnz_pick_location_center(array $location): array
    {
        $centerLat = $location['polygon_center_lat'] ?? null;
        $centerLng = $location['polygon_center_lng'] ?? null;

        if ($centerLat === null || $centerLng === null) {
            $centerLat = $location['geo_lat'] ?? null;
            $centerLng = $location['geo_lng'] ?? null;
        }

        return [
            'lat' => $centerLat !== null ? (float) $centerLat : null,
            'lng' => $centerLng !== null ? (float) $centerLng : null,
        ];
    }
}

if (!function_exists('mhnz_build_location_match_payload')) {
    function mhnz_build_location_match_payload(?array $match, float $distanceKm, string $method): array
    {
        if (!$match) {
            return [];
        }

        return [
            'location_id' => (int) ($match['location_id'] ?? 0),
            'location_name' => (string) ($match['location_name'] ?? ''),
            'location_type' => (string) ($match['location_type'] ?? ''),
            'distance_km' => round($distanceKm, 2),
            'check_method' => $method,
        ];
    }
}

if (!function_exists('mhnz_match_service_location_by_coordinates')) {
    function mhnz_match_service_location_by_coordinates(PDO $pdo, float $lat, float $lng): array
    {
        if (!mhnz_validate_coordinate_range($lat, $lng)) {
            return [
                'available' => false,
                'message' => 'Invalid coordinates',
                'location_id' => null,
                'location_name' => null,
                'location_type' => null,
                'distance_km' => null,
                'check_method' => null,
                'nearest_location' => null,
                'nearest_distance_km' => null,
            ];
        }

        $locations = mhnz_load_active_service_locations($pdo);
        if ($locations === []) {
            return [
                'available' => false,
                'message' => 'No active delivery locations configured',
                'location_id' => null,
                'location_name' => null,
                'location_type' => null,
                'distance_km' => null,
                'check_method' => null,
                'nearest_location' => null,
                'nearest_distance_km' => null,
            ];
        }

        $bestMatch = null;
        $bestDistance = PHP_FLOAT_MAX;
        $matchMethod = null;
        $nearestLocation = null;
        $nearestDistance = PHP_FLOAT_MAX;

        foreach ($locations as $location) {
            $center = mhnz_pick_location_center($location);
            if (mhnz_validate_coordinate_range($center['lat'], $center['lng'])) {
                $distance = mhnz_calculate_distance_km($lat, $lng, (float) $center['lat'], (float) $center['lng']);
                if ($distance < $nearestDistance) {
                    $nearestDistance = $distance;
                    $nearestLocation = $location;
                }
            }

            $polygon = $location['polygon_points'] ?? null;
            if ($polygon !== null && mhnz_delivery_point_in_polygon($lat, $lng, $polygon)) {
                $distance = 0.0;
                if (mhnz_validate_coordinate_range($center['lat'], $center['lng'])) {
                    $distance = mhnz_calculate_distance_km($lat, $lng, (float) $center['lat'], (float) $center['lng']);
                }

                if ($distance < $bestDistance) {
                    $bestMatch = $location;
                    $bestDistance = $distance;
                    $matchMethod = 'polygon';
                }
            }
        }

        if ($bestMatch === null) {
            foreach ($locations as $location) {
                if (($location['polygon_points'] ?? null) !== null) {
                    continue;
                }

                $geoLat = $location['geo_lat'] ?? null;
                $geoLng = $location['geo_lng'] ?? null;
                $radiusKm = $location['delivery_radius_km'] ?? null;
                if (!mhnz_validate_coordinate_range($geoLat, $geoLng) || $radiusKm === null || $radiusKm <= 0) {
                    continue;
                }

                $distance = mhnz_calculate_distance_km($lat, $lng, (float) $geoLat, (float) $geoLng);
                if ($distance <= (float) $radiusKm && $distance < $bestDistance) {
                    $bestMatch = $location;
                    $bestDistance = $distance;
                    $matchMethod = 'radius';
                }
            }
        }

        if ($bestMatch !== null) {
            return [
                'available' => true,
                'message' => 'Service available in ' . $bestMatch['location_name'],
                'location_id' => (int) ($bestMatch['location_id'] ?? 0),
                'location_name' => (string) ($bestMatch['location_name'] ?? ''),
                'location_type' => (string) ($bestMatch['location_type'] ?? ''),
                'distance_km' => round($bestDistance, 2),
                'check_method' => $matchMethod,
                'nearest_location' => null,
                'nearest_distance_km' => null,
            ];
        }

        $message = 'Sorry, delivery not available at your location yet. Please choose an address inside our delivery boundary.';
        if ($nearestLocation !== null && $nearestDistance < PHP_FLOAT_MAX) {
            $message .= ' Nearest delivery zone: '
                . $nearestLocation['location_name']
                . ' ('
                . round($nearestDistance, 1)
                . ' km away).';
        }

        return [
            'available' => false,
            'message' => $message,
            'location_id' => null,
            'location_name' => null,
            'location_type' => null,
            'distance_km' => null,
            'check_method' => null,
            'nearest_location' => $nearestLocation !== null ? (string) ($nearestLocation['location_name'] ?? '') : null,
            'nearest_distance_km' => $nearestDistance < PHP_FLOAT_MAX ? round($nearestDistance, 2) : null,
        ];
    }
}

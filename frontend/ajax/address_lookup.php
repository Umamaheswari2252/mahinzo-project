<?php

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/location_boundary.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method',
    ]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$query = trim((string) ($input['query'] ?? ''));
$lat = isset($input['lat']) && $input['lat'] !== '' ? (float) $input['lat'] : null;
$lng = isset($input['lng']) && $input['lng'] !== '' ? (float) $input['lng'] : null;
$limit = isset($input['limit']) ? (int) $input['limit'] : 5;

$buildCandidate = static function (array $addressPayload, array $match): array {
    return [
        'display_name' => (string) ($addressPayload['display_name'] ?? ''),
        'latitude' => isset($addressPayload['latitude']) ? (float) $addressPayload['latitude'] : null,
        'longitude' => isset($addressPayload['longitude']) ? (float) $addressPayload['longitude'] : null,
        'location_name' => (string) ($addressPayload['location_name'] ?? ''),
        'flat_floor' => (string) ($addressPayload['flat_floor'] ?? ''),
        'building_name' => (string) ($addressPayload['building_name'] ?? ''),
        'street_address' => (string) ($addressPayload['street_address'] ?? ''),
        'area' => (string) ($addressPayload['area'] ?? ''),
        'city' => (string) ($addressPayload['city'] ?? ''),
        'state' => (string) ($addressPayload['state'] ?? ''),
        'pincode' => (string) ($addressPayload['pincode'] ?? ''),
        'landmark' => (string) ($addressPayload['landmark'] ?? ''),
        'available' => !empty($match['available']),
        'service_location' => $match['location_name'] ?? null,
        'service_location_id' => $match['location_id'] ?? null,
        'distance_km' => $match['distance_km'] ?? null,
        'check_method' => $match['check_method'] ?? null,
        'message' => (string) ($match['message'] ?? ''),
        'nearest_location' => $match['nearest_location'] ?? null,
        'nearest_distance_km' => $match['nearest_distance_km'] ?? null,
    ];
};

try {
    if (mhnz_validate_coordinate_range($lat, $lng)) {
        $addressPayload = mhnz_reverse_geocode_coordinates((float) $lat, (float) $lng);
        $match = mhnz_match_service_location_by_coordinates($pdo, (float) $lat, (float) $lng);
        $candidate = $buildCandidate($addressPayload, $match);

        echo json_encode([
            'success' => true,
            'mode' => 'coords',
            'candidate' => $candidate,
            'message' => $candidate['message'],
        ]);
        exit;
    }

    if ($query === '') {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Address query is required',
        ]);
        exit;
    }

    if (strlen($query) < 3) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Type at least 3 characters to search your address',
        ]);
        exit;
    }

    $candidates = [];
    foreach (mhnz_geocode_search_candidates($query, $limit) as $addressPayload) {
        $candidateLat = isset($addressPayload['latitude']) ? (float) $addressPayload['latitude'] : null;
        $candidateLng = isset($addressPayload['longitude']) ? (float) $addressPayload['longitude'] : null;
        $match = mhnz_validate_coordinate_range($candidateLat, $candidateLng)
            ? mhnz_match_service_location_by_coordinates($pdo, $candidateLat, $candidateLng)
            : [
                'available' => false,
                'message' => 'Invalid coordinates',
                'location_name' => null,
                'location_id' => null,
                'distance_km' => null,
                'check_method' => null,
                'nearest_location' => null,
                'nearest_distance_km' => null,
            ];

        $candidates[] = $buildCandidate($addressPayload, $match);
    }

    usort($candidates, static function (array $left, array $right): int {
        if (($left['available'] ? 1 : 0) !== ($right['available'] ? 1 : 0)) {
            return ($right['available'] ? 1 : 0) <=> ($left['available'] ? 1 : 0);
        }

        $leftDistance = $left['distance_km'] ?? PHP_FLOAT_MAX;
        $rightDistance = $right['distance_km'] ?? PHP_FLOAT_MAX;

        return $leftDistance <=> $rightDistance;
    });

    $serviceableCount = count(array_filter($candidates, static function (array $candidate): bool {
        return !empty($candidate['available']);
    }));

    echo json_encode([
        'success' => true,
        'mode' => 'search',
        'candidates' => $candidates,
        'serviceable_count' => $serviceableCount,
        'message' => $serviceableCount > 0
            ? 'Deliverable address suggestions found'
            : 'No address result is inside the configured delivery boundary',
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to verify address right now. Please try again.',
    ]);
}

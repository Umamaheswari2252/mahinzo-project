<?php

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/location_boundary.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$location = trim((string) ($input['location'] ?? ''));
$address = trim((string) ($input['address'] ?? ''));
$lat = isset($input['lat']) && $input['lat'] !== '' ? (float) $input['lat'] : null;
$lng = isset($input['lng']) && $input['lng'] !== '' ? (float) $input['lng'] : null;

if (!mhnz_validate_coordinate_range($lat, $lng)) {
    echo json_encode(['success' => false, 'message' => 'Saved location needs verification']);
    exit;
}

try {
    $match = mhnz_match_service_location_by_coordinates($pdo, (float) $lat, (float) $lng);

    if (empty($match['available'])) {
        echo json_encode([
            'success' => false,
            'message' => $match['message'] ?? 'Saved location is outside the delivery boundary',
        ]);
        exit;
    }

    $resolvedLocation = trim((string) ($match['location_name'] ?? $location));
    $resolvedLocationId = (int) ($match['location_id'] ?? 0);
    $roundedLat = round((float) $lat, 8);
    $roundedLng = round((float) $lng, 8);

    $_SESSION['user_location'] = $resolvedLocation;
    $_SESSION['user_location_id'] = $resolvedLocationId;
    $_SESSION['user_coordinates'] = [
        'lat' => $roundedLat,
        'lng' => $roundedLng,
    ];

    if ($address !== '') {
        $_SESSION['user_address'] = $address;
    } else {
        unset($_SESSION['user_address']);
    }

    setcookie('mahinzo_location_selected', 'true', time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_location', $_SESSION['user_location'], time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_location_id', (string) $_SESSION['user_location_id'], time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_lat', (string) $roundedLat, time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_lng', (string) $roundedLng, time() + 60 * 60 * 24 * 30, '/');

    if ($address !== '') {
        setcookie('mahinzo_user_address', $address, time() + 60 * 60 * 24 * 30, '/');
    } else {
        setcookie('mahinzo_user_address', '', time() - 3600, '/');
    }

    echo json_encode([
        'success' => true,
        'location' => $_SESSION['user_location'],
        'location_id' => $_SESSION['user_location_id'],
        'address' => $address,
        'lat' => $roundedLat,
        'lng' => $roundedLng,
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => 'Unable to restore location']);
}

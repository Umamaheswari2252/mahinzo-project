<?php

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/location_boundary.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (is_array($input)) {
    $location = trim((string) ($input['location'] ?? ''));
    $lat = isset($input['lat']) ? (float) $input['lat'] : null;
    $lng = isset($input['lng']) ? (float) $input['lng'] : null;
    $address = trim((string) ($input['address'] ?? ''));
    $auto = !empty($input['auto']);
} else {
    $location = trim((string) ($_POST['location'] ?? ''));
    $lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? (float) $_POST['lat'] : null;
    $lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? (float) $_POST['lng'] : null;
    $address = trim((string) ($_POST['address'] ?? ''));
    $auto = !empty($_POST['auto']);
}

$persistLocation = static function (string $locationName, int $locationId, string $address = '', ?float $lat = null, ?float $lng = null): void {
    $_SESSION['user_location'] = $locationName;
    $_SESSION['user_location_id'] = $locationId;

    if (mhnz_validate_coordinate_range($lat, $lng)) {
        $roundedLat = round((float) $lat, 8);
        $roundedLng = round((float) $lng, 8);
        $_SESSION['user_coordinates'] = [
            'lat' => $roundedLat,
            'lng' => $roundedLng,
        ];
        setcookie('mahinzo_user_lat', (string) $roundedLat, time() + 60 * 60 * 24 * 30, '/');
        setcookie('mahinzo_user_lng', (string) $roundedLng, time() + 60 * 60 * 24 * 30, '/');
    } else {
        unset($_SESSION['user_coordinates']);
        setcookie('mahinzo_user_lat', '', time() - 3600, '/');
        setcookie('mahinzo_user_lng', '', time() - 3600, '/');
    }

    if ($address !== '') {
        $_SESSION['user_address'] = $address;
    } else {
        unset($_SESSION['user_address']);
    }

    setcookie('mahinzo_location_selected', 'true', time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_location', $locationName, time() + 60 * 60 * 24 * 30, '/');
    setcookie('mahinzo_user_location_id', (string) $locationId, time() + 60 * 60 * 24 * 30, '/');

    if ($address !== '') {
        setcookie('mahinzo_user_address', $address, time() + 60 * 60 * 24 * 30, '/');
    } else {
        setcookie('mahinzo_user_address', '', time() - 3600, '/');
    }
};

try {
    if ($auto && mhnz_validate_coordinate_range($lat, $lng)) {
        $match = mhnz_match_service_location_by_coordinates($pdo, (float) $lat, (float) $lng);

        if (empty($match['available'])) {
            echo json_encode([
                'success' => false,
                'available' => false,
                'message' => $match['message'] ?? 'Delivery not available at your current location.',
                'nearest_location' => $match['nearest_location'] ?? null,
                'nearest_distance_km' => $match['nearest_distance_km'] ?? null,
            ]);
            exit;
        }

        $resolvedLocationName = trim((string) ($match['location_name'] ?? $location));
        $resolvedLocationId = (int) ($match['location_id'] ?? 0);
        $persistLocation($resolvedLocationName, $resolvedLocationId, $address, $lat, $lng);

        echo json_encode([
            'success' => true,
            'available' => true,
            'location' => $resolvedLocationName,
            'location_id' => $resolvedLocationId,
            'address' => $address,
            'check_method' => $match['check_method'] ?? null,
            'message' => 'Location set successfully!',
        ]);
        exit;
    }

    if (!$auto && $location !== '') {
        $matchedLocation = null;

        foreach (mhnz_load_active_service_locations($pdo) as $serviceLocation) {
            $serviceLocationName = trim((string) ($serviceLocation['location_name'] ?? ''));
            if ($serviceLocationName !== '' && strcasecmp($serviceLocationName, $location) === 0) {
                $matchedLocation = $serviceLocation;
                break;
            }
        }

        if ($matchedLocation === null) {
            echo json_encode([
                'success' => false,
                'available' => false,
                'message' => 'Selected service zone is not available right now.',
            ]);
            exit;
        }

        $center = mhnz_pick_location_center($matchedLocation);
        $resolvedLocationName = trim((string) ($matchedLocation['location_name'] ?? $location));
        $resolvedLocationId = (int) ($matchedLocation['location_id'] ?? 0);
        $resolvedLat = mhnz_validate_coordinate_range($center['lat'] ?? null, $center['lng'] ?? null)
            ? (float) $center['lat']
            : null;
        $resolvedLng = mhnz_validate_coordinate_range($center['lat'] ?? null, $center['lng'] ?? null)
            ? (float) $center['lng']
            : null;
        $resolvedAddress = $address !== '' ? $address : $resolvedLocationName;

        $persistLocation($resolvedLocationName, $resolvedLocationId, $resolvedAddress, $resolvedLat, $resolvedLng);

        echo json_encode([
            'success' => true,
            'available' => true,
            'location' => $resolvedLocationName,
            'location_id' => $resolvedLocationId,
            'address' => $resolvedAddress,
            'lat' => $resolvedLat,
            'lng' => $resolvedLng,
            'message' => 'Location set successfully!',
        ]);
        exit;
    }

    echo json_encode([
        'success' => false,
        'available' => false,
        'message' => 'Choose your current location or search and select an exact deliverable address.',
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => 'An error occurred while setting location',
    ]);
}

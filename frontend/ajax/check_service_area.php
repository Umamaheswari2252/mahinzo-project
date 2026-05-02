<?php
/**
 * CHECK SERVICE AREA - BOUNDARY VERIFICATION
 *
 * POST:
 * - lat
 * - lng
 * - address (optional)
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/location_boundary.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

$input = json_decode(file_get_contents('php://input'), true);
if (is_array($input)) {
    $lat = isset($input['lat']) ? (float) $input['lat'] : 0.0;
    $lng = isset($input['lng']) ? (float) $input['lng'] : 0.0;
    $address = trim((string) ($input['address'] ?? ''));
} else {
    $lat = isset($_POST['lat']) ? (float) $_POST['lat'] : 0.0;
    $lng = isset($_POST['lng']) ? (float) $_POST['lng'] : 0.0;
    $address = trim((string) ($_POST['address'] ?? ''));
}

$response = [
    'available' => false,
    'location' => null,
    'location_id' => null,
    'distance_km' => null,
    'check_method' => null,
    'message' => '',
];

try {
    $match = mhnz_match_service_location_by_coordinates($pdo, $lat, $lng);

    $response['available'] = (bool) ($match['available'] ?? false);
    $response['location'] = $match['location_name'] ?? null;
    $response['location_id'] = $match['location_id'] ?? null;
    $response['distance_km'] = $match['distance_km'] ?? null;
    $response['check_method'] = $match['check_method'] ?? null;
    $response['location_type'] = $match['location_type'] ?? null;
    $response['message'] = $match['message'] ?? 'Unable to verify service area right now.';

    if (!$response['available']) {
        $response['nearest_location'] = $match['nearest_location'] ?? null;
        $response['nearest_distance_km'] = $match['nearest_distance_km'] ?? null;
    }

    if ($address !== '') {
        $response['detected_address'] = $address;
    }

    try {
        $logStmt = $pdo->prepare("
            INSERT INTO service_check_logs
                (customer_lat, customer_lng, location_id, is_serviceable,
                 distance_km, check_type, ip_address, user_agent, checked_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $logStmt->execute([
            $lat,
            $lng,
            $response['location_id'],
            $response['available'] ? 1 : 0,
            $response['distance_km'],
            $response['check_method'] ?: 'none',
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);
    } catch (Throwable $logError) {
        error_log('Service check logging failed: ' . $logError->getMessage());
    }

    echo json_encode($response);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'available' => false,
        'location' => null,
        'location_id' => null,
        'distance_km' => null,
        'check_method' => null,
        'message' => 'Server error. Please try again.',
    ]);
}


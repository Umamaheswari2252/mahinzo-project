<?php
require_once "../db.php";
require_once __DIR__ . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents("php://input"), true);
$isJsonRequest = is_array($input);

if ($isJsonRequest) {
    $location_id = (int) ($input["location_id"] ?? 0);
    $polygon = $input["polygon"] ?? null;
    $area_sqkm = $input["area_sqkm"] ?? null;
    $perimeter_km = $input["perimeter_km"] ?? null;
} else {
    $location_id = (int) ($_POST['location_id'] ?? 0);
    $polygon_json = $_POST['polygon_json'] ?? '[]';
    $polygon = json_decode($polygon_json, true);
    $area_sqkm = $_POST['area_sqkm'] ?? null;
    $perimeter_km = $_POST['perimeter_km'] ?? null;
}

if ($location_id <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid location ID']);
    exit;
}

if (!mhnz_is_valid_polygon_points($polygon)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Boundary must contain at least 3 valid points']);
    exit;
}

foreach ($polygon as &$point) {
    $point['lat'] = (float) $point['lat'];
    $point['lng'] = (float) $point['lng'];
}
unset($point);

$polygon_json = json_encode($polygon, JSON_UNESCAPED_UNICODE);
$area_sqkm = $area_sqkm !== null ? (float) $area_sqkm : null;
$perimeter_km = $perimeter_km !== null ? (float) $perimeter_km : null;

$ring = array_map(static fn($p) => [$p["lng"], $p["lat"]], $polygon);
$firstPoint = $ring[0];
$lastPoint = $ring[count($ring) - 1];

if ($firstPoint !== $lastPoint) {
    $ring[] = $firstPoint;
}

$geojson = json_encode([
    "type" => "Polygon",
    "coordinates" => [$ring]
], JSON_UNESCAPED_UNICODE);

$center = mhnz_calculate_polygon_center($polygon);
$centerLat = $center['lat'];
$centerLng = $center['lng'];

try {
    $pdo->beginTransaction();

    $existingBoundary = mhnz_fetch_latest_location_boundary($pdo, $location_id);

    if ($existingBoundary) {
        $stmt = $pdo->prepare(
            "UPDATE locations_boundaries
             SET polygon_json = ?,
                 geojson = ?,
                 area_sqkm = ?,
                 perimeter_km = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $stmt->execute([$polygon_json, $geojson, $area_sqkm, $perimeter_km, (int) $existingBoundary['id']]);
        $boundaryId = (int) $existingBoundary['id'];
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO locations_boundaries(location_id, polygon_json, geojson, area_sqkm, perimeter_km)
             VALUES(?, ?, ?, ?, ?)"
        );
        $stmt->execute([$location_id, $polygon_json, $geojson, $area_sqkm, $perimeter_km]);
        $boundaryId = (int) $pdo->lastInsertId();
    }

    $updateStmt = $pdo->prepare(
        "UPDATE locations
         SET polygon_center_lat = ?,
             polygon_center_lng = ?,
             polygon_area_sqkm = ?,
             has_polygon = 1
         WHERE location_id = ?"
    );
    $updateStmt->execute([$centerLat, $centerLng, $area_sqkm, $location_id]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save boundary right now.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Boundary saved successfully',
    'boundary_id' => $boundaryId,
    'location_id' => $location_id,
]);
exit;

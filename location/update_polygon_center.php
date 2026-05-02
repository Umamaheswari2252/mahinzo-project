<?php
require_once "../db.php";
require_once __DIR__ . '/includes/helpers.php';

$input = json_decode(file_get_contents("php://input"), true);

if ($input && isset($input['location_id'])) {
    $location_id = (int) $input['location_id'];
    $boundary = mhnz_fetch_latest_location_boundary($pdo, $location_id);
    $polygon = $boundary['polygon_json'] ?? null;

    if ($polygon) {
        $coords = json_decode($polygon, true);
        $center = mhnz_calculate_polygon_center($coords);

        $pdo->prepare(
            "UPDATE locations
             SET polygon_center_lat = ?,
                 polygon_center_lng = ?,
                 has_polygon = 1
             WHERE location_id = ?"
        )->execute([$center['lat'], $center['lng'], $location_id]);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => 'Center updated']);
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'No polygon found']);
    exit;
}

$rows = $pdo->query(
    "SELECT lb.location_id, lb.polygon_json
     FROM locations_boundaries lb
     INNER JOIN (
        SELECT location_id, MAX(id) AS latest_id
        FROM locations_boundaries
        GROUP BY location_id
     ) latest ON latest.latest_id = lb.id"
)->fetchAll(PDO::FETCH_ASSOC);

$updated = 0;

foreach ($rows as $r) {
    $coords = json_decode($r['polygon_json'], true);

    if (!$coords) {
        continue;
    }

    $center = mhnz_calculate_polygon_center($coords);

    $pdo->prepare(
        "UPDATE locations
         SET polygon_center_lat = ?,
             polygon_center_lng = ?,
             has_polygon = 1
         WHERE location_id = ?"
    )->execute([$center['lat'], $center['lng'], $r['location_id']]);

    $updated++;
}

echo "Centers updated for {$updated} locations";

<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once "../db.php";
require_once __DIR__ . '/includes/helpers.php';

$location_id = $_GET['location_id'] ?? 0;

$boundary = mhnz_fetch_latest_location_boundary($pdo, (int) $location_id);
$existing = $boundary['polygon_json'] ?? null;
?>
<!DOCTYPE html>
<html>
<head>
<title>Draw Location Boundary</title>
<script src="https://maps.googleapis.com/maps/api/js?key=YOUR_API_KEY&libraries=drawing,geometry"></script>
<style>
body {
    font-family: "Times New Roman", Times, serif;
    background: #f5f7fa;
    margin: 0;
    padding: 20px;
}

.page-actions,
.page-card {
    max-width: 1100px;
    margin: 0 auto;
}

.page-actions {
    margin-bottom: 16px;
}

.back-btn {
    display: inline-block;
    padding: 10px 18px;
    border-radius: 10px;
    background: #6c757d;
    color: #fff;
    text-decoration: none;
    font-weight: 700;
}

.back-btn:hover {
    background: #5a6268;
}

.page-card {
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    padding: 22px;
}

h3 {
    margin: 0 0 16px;
    color: #2c1468;
    font-size: 24px;
}

#map {
    width: 100%;
    height: 500px;
    border-radius: 10px;
}

form {
    margin-top: 16px;
}

button[type="submit"] {
    padding: 10px 18px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(135deg, #670a6e, #530862);
    color: #fff;
    font-weight: 700;
    cursor: pointer;
}
</style>
</head>

<body>

<div class="page-actions">
    <a href="<?php echo BASE_PATH; ?>location/location_management_dashboard.php" class="back-btn">← Back to Dashboard</a>
</div>

<div class="page-card">
    <h3>Draw Service Boundary</h3>

    <div id="map"></div>

    <form method="post" action="save_polygon.php">
        <input type="hidden" name="location_id" value="<?= $location_id ?>">
        <input type="hidden" id="polygon_json" name="polygon_json">
        <button type="submit">Save Polygon</button>
    </form>
</div>

<script>
let map, drawingManager, polygon;

function initMap() {

    map = new google.maps.Map(document.getElementById("map"), {
        zoom: 12,
        center: { lat: 9.50, lng: 78.12 }
    });

    <?php if ($existing): ?>
        polygon = new google.maps.Polygon({
            paths: <?= $existing ?>,
            editable: true,
            draggable: true,
            map: map
        });
    <?php endif; ?>

    drawingManager = new google.maps.drawing.DrawingManager({
        drawingMode: google.maps.drawing.OverlayType.POLYGON,
        drawingControl: true
    });

    drawingManager.setMap(map);

    google.maps.event.addListener(drawingManager, "overlaycomplete", function(e) {
        if (polygon) polygon.setMap(null);
        polygon = e.overlay;
        polygon.type = e.type;
        updatePolygon();
    });

    if (polygon) {
        google.maps.event.addListener(polygon.getPath(), 'set_at', updatePolygon);
        google.maps.event.addListener(polygon.getPath(), 'insert_at', updatePolygon);
    }
}

function updatePolygon() {
    let coords = polygon.getPath().getArray().map(p => ({
        lat: p.lat(),
        lng: p.lng()
    }));

    document.getElementById("polygon_json").value = JSON.stringify(coords);
}

window.onload = initMap;
</script>
</body>
</html>

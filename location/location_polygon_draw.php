<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once "../db.php";
require_once __DIR__ . '/includes/helpers.php';

$location_id = (int) ($_GET['location_id'] ?? 0);
$location = mhnz_fetch_location_with_latest_boundary($pdo, $location_id);

if (!$location) {
    die("Invalid location ID");
}

$polygonData = json_decode((string) ($location['polygon_json'] ?? ''), true);
$polygonJson = json_encode($polygonData ?: null, JSON_UNESCAPED_UNICODE);
$mapLat = (float) ($location['geo_lat'] ?: ($location['polygon_center_lat'] ?: 9.50));
$mapLng = (float) ($location['geo_lng'] ?: ($location['polygon_center_lng'] ?: 78.12));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Draw Service Area - <?= htmlspecialchars($location['location_name']) ?></title>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.css">
<link rel="stylesheet" href="<?php echo BASE_PATH; ?>location/location-common.css">

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@turf/turf@6/turf.min.js"></script>

<style>
*{margin:0;padding:0;box-sizing:border-box}
body,button,input,select,textarea{font-family:"Times New Roman",Times,serif}
body{background:#f5f7fa;color:#1f2937}
.header{background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#fff;padding:20px 28px;box-shadow:0 2px 10px rgba(0,0,0,.12)}
.header h1{font-size:24px;margin-bottom:6px}
.header .subtitle{opacity:.92;font-size:14px}
.container{max-width:1380px;margin:20px auto;padding:0 20px}
.page-actions{margin-bottom:18px;display:flex;gap:10px;flex-wrap:wrap}
.card{background:#fff;border-radius:14px;padding:20px;box-shadow:0 8px 24px rgba(0,0,0,.08);margin-bottom:18px}
.info-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.info-item{padding:14px;border-radius:12px;background:#f8fafc;border:1px solid #e5e7eb}
.info-item label{display:block;font-size:12px;color:#6b7280;text-transform:uppercase;font-weight:700;letter-spacing:.04em;margin-bottom:6px}
.info-item .value{font-size:18px;font-weight:700;color:#111827}
.instructions{background:#fff7ed;border-left:4px solid #f59e0b;padding:15px 16px;border-radius:10px}
.instructions h3{font-size:16px;color:#9a3412;margin-bottom:10px}
.instructions ol{margin-left:18px;color:#9a3412}
.instructions li{margin-bottom:6px;line-height:1.6}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-top:16px}
.stat-card{padding:16px;border-radius:12px;background:#eef4ff;border:1px solid #d7e3fb;text-align:center}
.stat-card .label{font-size:12px;color:#4b5563;text-transform:uppercase;font-weight:700;margin-bottom:6px}
.stat-card .value{font-size:24px;font-weight:800;color:#1d4ed8}
.map-card{padding:14px}
#map{width:100%;height:600px;border-radius:12px}
.actions{display:flex;gap:12px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 20px;border:none;border-radius:10px;text-decoration:none;font-size:14px;font-weight:700;cursor:pointer;transition:.2s ease}
.btn:hover{transform:translateY(-1px)}
.btn-primary{background:#2563eb;color:#fff}
.btn-success{background:#16a34a;color:#fff}
.btn-secondary{background:#6b7280;color:#fff}
.btn-outline{background:#e5eefc;color:#1e3a8a}
.alert{display:none;padding:13px 16px;border-radius:10px;margin-bottom:14px;font-weight:700}
.alert-success{background:#dcfce7;border:1px solid #bbf7d0;color:#166534}
.alert-info{background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8}
.alert-error{background:#fee2e2;border:1px solid #fecaca;color:#991b1b}
@media (max-width:768px){
    .header h1{font-size:20px}
    #map{height:420px}
}
</style>
</head>
<body>

<div class="header">
    <h1>Draw Service Coverage Area</h1>
    <div class="subtitle"><?= htmlspecialchars($location['location_name']) ?> - <?= htmlspecialchars($location['location_code']) ?></div>
</div>

<div class="container">
    <div class="page-actions">
        <a href="<?php echo BASE_PATH; ?>location/location_list.php" class="btn btn-secondary">Back to Location List</a>
        <a href="<?php echo BASE_PATH; ?>location/location_create.php?id=<?= (int) $location_id ?>" class="btn btn-outline">Back to Location</a>
        <a href="<?php echo BASE_PATH; ?>location/view_service_area.php?location_id=<?= (int) $location_id ?>" class="btn btn-outline">View Service Area</a>
    </div>

    <div id="alert" class="alert"></div>

    <div class="card">
        <div class="info-grid">
            <div class="info-item">
                <label>Location Name</label>
                <div class="value"><?= htmlspecialchars($location['location_name']) ?></div>
            </div>
            <div class="info-item">
                <label>Location Type</label>
                <div class="value"><?= htmlspecialchars($location['location_type'] ?: 'N/A') ?></div>
            </div>
            <div class="info-item">
                <label>Service Zone</label>
                <div class="value"><?= htmlspecialchars($location['service_zone'] ?: 'N/A') ?></div>
            </div>
            <div class="info-item">
                <label>Current Boundary</label>
                <div class="value"><?= !empty($location['polygon_json']) ? 'Configured' : 'Not Configured Yet' ?></div>
            </div>
        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="label">Polygon Points</div>
                <div class="value" id="pointsCount">0</div>
            </div>
            <div class="stat-card">
                <div class="label">Area (sq km)</div>
                <div class="value" id="areaDisplay">0.00</div>
            </div>
            <div class="stat-card">
                <div class="label">Perimeter (km)</div>
                <div class="value" id="perimeterDisplay">0.00</div>
            </div>
        </div>
    </div>

    <div class="card instructions">
        <h3>Boundary Setup Instructions</h3>
        <ol>
            <li>Use the polygon tool on the map to draw a new delivery boundary.</li>
            <li>Use the edit tool to refine an existing boundary, or use the delete tool to remove it.</li>
            <li>Review the point count, area, and perimeter, then click <strong>Save Boundary</strong>.</li>
            <li>After saving, the latest boundary becomes the active service area for current-location checks, verified address selection, and checkout delivery validation.</li>
        </ol>
    </div>

    <div class="card map-card">
        <div id="map"></div>
    </div>

    <div class="actions">
        <button type="button" onclick="savePolygon()" class="btn btn-success" id="saveBtn">Save Boundary</button>
        <button type="button" onclick="calculateStats()" class="btn btn-primary">Recalculate Stats</button>
        <a href="<?php echo BASE_PATH; ?>location/view_service_area.php?location_id=<?= (int) $location_id ?>" class="btn btn-secondary">Open Service Area View</a>
    </div>
</div>

<script>
let polygonLayer = null;
const locationId = <?= (int) $location_id ?>;
const existing = <?= $polygonJson ?>;

const map = L.map('map').setView([<?= $mapLat ?>, <?= $mapLng ?>], 12);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: 'OpenStreetMap contributors',
    maxZoom: 19
}).addTo(map);

const drawnGroup = L.featureGroup().addTo(map);

if (Array.isArray(existing) && existing.length > 0) {
    polygonLayer = L.polygon(
        existing.map(point => [point.lat, point.lng]),
        {
            color: '#2563eb',
            fillColor: '#3b82f6',
            fillOpacity: 0.25,
            weight: 3
        }
    );

    drawnGroup.addLayer(polygonLayer);
    map.fitBounds(polygonLayer.getBounds());
}

const drawControl = new L.Control.Draw({
    draw: {
        rectangle: false,
        circle: false,
        marker: false,
        polyline: false,
        circlemarker: false,
        polygon: {
            allowIntersection: false,
            showArea: true,
            shapeOptions: {
                color: '#2563eb',
                fillColor: '#3b82f6',
                fillOpacity: 0.25,
                weight: 3
            }
        }
    },
    edit: {
        featureGroup: drawnGroup,
        remove: true
    }
});

map.addControl(drawControl);

map.on(L.Draw.Event.CREATED, function (event) {
    drawnGroup.clearLayers();
    polygonLayer = event.layer;
    drawnGroup.addLayer(polygonLayer);
    calculateStats();
});

map.on(L.Draw.Event.EDITED, function () {
    if (drawnGroup.getLayers().length > 0) {
        polygonLayer = drawnGroup.getLayers()[0];
    }
    calculateStats();
});

map.on(L.Draw.Event.DELETED, function () {
    polygonLayer = null;
    resetStats();
});

function calculateStats() {
    if (!polygonLayer) {
        resetStats();
        return;
    }

    const coords = polygonLayer.getLatLngs()[0] || [];
    document.getElementById('pointsCount').textContent = String(coords.length);

    if (coords.length < 3) {
        document.getElementById('areaDisplay').textContent = '0.00';
        document.getElementById('perimeterDisplay').textContent = '0.00';
        return;
    }

    try {
        const ring = coords.map(point => [point.lng, point.lat]);
        ring.push([coords[0].lng, coords[0].lat]);

        const turfPolygon = turf.polygon([ring]);
        const area = turf.area(turfPolygon) / 1000000;
        const perimeter = turf.length(turfPolygon, { units: 'kilometers' });

        document.getElementById('areaDisplay').textContent = area.toFixed(2);
        document.getElementById('perimeterDisplay').textContent = perimeter.toFixed(2);
    } catch (error) {
        console.error('Stats calculation error:', error);
    }
}

function resetStats() {
    document.getElementById('pointsCount').textContent = '0';
    document.getElementById('areaDisplay').textContent = '0.00';
    document.getElementById('perimeterDisplay').textContent = '0.00';
}

async function savePolygon() {
    if (!polygonLayer) {
        showAlert('Please draw a boundary first.', 'info');
        return;
    }

    const coords = (polygonLayer.getLatLngs()[0] || []).map(point => ({
        lat: point.lat,
        lng: point.lng
    }));

    if (coords.length < 3) {
        showAlert('Boundary needs at least 3 points.', 'error');
        return;
    }

    const saveBtn = document.getElementById('saveBtn');
    const area = parseFloat(document.getElementById('areaDisplay').textContent) || 0;
    const perimeter = parseFloat(document.getElementById('perimeterDisplay').textContent) || 0;

    saveBtn.disabled = true;
    saveBtn.textContent = 'Saving...';

    try {
        const response = await fetch('save_polygon.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                location_id: locationId,
                polygon: coords,
                area_sqkm: area,
                perimeter_km: perimeter
            })
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || 'Unable to save boundary.');
        }

        showAlert(data.message || 'Boundary saved successfully!', 'success');

        setTimeout(() => {
            window.location.href = 'view_service_area.php?location_id=' + locationId;
        }, 1600);
    } catch (error) {
        showAlert('Error saving boundary: ' + error.message, 'error');
    } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save Boundary';
    }
}

function showAlert(message, type) {
    const alert = document.getElementById('alert');
    alert.className = 'alert alert-' + type;
    alert.textContent = message;
    alert.style.display = 'block';

    setTimeout(() => {
        alert.style.display = 'none';
    }, 5000);
}

calculateStats();
</script>

</body>
</html>

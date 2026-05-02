<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once "../db.php";
require_once __DIR__ . '/includes/helpers.php';

$location_id = (int) ($_GET['location_id'] ?? 0);

// Load location with boundary data
$location = mhnz_fetch_location_with_latest_boundary($pdo, $location_id);

if (!$location) {
    die("Invalid location ID");
}

$polygon = $location['polygon_json'] ?? null;

// Get delivery fee rules
$feeStmt = $pdo->prepare("
    SELECT * FROM delivery_fee_rules 
    WHERE location_id = ? AND status = 1
    ORDER BY min_distance_km ASC
");
$feeStmt->execute([$location_id]);
$feeRules = $feeStmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Service Area - <?= htmlspecialchars($location['location_name']) ?></title>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="<?php echo BASE_PATH; ?>location/location-common.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<!-- Turf.js for polygon operations -->
<script src="https://cdn.jsdelivr.net/npm/@turf/turf@6/turf.min.js"></script>

<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background: #f5f7fa;
}

.header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px 30px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.header h1 {
    font-size: 24px;
    margin-bottom: 5px;
}

.header .subtitle {
    opacity: 0.9;
    font-size: 14px;
}

.container {
    max-width: 1400px;
    margin: 20px auto;
    padding: 0 20px;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 350px;
    gap: 20px;
    margin-bottom: 20px;
}

.map-panel {
    background: white;
    border-radius: 12px;
    padding: 15px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

#map {
    width: 100%;
    height: 600px;
    border-radius: 8px;
}

.sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.card h3 {
    font-size: 16px;
    margin-bottom: 15px;
    color: #333;
    border-bottom: 2px solid #667eea;
    padding-bottom: 8px;
}

.info-item {
    margin-bottom: 12px;
}

.info-item label {
    display: block;
    font-size: 12px;
    color: #666;
    margin-bottom: 4px;
    text-transform: uppercase;
    font-weight: 600;
}

.info-item .value {
    font-size: 16px;
    color: #333;
    font-weight: 600;
}

.test-section {
    margin-top: 10px;
}

.test-section button {
    width: 100%;
    padding: 12px;
    background: #667eea;
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
    margin-bottom: 10px;
    transition: all 0.3s;
}

.test-section button:hover {
    background: #5568d3;
    transform: translateY(-2px);
}

.test-result {
    padding: 12px;
    border-radius: 8px;
    margin-top: 10px;
    display: none;
    animation: slideIn 0.3s;
}

.test-result.success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.test-result.error {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

.fee-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

.fee-table th,
.fee-table td {
    padding: 10px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.fee-table th {
    background: #f8f9fa;
    font-size: 12px;
    text-transform: uppercase;
    color: #666;
}

.fee-table td {
    font-size: 14px;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 15px;
}

.btn {
    padding: 10px 18px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    transition: all 0.3s;
}

.btn-primary {
    background: #667eea;
    color: white;
}

.btn-primary:hover {
    background: #5568d3;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #5a6268;
}

.status-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.status-active {
    background: #d4edda;
    color: #155724;
}

.status-inactive {
    background: #f8d7da;
    color: #721c24;
}

.input-group {
    margin-bottom: 10px;
}

.input-group input {
    width: 100%;
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 14px;
}

.input-group input:focus {
    outline: none;
    border-color: #667eea;
}

@media (max-width: 1024px) {
    .grid {
        grid-template-columns: 1fr;
    }
    
    #map {
        height: 400px;
    }
}
</style>

</head>
<body>

<div class="header">
    <h1>🗺️ Delivery Coverage Area</h1>
    <div class="subtitle"><?= htmlspecialchars($location['location_name']) ?> - <?= htmlspecialchars($location['location_code']) ?></div>
</div>

<div class="container">

    <div class="actions" style="margin-bottom: 20px;">
        <a href="<?php echo BASE_PATH; ?>location/location_management_dashboard.php" class="btn btn-secondary">← Back to Dashboard</a>
    </div>

    <div class="grid">
        
        <!-- Map Panel -->
        <div class="map-panel">
            <div id="map"></div>
        </div>

        <!-- Sidebar -->
        <div class="sidebar">
            
            <!-- Location Info -->
            <div class="card">
                <h3>📍 Location Details</h3>
                
                <div class="info-item">
                    <label>Name</label>
                    <div class="value"><?= htmlspecialchars($location['location_name']) ?></div>
                </div>
                
                <div class="info-item">
                    <label>Type</label>
                    <div class="value"><?= htmlspecialchars($location['location_type'] ?: 'N/A') ?></div>
                </div>
                
                <div class="info-item">
                    <label>Service Zone</label>
                    <div class="value"><?= htmlspecialchars($location['service_zone'] ?: 'N/A') ?></div>
                </div>
                
                <div class="info-item">
                    <label>Status</label>
                    <div>
                        <span class="status-badge <?= $location['status'] ? 'status-active' : 'status-inactive' ?>">
                            <?= $location['status'] ? '✅ Active' : '❌ Inactive' ?>
                        </span>
                    </div>
                </div>
                
                <?php if ($location['area_sqkm']): ?>
                <div class="info-item">
                    <label>Coverage Area</label>
                    <div class="value"><?= number_format($location['area_sqkm'], 2) ?> sq km</div>
                </div>
                <?php endif; ?>
                
                <?php if ($location['perimeter_km']): ?>
                <div class="info-item">
                    <label>Perimeter</label>
                    <div class="value"><?= number_format($location['perimeter_km'], 2) ?> km</div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Delivery Fee Rules -->
            <?php if (!empty($feeRules)): ?>
            <div class="card">
                <h3>💰 Delivery Charges</h3>
                
                <table class="fee-table">
                    <thead>
                        <tr>
                            <th>Distance</th>
                            <th>Fee</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($feeRules as $rule): ?>
                        <tr>
                            <td><?= $rule['min_distance_km'] ?>-<?= $rule['max_distance_km'] ?> km</td>
                            <td>₹<?= number_format($rule['delivery_fee'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <!-- Test Service Availability -->
            <div class="card">
                <h3>🧪 Test Service Availability</h3>
                
                <div class="test-section">
                    <button onclick="checkMyLocation()">
                        📍 Check My Current Location
                    </button>
                    
                    <div class="input-group">
                        <input type="text" id="testLat" placeholder="Latitude (e.g., 9.9252)">
                    </div>
                    
                    <div class="input-group">
                        <input type="text" id="testLng" placeholder="Longitude (e.g., 78.1198)">
                    </div>
                    
                    <button onclick="checkCustomLocation()">
                        🔍 Check Custom Location
                    </button>
                    
                    <div id="testResult" class="test-result"></div>
                </div>
            </div>

            <!-- Actions -->
            <div class="card">
                <h3>⚙️ Actions</h3>
                
                <div class="actions">
                    <a href="location_polygon_draw.php?location_id=<?= $location_id ?>" class="btn btn-primary">
                        ✏️ Edit Boundary
                    </a>
                    <a href="location_create.php?id=<?= $location_id ?>" class="back-btn">
                        ← Back to Location
                    </a>
                </div>
            </div>

        </div>

    </div>

</div>

<script>
const locationId = <?= (int)$location_id ?>;
const polygonCoords = <?= $polygon ?: '[]' ?>;

// Initialize map
const centerLat = <?= $location['polygon_center_lat'] ?: $location['geo_lat'] ?: 9.50 ?>;
const centerLng = <?= $location['polygon_center_lng'] ?: $location['geo_lng'] ?: 78.12 ?>;

const map = L.map('map').setView([centerLat, centerLng], 12);

// Add tile layer
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap contributors',
    maxZoom: 19
}).addTo(map);

// Draw polygon if exists
if (polygonCoords && polygonCoords.length > 0) {
    const polygon = L.polygon(
        polygonCoords.map(p => [p.lat, p.lng]),
        {
            color: '#667eea',
            fillColor: '#667eea',
            fillOpacity: 0.2,
            weight: 3
        }
    ).addTo(map);
    
    // Add center marker
    const center = polygon.getBounds().getCenter();
    L.marker([center.lat, center.lng], {
        icon: L.icon({
            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-violet.png',
            shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
            iconSize: [25, 41],
            iconAnchor: [12, 41],
            popupAnchor: [1, -34],
            shadowSize: [41, 41]
        })
    }).addTo(map).bindPopup('<strong><?= htmlspecialchars($location['location_name']) ?></strong><br>Service Center');
    
    // Fit bounds
    map.fitBounds(polygon.getBounds());
    
} else {
    // No polygon - show message
    L.marker([centerLat, centerLng]).addTo(map)
        .bindPopup('<strong>No boundary defined yet</strong><br>Click "Edit Boundary" to draw service area')
        .openPopup();
}

let testMarker = null;

/* Check user's current location */
function checkMyLocation() {
    
    if (!navigator.geolocation) {
        showTestResult('Geolocation not supported by browser', false);
        return;
    }
    
    navigator.geolocation.getCurrentPosition(
        pos => {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            
            checkLocation(lat, lng);
            
            // Show marker on map
            if (testMarker) map.removeLayer(testMarker);
            testMarker = L.marker([lat, lng], {
                icon: L.icon({
                    iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
                    shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
                    iconSize: [25, 41],
                    iconAnchor: [12, 41],
                    popupAnchor: [1, -34],
                    shadowSize: [41, 41]
                })
            }).addTo(map).bindPopup('Your Location').openPopup();
            
            map.setView([lat, lng], 14);
        },
        err => {
            showTestResult('Unable to get location: ' + err.message, false);
        }
    );
}

/* Check custom location */
function checkCustomLocation() {
    const lat = parseFloat(document.getElementById('testLat').value);
    const lng = parseFloat(document.getElementById('testLng').value);
    
    if (!lat || !lng) {
        showTestResult('Please enter valid latitude and longitude', false);
        return;
    }
    
    checkLocation(lat, lng);
    
    // Show marker on map
    if (testMarker) map.removeLayer(testMarker);
    testMarker = L.marker([lat, lng], {
        icon: L.icon({
            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
            shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
            iconSize: [25, 41],
            iconAnchor: [12, 41],
            popupAnchor: [1, -34],
            shadowSize: [41, 41]
        })
    }).addTo(map).bindPopup('Test Location').openPopup();
    
    map.setView([lat, lng], 14);
}

/* Check if location is serviceable */
function checkLocation(lat, lng) {
    
    // Client-side check using Turf.js
    if (polygonCoords && polygonCoords.length > 0) {
        const point = turf.point([lng, lat]);
        const polygon = turf.polygon([[
            ...polygonCoords.map(p => [p.lng, p.lat]),
            [polygonCoords[0].lng, polygonCoords[0].lat]
        ]]);
        
        const inside = turf.booleanPointInPolygon(point, polygon);
        
        if (inside) {
            showTestResult('✅ Delivery available at this location!', true);
        } else {
            showTestResult('❌ Sorry, delivery not available at this location', false);
        }
    } else {
        showTestResult('⚠️ No service boundary defined yet', false);
    }
}

/* Show test result */
function showTestResult(message, success) {
    const resultDiv = document.getElementById('testResult');
    resultDiv.className = 'test-result ' + (success ? 'success' : 'error');
    resultDiv.textContent = message;
    resultDiv.style.display = 'block';
    
    setTimeout(() => {
        resultDiv.style.display = 'none';
    }, 5000);
}
</script>

</body>
</html>

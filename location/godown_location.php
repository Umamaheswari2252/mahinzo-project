<?php
require_once __DIR__ . '/../db.php';

$page_title = 'Godown Locations';

function mhnz_godown_normalize_coordinate($value, float $min, float $max): ?float
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }

    $floatValue = (float) $value;
    if ($floatValue < $min || $floatValue > $max) {
        return null;
    }

    return $floatValue;
}

function mhnz_godown_is_point_in_polygon(float $lat, float $lng, array $polygon): bool
{
    $vertices = count($polygon);
    if ($vertices < 3) {
        return false;
    }

    $inside = false;

    for ($i = 0, $j = $vertices - 1; $i < $vertices; $j = $i++) {
        $xi = (float) ($polygon[$i]['lat'] ?? 0);
        $yi = (float) ($polygon[$i]['lng'] ?? 0);
        $xj = (float) ($polygon[$j]['lat'] ?? 0);
        $yj = (float) ($polygon[$j]['lng'] ?? 0);

        if ($yi === $yj) {
            continue;
        }

        $intersect = (($yi > $lng) !== ($yj > $lng))
            && ($lat < ($xj - $xi) * ($lng - $yi) / ($yj - $yi) + $xi);

        if ($intersect) {
            $inside = !$inside;
        }
    }

    return $inside;
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS goddown_locations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        goddown_name VARCHAR(120) NOT NULL DEFAULT 'Main Godown',
        location_id INT NOT NULL,
        latitude DECIMAL(10,8) NOT NULL,
        longitude DECIMAL(11,8) NOT NULL,
        notes VARCHAR(255) DEFAULT NULL,
        status ENUM('active','inactive') NOT NULL DEFAULT 'active',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_goddown_locations_location_id (location_id),
        KEY idx_goddown_locations_is_active (is_active),
        KEY idx_goddown_locations_status (status),
        CONSTRAINT fk_goddown_locations_location FOREIGN KEY (location_id) REFERENCES locations(location_id) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$message = '';
$messageType = 'success';

$locationStmt = $pdo->query(
    "SELECT l.location_id, l.location_name, lb.polygon_json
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
     ORDER BY l.location_name ASC"
);
$locations = $locationStmt->fetchAll(PDO::FETCH_ASSOC);

$locationMap = [];
foreach ($locations as $loc) {
    $locationMap[(int) $loc['location_id']] = $loc;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_godown_location'])) {
    $goddownName = trim((string) ($_POST['goddown_name'] ?? 'Main Godown'));
    $locationId = (int) ($_POST['location_id'] ?? 0);
    $latitude = mhnz_godown_normalize_coordinate($_POST['latitude'] ?? null, -90, 90);
    $longitude = mhnz_godown_normalize_coordinate($_POST['longitude'] ?? null, -180, 180);
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if ($goddownName === '') {
        $goddownName = 'Main Godown';
    }

    if ($locationId <= 0 || !isset($locationMap[$locationId])) {
        $message = 'Please choose a valid boundary location.';
        $messageType = 'error';
    } elseif ($latitude === null || $longitude === null) {
        $message = 'Valid latitude and longitude are required.';
        $messageType = 'error';
    } else {
        $polygonJson = (string) ($locationMap[$locationId]['polygon_json'] ?? '');
        $polygon = json_decode($polygonJson, true);

        if (!is_array($polygon) || count($polygon) < 3) {
            $message = 'Selected location boundary is not configured.';
            $messageType = 'error';
        } elseif (!mhnz_godown_is_point_in_polygon($latitude, $longitude, $polygon)) {
            $message = 'Godown coordinates must be inside the selected boundary polygon.';
            $messageType = 'error';
        } else {
            $pdo->beginTransaction();
            try {
                $deactivateStmt = $pdo->prepare("UPDATE goddown_locations SET is_active = 0, status = 'inactive' WHERE is_active = 1");
                $deactivateStmt->execute();

                $insertStmt = $pdo->prepare(
                    "INSERT INTO goddown_locations
                        (goddown_name, location_id, latitude, longitude, notes, status, is_active)
                     VALUES (?, ?, ?, ?, ?, 'active', 1)"
                );
                $insertStmt->execute([
                    $goddownName,
                    $locationId,
                    $latitude,
                    $longitude,
                    $notes !== '' ? $notes : null,
                ]);

                $pdo->commit();
                $message = 'Godown location saved and mapped to selected boundary successfully.';
                $messageType = 'success';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $message = 'Unable to save godown location. Please try again.';
                $messageType = 'error';
            }
        }
    }
}

$activeGodownStmt = $pdo->query(
    "SELECT g.id, g.goddown_name, g.latitude, g.longitude, g.notes, g.location_id, g.updated_at, l.location_name
     FROM goddown_locations g
     INNER JOIN locations l ON l.location_id = g.location_id
     WHERE g.is_active = 1
       AND g.status = 'active'
     ORDER BY g.updated_at DESC, g.id DESC
     LIMIT 1"
);
$activeGodown = $activeGodownStmt->fetch(PDO::FETCH_ASSOC) ?: null;

$historyStmt = $pdo->query(
    "SELECT g.id, g.goddown_name, g.latitude, g.longitude, g.status, g.updated_at, l.location_name
     FROM goddown_locations g
     INNER JOIN locations l ON l.location_id = g.location_id
     ORDER BY g.id DESC
     LIMIT 10"
);
$historyRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/header.php';
?>

<style>
.godown-wrap {
    width: 95%;
    max-width: 1100px;
    margin: 28px auto;
}
.card-box {
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 8px 22px rgba(0,0,0,.08);
    padding: 22px;
    margin-bottom: 20px;
}
.page-title {
    margin: 0 0 16px;
    color: #3c1c7f;
    font-weight: 700;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.form-grid .full {
    grid-column: 1 / -1;
}
label {
    font-weight: 700;
    color: #2c2c2c;
    margin-bottom: 6px;
    display: block;
}
input, select, textarea {
    width: 100%;
    border: 1px solid #ccc;
    border-radius: 8px;
    padding: 10px;
}
textarea {
    resize: vertical;
    min-height: 80px;
}
.btn-save {
    background: #5b2bb4;
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 10px 18px;
    font-weight: 700;
}
.btn-geo {
    background: #0d6efd;
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 10px 14px;
    font-weight: 700;
    width: 100%;
}
.small-note {
    color: #666;
    font-size: 13px;
    margin-top: 6px;
}
.alert-msg {
    border-radius: 8px;
    padding: 10px 12px;
    margin-bottom: 14px;
    font-weight: 600;
}
.alert-success {
    background: #d4edda;
    color: #0d6832;
}
.alert-error {
    background: #fde2e2;
    color: #8a1c1c;
}
.info-list {
    margin: 0;
    padding-left: 18px;
}
.info-list li {
    margin-bottom: 4px;
}
.table-wrap {
    overflow: auto;
}
.table-wrap table {
    width: 100%;
    border-collapse: collapse;
}
.table-wrap th, .table-wrap td {
    border-bottom: 1px solid #eee;
    padding: 10px 8px;
    text-align: left;
}
.table-wrap th {
    background: #f5f0ff;
    color: #3c1c7f;
}
@media (max-width: 760px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="godown-wrap">
    <div class="mhz-page-actions" style="margin-bottom:12px;">
        <a href="location_management_dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

    <div class="card-box">
        <h2 class="page-title">Godown Location Mapping</h2>

        <?php if ($message !== ''): ?>
            <div class="alert-msg <?= $messageType === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <div class="form-grid">
                <div>
                    <label>Godown Name</label>
                    <input type="text" name="goddown_name" value="Main Godown" maxlength="120" required>
                </div>
                <div>
                    <label>Boundary Location</label>
                    <select name="location_id" id="location_id" required>
                        <option value="">Select location</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['location_id'] ?>"><?= htmlspecialchars($loc['location_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Latitude</label>
                    <input type="text" name="latitude" id="latitude" placeholder="e.g. 9.51234567" required>
                </div>
                <div>
                    <label>Longitude</label>
                    <input type="text" name="longitude" id="longitude" placeholder="e.g. 78.10345678" required>
                </div>

                <div>
                    <button type="button" class="btn-geo" onclick="fillCurrentLocation()">Use Current Location</button>
                    <div class="small-note">Pick location automatically from browser GPS.</div>
                </div>
                <div>
                    <label>Notes</label>
                    <textarea name="notes" maxlength="255" placeholder="Optional note"></textarea>
                </div>

                <div class="full">
                    <button type="submit" name="save_godown_location" class="btn-save">Save Godown Location</button>
                </div>
            </div>
        </form>

        <div class="small-note" style="margin-top:12px;">
            Save will mark this as active godown and map it to selected boundary location ID.
        </div>
    </div>

    <div class="card-box">
        <h3 class="page-title" style="font-size:22px;">Active Godown</h3>
        <?php if ($activeGodown): ?>
            <ul class="info-list">
                <li><strong>Name:</strong> <?= htmlspecialchars((string) $activeGodown['goddown_name']) ?></li>
                <li><strong>Boundary Location:</strong> <?= htmlspecialchars((string) $activeGodown['location_name']) ?> (ID: <?= (int) $activeGodown['location_id'] ?>)</li>
                <li><strong>Coordinates:</strong> <?= htmlspecialchars((string) $activeGodown['latitude']) ?>, <?= htmlspecialchars((string) $activeGodown['longitude']) ?></li>
                <li><strong>Updated:</strong> <?= htmlspecialchars((string) $activeGodown['updated_at']) ?></li>
            </ul>
        <?php else: ?>
            <p style="margin:0;color:#666;">No active godown location configured yet.</p>
        <?php endif; ?>
    </div>

    <div class="card-box">
        <h3 class="page-title" style="font-size:22px;">Recent Godown Entries</h3>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Boundary</th>
                    <th>Coordinates</th>
                    <th>Status</th>
                    <th>Updated</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$historyRows): ?>
                    <tr><td colspan="6">No records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($historyRows as $row): ?>
                        <tr>
                            <td><?= (int) $row['id'] ?></td>
                            <td><?= htmlspecialchars((string) $row['goddown_name']) ?></td>
                            <td><?= htmlspecialchars((string) $row['location_name']) ?></td>
                            <td><?= htmlspecialchars((string) $row['latitude']) ?>, <?= htmlspecialchars((string) $row['longitude']) ?></td>
                            <td><?= htmlspecialchars((string) $row['status']) ?></td>
                            <td><?= htmlspecialchars((string) $row['updated_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function fillCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Geolocation is not supported in this browser.');
        return;
    }

    navigator.geolocation.getCurrentPosition(function (position) {
        document.getElementById('latitude').value = position.coords.latitude.toFixed(8);
        document.getElementById('longitude').value = position.coords.longitude.toFixed(8);
    }, function () {
        alert('Unable to get current location. Please enter coordinates manually.');
    }, {
        enableHighAccuracy: true,
        timeout: 12000,
        maximumAge: 0
    });
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>

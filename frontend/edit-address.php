<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/location_boundary.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$address_id = (int) ($_GET['id'] ?? 0);
$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
$error = '';

if ($address_id <= 0) {
    $redirect_url = 'addresses.php' . ($is_embed ? '?embed=1' : '');
    header('Location: ' . $redirect_url);
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM user_addresses WHERE id = ? AND user_id = ?');
$stmt->execute([$address_id, $user_id]);
$address = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$address) {
    $redirect_url = 'addresses.php?error=not_found' . ($is_embed ? '&embed=1' : '');
    header('Location: ' . $redirect_url);
    exit;
}

$form = [
    'address_type' => $_POST['address_type'] ?? (string) ($address['address_type'] ?? 'Home'),
    'place_name' => trim((string) ($_POST['place_name'] ?? ($address['place_name'] ?? ''))),
    'flat_number' => trim((string) ($_POST['flat_number'] ?? ($address['flat_number'] ?? ''))),
    'building_name' => trim((string) ($_POST['building_name'] ?? ($address['building_name'] ?? ''))),
    'address_search' => trim((string) ($_POST['address_search'] ?? implode(', ', array_filter([
        $address['street_address'] ?? '',
        $address['area'] ?? '',
        $address['city'] ?? '',
        $address['pincode'] ?? '',
    ])))),
    'street_address' => trim((string) ($_POST['street_address'] ?? ($address['street_address'] ?? ''))),
    'landmark' => trim((string) ($_POST['landmark'] ?? ($address['landmark'] ?? ''))),
    'area' => trim((string) ($_POST['area'] ?? ($address['area'] ?? ''))),
    'city' => trim((string) ($_POST['city'] ?? ($address['city'] ?? ''))),
    'state' => trim((string) ($_POST['state'] ?? ($address['state'] ?? 'Tamil Nadu'))),
    'pincode' => trim((string) ($_POST['pincode'] ?? ($address['pincode'] ?? ''))),
    'latitude' => trim((string) ($_POST['latitude'] ?? (string) ($address['latitude'] ?? ''))),
    'longitude' => trim((string) ($_POST['longitude'] ?? (string) ($address['longitude'] ?? ''))),
    'is_default' => isset($_POST['is_default']) ? '1' : (!empty($address['is_default']) ? '1' : '0'),
];

if (!in_array($form['address_type'], ['Home', 'Work', 'Other'], true)) {
    $form['address_type'] = 'Home';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $latitude = is_numeric($form['latitude']) ? (float) $form['latitude'] : null;
    $longitude = is_numeric($form['longitude']) ? (float) $form['longitude'] : null;

    if ($form['street_address'] === '') {
        $error = 'Street address is required.';
    } elseif ($form['city'] === '') {
        $error = 'City is required.';
    } elseif (!preg_match('/^\d{6}$/', $form['pincode'])) {
        $error = 'Enter a valid 6-digit pincode.';
    } elseif (!mhnz_validate_coordinate_range($latitude, $longitude)) {
        $error = 'Use current location or search and select a deliverable address before updating.';
    } else {
        $boundaryMatch = mhnz_match_service_location_by_coordinates($pdo, $latitude, $longitude);
        if (empty($boundaryMatch['available'])) {
            $error = $boundaryMatch['message'] ?? 'This address is outside our delivery boundary.';
        }
    }

    if ($error === '' && in_array($form['address_type'], ['Home', 'Work'], true)) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM user_addresses WHERE user_id = ? AND address_type = ? AND id != ?');
        $stmt->execute([$user_id, $form['address_type'], $address_id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $error = $form['address_type'] . ' address already exists. Please use a different type or edit the existing one.';
        }
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();

            if ($form['is_default'] === '1') {
                $stmt = $pdo->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ? AND id != ?');
                $stmt->execute([$user_id, $address_id]);
            }

            $stmt = $pdo->prepare("
                UPDATE user_addresses SET
                    address_type = ?,
                    place_name = ?,
                    flat_number = ?,
                    building_name = ?,
                    street_address = ?,
                    landmark = ?,
                    area = ?,
                    city = ?,
                    state = ?,
                    pincode = ?,
                    latitude = ?,
                    longitude = ?,
                    is_default = ?
                WHERE id = ? AND user_id = ?
            ");

            $stmt->execute([
                $form['address_type'],
                $form['place_name'],
                $form['flat_number'],
                $form['building_name'],
                $form['street_address'],
                $form['landmark'],
                $form['area'],
                $form['city'],
                $form['state'] !== '' ? $form['state'] : 'Tamil Nadu',
                $form['pincode'],
                $latitude,
                $longitude,
                $form['is_default'] === '1' ? 1 : 0,
                $address_id,
                $user_id,
            ]);

            $pdo->commit();

            $redirect_url = 'addresses.php?success=updated';
            if ($is_embed) {
                $redirect_url .= '&embed=1';
            }

            header('Location: ' . $redirect_url);
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = 'Failed to update address: ' . $e->getMessage();
        }
    }
}

if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<style>
.form-container {
    max-width: 760px;
    margin: 40px auto;
    padding: 32px;
    background: #fff;
    border-radius: 18px;
    box-shadow: 0 2px 18px rgba(15, 23, 42, 0.08);
}

.form-header {
    margin-bottom: 28px;
}

.form-header h1 {
    font-size: 28px;
    margin-bottom: 8px;
    color: #111827;
}

.form-header p {
    color: #6b7280;
}

.form-group {
    margin-bottom: 22px;
}

.form-label {
    display: block;
    margin-bottom: 8px;
    color: #374151;
    font-weight: 600;
    font-size: 14px;
}

.form-input {
    width: 100%;
    padding: 13px 15px;
    border: 2px solid #e5e7eb;
    border-radius: 10px;
    font-size: 15px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-input:focus {
    outline: none;
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.12);
}

.form-textarea {
    min-height: 110px;
    resize: vertical;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.address-type-selection {
    display: flex;
    gap: 12px;
}

.address-type-option {
    flex: 1;
    position: relative;
}

.address-type-option input {
    position: absolute;
    opacity: 0;
}

.address-type-label {
    display: block;
    padding: 16px;
    border: 2px solid #e5e7eb;
    border-radius: 14px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 600;
    color: #374151;
}

.address-type-option input:checked + .address-type-label {
    border-color: #f59e0b;
    background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%);
    color: #fff;
}

.address-type-label:hover {
    border-color: #f59e0b;
}

.location-btn {
    width: 100%;
    padding: 15px;
    border: none;
    border-radius: 12px;
    background: linear-gradient(135deg, #059669 0%, #10b981 100%);
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    box-shadow: 0 8px 20px rgba(5, 150, 105, 0.2);
}

.location-btn:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}

.location-status {
    margin-top: 12px;
}

.alert {
    padding: 14px 16px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 14px;
}

.alert-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 10px;
}

.checkbox-group input {
    width: 18px;
    height: 18px;
}

.form-actions {
    display: flex;
    gap: 12px;
    margin-top: 30px;
}

.btn {
    flex: 1;
    padding: 14px 18px;
    border: none;
    border-radius: 12px;
    font-weight: 700;
    font-size: 15px;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
}

.btn-primary {
    background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%);
    color: #fff;
}

.btn-secondary {
    background: #f3f4f6;
    color: #374151;
}

@media (max-width: 768px) {
    .form-container {
        margin: 20px auto;
        padding: 24px;
    }

    .form-row {
        grid-template-columns: 1fr;
    }

    .address-type-selection {
        flex-direction: column;
    }

    .form-actions {
        flex-direction: column;
    }
}
</style>

<div class="form-container">
    <div class="form-header">
        <h1><i class="fa fa-pen-to-square"></i> Edit Address</h1>
        <p>Keep this address inside your configured delivery boundary before saving changes.</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">
            <i class="fa fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label class="form-label">Address Type *</label>
            <div class="address-type-selection">
                <?php foreach (['Home', 'Work', 'Other'] as $type): ?>
                    <div class="address-type-option">
                        <input
                            type="radio"
                            name="address_type"
                            value="<?= $type ?>"
                            id="type-<?= strtolower($type) ?>"
                            <?= $form['address_type'] === $type ? 'checked' : '' ?>
                        >
                        <label for="type-<?= strtolower($type) ?>" class="address-type-label">
                            <i class="fa <?= $type === 'Home' ? 'fa-house' : ($type === 'Work' ? 'fa-briefcase' : 'fa-location-dot') ?>"></i><br>
                            <?= $type ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group" id="place-name-group"<?= $form['address_type'] === 'Other' ? '' : ' style="display:none;"' ?>>
            <label for="place_name" class="form-label">Place Name</label>
            <input type="text" name="place_name" id="place_name" class="form-input" placeholder="e.g. Friend's House" value="<?= htmlspecialchars($form['place_name']) ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="flat_number" class="form-label">Flat / Door No.</label>
                <input type="text" name="flat_number" id="flat_number" class="form-input" placeholder="e.g. 12B, Flat 101" value="<?= htmlspecialchars($form['flat_number']) ?>">
            </div>
            <div class="form-group">
                <label for="building_name" class="form-label">Building / Apartment</label>
                <input type="text" name="building_name" id="building_name" class="form-input" placeholder="Building name" value="<?= htmlspecialchars($form['building_name']) ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="address_search" class="form-label">Search Deliverable Address</label>
            <input
                type="text"
                name="address_search"
                id="address_search"
                class="form-input"
                placeholder="Type area, street, landmark or pincode"
                autocomplete="off"
                value="<?= htmlspecialchars($form['address_search']) ?>"
            >
            <div id="addressSuggestions" class="mhnz-address-suggestions"></div>
        </div>

        <div class="form-group">
            <button type="button" id="useLocationBtn" class="location-btn">
                <i class="fa fa-location-crosshairs"></i>
                <span id="locationBtnText">Use My Current Location</span>
            </button>
            <div id="locationStatus" class="location-status"></div>
        </div>

        <div class="form-group">
            <label for="street_address" class="form-label">Street Address *</label>
            <textarea name="street_address" id="street_address" class="form-input form-textarea" placeholder="Street, area, locality" required><?= htmlspecialchars($form['street_address']) ?></textarea>
        </div>

        <div class="form-group">
            <label for="landmark" class="form-label">Landmark</label>
            <input type="text" name="landmark" id="landmark" class="form-input" placeholder="Nearby landmark for easy delivery" value="<?= htmlspecialchars($form['landmark']) ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="area" class="form-label">Area</label>
                <input type="text" name="area" id="area" class="form-input" placeholder="Area / Locality" value="<?= htmlspecialchars($form['area']) ?>">
            </div>
            <div class="form-group">
                <label for="city" class="form-label">City *</label>
                <input type="text" name="city" id="city" class="form-input" placeholder="City" required value="<?= htmlspecialchars($form['city']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="state" class="form-label">State</label>
                <input type="text" name="state" id="state" class="form-input" value="<?= htmlspecialchars($form['state'] !== '' ? $form['state'] : 'Tamil Nadu') ?>" readonly>
            </div>
            <div class="form-group">
                <label for="pincode" class="form-label">Pincode *</label>
                <input type="text" name="pincode" id="pincode" class="form-input" placeholder="6-digit pincode" pattern="[0-9]{6}" maxlength="6" inputmode="numeric" required value="<?= htmlspecialchars($form['pincode']) ?>">
            </div>
        </div>

        <input type="hidden" name="latitude" id="latitude" value="<?= htmlspecialchars($form['latitude']) ?>">
        <input type="hidden" name="longitude" id="longitude" value="<?= htmlspecialchars($form['longitude']) ?>">

        <div class="form-group">
            <label class="checkbox-group">
                <input type="checkbox" name="is_default" <?= $form['is_default'] === '1' ? 'checked' : '' ?>>
                <span>Set as default address</span>
            </label>
        </div>

        <div class="form-actions">
            <a href="addresses.php<?= $is_embed ? '?embed=1' : '' ?>" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="fa fa-save"></i> Update Address
            </button>
        </div>
    </form>
</div>

<script src="<?= asset_version('js/address-boundary.js') ?>"></script>
<script>
document.querySelectorAll('[name="address_type"]').forEach((radio) => {
    radio.addEventListener('change', function () {
        const placeNameGroup = document.getElementById('place-name-group');
        placeNameGroup.style.display = this.value === 'Other' ? 'block' : 'none';
    });
});

document.addEventListener('DOMContentLoaded', function () {
    window.MahinzoAddressBoundary.createManager({
        form: document.querySelector('form'),
        searchInput: document.getElementById('address_search'),
        suggestionsElement: document.getElementById('addressSuggestions'),
        statusElement: document.getElementById('locationStatus'),
        currentLocationButton: document.getElementById('useLocationBtn'),
        currentLocationButtonLabel: document.getElementById('locationBtnText'),
        streetInput: document.getElementById('street_address'),
        landmarkInput: document.getElementById('landmark'),
        areaInput: document.getElementById('area'),
        cityInput: document.getElementById('city'),
        stateInput: document.getElementById('state'),
        pincodeInput: document.getElementById('pincode'),
        latitudeInput: document.getElementById('latitude'),
        longitudeInput: document.getElementById('longitude'),
        defaultStatusText: 'Search and select a deliverable address, or use your current location.',
        currentLocationButtonText: 'Use My Current Location',
        invalidateFields: [
            document.getElementById('area'),
            document.getElementById('city'),
            document.getElementById('pincode')
        ]
    });
});
</script>

<?php
if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
}
?>

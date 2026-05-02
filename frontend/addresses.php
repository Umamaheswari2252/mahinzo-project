<?php
require_once __DIR__ . '/includes/config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch all user addresses
try {
    $stmt = $pdo->prepare("
        SELECT * FROM user_addresses 
        WHERE user_id = ? 
        ORDER BY is_default DESC, created_at DESC
    ");
    $stmt->execute([$user_id]);
    $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $addresses = [];
}

// Check which primary address types exist
$existing_types = [];
foreach ($addresses as $addr) {
    if (in_array($addr['address_type'], ['Home', 'Work'])) {
        $existing_types[$addr['address_type']] = true;
    }
}

$has_home = isset($existing_types['Home']);
$has_work = isset($existing_types['Work']);

$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    // Load Font Awesome and BASE_CONFIG for embed mode
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<style>
.addresses-container {
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 20px;
}

.page-header {
    margin-bottom: 30px;
}

.page-header h1 {
    font-size: 32px;
    margin-bottom: 8px;
    color: #1f2937;
    font-weight: 700;
}

.add-address-btn {
    display: inline-block;
    padding: 14px 32px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    text-decoration: none;
    border-radius: 12px;
    font-weight: 600;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
    transition: all 0.3s;
    border: none;
    cursor: pointer;
}

.add-address-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
}

.addresses-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 24px;
    margin-top: 30px;
}

.address-card {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    position: relative;
    transition: all 0.3s;
    border: 2px solid transparent;
}

.address-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0,0,0,0.12);
}

.address-card.default {
    border-color: #10b981;
}

.address-type {
    display: inline-block;
    padding: 6px 16px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 16px;
}

.address-type.home {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
}

.address-type.work {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
}

.address-type.other {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
}

.default-badge {
    position: absolute;
    top: 20px;
    right: 20px;
    background: #10b981;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}

.address-details h3 {
    font-size: 18px;
    color: #1f2937;
    margin: 0 0 12px 0;
    font-weight: 600;
}

.address-text {
    color: #6b7280;
    font-size: 15px;
    line-height: 1.6;
    margin-bottom: 12px;
}

.address-meta {
    display: flex;
    gap: 16px;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #e5e7eb;
    font-size: 13px;
    color: #9ca3af;
}

.address-actions {
    display: flex;
    gap: 10px;
    margin-top: 16px;
}

.action-btn {
    flex: 1;
    padding: 10px 16px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    text-align: center;
    text-decoration: none;
    transition: all 0.2s;
    border: none;
    cursor: pointer;
}

.edit-btn {
    background: #f3f4f6;
    color: #374151;
}

.edit-btn:hover {
    background: #e5e7eb;
}

.delete-btn {
    background: #fef2f2;
    color: #dc2626;
}

.delete-btn:hover {
    background: #fee2e2;
}

.default-btn {
    background: #ecfdf5;
    color: #059669;
}

.default-btn:hover {
    background: #d1fae5;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
    background: white;
    border-radius: 16px;
}

.empty-state-icon {
    font-size: 80px;
    margin-bottom: 20px;
    opacity: 0.6;
}

@media (max-width: 768px) {
    .addresses-grid {
        grid-template-columns: 1fr;
    }
}
</style>

 <div class="addresses-container">
    <?php if (!$is_embed): ?>
    <div class="page-header">
        <h1><i class="fa fa-location-dot"></i> My Addresses</h1>
        <p style="color: #6b7280; font-size: 16px;">Manage your delivery addresses</p>
    </div>
    <?php endif; ?>

    <?php if ($is_embed): ?>
        <button type="button" class="add-address-btn" data-profile-address-action="new">
            <i class="fa fa-plus"></i> Add New Address
        </button>
    <?php else: ?>
        <button class="add-address-btn" onclick="window.location.href='add-address.php<?= $is_embed ? '?embed=1' : '' ?>'">
            <i class="fa fa-plus"></i> Add New Address
        </button>
    <?php endif; ?>
    
    <?php if ($has_home && $has_work): ?>
        <p style="color: #6b7280; font-size: 14px; margin-top: 12px;">
            <i class="fa fa-info-circle"></i> You already have Home and Work addresses. You can add unlimited "Other" addresses.
        </p>
    <?php elseif ($has_home): ?>
        <p style="color: #6b7280; font-size: 14px; margin-top: 12px;">
            <i class="fa fa-info-circle"></i> You have a Home address. You can add one Work address and unlimited "Other" addresses.
        </p>
    <?php elseif ($has_work): ?>
        <p style="color: #6b7280; font-size: 14px; margin-top: 12px;">
            <i class="fa fa-info-circle"></i> You have a Work address. You can add one Home address and unlimited "Other" addresses.
        </p>
    <?php else: ?>
        <p style="color: #6b7280; font-size: 14px; margin-top: 12px;">
            <i class="fa fa-info-circle"></i> You can add one Home address, one Work address, and unlimited "Other" addresses.
        </p>
    <?php endif; ?>

    <?php if (empty($addresses)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">📍</div>
            <h2 style="color: #374151; font-size: 24px; margin-bottom: 12px;">No Addresses Saved</h2>
            <p style="color: #6b7280; margin-bottom: 24px;">Add your first delivery address to get started</p>
        </div>
    <?php else: ?>
        <div class="addresses-grid">
            <?php foreach ($addresses as $address): ?>
            <?php
            $address_location = implode(', ', array_filter([
                trim((string) ($address['area'] ?? '')),
                trim((string) ($address['city'] ?? '')),
            ]));
            $address_payload = [
                'addressId' => (int) ($address['id'] ?? 0),
                'addressType' => (string) ($address['address_type'] ?? 'Home'),
                'placeName' => (string) ($address['place_name'] ?? ''),
                'locationName' => $address_location,
                'currentLocationUsed' => '0',
                'flatFloor' => (string) ($address['flat_number'] ?? ''),
                'buildingName' => (string) ($address['building_name'] ?? ''),
                'streetAddress' => (string) ($address['street_address'] ?? ''),
                'landmark' => (string) ($address['landmark'] ?? ''),
                'area' => (string) ($address['area'] ?? ''),
                'city' => (string) ($address['city'] ?? ''),
                'state' => (string) ($address['state'] ?? 'Tamil Nadu'),
                'pincode' => (string) ($address['pincode'] ?? ''),
                'latitude' => ($address['latitude'] ?? '') !== '' ? (string) $address['latitude'] : '',
                'longitude' => ($address['longitude'] ?? '') !== '' ? (string) $address['longitude'] : '',
                'isDefault' => !empty($address['is_default']) ? '1' : '0',
            ];
            ?>
            <div class="address-card <?= $address['is_default'] ?'default' : '' ?>">
                <?php if ($address['is_default']): ?>
                <span class="default-badge">Default</span>
                <?php endif; ?>

                <span class="address-type <?= strtolower($address['address_type']) ?>">
                    <?php if ($address['address_type'] === 'Other' && !empty($address['place_name'])): ?>
                        <?= htmlspecialchars($address['place_name']) ?>
                    <?php else: ?>
                        <i class="fa <?= $address['address_type'] === 'Home' ? 'fa-house' : ($address['address_type'] === 'Work' ? 'fa-briefcase' : 'fa-location-dot') ?>"></i>
                        <?= htmlspecialchars($address['address_type']) ?>
                    <?php endif; ?>
                </span>

                <div class="address-details">
                    <?php if (!empty($address['name'])): ?>
                    <h3><?= htmlspecialchars($address['name']) ?></h3>
                    <?php endif; ?>

                    <div class="address-text">
                        <?php if (!empty($address['flat_number'])): ?>
                            <?= htmlspecialchars($address['flat_number']) ?>,
                        <?php endif; ?>
                        <?php if (!empty($address['building_name'])): ?>
                            <?= htmlspecialchars($address['building_name']) ?>,<br>
                        <?php endif; ?>
                        <?= htmlspecialchars($address['street_address']) ?><br>
                        <?php if (!empty($address['landmark'])): ?>
                            <strong>Landmark:</strong> <?= htmlspecialchars($address['landmark']) ?><br>
                        <?php endif; ?>
                        <?php if (!empty($address['area'])): ?>
                            <?= htmlspecialchars($address['area']) ?>,
                        <?php endif; ?>
                        <?= htmlspecialchars($address['city']) ?> - <?= htmlspecialchars($address['pincode']) ?>
                    </div>

                    <?php if (!empty($address['phone'])): ?>
                    <div class="address-meta">
                        <span><i class="fa fa-phone"></i> <?= htmlspecialchars($address['phone']) ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="address-actions">
                    <?php if ($is_embed): ?>
                        <button
                            type="button"
                            class="action-btn edit-btn"
                            data-profile-address-action="edit"
                            data-address-mode="edit"
                            data-address-payload='<?= htmlspecialchars(json_encode($address_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}', ENT_QUOTES) ?>'
                            data-address-id="<?= (int) $address['id'] ?>"
                            data-address-type="<?= htmlspecialchars((string) ($address['address_type'] ?? 'Home')) ?>"
                            data-address-is-default="<?= !empty($address['is_default']) ? '1' : '0' ?>"
                        >
                            <i class="fa fa-edit"></i> Edit
                        </button>
                    <?php else: ?>
                        <a href="edit-address.php?id=<?= $address['id'] ?><?= $is_embed ? '&embed=1' : '' ?>" class="action-btn edit-btn">
                            <i class="fa fa-edit"></i> Edit
                        </a>
                    <?php endif; ?>
                    <?php if (!$address['is_default']): ?>
                    <button class="action-btn default-btn" onclick="setDefault(<?= $address['id'] ?>)">
                        <i class="fa fa-check"></i> Set Default
                    </button>
                    <?php endif; ?>
                    <button class="action-btn delete-btn" data-address-id="<?= (int) $address['id'] ?>" onclick="deleteAddress(<?= $address['id'] ?>)">
                        <i class="fa fa-trash"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
function setDefault(addressId) {
    if (!confirm('Set this as your default address?')) return;
    
    fetch('ajax/set-default-address.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({address_id: addressId})
    })
    .then(res => {
        if (!res.ok) {
            throw new Error('Network response was not ok');
        }
        return res.json();
    })
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Failed to set default address');
        }
    })
    .catch(err => {
        console.error('Set default error:', err);
        alert('Error setting default address: ' + err.message);
    });
}

function deleteAddress(addressId) {
    if (!confirm('Are you sure you want to delete this address?')) return;
    
    fetch('ajax/delete-address.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({address_id: addressId})
    })
    .then(res => {
        if (!res.ok) {
            throw new Error('Network response was not ok');
        }
        return res.json();
    })
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Failed to delete address');
        }
    })
    .catch(err => {
        console.error('Delete error:', err);
        alert('Error deleting address: ' + err.message);
    });
}
</script>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?>

<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Fetch towns/locations, excluding top-level company 'Mahinzo'
$stmt = $pdo->prepare("SELECT location_id, location_name FROM locations WHERE location_name != ? ORDER BY location_name ASC");
$stmt->execute(['Mahinzo']);
$towns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Mahinzo Locations';
require_once __DIR__ . '/header.php';
?>

<style>
.mhz-locations-hero {
  background: #450564e3;
  color: #fff;
  padding: 20px 0 15px 0;
  text-align: center;
  border-radius: 0 0 20px 20px;
  margin: 0 auto 20px auto;
  max-width: 700px;
  box-shadow: 0 4px 16px rgba(91,43,180,0.08);
}
.mhz-locations-hero h1 {
  font-size: 2rem;
  font-weight: 700;
  margin-bottom: 8px;
  letter-spacing: 1px;
}
.mhz-locations-hero p {
  font-size: 1rem;
  opacity: 0.92;
  margin-bottom: 0;
}
.mhz-locations-list {
  max-width: 700px;
  margin: 0 auto;
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 4px 18px rgba(91,43,180,0.07);
  padding: 32px 24px 24px 24px;
}
.mhz-locations-row {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  justify-content: center;
}
.mhz-list-title {
  font-size: 1.5rem;
  font-weight: 800;
  color: #320455d5;
  margin-bottom: 18px;
  text-align: center;
}
.mhz-location-btn {
  display: inline-block;
  width: auto;
  min-width: 140px;
  margin-bottom: 0;
  margin-right: 0;
  padding: 14px 18px;
  background: #450564e3;
  color: #fff;
  border: none;
  border-radius: 10px;
  font-size: 1.08rem;
  font-weight: 500;
  text-align: center;
  transition: background 0.2s, box-shadow 0.2s;
  box-shadow: 0 2px 8px rgba(91,43,180,0.06);
  cursor: pointer;
  letter-spacing: 0.5px;
}
.mhz-location-btn:hover {
  background: #450564e3;
  color: #fff;
  box-shadow: 0 4px 16px rgba(91,43,180,0.13);
}
.mhz-back-link {
  display: block;
  margin: 18px auto 0 auto;
  text-align: center;
  color: #5b2bb4;
  font-weight: 500;
  text-decoration: none;
  font-size: 1rem;
}
.mhz-header-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 18px;
  flex-wrap: wrap;
  gap: 12px;
}
.mhz-add-location-btn {
  display: inline-block;
  padding: 10px 20px;
  background: #450564e3;
  color: #fff;
  border: none;
  border-radius: 8px;
  font-size: 0.95rem;
  font-weight: 500;
  text-decoration: none;
  transition: background 0.2s, box-shadow 0.2s;
  box-shadow: 0 2px 8px rgba(91,43,180,0.06);
}
.mhz-add-location-btn:hover {
  background: #450564e3;
  color: #fff;
  box-shadow: 0 4px 16px rgba(91,43,180,0.13);
}
</style>

<div class="mhz-locations-hero">
  <h1>Mahinzo Branches</h1>
  <p>India's Smart Retail Platform</p>
</div>

<div class="mhz-locations-list">
  <div class="mhz-header-actions">
    <a href="location_management_dashboard.php" class="back-btn">← Back to Dashboard</a>
    <a href="location_create.php" class="mhz-add-location-btn">+ Add New Branch</a>
  </div>
  <div class="mhz-list-title">Select a Branch</div>
  <div class="mhz-locations-row">
    <?php foreach ($towns as $town): ?>
      <form method="get" action="<?php echo BASE_PATH; ?>inventory_management/dashboard.php" style="margin-bottom:0;">
        <input type="hidden" name="location_id" value="<?= (int)$town['location_id'] ?>">
        <button type="submit" class="mhz-location-btn">
          <?= htmlspecialchars($town['location_name']) ?>
        </button>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>

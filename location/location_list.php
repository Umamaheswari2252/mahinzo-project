<?php
require_once __DIR__ . '/../db.php';

$page_title = "Location List";
/* ============================
   DELETE LOCATION (POST)
============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['delete_id'])) {

    $delete_id = intval($_POST['delete_id']);

    // Optional — check if child locations exist
    $childCount = $pdo->prepare("
        SELECT COUNT(*) FROM locations
        WHERE parent_location_id = ?
    ");
    $childCount->execute([$delete_id]);
    $hasChildren = $childCount->fetchColumn();

    if ($hasChildren > 0) {
        header("Location: location_list.php?error=has_children");
        exit;
    }

    $stmt = $pdo->prepare("DELETE FROM locations WHERE location_id = ?");
    $stmt->execute([$delete_id]);

    header("Location: location_list.php?deleted=1");
    exit;
}

// Include header after POST processing to avoid "headers already sent" error
require_once __DIR__ . '/header.php';

/* Fetch locations with parent names */
$rows = $pdo->query("
   SELECT l.*,
   (SELECT location_name FROM locations p 
    WHERE p.location_id = l.parent_location_id) AS parent_name
   FROM locations l
   ORDER BY l.location_id DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<style>
.container {
  max-width:1150px;
  margin:25px auto;
  background:#fff;
  border-radius:14px;
  padding:25px 30px;
  box-shadow:0 10px 28px rgba(0,0,0,.08);
}

.topbar {
  display:flex;
  justify-content:space-between;
  align-items:center;
  margin-bottom:10px;
  flex-wrap:wrap;
}

h2 {
  margin:0;
  color:#2c1468;
  font-weight:700;
}

.action-btns {
  display:flex;
  gap:10px;
  flex-wrap:wrap;
}

.btn-main {
  background:#2c1468;
  color:#fff;
  padding:10px 14px;
  border-radius:8px;
  text-decoration:none;
  font-weight:600;
}

.btn-main:hover { opacity:.9; }

table {
  width:100%;
  border-collapse:collapse;
  margin-top:10px;
}

thead {
  background:#2c1468;
  color:#fff;
}

th, td {
  padding:10px 8px;
  border-bottom:1px solid #ddd;
}

tbody tr:hover {
  background:#faf7ff;
}

.badge {
  padding:6px 10px;
  border-radius:8px;
  font-size:12px;
  font-weight:700;
}

.badge-active {
  background:#d4edda;
  color:#0d6832;
  border:1px solid #b9e7c8;
}

.badge-inactive {
  background:#fde2e2;
  color:#8a1c1c;
  border:1px solid #f5b9b9;
}

.parent-name {
  font-size:12px;
  color:#5b2bb4;
  font-weight:600;
}

.action-col {
  display:flex;
  gap:6px;
  flex-wrap:wrap;
}

.btn-small {
  padding:6px 10px;
  border-radius:6px;
  font-size:13px;
  text-decoration:none;
  color:#fff;
}

.btn-edit { background:#198754; }
.btn-view { background:#0d6efd; }
.btn-delete { background:#dc3545; }
</style>


<div class="container">
<?php if(isset($_GET['deleted'])): ?>
  <div class="alert alert-success">✅ Location deleted successfully.</div>
<?php endif; ?>

<?php if(isset($_GET['error']) && $_GET['error']=='has_children'): ?>
  <div class="alert alert-danger">
    ⚠ Cannot delete — this location has sub-locations under it.
  </div>
<?php endif; ?>

  <div class="topbar">
    <h2>📋 Branch Status</h2>
    <div class="action-btns">
      <a href="location_management_dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

  </div>


  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Branch Name</th>
        <th>Code</th>
        <th>Parent</th>
        <th>District</th>
        <th>Status</th>
        <th style="width:230px;">Actions</th>
      </tr>
    </thead>

    <tbody>

    <?php if($rows): ?>
    <?php foreach($rows as $r): ?>
      <tr>
        <td><?= $r['location_id'] ?></td>

        <td>
          <strong><?= htmlspecialchars($r['location_name']) ?></strong>

          <?php if($r['parent_name']): ?>
            <div class="parent-name">
              ⤷ <?= htmlspecialchars($r['parent_name']) ?>
            </div>
          <?php else: ?>
            <div style="color:#777;font-size:12px;">Top Level</div>
          <?php endif; ?>
        </td>

        <td><?= $r['location_code'] ?></td>
        <td><?= $r['parent_name'] ?: '—' ?></td>
        <td><?= $r['district'] ?: '-' ?></td>

        <td>
          <?php if($r['status']): ?>
            <span class="badge badge-active">Active</span>
          <?php else: ?>
            <span class="badge badge-inactive">Inactive</span>
          <?php endif; ?>
        </td>

        <td class="action-col">

  <a class="btn-small btn-edit"
     href="location_create.php?id=<?= $r['location_id'] ?>">
     ✏ Edit
  </a>

  <a class="btn-small btn-view"
     href="location_view.php?id=<?= $r['location_id'] ?>">
     👁 View
  </a>

  <a class="btn-small"
     style="background:#ff9800;"
     href="location_polygon_draw.php?location_id=<?= $r['location_id'] ?>">
     🟣 Draw Boundary
  </a>

  <a class="btn-small"
     style="background:#0b63ce;"
     href="view_service_area.php?location_id=<?= $r['location_id'] ?>">
     🔍 View Area
  </a>

  <form method="post" style="display:inline;"
        onsubmit="return confirmDelete('<?= htmlspecialchars($r['location_name']) ?>')">

    <input type="hidden" name="delete_id"
           value="<?= $r['location_id'] ?>">

    <button type="submit" class="btn-small btn-delete">
      🗑 Delete
    </button>
  </form>

</td>

      </tr>
    <?php endforeach; ?>

    <?php else: ?>
      <tr>
        <td colspan="7" style="text-align:center;color:#777;">
          No locations found.
        </td>
      </tr>
    <?php endif; ?>

    </tbody>
  </table>

</div>
<script>
function confirmDelete(name){
  return confirm(
    "⚠ Are you sure you want to delete this location?\n\n" +
    "Location: " + name +
    "\n\nThis action cannot be undone."
  );
}
</script>
<?php include __DIR__ . '/footer.php'; ?>

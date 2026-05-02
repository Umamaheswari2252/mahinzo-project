<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/header.php';

$id = $_GET['id'] ?? 0;

$stmt = $pdo->prepare("
    SELECT l.*,
    (SELECT location_name FROM locations p 
     WHERE p.location_id = l.parent_location_id) AS parent_name
    FROM locations l
    WHERE l.location_id = ?
");
$stmt->execute([$id]);
$location = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$location) {
    die("<div style='text-align:center;margin-top:50px;'>❌ Location not found</div>");
}
?>

<style>
.container {
  max-width: 900px;
  margin: 30px auto;
  background:#fff;
  border-radius:14px;
  padding:35px 40px;
  box-shadow:0 8px 25px rgba(0,0,0,.08);
}
h2 {
  text-align:center;
  color:#2c1468;
  margin-bottom:20px;
}
.section-title {
  margin-top:25px;
  font-size:15px;
  font-weight:700;
  color:#2c1468;
  border-left:6px solid #f29b1d;
  padding-left:8px;
}
.detail-grid {
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:14px 18px;
  margin-top:10px;
}
.detail-grid label {
  font-weight:600;
  color:#2c1468;
}
.detail-grid div {
  background:#f7f7ff;
  padding:8px 12px;
  border-radius:8px;
  color:#333;
  word-break:break-word;
}
.badge {
  padding:6px 10px;
  border-radius:8px;
  font-size:12px;
  font-weight:700;
}
.badge-active { background:#d4edda; color:#0d6832; }
.badge-inactive { background:#fde2e2; color:#8a1c1c; }
.btn-bar {
  display:flex;
  justify-content:space-between;
  flex-wrap:wrap;
  gap:10px;
  margin-top:25px;
}
.btn {
  background:#2c1468;
  color:#fff;
  padding:10px 16px;
  border-radius:8px;
  text-decoration:none;
  border:none;
  cursor:pointer;
  font-weight:600;
}
.btn:hover { opacity:.9; }
.print-btn { background:#198754; }
.csv-btn { background:#0d6efd; }
@media(max-width:768px){
  .detail-grid { grid-template-columns:1fr; }
  .btn-bar { flex-direction:column; }
}
</style>


<div class="container" id="location-details">

  <h2>📍 Location Details</h2>


  <!-- BASIC DETAILS -->
  <div class="section-title">Location Identity</div>
  <div class="detail-grid">

    <label>Location Name</label>
    <div><?= htmlspecialchars($location['location_name']) ?></div>

    <label>Display Name</label>
    <div><?= htmlspecialchars($location['display_name'] ?? '-') ?></div>

    <label>Short Code</label>
    <div><?= htmlspecialchars($location['short_code']) ?></div>

    <label>Location Code</label>
    <div><?= htmlspecialchars($location['location_code']) ?></div>

    <label>Parent Location</label>
    <div>
      <?= $location['parent_name'] 
          ? htmlspecialchars($location['parent_name']) 
          : 'Top Level' ?>
    </div>

    <label>Status</label>
    <div>
      <?php if($location['status']): ?>
        <span class="badge badge-active">Active</span>
      <?php else: ?>
        <span class="badge badge-inactive">Inactive</span>
      <?php endif; ?>
    </div>

  </div>


  <!-- LOCATION DETAILS -->
  <div class="section-title">Service & Geo Profile</div>
  <div class="detail-grid">

    <label>Location Type</label>
    <div><?= htmlspecialchars($location['location_type'] ?? '-') ?></div>

    <label>Service Zone</label>
    <div><?= htmlspecialchars($location['service_zone'] ?? '-') ?></div>

    <label>District</label>
    <div><?= htmlspecialchars($location['district'] ?? '-') ?></div>

    <label>State</label>
    <div><?= htmlspecialchars($location['state'] ?? '-') ?></div>

    <label>Country</label>
    <div><?= htmlspecialchars($location['country'] ?? '-') ?></div>

    <label>Pincode</label>
    <div><?= htmlspecialchars($location['pincode'] ?? '-') ?></div>

    <label>Latitude</label>
    <div><?= htmlspecialchars($location['geo_lat'] ?? '-') ?></div>

    <label>Longitude</label>
    <div><?= htmlspecialchars($location['geo_lng'] ?? '-') ?></div>

    <label>Delivery Radius (KM)</label>
    <div><?= htmlspecialchars($location['delivery_radius_km'] ?? '-') ?></div>

  </div>


  <!-- ACTIONS -->
  <div class="btn-bar">
    <a href="location_list.php" class="back-btn">← Back to List</a>

    <button class="btn csv-btn" onclick="exportCSV()">📄 Export CSV</button>

    <button class="btn print-btn" onclick="printPDF()">🖨 Print</button>
  </div>

</div>


<script>
function exportCSV() {
  const data = <?= json_encode($location) ?>;
  let csv = "Field,Value\n";

  for (const key in data) {
    if (data[key] !== null && data[key] !== "") {
      csv += `"${key}","${String(data[key]).replace(/"/g,'""')}"\n`;
    }
  }

  const blob = new Blob([csv], {type:"text/csv"});
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = `${data.location_name}_details.csv`;
  link.click();
}


function printPDF() {
  const content = document.getElementById("location-details").innerHTML;

  const w = window.open("", "", "width=900,height=700");
  w.document.write(`
    <html>
    <head>
      <title>Location Details</title>
      <style>
        body { font-family: Segoe UI, sans-serif; margin: 40px; }
        h2 { text-align:center; color:#2c1468; }
        table { width:100%; border-collapse:collapse; margin-top:10px; }
        th, td { border:1px solid #ccc; padding:8px; }
        th { background:#2c1468; color:white; }
      </style>
    </head>
    <body>
      <h2>Location Details</h2>

      <table>
      ${Object.entries(<?= json_encode($location) ?>).map(([k,v]) => `
        <tr>
          <th>${k.replace(/_/g,' ')}</th>
          <td>${v ?? ''}</td>
        </tr>
      `).join('')}
      </table>

    </body>
    </html>
  `);

  w.document.close();
  w.print();
}
</script>

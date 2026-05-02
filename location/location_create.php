<?php
require_once __DIR__ . '/../db.php';

$page_title = "Add New Location / Ooru";

/* ===========================
   EDIT MODE — FETCH RECORD
=========================== */
$edit = null;

if (!empty($_GET['id'])) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM locations
        WHERE location_id = ?
    ");
    $stmt->execute([$_GET['id']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$edit) {
        die("<div style='margin:40px;text-align:center;'>❌ Invalid Location ID</div>");
    }

    // Set page title for UI
    $page_title = "Edit Location / Ooru";
}

/* ===========================
   FETCH PARENT LOCATIONS
=========================== */
$editParentId = $edit['parent_location_id'] ?? null;

$stmt = $pdo->prepare("
    SELECT location_id, location_name
    FROM locations
    WHERE parent_location_id IS NULL
       OR location_id = ?
    ORDER BY location_name ASC
");
$stmt->execute([$editParentId]);

$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* ===========================
   SHORT CODE GENERATOR
=========================== */
function makeShort($name)
{
    $name = strtoupper(trim($name));

    if (!str_contains($name, ' '))
        return substr($name, 0, 3);

    $parts = preg_split('/\s+/', $name);
    $code = '';

    foreach ($parts as $p) {
        $code .= substr($p, 0, 1);
        if (strlen($code) === 3) break;
    }

    return $code ?: substr($name, 0, 3);
}


/* ===========================
   AUTO SEQUENCE CODE
=========================== */
function makeLocationCode($pdo, $short)
{
    $stmt = $pdo->prepare("
        SELECT location_code
        FROM locations
        WHERE short_code = ?
        ORDER BY location_id DESC
        LIMIT 1
    ");
    $stmt->execute([$short]);

    $last = $stmt->fetchColumn();

    if (!$last)
        return $short . "-001";

    $n = intval(substr($last, -3)) + 1;

    return $short . "-" . str_pad($n, 3, '0', STR_PAD_LEFT);
}

/* ===========================
   SAVE / UPDATE FORM
=========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name   = trim($_POST['location_name']);
    $parent = $_POST['parent_location'] ?: null;

    if ($name === '') {
        $error = "Location name is required";
    }

    if (!isset($error)) {

        /* ----------------------------------
           EDIT MODE — UPDATE RECORD
        ---------------------------------- */
        if (!empty($_POST['edit_id'])) {

            $stmt = $pdo->prepare("
                UPDATE locations SET
                    parent_location_id = ?,
                    location_name = ?,
                    display_name = ?,
                    location_type = ?,
                    service_zone = ?,
                    district = ?,
                    state = ?,
                    country = ?,
                    pincode = ?,
                    geo_lat = ?,
                    geo_lng = ?,
                    delivery_radius_km = ?,
                    status = ?
                WHERE location_id = ?
            ");

            $stmt->execute([
                $parent,
                $name,
                $_POST['display_name'],
                $_POST['location_type'],
                $_POST['service_zone'],
                $_POST['district'],
                $_POST['state'],
                $_POST['country'],
                $_POST['pincode'],
                $_POST['geo_lat'],
                $_POST['geo_lng'],
                $_POST['delivery_radius_km'],
                $_POST['status'],
                $_POST['edit_id']
            ]);

            header("Location: location_list.php?updated=1");
            exit;
        }

/* ----------------------------------
   CREATE MODE — INSERT NEW
---------------------------------- */

$short = makeShort($name);
$code  = makeLocationCode($pdo, $short);

$stmt = $pdo->prepare("
    INSERT INTO locations (
        parent_location_id,
        location_name,
        display_name,
        short_code,
        location_code,
        location_type,
        service_zone,
        district,
        state,
        country,
        pincode,
        geo_lat,
        geo_lng,
        delivery_radius_km,
        status
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->execute([
    $parent,
    $name,
    $_POST['display_name'],
    $short,
    $code,
    $_POST['location_type'],
    $_POST['service_zone'],
    $_POST['district'],
    $_POST['state'],
    $_POST['country'],
    $_POST['pincode'],
    $_POST['geo_lat'],
    $_POST['geo_lng'],
    $_POST['delivery_radius_km'],
    $_POST['status']
]);
header("Location: location_list.php?created=1");
        exit;
    }
}

// Include header after POST processing to avoid "headers already sent" error
require_once __DIR__ . '/header.php';
?>

<style>
body { background:#f3f5f9; font-family:'Segoe UI',sans-serif; }

.container {
  max-width: 950px;
  margin: 30px auto;
  background:#fff;
  border-radius:12px;
  padding:30px 40px;
  box-shadow:0 8px 25px rgba(0,0,0,.08);
}

h2 {
  text-align:center;
  color:#2c1468;
  margin-bottom:20px;
}

fieldset {
  border:2px solid #e0e0e0;
  border-radius:12px;
  padding:18px 18px 10px;
  margin-top:18px;
  background:#fafafa;
  transition:0.25s;
}

fieldset:hover {
  border-color:#a78bfa;
  background:#fff;
}

legend {
  font-size:15px;
  font-weight:700;
  color:#2c1468;
  padding:0 8px;
}

label { 
  font-weight:600; 
  margin-top:8px;
  display: block;
  margin-bottom: 4px;
}

input, select {
  width:100%;
  max-width: 850px;
  margin-top:4px;
  padding:8px;
  border-radius:8px;
  border:1px solid #ccc;
  font-size:14px;
}

select {
  max-width: 250px;
}

input:focus, select:focus {
  border-color:#2c1468;
  background:#f8f6ff;
}

.readonly {
  background:#efefef;
  font-weight:600;
}

button {
  background:#2c1468;
  color:#fff;
  padding:12px 22px;
  border-radius:8px;
  border:none;
  margin-top:10px;
}

button:hover { background:#3b199e; }
</style>


<div class="container">

<h2>
  <?= $edit ? "✏ Edit Location" : "📍 Add New Branch" ?>
</h2>



<?php if(!empty($error)): ?>
<div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>


<form method="post">
    <?php if ($edit): ?>
<input type="hidden" name="edit_id" value="<?= $edit['location_id'] ?>">
<?php endif; ?>
<!-- =========================
     BRANCH MAPPING
========================= -->
<fieldset>
<legend>Branch Mapping</legend>

<label>Branch Name</label>
<input type="text" name="location_name" id="locName"
       placeholder="Example: Mahinzo / Madurai / Chennai"
       value="<?= htmlspecialchars($edit['location_name'] ?? '') ?>"
       required>

<label>Parent Location (optional)</label>
<select name="parent_location">
  <option value="">— None (Top Level) —</option>

  <?php foreach($parents as $p): ?>
  <option value="<?= $p['location_id'] ?>"
    <?= ($edit['parent_location_id'] ?? '') == $p['location_id'] ? 'selected' : '' ?>>
    <?= htmlspecialchars($p['location_name']) ?>
  </option>
  <?php endforeach; ?>
</select>
</fieldset>


<!-- =========================
     AUTO CODES
========================= -->
<fieldset>
<legend>Auto Generated Codes</legend>

<label>Short Code</label>
<input id="shortCode" class="readonly"
       value="<?= htmlspecialchars($edit['short_code'] ?? '') ?>"
       readonly>

<label>Branch Code</label>
<input id="locCode" class="readonly"
       value="<?= htmlspecialchars($edit['location_code'] ?? '') ?>"
       readonly>

<label>Display Name</label>
<input name="display_name"
       value="<?= htmlspecialchars($edit['display_name'] ?? '') ?>">
</fieldset>


<!-- =========================
     LOCATION DETAILS
========================= -->
<fieldset>
<legend> Branch Details</legend>

<label>Branch Type</label>
<select name="location_type">
  <option value="">— Select —</option>
  <option value="Metro"  <?= ($edit['location_type'] ?? '')=='Metro' ? 'selected':'' ?>>Metro</option>
  <option value="City"   <?= ($edit['location_type'] ?? '')=='City' ? 'selected':'' ?>>City</option>
  <option value="Town"   <?= ($edit['location_type'] ?? '')=='Town' ? 'selected':'' ?>>Town</option>
  <option value="Rural"  <?= ($edit['location_type'] ?? '')=='Rural' ? 'selected':'' ?>>Rural</option>
</select>


<label>Service Zone / Region</label>
<input name="service_zone"
       value="<?= htmlspecialchars($edit['service_zone'] ?? '') ?>">

<label>District</label>
<input name="district"
       value="<?= htmlspecialchars($edit['district'] ?? '') ?>">

<label>State</label>
<input name="state"
       value="<?= htmlspecialchars($edit['state'] ?? '') ?>">

<label>Pincode</label>
<input name="pincode"
       value="<?= htmlspecialchars($edit['pincode'] ?? '') ?>">

<label>Country</label>
<input name="country"
       value="<?= htmlspecialchars($edit['country'] ?? 'India') ?>">

<label>Latitude</label>
<input name="geo_lat"
       value="<?= htmlspecialchars($edit['geo_lat'] ?? '') ?>">

<label>Longitude</label>
<input name="geo_lng"
       value="<?= htmlspecialchars($edit['geo_lng'] ?? '') ?>">

<label>Delivery Radius (KM)</label>
<input type="number" name="delivery_radius_km"
       value="<?= htmlspecialchars($edit['delivery_radius_km'] ?? '') ?>">

<label>Status</label>
<select name="status">
  <option value="1" <?= ($edit['status'] ?? 1)==1 ? 'selected':'' ?>>Active</option>
  <option value="0" <?= ($edit['status'] ?? 1)==0 ? 'selected':'' ?>>Inactive</option>
</select>

</fieldset>

<br>

<button type="submit">💾 Save Branch</button>
<?php if (!empty($edit['location_id'])): ?>

<br><br>

<a href="location_polygon_draw.php?location_id=<?= $edit['location_id'] ?>"
   style="display:inline-block;
          padding:10px 16px;
          background:#530862;
          color:#fff;
          border-radius:8px;
          text-decoration:none;">
    🟣 Draw / Edit Service Boundary
</a>

<a href="view_service_area.php?location_id=<?= $edit['location_id'] ?>"
   style="display:inline-block;
          padding:10px 16px;
          background:#0b63ce;
          color:#fff;
          border-radius:8px;
          margin-left:10px;
          text-decoration:none;">
    🔍 View Service Area
</a>

<?php endif; ?>
</form>
</div>


<script>
/* Auto-generate short + location code */
document.getElementById("locName").addEventListener("blur", function(){

  if(!this.value.trim()) return;

  fetch("location_autocode.php?name="+encodeURIComponent(this.value))
  .then(r => r.json())
  .then(d => {
      document.getElementById("shortCode").value = d.short_code;
      document.getElementById("locCode").value  = d.location_code;
  });
});
</script>

<script>
// Auto-fill latitude/longitude (and optionally state/district) from pincode using Nominatim
(() => {
  const pincodeEl = document.querySelector('input[name="pincode"]');
  const latEl = document.querySelector('input[name="geo_lat"]');
  const lngEl = document.querySelector('input[name="geo_lng"]');
  const stateEl = document.querySelector('input[name="state"]');
  const districtEl = document.querySelector('input[name="district"]');

  if (!pincodeEl) return;

  let timer = null;

  function lookupPincode(code) {
    if (!code || !/^\d{6}$/.test(code)) return;

    // Use server-side proxy to avoid CORS and set a proper User-Agent
    const url = 'ajax_geocode.php?q=' + encodeURIComponent(code + ' India');

    // small UI hint
    try { pincodeEl.title = 'Looking up location...'; } catch(e){}

    fetch(url, { method: 'GET' })
      .then(r => r.json())
      .then(data => {
        pincodeEl.title = '';
        if (!Array.isArray(data) || !data.length) {
          console.log('No geocode result for pincode', code);
          return;
        }

        const res = data[0];
        if (res.lat && res.lon) {
          if (latEl) latEl.value = parseFloat(res.lat).toFixed(6);
          if (lngEl) lngEl.value = parseFloat(res.lon).toFixed(6);
        }

        // Try to extract state/district from address details if available
        if (res.address) {
          const addr = res.address;
          if (stateEl && (addr.state || addr.region)) stateEl.value = addr.state || addr.region;
          if (districtEl && (addr.county || addr.city_district || addr.suburb))
            districtEl.value = addr.county || addr.city_district || addr.suburb;
        }
      })
      .catch(err => {
        pincodeEl.title = '';
        console.error('Pincode lookup failed', err);
      });
  }

  // Debounced input handler — trigger on input and on blur (also supports paste)
  pincodeEl.addEventListener('input', function(){
    const v = this.value.trim();
    clearTimeout(timer);
    timer = setTimeout(()=> lookupPincode(v), 600);
  });

  pincodeEl.addEventListener('blur', function(){
    const v = this.value.trim();
    clearTimeout(timer);
    lookupPincode(v);
  });

})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>

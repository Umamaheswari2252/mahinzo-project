<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/header.php';

/* ================================
   FETCH ALL LOCATIONS
================================ */
$locations = $pdo->query("
    SELECT location_id, parent_location_id, location_name, short_code
    FROM locations
    ORDER BY location_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Group locations by parent */
$tree = [];
foreach ($locations as $row) {
    $tree[$row['parent_location_id']][] = $row;
}


/* ================================
   FETCH SHOPS GROUPED BY LOCATION
================================ */
$shops = $pdo->query("
    SELECT id, shop_name, location_id
    FROM shops
    ORDER BY shop_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$shopsByLocation = [];
foreach ($shops as $s) {
    $shopsByLocation[$s['location_id']][] = $s;
}


/* ================================
   RECURSIVE TREE RENDERER
================================ */
function renderTree($parentId, $tree, $shopsByLocation)
{
    if (!isset($tree[$parentId])) return;

    echo '<ul class="tree">';

    foreach ($tree[$parentId] as $loc) {

        $isTopLevel = ($loc['parent_location_id'] === null);

        echo '<li>';

        echo '<span class="loc-node" onclick="toggleChildren(this)">📍 '
            . htmlspecialchars($loc['location_name'])
            . ' <small>(' . $loc['short_code'] . ')</small>'
            . '</span>';


        /* ================================
           TOP LEVEL — ONLY ADD SUB LOCATION
        ==================================*/
        if ($isTopLevel) {

            echo ' <a class="small-btn sub-btn" 
                    href="location_create.php?parent_id='.$loc['location_id'].'">
                    ➕ Add Sub-Location
                  </a>';
        }

        /* ================================
           CHILD LEVEL — ADD SHOPS BUTTON
        ==================================*/
        else {

            echo ' <a class="small-btn shop-btn" 
                    href="<?php echo BASE_PATH; ?>shop_category_management/add_shops.php?location_id='.$loc['location_id'].'">
                    🏪 Add Shops
                  </a>';
        }


        /* ==========================================
           SHOW SHOPS DIRECTLY UNDER THIS LOCATION
        ===========================================*/
        if (!empty($shopsByLocation[$loc['location_id']])) {

            echo '<ul class="tree visible">';

            foreach ($shopsByLocation[$loc['location_id']] as $shop) {
                echo '<li>🏪 '
                    . htmlspecialchars($shop['shop_name'])
                    . '</li>';
            }

            echo '</ul>';
        }


        /* Render child locations recursively */
        renderTree($loc['location_id'], $tree, $shopsByLocation);

        echo '</li>';
    }

    echo '</ul>';
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Location Hierarchy</title>

<style>
.container-full{
  max-width:1100px;
  margin:30px auto;
  background:#fff;
  padding:35px 45px;
  border-radius:18px;
  box-shadow:0 8px 25px rgba(0,0,0,.08);
}

h2{
  color:#2c1468;
  text-align:center;
  margin-bottom:15px;
}

.tree{
  list-style:none;
  padding-left:25px;
  border-left:3px solid #ddd;
}

.tree li{
  margin:14px 0;
  position:relative;
}

.tree li::before{
  content:"";
  position:absolute;
  left:-18px;
  top:14px;
  width:14px;
  height:2px;
  background:#ccc;
}

.loc-node{
  font-weight:700;
  font-size:17px;
  color:#222;
  cursor:pointer;
}

.small-btn{
  font-size:13px;
  padding:6px 10px;
  border-radius:6px;
  background:#198754;
  color:#fff;
  text-decoration:none;
  margin-left:10px;
}

ul ul{
  display:none;
}

ul ul.visible{
  display:block;
}

/* Shops button */
.shop-btn{
  background:#5b2bb4;
}

.shop-btn:hover{
  opacity:.9;
}

.hierarchy-actions .small-btn{
  margin-left:0;
}
</style>
</head>

<body>

<div class="container-full">

  <div class="mhz-page-actions hierarchy-actions">
    <a href="location_management_dashboard.php" class="back-btn">← Back to Dashboard</a>
    <a href="location_create.php" class="small-btn"
       style="background:#2c1468;">➕ Add Top Level Location</a>
  </div>

  <h2>📍 Location Hierarchy</h2>

  <?php renderTree(null, $tree, $shopsByLocation); ?>

</div>

<script>
function toggleChildren(el){
  const kids = el.parentElement.querySelectorAll(':scope > ul');
  kids.forEach(u=>u.classList.toggle('visible'));
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
</html>

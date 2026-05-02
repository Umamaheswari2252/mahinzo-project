<?php
session_start();

echo "<h1>Session Debug</h1>";
echo "<style>body{font-family:Arial;padding:20px}pre{background:#f5f5f5;padding:15px;border-radius:5px}table{border-collapse:collapse;width:100%;max-width:600px}td,th{padding:12px;text-align:left;border:1px solid #ddd}th{background:#4a0080;color:white}</style>";

echo "<h2>Current Session Data:</h2>";
echo "<table>";
echo "<tr><th>Key</th><th>Value</th></tr>";

if (empty($_SESSION)) {
    echo "<tr><td colspan='2' style='text-align:center;color:red'>❌ NO SESSION DATA - NOT LOGGED IN!</td></tr>";
} else {
    foreach ($_SESSION as $key => $value) {
        echo "<tr>";
        echo "<td><strong>" . htmlspecialchars($key) . "</strong></td>";
        echo "<td>" . htmlspecialchars(is_array($value) ? json_encode($value) : $value) . "</td>";
        echo "</tr>";
    }
}

echo "</table>";

echo "<h2>Required for Admin Access:</h2>";
echo "<ul>";
echo "<li><strong>user_id:</strong> " . (isset($_SESSION['user_id']) ? '✅ Present' : '❌ Missing') . "</li>";
echo "<li><strong>role:</strong> " . (isset($_SESSION['role']) ? '✅ Present (' . $_SESSION['role'] . ')' : '❌ Missing') . "</li>";
echo "<li><strong>Is Admin:</strong> " . (isset($_SESSION['role']) && $_SESSION['role'] === 'admin' ? '✅ YES' : '❌ NO') . "</li>";
echo "</ul>";

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo "<div style='background:#fee;padding:15px;border-left:4px solid #d00;margin:20px 0'>";
    echo "<h3 style='color:#d00'>⚠️ ACCESS DENIED</h3>";
    echo "<p>You need to login as an <strong>admin</strong> to access the prebooking orders page.</p>";
    echo "</div>";
    
    echo "<h3>Login Options:</h3>";
    echo "<a href='../frontend/login.php' style='display:inline-block;padding:12px 24px;background:#4a0080;color:white;text-decoration:none;border-radius:8px;margin:10px 5px'>Go to Login Page</a>";
} else {
    echo "<div style='background:#efe;padding:15px;border-left:4px solid #0d0;margin:20px 0'>";
    echo "<h3 style='color:#0a0'>✅ ACCESS GRANTED</h3>";
    echo "<p>You are logged in as admin!</p>";
    echo "</div>";
    
    echo "<a href='prebooking_orders.php' style='display:inline-block;padding:12px 24px;background:#4a0080;color:white;text-decoration:none;border-radius:8px;margin:10px 5px'>Go to Prebooking Orders Page</a>";
}

echo "<br><br>";
echo "<a href='dashboard.php' style='display:inline-block;padding:12px 24px;background:#6c757d;color:white;text-decoration:none;border-radius:8px;margin:10px 5px'>Go to Dashboard</a>";

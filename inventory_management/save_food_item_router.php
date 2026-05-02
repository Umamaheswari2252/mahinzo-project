<?php
// save_food_item_router.php
// This file handles saving hotel/food items from add_hotel_item.php

// Example: You can update this logic as per your requirements
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect POST data
    $item_name = $_POST['item_name'] ?? '';
    $item_price = $_POST['item_price'] ?? '';
    // ... collect other fields as needed

    // TODO: Add your database connection and insert logic here
    // Example:
    // require_once 'db.php';
    // $query = "INSERT INTO hotel_items (name, price) VALUES (?, ?)";
    // $stmt = $db->prepare($query);
    // $stmt->bind_param('ss', $item_name, $item_price);
    // $stmt->execute();

    // Redirect or show success message
    echo "<h2>Item saved successfully!</h2>";
    echo "<a href='add_hotel_item.php'>Add another item</a>";
    exit;
} else {
    // If accessed directly, show error
    http_response_code(405);
    echo "<h2>Method Not Allowed</h2>";
    exit;
}

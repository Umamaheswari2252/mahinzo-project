<?php
/**
 * Setup Prebookings Table
 * Run this file once to create the prebookings table
 */

require_once __DIR__ . '/../db.php';

try {
    $sql = file_get_contents(__DIR__ . '/create_prebookings_table.sql');
    
    $pdo->exec($sql);
    
    echo "✅ Prebookings table created successfully!\n";
    echo "Table: prebookings\n";
    echo "Status: Ready to use\n";
    
    // Check if table exists
    $check = $pdo->query("SHOW TABLES LIKE 'prebookings'");
    if ($check->rowCount() > 0) {
        echo "\n✅ Verification: Table exists in database\n";
        
        // Show table structure
        $structure = $pdo->query("DESCRIBE prebookings")->fetchAll(PDO::FETCH_ASSOC);
        echo "\nTable Structure:\n";
        echo "-----------------------------------\n";
        foreach ($structure as $column) {
            echo sprintf("%-30s %s\n", $column['Field'], $column['Type']);
        }
    }
    
} catch (PDOException $e) {
    echo "❌ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}

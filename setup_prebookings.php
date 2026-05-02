<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Prebookings Table</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 40px 20px;
            margin: 0;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        h1 {
            color: #1f2937;
            margin-bottom: 10px;
        }
        .success {
            background: #d1fae5;
            border-left: 4px solid #10b981;
            padding: 20px;
            margin: 20px 0;
            border-radius: 8px;
        }
        .error {
            background: #fee2e2;
            border-left: 4px solid #ef4444;
            padding: 20px;
            margin: 20px 0;
            border-radius: 8px;
        }
        .code {
            background: #1e1e1e;
            color: #00ff00;
            padding: 15px;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            margin: 10px 0;
            white-space: pre-wrap;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            margin-top: 20px;
        }
        .btn:hover {
            opacity: 0.9;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #e5e7eb;
            padding: 10px;
            text-align: left;
        }
        th {
            background: #f9fafb;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Setup Prebookings Table</h1>
        <p>This will create the <strong>prebookings</strong> table in your database.</p>
        
        <?php
        require_once __DIR__ . '/db.php';
        
        try {
            // Read SQL file
            $sql = file_get_contents(__DIR__ . '/sql/create_prebookings_table.sql');
            
            // Execute SQL
            $pdo->exec($sql);
            
            echo '<div class="success">';
            echo '<h2>✅ Success!</h2>';
            echo '<p>Prebookings table created successfully!</p>';
            echo '</div>';
            
            // Verify table exists
            $check = $pdo->query("SHOW TABLES LIKE 'prebookings'");
            if ($check->rowCount() > 0) {
                echo '<div class="success">';
                echo '<h3>✅ Verification Passed</h3>';
                echo '<p>Table <strong>prebookings</strong> exists in database</p>';
                echo '</div>';
                
                // Show table structure
                $structure = $pdo->query("DESCRIBE prebookings")->fetchAll(PDO::FETCH_ASSOC);
                echo '<h3>Table Structure:</h3>';
                echo '<table>';
                echo '<tr><th>Column</th><th>Type</th><th>Null</th><th>Default</th></tr>';
                foreach ($structure as $column) {
                    echo '<tr>';
                    echo '<td>' . htmlspecialchars($column['Field']) . '</td>';
                    echo '<td>' . htmlspecialchars($column['Type']) . '</td>';
                    echo '<td>' . htmlspecialchars($column['Null']) . '</td>';
                    echo '<td>' . htmlspecialchars($column['Default'] ?? 'NULL') . '</td>';
                    echo '</tr>';
                }
                echo '</table>';
                
                echo '<a href="frontend/test_prebooking_button.html" class="btn">Test Prebooking</a>';
                echo '<a href="frontend/product_shops.php?pmid=5982" class="btn" style="margin-left: 10px;">Go to Product</a>';
            }
            
        } catch (PDOException $e) {
            echo '<div class="error">';
            echo '<h2>❌ Error</h2>';
            echo '<p><strong>Message:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
            echo '<div class="code">' . htmlspecialchars($e->getTraceAsString()) . '</div>';
            echo '</div>';
        }
        ?>
    </div>
</body>
</html>

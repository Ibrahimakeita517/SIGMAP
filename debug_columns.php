<?php
require_once 'config/db.php';
function print_cols($table) {
    global $pdo;
    echo "\nColumns for '$table':\n";
    try {
        $stmt = $pdo->query("DESCRIBE $table");
        while ($row = $stmt->fetch()) {
            echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
}

print_cols('mouvements');
print_cols('work_order_parts');
print_cols('work_orders');
?>
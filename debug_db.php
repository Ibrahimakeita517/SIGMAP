<?php
require_once 'config/db.php';
try {
    echo "Current Database: " . $pdo->query("SELECT DATABASE()")->fetchColumn() . "\n";
    echo "Tables in database:\n";
    $stmt = $pdo->query("SHOW TABLES");
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        echo "- " . $row[0] . "\n";
    }

    if ($pdo->query("SHOW TABLES LIKE 'articles'")->fetch()) {
        echo "\nChecking columns for 'articles':\n";
        $stmt = $pdo->query("DESCRIBE articles");
        while ($row = $stmt->fetch()) {
            echo $row['Field'] . "\n";
        }
    } else {
        echo "\nTable 'articles' DOES NOT EXIST.\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>

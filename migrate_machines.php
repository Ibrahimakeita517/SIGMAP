<?php
require_once 'config/db.php';

try {
    $sql = "CREATE TABLE IF NOT EXISTS machines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        code_engin VARCHAR(50) NOT NULL,
        designation VARCHAR(255) NOT NULL,
        type_engin ENUM('HAULAGE', 'DRILLING', 'SUPPORT', 'AUTRE') DEFAULT 'HAULAGE',
        heures_service INT DEFAULT 0,
        prochaine_maintenance INT DEFAULT 250,
        etat ENUM('OPÉRATIONNEL', 'MAINTENANCE', 'EN PANNE') DEFAULT 'OPÉRATIONNEL',
        consommation_moyenne DECIMAL(10, 2) DEFAULT 0.00,
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB;";

    $pdo->exec($sql);
    echo "Table 'machines' créée avec succès.\n";

    // Ajout de quelques données de test si vide
    $check = $pdo->query("SELECT COUNT(*) FROM machines")->fetchColumn();
    if ($check == 0) {
        $pdo->exec("INSERT INTO machines (admin_id, code_engin, designation, type_engin, heures_service, prochaine_maintenance, etat) VALUES
            (2, 'CAT-777-01', 'Dumper Caterpillar 777D', 'HAULAGE', 1250, 1500, 'OPÉRATIONNEL'),
            (3, 'DRILL-SAND-05', 'Sondeuse Sandvik DX800', 'DRILLING', 850, 1000, 'MAINTENANCE')");
        echo "Données de test insérées.\n";
    }
} catch (Exception $e) {
    echo "Erreur : " . $e->getMessage();
}
?>

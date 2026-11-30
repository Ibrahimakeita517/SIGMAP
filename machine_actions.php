<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $machine_id = intval($_POST['machine_id'] ?? 0);

    if (!$machine_id) {
        header("Location: machines.php");
        exit;
    }

    switch ($action) {
        case 'add_fuel':
            $quantite = floatval($_POST['quantite'] ?? 0);
            $compteur = intval($_POST['compteur_heures'] ?? 0);
            $pistolet = $_POST['pistolet'] ?? '';
            $chauffeur = $_POST['chauffeur'] ?? '';

            if ($quantite > 0) {
                // 1. Enregistrer le plein
                $stmt = $pdo->prepare("INSERT INTO consommation_carburant (machine_id, admin_id, quantite, compteur_heures, pistolet, chauffeur) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$machine_id, $user_id, $quantite, $compteur, $pistolet, $chauffeur]);

                // 2. Mettre à jour le compteur de la machine si la valeur est supérieure
                $stmt = $pdo->prepare("UPDATE machines SET heures_service = GREATEST(heures_service, ?), consommation_moyenne = (
                    SELECT COALESCE(SUM(quantite) / NULLIF(MAX(compteur_heures) - MIN(compteur_heures), 0), 0)
                    FROM consommation_carburant
                    WHERE machine_id = ?
                ) WHERE id = ?");
                $stmt->execute([$compteur, $machine_id, $machine_id]);
            }
            break;

        case 'add_compteur':
            $valeur = intval($_POST['valeur_heures'] ?? 0);

            if ($valeur > 0) {
                // 1. Enregistrer le relevé
                $stmt = $pdo->prepare("INSERT INTO releves_compteur (machine_id, admin_id, valeur_heures) VALUES (?, ?, ?)");
                $stmt->execute([$machine_id, $user_id, $valeur]);

                // 2. Mettre à jour la machine
                $stmt = $pdo->prepare("UPDATE machines SET heures_service = ? WHERE id = ?");
                $stmt->execute([$valeur, $machine_id]);
            }
            break;
    }

    header("Location: machine_view.php?id=$machine_id&success=1");
    exit;
}

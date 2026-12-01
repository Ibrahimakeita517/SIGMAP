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

    // --- LOGIQUE DE DÉCLENCHEMENT AUTOMATIQUE DES OTs (MAINTENANCE PRÉVENTIVE) ---
    // On vérifie les plans de maintenance pour cette machine
    $stmt_plans = $pdo->prepare("SELECT * FROM maintenance_plans WHERE machine_id = ? AND statut = 'ACTIF' AND type_declencheur = 'COMPTEUR'");
    $stmt_plans->execute([$machine_id]);
    $plans = $stmt_plans->fetchAll();

    // Récupération des infos machine pour le déclenchement
    $stmt_m = $pdo->prepare("SELECT heures_service, admin_id, location_id, code_engin FROM machines WHERE id = ?");
    $stmt_m->execute([$machine_id]);
    $m_info = $stmt_m->fetch();

    foreach ($plans as $plan) {
        $prochain_seuil = $plan['derniere_execution_index'] + $plan['recurrence'];

        if ($m_info['heures_service'] >= $prochain_seuil) {
            // Création de l'OT Préventif
            $numero_ot = "OT-PM-" . time() . "-" . $machine_id;
            $objet = "MAINTENANCE PRÉVENTIVE : " . $plan['nom_plan'] . " (" . $plan['recurrence'] . "h)";

            $stmt_ot = $pdo->prepare("INSERT INTO work_orders
                (admin_id, location_id, machine_id, numero_ot, type_ordre, priorite, objet, statut, date_planifiee)
                VALUES (?, ?, ?, ?, 'PRÉVENTIF', 'MOYENNE', ?, 'OUVERT', NOW())");
            $stmt_ot->execute([
                $m_info['admin_id'],
                $m_info['location_id'],
                $machine_id,
                $numero_ot,
                $objet
            ]);

            // Mettre à jour le plan avec le nouvel index d'exécution
            $stmt_up_plan = $pdo->prepare("UPDATE maintenance_plans SET derniere_execution_index = ?, derniere_execution_date = NOW() WHERE id = ?");
            $stmt_up_plan->execute([$m_info['heures_service'], $plan['id']]);
        }
    }

    header("Location: machine_view.php?id=$machine_id&success=1");
    exit;
}

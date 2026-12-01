<?php
session_start();
require_once 'config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' || (isset($_GET['direct']) && $_GET['direct'] == 1)) {
    $instance_id = $_REQUEST['instance_id'];
    $action = $_REQUEST['action']; // APPROUVÉ, REJETÉ
    $commentaire = $_REQUEST['commentaire'] ?? '';
    $user_id = $_SESSION['user_id'];

    $redirect_url = isset($_GET['direct']) ? "achats_da_view.php?id=" : "workflow_validations.php?msg=success";

    try {
        $pdo->beginTransaction();

        // 1. Récupérer l'instance et le workflow associé
        $stmt = $pdo->prepare("
            SELECT ai.*, aw.id as workflow_id
            FROM approval_instances ai
            JOIN approval_workflows aw ON ai.workflow_id = aw.id
            WHERE ai.id = ?
        ");
        $stmt->execute([$instance_id]);
        $instance = $stmt->fetch();

        if (!$instance) {
            throw new Exception("Instance introuvable.");
        }

        // 2. Récupérer l'étape actuelle
        $stmt = $pdo->prepare("SELECT * FROM approval_steps WHERE workflow_id = ? AND rang = ?");
        $stmt->execute([$instance['workflow_id'], $instance['etape_actuelle']]);
        $current_step = $stmt->fetch();

        // 3. Enregistrer dans l'historique
        $stmt_hist = $pdo->prepare("INSERT INTO approval_history (instance_id, etape_rang, validateur_id, decision, commentaire) VALUES (?, ?, ?, ?, ?)");
        $stmt_hist->execute([$instance_id, $instance['etape_actuelle'], $user_id, $action, $commentaire]);

        if ($action === 'APPROUVÉ') {
            // Chercher l'étape suivante
            $stmt_next = $pdo->prepare("SELECT rang FROM approval_steps WHERE workflow_id = ? AND rang > ? ORDER BY rang ASC LIMIT 1");
            $stmt_next->execute([$instance['workflow_id'], $instance['etape_actuelle']]);
            $next_rang = $stmt_next->fetchColumn();

            if ($next_rang) {
                // Passer à l'étape suivante
                $stmt_upd = $pdo->prepare("UPDATE approval_instances SET etape_actuelle = ? WHERE id = ?");
                $stmt_upd->execute([$next_rang, $instance_id]);
            } else {
                // Plus d'étapes -> Approbation finale
                $stmt_upd = $pdo->prepare("UPDATE approval_instances SET statut_actuel = 'APPROUVÉ' WHERE id = ?");
                $stmt_upd->execute([$instance_id]);

                // Mettre à jour le document source (DA/BC)
                $doc_table = ($instance['document_type'] === 'DA' || $instance['document_type'] === 'BC') ? 'purchase_orders' : '';
                if ($doc_table) {
                    $stmt_doc = $pdo->prepare("UPDATE $doc_table SET statut = 'APPROUVÉ' WHERE id = ?");
                    $stmt_doc->execute([$instance['document_id']]);
                }
            }
        } else {
            // REJETÉ
            $stmt_upd = $pdo->prepare("UPDATE approval_instances SET statut_actuel = 'REJETÉ' WHERE id = ?");
            $stmt_upd->execute([$instance_id]);

            // Mettre à jour le document source (DA/BC)
            $doc_table = ($instance['document_type'] === 'DA' || $instance['document_type'] === 'BC') ? 'purchase_orders' : '';
            if ($doc_table) {
                $stmt_doc = $pdo->prepare("UPDATE $doc_table SET statut = 'BROUILLON', commentaire_approbation = ? WHERE id = ?");
                $stmt_doc->execute([$commentaire, $instance['document_id']]);
            }
        }

        $pdo->commit();

        if (isset($_GET['direct'])) {
            header("Location: achats_da_view.php?id=" . $instance['document_id'] . "&success=1");
        } else {
            header("Location: workflow_validations.php?msg=success");
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        if (isset($_GET['direct'])) {
             header("Location: achats_da_view.php?id=" . ($_REQUEST['po_id'] ?? 0) . "&error=" . urlencode($e->getMessage()));
        } else {
            header("Location: workflow_validations.php?msg=error&detail=" . urlencode($e->getMessage()));
        }
    }
}

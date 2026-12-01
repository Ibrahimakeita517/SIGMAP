<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

$ot_id = $_GET['id'] ?? 1;

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['solder_lignes'])) {
    $decisions = $_POST['decisions'] ?? [];

    try {
        $pdo->beginTransaction();

        // Récupérer infos OT une fois
        $stmt_ot_global = $pdo->prepare("SELECT location_id, machine_id, numero_ot FROM work_orders WHERE id = ?");
        $stmt_ot_global->execute([$ot_id]);
        $ot_info = $stmt_ot_global->fetch();

        foreach ($decisions as $part_id => $decision) {
            // Récupérer l'état actuel de la pièce avec son prix
            $stmt = $pdo->prepare("SELECT p.*, a.id as art_id, a.stock_actuel, a.code_article, a.valeur_oem
                                   FROM work_order_parts p
                                   JOIN articles a ON p.article_id = a.id
                                   WHERE p.id = ?");
            $stmt->execute([$part_id]);
            $part = $stmt->fetch();

            if (!$part) continue;

            $old_decision = $part['decision'];
            if ($old_decision !== 'EN_ATTENTE_APPRO' && $old_decision !== null) {
                // Déjà traité ? On pourrait autoriser le changement si non soldé,
                // mais restons simple pour l'instant.
            }

            $a_solder = $part['quantite'] - $part['quantite_sortie'];

            if ($decision === 'CONSOMMÉE_261') {
                if ($a_solder > 0) {
                    // Mouvement 261 (Sortie)
                    $stmt_mvt = $pdo->prepare("INSERT INTO mouvements (article_id, location_id, type_mouvement, quantite, machine_id, reference_doc, intervenant, date_mouvement, commentaire)
                                               VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)");

                    $stmt_mvt->execute([
                        $part['article_id'],
                        $ot_info['location_id'],
                        'SORTIE',
                        $a_solder,
                        $ot_info['machine_id'],
                        $ot_info['numero_ot'],
                        $_SESSION['username'] ?? 'SYSTEM',
                        "Consommation reliquat OT {$ot_info['numero_ot']} (261)"
                    ]);

                    // Mettre à jour le stock physique
                    $stmt_upd_art = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel - ? WHERE id = ?");
                    $stmt_upd_art->execute([$a_solder, $part['article_id']]);

                    // Mettre à jour la ligne de l'OT
                    $stmt_upd_part = $pdo->prepare("UPDATE work_order_parts SET quantite_sortie = quantite_sortie + ?, decision = ? WHERE id = ?");
                    $stmt_upd_part->execute([$a_solder, $decision, $part_id]);

                    // Mise à jour des coûts Opex (OT et Budget)
                    $cost = $a_solder * ($part['valeur_oem'] ?? 0);
                    if ($cost > 0) {
                        $pdo->prepare("UPDATE work_orders SET cout_reel = cout_reel + ? WHERE id = ?")
                            ->execute([$cost, $ot_id]);

                        $pdo->prepare("UPDATE budgets SET montant_consomme = montant_consomme + ? WHERE location_id = ? AND statut = 'ACTIF'")
                            ->execute([$cost, $ot_info['location_id']]);
                    }
                } else {
                    $stmt_upd_part = $pdo->prepare("UPDATE work_order_parts SET decision = ? WHERE id = ?");
                    $stmt_upd_part->execute([$decision, $part_id]);
                }
            } elseif ($decision === 'RETOUR_262') {
                // Libération de la réservation sans mouvement physique (car non sorti)
                // Dans un système plus complexe, on ferait un mouvement 262 si c'était déjà sorti.
                $stmt_upd_part = $pdo->prepare("UPDATE work_order_parts SET decision = ? WHERE id = ?");
                $stmt_upd_part->execute([$decision, $part_id]);
            } elseif ($decision === 'PERDU') {
                $stmt_upd_part = $pdo->prepare("UPDATE work_order_parts SET decision = ? WHERE id = ?");
                $stmt_upd_part->execute([$decision, $part_id]);
            }
        }

        $pdo->commit();
        $success_msg = "Le reliquat a été traité avec succès.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error_msg = "Erreur lors du traitement : " . $e->getMessage();
    }
}

// Récupération des données de l'OT
$stmt = $pdo->prepare("SELECT wo.*, m.code_engin, m.designation as machine_nom
                       FROM work_orders wo
                       JOIN machines m ON wo.machine_id = m.id
                       WHERE wo.id = ?");
$stmt->execute([$ot_id]);
$ot_data = $stmt->fetch();

if (!$ot_data) {
    header("Location: maintenance_ot.php");
    exit;
}

$ot_numero = $ot_data['numero_ot'] ?? "OT-" . str_pad($ot_id, 5, '0', STR_PAD_LEFT);

// Récupération des pièces
$stmt_parts = $pdo->prepare("SELECT p.*, a.code_article, a.designation, a.stock_actuel
                             FROM work_order_parts p
                             JOIN articles a ON p.article_id = a.id
                             WHERE p.work_order_id = ?");
$stmt_parts->execute([$ot_id]);
$pieces_data = $stmt_parts->fetchAll();

$pieces = [];
$ouverts = 0;
foreach ($pieces_data as $p) {
    $a_solder = $p['quantite'] - $p['quantite_sortie'];
    if ($a_solder > 0 && ($p['decision'] == 'EN_ATTENTE_APPRO' || $p['decision'] == null)) {
        $ouverts++;
    }

    $effet = '—';
    if ($p['decision'] === 'CONSOMMÉE_261') $effet = 'Soldée';
    elseif ($p['decision'] === 'RETOUR_262') $effet = ($a_solder > 0 ? '+' . $a_solder . ' en stock (Libéré)' : 'Libéré');
    elseif ($p['decision'] === 'PERDU') $effet = 'Perte enregistrée';

    $pieces[] = [
        'id' => $p['id'],
        'article' => $p['code_article'],
        'designation' => $p['designation'],
        'reserve' => $p['quantite'],
        'sorti' => $p['quantite_sortie'],
        'a_solder' => $a_solder,
        'decision' => $p['decision'],
        'effet_stock' => $effet
    ];
}

include 'includes/header.php';
?>

<style>
    .bg-rose-light { background-color: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; }
    .table-reliquat { font-size: 0.8rem; }
    .table-reliquat thead th {
        background: #f8fafc;
        color: #64748b;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.7rem;
        padding: 12px;
        border-bottom: 2px solid #e2e8f0;
    }
    .table-reliquat td { vertical-align: middle; padding: 12px; }
    .decision-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: none;
    }
    .badge-attente { background-color: #eff6ff; color: #3b82f6; border: 1px solid #bfdbfe; }
    .badge-retour { background-color: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
    .badge-conso { background-color: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }

    .rule-box {
        background-color: #f0f7ff;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
        border-left: 4px solid #3b82f6;
        display: flex;
        align-items: center;
        font-size: 0.85rem;
    }
    .rule-box i { color: #3b82f6; margin-right: 15px; font-size: 1.1rem; }
    .form-select-sm { font-size: 0.75rem; padding: 0.25rem 0.5rem; }
</style>

<?php if (isset($success_msg)): ?>
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i> <?= $success_msg ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (isset($error_msg)): ?>
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= $error_msg ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<form method="POST">
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="font-size: 0.65rem; background-color: #d97706 !important;">ENTITÉ 2-5</span>
        <h5 class="mb-0 fw-bold">Pièces de l'OT — traitement du reliquat</h5>
    </div>
    <div class="text-muted small">
        Écran secondaire - saisie <b>WORK_ORDER_PARTS</b> <span class="ms-3">Mouvements 261 / 262</span>
    </div>
    <div>
        <a href="maintenance_ot_view.php?id=<?= $ot_id ?>" class="btn btn-sm btn-outline-secondary me-1">Retour</a>
        <button type="submit" name="solder_lignes" class="btn btn-sm btn-etasi-dark px-3 text-white" style="background-color: #1e293b;">Solder les lignes</button>
        <span class="badge bg-etasi-dark p-2 ms-2">AD</span>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
        <li class="breadcrumb-item"><a href="maintenance_ot_view.php?id=<?= $ot_id ?>" class="text-decoration-none text-muted"><?= $ot_numero ?></a></li>
        <li class="breadcrumb-item active fw-bold text-dark">Pièces</li>
        <li class="ms-auto">
            <div class="input-group input-group-sm" style="width: 200px;">
                <input type="text" class="form-control border-end-0" placeholder="Rechercher...">
                <span class="input-group-text bg-white border-start-0"><i class="bi bi-search text-muted"></i></span>
            </div>
        </li>
    </ol>
</nav>

<div class="rule-box shadow-sm">
    <i class="bi bi-info-circle-fill"></i>
    <div>
        <strong>Règle :</strong> avant le passage en TECO, chaque ligne doit être soldée — soit consommée (261), soit retournée au magasin (262), soit déclarée perdue avec motif.
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-reliquat mb-0">
                <thead>
                    <tr>
                        <th style="width: 150px;">ARTICLE</th>
                        <th>DÉSIGNATION</th>
                        <th class="text-center">RÉSERVÉ</th>
                        <th class="text-center">SORTI</th>
                        <th class="text-center">À SOLDER</th>
                        <th>DÉCISION *</th>
                        <th>EFFET STOCK</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pieces)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">Aucune pièce associée à cet ordre de travail.</td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($pieces as $p): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($p['article']) ?></td>
                        <td class="text-muted"><?= htmlspecialchars($p['designation']) ?></td>
                        <td class="text-center"><?= $p['reserve'] ?></td>
                        <td class="text-center"><?= $p['sorti'] ?></td>
                        <td class="text-center fw-bold"><?= $p['a_solder'] ?></td>
                        <td>
                            <?php if ($p['a_solder'] > 0 && ($p['decision'] == 'EN_ATTENTE_APPRO' || $p['decision'] == null)): ?>
                                <select name="decisions[<?= $p['id'] ?>]" class="form-select form-select-sm border-primary">
                                    <option value="EN_ATTENTE_APPRO" <?= $p['decision'] == 'EN_ATTENTE_APPRO' ? 'selected' : '' ?>>En attente appro.</option>
                                    <option value="CONSOMMÉE_261">Consommée 261</option>
                                    <option value="RETOUR_262">Retour 262</option>
                                    <option value="PERDU">Perdu / Cassé</option>
                                </select>
                            <?php else: ?>
                                <?php if ($p['decision'] == 'EN_ATTENTE_APPRO'): ?>
                                    <span class="decision-badge badge-attente">En attente appro.</span>
                                <?php elseif ($p['decision'] == 'RETOUR_262'): ?>
                                    <span class="decision-badge badge-retour">Retour 262</span>
                                <?php elseif ($p['decision'] == 'CONSOMMÉE_261'): ?>
                                    <span class="decision-badge badge-conso">Consommée 261</span>
                                <?php elseif ($p['decision'] == 'PERDU'): ?>
                                    <span class="badge bg-danger text-white rounded-pill px-3" style="font-size: 0.7rem;">Perdu</span>
                                <?php else: ?>
                                    <span class="text-muted small">Aucune décision</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="<?= $p['effet_stock'] == 'Soldée' ? 'text-muted' : 'fw-bold' ?>">
                            <?= $p['effet_stock'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer bg-white border-0 py-3">
        <div class="d-flex justify-content-between align-items-center">
            <div class="small text-muted">
                <?= $ouverts ?> ligne(s) encore ouverte(s) <span class="ms-3">Le magasin enregistre le retour, pas le technicien</span>
            </div>
        </div>
    </div>
</div>
</form>

<?php include 'includes/footer.php'; ?>


<?php include 'includes/footer.php'; ?>
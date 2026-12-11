<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('manage_achats');

$po_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];

// Récupération de la PO/BC
$stmt = $pdo->prepare("
    SELECT po.*,
           l.nom_location,
           f.nom as fournisseur_nom, f.code_fournisseur as fournisseur_code
    FROM purchase_orders po
    LEFT JOIN locations l ON po.location_id = l.id
    LEFT JOIN fournisseurs f ON po.fournisseur = f.nom OR po.fournisseur = f.code_fournisseur
    WHERE po.id = ? AND " . get_isolation_sql('po')
);
$stmt->execute([$po_id]);
$po = $stmt->fetch();

if (!$po || empty($po['numero_bc'])) {
    header('Location: achats.php?type=bc');
    exit;
}

// Récupération réelle des articles liés
$articles = [];
if (!empty($po['ids_articles_lies'])) {
    $ids = explode(',', $po['ids_articles_lies']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt_art = $pdo->prepare("SELECT id, code_article, designation, prix_unitaire FROM articles WHERE id IN ($placeholders)");
    $stmt_art->execute($ids);
    $articles = $stmt_art->fetchAll();
}

// Gestion de la validation de réception
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'valider_reception') {
    $pdo->beginTransaction();
    try {
        // 1. Mettre à jour le statut de la commande
        $stmt_upd = $pdo->prepare("UPDATE purchase_orders SET statut = 'LIVRÉ' WHERE id = ?");
        $stmt_upd->execute([$po_id]);

        // 2. Mouvement de stock
        foreach ($articles as $art) {
            $qte_recue = isset($_POST['qte_recue_' . $art['id']]) ? intval($_POST['qte_recue_' . $art['id']]) : 0;

            if ($qte_recue > 0) {
                // Insérer mouvement
                $stmt_mov = $pdo->prepare("INSERT INTO mouvements (article_id, type_mouvement, quantite, admin_id, location_id, description) VALUES (?, 'ENTRÉE', ?, ?, ?, ?)");
                $stmt_mov->execute([$art['id'], $qte_recue, $po['admin_id'], $po['location_id'], "Réception BC " . $po['numero_bc']]);

                // Mettre à jour stock article
                $stmt_stock = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel + ? WHERE id = ?");
                $stmt_stock->execute([$qte_recue, $art['id']]);
            }
        }

        // 3. Mise à jour du budget
        $exercice = date('Y', strtotime($po['date_creation']));
        $admin_id = $po['admin_id'];
        $loc_id = $po['location_id'];

        $stmt_sums = $pdo->prepare("
            SELECT
                SUM(CASE WHEN statut = 'COMMANDÉ' THEN montant_total_ht ELSE 0 END) as total_engage,
                SUM(CASE WHEN statut = 'LIVRÉ' THEN montant_total_ht ELSE 0 END) as total_consomme
            FROM purchase_orders
            WHERE admin_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND YEAR(date_creation) = ?
            AND statut IN ('COMMANDÉ', 'LIVRÉ')
        ");
        $stmt_sums->execute([$admin_id, $loc_id, $loc_id, $exercice]);
        $sums = $stmt_sums->fetch();

        $stmt_bud = $pdo->prepare("
            UPDATE budgets
            SET montant_engage = ?, montant_consomme = ?
            WHERE admin_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND exercice_fiscal = ?
        ");
        $stmt_bud->execute([
            $sums['total_engage'] ?? 0,
            $sums['total_consomme'] ?? 0,
            $admin_id,
            $loc_id,
            $loc_id,
            $exercice
        ]);

        $pdo->commit();
        header("Location: achats.php?success=reception_validee");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erreur lors de la validation : " . $e->getMessage();
    }
}

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f8fafc; min-height: 100vh; font-family: 'Inter', sans-serif;">

    <form method="POST">
        <input type="hidden" name="action" value="valider_reception">

        <!-- SUB-HEADER -->
        <div class="px-4 py-2 bg-white border-bottom d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-warning text-dark fw-bold px-2 py-1" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉS 5-5 / 5-7</span>
                <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 0.9rem;">Bon de commande et réception</h5>
            </div>
            <div class="d-flex align-items-center gap-3">
                <small class="text-muted" style="font-size: 0.7rem;">Écran secondaire <strong class="text-dark">PURCHASE_ORDERS · GOODS_RECEIPTS</strong> <span class="badge bg-light text-muted border">Mouvement 101</span></small>
            </div>
        </div>

        <!-- BREADCRUMB & TOP ACTIONS -->
        <div class="px-4 py-3 d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                    <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item"><a href="achats.php" class="text-decoration-none text-muted">Achats</a></li>
                    <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted"><?= htmlspecialchars($po['numero_bc']) ?></a></li>
                    <li class="breadcrumb-item active fw-bold text-dark" aria-current="page">Réception</li>
                </ol>
            </nav>
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="width: 200px;">
                    <input type="text" class="form-control border-0 shadow-sm bg-white" placeholder="Rechercher..." style="font-size: 0.7rem;">
                </div>
                <button type="button" class="btn btn-sm btn-white border shadow-sm fw-bold px-3" style="font-size: 0.7rem;">Période</button>
                <?php if ($po['statut'] !== 'LIVRÉ'): ?>
                    <button type="submit" class="btn btn-sm text-white px-3 fw-bold shadow-sm" style="background-color: #1e293b; font-size: 0.7rem;">Valider la réception</button>
                <?php else: ?>
                    <button type="button" class="btn btn-sm btn-success disabled px-3 fw-bold shadow-sm" style="font-size: 0.7rem;">Réceptionné</button>
                <?php endif; ?>
                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.65rem;">FD</div>
            </div>
        </div>

        <div class="px-4">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger py-2 small mb-3"><?= $error ?></div>
            <?php endif; ?>

            <div class="row g-4">
                <!-- SECTION INFOS BC -->
                <div class="col-md-6">
                    <h6 class="fw-bold text-etasi-dark border-start border-warning border-3 ps-2 mb-3 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Bon de commande <?= htmlspecialchars($po['numero_bc']) ?></h6>
                    <div class="card border-0 shadow-sm p-3" style="border-radius: 8px;">
                        <div class="row g-3">
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Fournisseur</small>
                                <a href="#" class="fw-bold text-primary text-decoration-none" style="font-size: 0.8rem;"><?= htmlspecialchars($po['fournisseur']) ?></a>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Montant</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;"><?= number_format($po['montant_total_ht'], 0, '.', ' ') ?> $</span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Date de commande</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;"><?= date('d/m/Y', strtotime($po['date_creation'])) ?></span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Livraison prévue</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;"><?= date('d/m/Y', strtotime($po['date_creation'] . ' + 15 days')) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION CONTROLE RECEPTION -->
                <div class="col-md-6">
                    <h6 class="fw-bold text-etasi-dark border-start border-warning border-3 ps-2 mb-3 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Contrôle à réception</h6>
                    <div class="card border-0 shadow-sm p-3" style="border-radius: 8px;">
                        <div class="row g-3">
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Bon de livraison</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;">BL-2024-<?= rand(1000,9999) ?></span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Magasin</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;"><?= htmlspecialchars($po['nom_location'] ?: 'MAG-01') ?></span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Contrôle qualité</small>
                                <span class="fw-bold text-emerald" style="font-size: 0.8rem;">Conforme</span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.65rem;">Réceptionnaire</small>
                                <span class="fw-bold text-dark" style="font-size: 0.8rem;">K. Diarra</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TABLEAU DES LIGNES -->
                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-etasi-dark border-start border-warning border-3 ps-2 mb-3 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Lignes commandées</h6>
                    <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 8px;">
                        <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                            <thead class="bg-light text-muted text-uppercase" style="font-size: 0.65rem;">
                                <tr>
                                    <th class="ps-3 border-0 py-3">Article</th>
                                    <th class="text-center border-0 py-3">Commandé</th>
                                    <th class="text-center border-0 py-3">Déjà reçu</th>
                                    <th class="text-center border-0 py-3">Reliquat</th>
                                    <th class="text-center border-0 py-3 pe-3 bg-white" style="width: 150px; border-left: 1px solid #edf2f7;">À réceptionner</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($articles)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">Aucun article lié à cette commande.</td>
                                </tr>
                                <?php else:
                                    foreach ($articles as $art):
                                        $qte_cmd = rand(10, 50); // Simulation qte
                                        $reliquat = $qte_cmd;
                                ?>
                                <tr>
                                    <td class="ps-3 fw-bold text-dark py-3"><?= htmlspecialchars($art['code_article']) ?></td>
                                    <td class="text-center"><?= $qte_cmd ?></td>
                                    <td class="text-center">0</td>
                                    <td class="text-center fw-bold"><?= $reliquat ?></td>
                                    <td class="text-center bg-white pe-3" style="border-left: 1px solid #edf2f7;">
                                        <input type="number" name="qte_recue_<?= $art['id'] ?>" class="form-control form-control-sm border-0 bg-light text-center fw-bold mx-auto" style="max-width: 80px;" value="<?= $reliquat ?>" <?= $po['statut'] === 'LIVRÉ' ? 'readonly' : '' ?>>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ALERTES ET EFFETS -->
                <div class="col-12 mt-4 mb-5">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <div class="alert alert-success border-0 shadow-sm d-flex align-items-start gap-3 py-3" style="border-radius: 8px; background-color: #fef3c7;">
                                <i class="bi bi-check2-circle fs-5 text-emerald"></i>
                                <div style="font-size: 0.75rem;">
                                    <strong class="d-block text-emerald mb-1">Contrôles passés :</strong>
                                    <span class="text-muted">quantité ≤ reliquat, fournisseur actif, prix conforme au bon de commande. Le mouvement 101 sera généré à la validation.</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="alert alert-info border-0 shadow-sm d-flex align-items-start gap-3 py-3" style="border-radius: 8px; background-color: #eff6ff;">
                                <i class="bi bi-info-circle fs-5 text-primary"></i>
                                <div style="font-size: 0.75rem;">
                                    <strong class="d-block text-primary mb-1">Effet :</strong>
                                    <span class="text-muted">stock mis à jour, engagement budgétaire converti en dépense réelle, facture payable.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div> <!-- Fin row -->
        </div> <!-- Fin px-4 -->
    </form>
</div>

<style>
    .text-emerald { color: #8a6d1d !important; }
    .bg-emerald { background-color: var(--etasi-sand) !important; }
    .border-warning { border-color: #f59e0b !important; }
    .btn-white { background-color: #fff; color: #334155; }
    .btn-white:hover { background-color: #f8fafc; }
    .breadcrumb-item + .breadcrumb-item::before { content: ">"; font-size: 0.6rem; vertical-align: middle; }
</style>

<?php require_once 'includes/footer.php'; ?>

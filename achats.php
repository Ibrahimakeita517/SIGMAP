<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_achats');

$user_id = $_SESSION['user_id'];
$location_id = $_SESSION['location_id'] ?? 0;
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// Gestion des actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('manage_achats');
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_po':
                $numero_da = $_POST['numero_da'] ?? '';
                $objet = $_POST['objet'] ?? '';
                $fournisseur = $_POST['fournisseur'] ?? '';
                $montant = !empty($_POST['montant']) ? floatval($_POST['montant']) : 0;
                $po_location_id = !empty($_POST['location_id']) ? intval($_POST['location_id']) : ($location_id ?: null);
                $machine_id = !empty($_POST['machine_id']) ? intval($_POST['machine_id']) : null;
                $nature = $_POST['nature_depense'] ?? 'PIÈCES';
                $ids_articles = $_POST['ids_articles_lies'] ?? null;

                $stmt = $pdo->prepare("INSERT INTO purchase_orders (admin_id, location_id, machine_id, nature_depense, numero_da, objet, ids_articles_lies, fournisseur, montant_total_ht, statut) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'EN_ATTENTE')");
                $stmt->execute([$user_id, $po_location_id, $machine_id, $nature, $numero_da, $objet, $ids_articles, $fournisseur, $montant]);

                $po_id = $pdo->lastInsertId();

                // --- DÉCLENCHEMENT DU WORKFLOW D'APPROBATION ---
                // On cherche un circuit actif pour les DA dont le montant correspond
                $stmt_wf = $pdo->prepare("
                    SELECT id FROM approval_workflows
                    WHERE admin_id = ? AND objet_concerne = 'Demande d\'achat'
                    AND statut = 'ACTIF'
                    AND (
                        (montant_min <= ? AND montant_max >= ?)
                        OR (montant_min <= ? AND montant_max = 0)
                    )
                    LIMIT 1
                ");
                $stmt_wf->execute([$admin_id ?: $user_id, $montant, $montant, $montant]);
                $wf = $stmt_wf->fetch();

                if ($wf) {
                    $stmt_ins = $pdo->prepare("
                        INSERT INTO approval_instances (workflow_id, document_type, document_id, statut_actuel, etape_actuelle)
                        VALUES (?, 'DA', ?, 'EN_ATTENTE', 1)
                    ");
                    $stmt_ins->execute([$wf['id'], $po_id]);
                }
                // --- FIN DÉCLENCHEMENT WORKFLOW ---
                break;

            case 'update_statut':
                $po_id = intval($_POST['po_id']);
                $nouveau_statut = $_POST['statut'];
                $numero_bc = $_POST['numero_bc'] ?? null;

                // Ownership check
                $check_stmt = $pdo->prepare("SELECT statut FROM purchase_orders WHERE id = ? AND " . get_isolation_sql());
                $check_stmt->execute([$po_id]);
                $current_po = $check_stmt->fetch();

                if (!$current_po) {
                    die("Accès non autorisé à cette commande.");
                }

                // --- BLOCAGE SÉCURITÉ WORKFLOW ---
                // Si on essaie de passer en 'COMMANDÉ', la DA doit être 'APPROUVÉ'
                if ($nouveau_statut === 'COMMANDÉ' && $current_po['statut'] !== 'APPROUVÉ') {
                    // On vérifie si un workflow existe et s'il est terminé
                    $stmt_check_wf = $pdo->prepare("SELECT statut_actuel FROM approval_instances WHERE document_type = 'DA' AND document_id = ?");
                    $stmt_check_wf->execute([$po_id]);
                    $wf_inst = $stmt_check_wf->fetch();

                    if ($wf_inst && $wf_inst['statut_actuel'] !== 'APPROUVÉ') {
                        header('Location: achats.php?error=wf_pending');
                        exit;
                    }
                }
                // --- FIN BLOCAGE ---

                $sql = "UPDATE purchase_orders SET statut = ?";
                $params = [$nouveau_statut];
                if ($numero_bc) {
                    $sql .= ", numero_bc = ?";
                    $params[] = $numero_bc;
                }
                $sql .= " WHERE id = ?";
                $params[] = $po_id;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);

                // --- MISE À JOUR AUTOMATIQUE DU BUDGET ---
                $stmt_po = $pdo->prepare("SELECT admin_id, location_id, YEAR(date_creation) as exercice FROM purchase_orders WHERE id = ?");
                $stmt_po->execute([$po_id]);
                $po_data = $stmt_po->fetch();

                if ($po_data) {
                    $admin_id = $po_data['admin_id'];
                    $loc_id = $po_data['location_id'];
                    $exercice = (string)$po_data['exercice'];

                    // Calcul des totaux par statut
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

                    // Mise à jour de la table budgets
                    $stmt_upd = $pdo->prepare("
                        UPDATE budgets
                        SET montant_engage = ?, montant_consomme = ?
                        WHERE admin_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND exercice_fiscal = ?
                    ");
                    $stmt_upd->execute([
                        $sums['total_engage'] ?? 0,
                        $sums['total_consomme'] ?? 0,
                        $admin_id,
                        $loc_id,
                        $loc_id,
                        $exercice
                    ]);
                }
                // --- FIN MISE À JOUR BUDGET ---
                break;
        }
        header('Location: achats.php?success=1');
        exit;
    }
}

// Récupération des données
$active_site_id = $is_superadmin && isset($_GET['site_id']) ? intval($_GET['site_id']) : $user_id;
$search = $_GET['q'] ?? '';
$filter_location = $_GET['location_id'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Localisations pour les filtres et formulaires
$stmt_locs = $pdo->prepare("SELECT * FROM locations WHERE admin_id = ? AND " . get_isolation_sql('locations') . " ORDER BY nom_location");
$stmt_locs->execute([$active_site_id]);
$locations = $stmt_locs->fetchAll();

// Machines pour le formulaire
$stmt_mach = $pdo->prepare("SELECT id, code_engin, designation FROM machines WHERE admin_id = ? AND " . get_isolation_sql('machines') . " ORDER BY code_engin");
$stmt_mach->execute([$active_site_id]);
$machines_list = $stmt_mach->fetchAll();

// Budgets
$stmt_budgets = $pdo->prepare("SELECT b.*, l.nom_location FROM budgets b LEFT JOIN locations l ON b.location_id = l.id WHERE b.admin_id = ? AND " . get_isolation_sql('b'));
$stmt_budgets->execute([$active_site_id]);
$budgets = $stmt_budgets->fetchAll();

// Commandes (Purchase Orders)
$query_po = "SELECT po.*, l.nom_location FROM purchase_orders po LEFT JOIN locations l ON po.location_id = l.id WHERE po.admin_id = ? AND " . get_isolation_sql('po');
$params_po = [$active_site_id];

if ($search) {
    $query_po .= " AND (po.numero_da LIKE ? OR po.numero_bc LIKE ? OR po.objet LIKE ? OR po.fournisseur LIKE ?)";
    $params_po[] = "%$search%";
    $params_po[] = "%$search%";
    $params_po[] = "%$search%";
    $params_po[] = "%$search%";
}

if ($filter_location) {
    $query_po .= " AND po.location_id = ?";
    $params_po[] = intval($filter_location);
}

if ($filter_status) {
    $query_po .= " AND po.statut = ?";
    $params_po[] = $filter_status;
}

$query_po .= " ORDER BY po.date_creation DESC";
$stmt_po = $pdo->prepare($query_po);
$stmt_po->execute($params_po);
$orders = $stmt_po->fetchAll();

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f1f5f9; min-height: 100vh; font-family: 'Inter', sans-serif;">

    <!-- HEADER -->
    <div class="px-4 py-3 bg-transparent">
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <small class="text-emerald fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 4 — FINANCE</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.8rem; color: #1e293b;">Gestion des Achats</h2>
            </div>
            <div class="text-end d-none d-md-block">
                <small class="text-muted" style="font-size: 0.75rem;">Cycle complet : Demandes, Approbations et Commandes.</small>
            </div>
        </div>
    </div>

    <div class="px-4 pb-4">
        <!-- TABS NAVIGATION -->
        <div class="d-flex gap-2 mb-4">
            <a href="achats.php" class="btn btn-sm btn-emerald text-white px-4 fw-bold shadow-sm">
                <i class="bi bi-file-earmark-text me-2"></i>1. DEMANDES & COMMANDES
            </a>
            <a href="fournisseurs.php" class="btn btn-sm btn-white border px-4 fw-bold shadow-sm text-muted">
                <i class="bi bi-shop me-2"></i>2. FOURNISSEURS
            </a>
        </div>
        <!-- SECTION BUDGETS -->
        <div class="row mb-4">
            <?php foreach ($budgets as $b):
                $pct = ($b['montant_alloue'] > 0) ? round(($b['montant_consomme'] / $b['montant_alloue']) * 100) : 0;
                $color = 'emerald';
                if ($pct > 80) $color = 'gold';
                if ($pct > 95) $color = 'rose';
            ?>
            <div class="col-md-3 mb-3">
                <div class="card border-0 shadow-sm" style="border-left: 4px solid var(--etasi-<?= $color ?>); border-radius: 8px;">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="fw-bold text-etasi-dark mb-0" style="font-size: 0.85rem;"><?= htmlspecialchars($b['nom_location'] ?: 'SITE GLOBAL') ?></h6>
                                <small class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">EXERCICE <?= $b['exercice_fiscal'] ?></small>
                            </div>
                            <span class="badge bg-<?= $color ?>-subtle text-<?= $color ?> fw-bold" style="font-size: 0.65rem;"><?= $pct ?>%</span>
                        </div>
                        <div class="progress mb-3" style="height: 4px; background-color: #e2e8f0;">
                            <div class="progress-bar bg-<?= $color ?>" role="progressbar" style="width: <?= $pct ?>%"></div>
                        </div>
                        <div class="row g-0 text-center border-top pt-2">
                            <div class="col-6 border-end">
                                <small class="text-muted d-block" style="font-size: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">Alloué</small>
                                <span class="fw-bold text-dark" style="font-size: 0.75rem;"><?= number_format($b['montant_alloue'], 0, '.', ' ') ?> $</span>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block" style="font-size: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">Consommé</small>
                                <span class="fw-bold text-<?= $color ?>" style="font-size: 0.75rem;"><?= number_format($b['montant_consomme'], 0, '.', ' ') ?> $</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- TABLEAU DES COMMANDES -->
        <div class="card border-0 shadow-sm" style="border-radius: 8px;">
            <div class="card-body p-4">

                <!-- ENTITÉ & TITRE -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-emerald text-white me-3 fw-bold px-2 py-1" style="font-size: 0.75rem; border-radius: 4px;">ENTITÉ 3-1</span>
                        <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 1rem;">Suivi des Demandes d'Achat & BC</h5>
                    </div>
                    <div class="d-flex align-items-center gap-3 text-muted" style="font-size: 0.7rem;">
                        <span>Écran principal <strong class="text-dark">PURCHASE_ORDERS</strong></span>
                        <span>Filtres : statut, atelier, budget</span>
                    </div>
                </div>

                <!-- BREADCRUMB, SEARCH & BUTTONS -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-3">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                                <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Accueil</a></li>
                                <li class="breadcrumb-item active fw-bold text-dark">Achats</li>
                            </ol>
                        </nav>
                        <div class="input-group input-group-sm" style="width: 220px;">
                            <input type="text" class="form-control bg-light border-end-0" placeholder="Rechercher..." id="searchInp" value="<?= htmlspecialchars($search) ?>" onkeyup="if(event.key==='Enter') window.location.href='achats.php?q='+this.value">
                            <span class="input-group-text bg-light border-start-0 text-muted"><i class="bi bi-search"></i></span>
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <button class="btn btn-sm btn-white border shadow-sm px-3 fw-bold" style="font-size: 0.75rem;">Filtre</button>
                        <?php if (!$is_superadmin): ?>
                            <button class="btn btn-sm text-white px-3 fw-bold shadow-sm" style="background-color: #0f172a; font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#modalAddPO">
                                <i class="bi bi-plus-lg me-1"></i> Nouvelle DA
                            </button>
                        <?php endif; ?>
                        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 30px; height: 30px; font-size: 0.7rem;">AD</div>
                    </div>
                </div>

                <!-- FILTER LABELS ROW -->
                <form method="GET" id="filterForm" class="row mb-3 g-2 text-muted fw-bold" style="font-size: 0.7rem; text-transform: uppercase;">
                    <div class="col-4">
                        RÉF DA / OBJET<br>
                        <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 text-secondary fw-normal" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
                    </div>
                    <div class="col-4 text-center">
                        STATUT<br>
                        <select name="status" class="form-select form-select-sm border-0 bg-transparent p-0 text-dark fw-bold text-center w-auto mx-auto" onchange="this.form.submit()" style="font-size: 0.7rem;">
                            <option value="">TOUS</option>
                            <option value="EN_ATTENTE" <?= $filter_status == 'EN_ATTENTE' ? 'selected' : '' ?>>EN ATTENTE</option>
                            <option value="APPROUVÉ" <?= $filter_status == 'APPROUVÉ' ? 'selected' : '' ?>>APPROUVÉ</option>
                            <option value="COMMANDÉ" <?= $filter_status == 'COMMANDÉ' ? 'selected' : '' ?>>COMMANDÉ</option>
                            <option value="LIVRÉ" <?= $filter_status == 'LIVRÉ' ? 'selected' : '' ?>>LIVRÉ</option>
                            <option value="ANNULÉ" <?= $filter_status == 'ANNULÉ' ? 'selected' : '' ?>>ANNULÉ</option>
                        </select>
                    </div>
                    <div class="col-4 text-center">
                        ATELIER / SITE<br>
                        <select name="location_id" class="form-select form-select-sm border-0 bg-transparent p-0 text-dark fw-bold text-center w-auto mx-auto" onchange="this.form.submit()" style="font-size: 0.7rem;">
                            <option value="">TOUS LES SITES</option>
                            <?php foreach($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>" <?= $filter_location == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars($loc['nom_location']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem; border-top: 1px solid #edf2f7;">
                        <thead class="bg-light text-muted text-uppercase">
                            <tr style="font-size: 0.65rem; letter-spacing: 0.5px;">
                                <th class="ps-3 border-0">RÉF DA</th>
                                <th class="border-0">OBJET / FOURNISSEUR</th>
                                <th class="border-0">LOCALISATION</th>
                                <th class="border-0">MONTANT HT</th>
                                <th class="border-0 text-center">STATUT</th>
                                <th class="border-0 text-center">RÉF BC</th>
                                <th class="border-0 text-end pe-3">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $po):
                                $status_badge = 'secondary';
                                switch($po['statut']) {
                                    case 'EN_ATTENTE': $status_badge = 'gold'; break;
                                    case 'APPROUVÉ': $status_badge = 'emerald'; break;
                                    case 'COMMANDÉ': $status_badge = 'primary'; break;
                                    case 'LIVRÉ': $status_badge = 'emerald'; break;
                                    case 'ANNULÉ': $status_badge = 'rose'; break;
                                }
                            ?>
                            <tr>
                                <td class="ps-3 fw-bold text-primary"><?= htmlspecialchars($po['numero_da']) ?></td>
                                <td>
                                    <div class="fw-bold text-etasi-dark"><?= htmlspecialchars($po['objet']) ?></div>
                                    <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($po['fournisseur']) ?></div>
                                </td>
                                <td><small class="text-muted fw-bold"><?= htmlspecialchars($po['nom_location'] ?: 'GLOBAL') ?></small></td>
                                <td class="fw-bold"><?= number_format($po['montant_total_ht'], 0, '.', ' ') ?> <small class="text-muted">USD</small></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $status_badge ?>-subtle text-<?= $status_badge ?> border border-<?= $status_badge ?> text-uppercase" style="font-size: 0.6rem; padding: 4px 8px;">
                                        <?= str_replace('_', ' ', $po['statut']) ?>
                                    </span>
                                </td>
                                <td class="text-center fw-bold text-dark"><?= htmlspecialchars($po['numero_bc'] ?: '-') ?></td>
                                <td class="text-end pe-3">
                                    <div class="btn-group">
                                        <a href="achats_da_view.php?id=<?= $po['id'] ?>" class="btn btn-sm btn-light border">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if ($po['statut'] === 'COMMANDÉ'): ?>
                                            <a href="achats_reception.php?id=<?= $po['id'] ?>" class="btn btn-sm btn-emerald text-white border-0 ms-1">
                                                <i class="bi bi-box-seam"></i>
                                            </a>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-light border ms-1" onclick="openPOUpdate(<?= $po['id'] ?>, '<?= $po['statut'] ?>', '<?= $po['numero_bc'] ?>')">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- FOOTER -->
                <div class="mt-3 d-flex justify-content-between align-items-center text-muted" style="font-size: 0.7rem;">
                    <div><?= count($orders) ?> Commandes au total</div>
                    <div class="fw-bold">Cycle : DA → Approbation → BC → Réception → Clôture</div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .text-etasi-dark { color: #0f172a; }
    .text-emerald { color: var(--etasi-emerald) !important; }
    .text-rose { color: var(--etasi-rose) !important; }
    .text-gold { color: var(--etasi-gold) !important; }
    .bg-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-rose { background-color: var(--etasi-rose) !important; }
    .bg-gold { background-color: var(--etasi-gold) !important; }
    .bg-emerald-subtle { background-color: rgba(16, 185, 129, 0.1) !important; }
    .bg-rose-subtle { background-color: rgba(244, 63, 94, 0.1) !important; }
    .bg-gold-subtle { background-color: rgba(245, 158, 11, 0.1) !important; }
    .border-emerald { border-color: var(--etasi-emerald) !important; }
    .border-rose { border-color: var(--etasi-rose) !important; }
    .border-gold { border-color: var(--etasi-gold) !important; }

    .table-hover tbody tr:hover { background-color: #f8fafc !important; }

    .bg-primary-subtle { background-color: #dbeafe !important; }
    .text-primary { color: #2563eb !important; }
    .border-primary { border-color: #93c5fd !important; }
</style>

<!-- MODAL ADD DA -->
<div class="modal fade" id="modalAddPO" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" method="POST">
            <input type="hidden" name="action" value="add_po">
            <div class="modal-header bg-etasi-dark text-white py-3 border-0">
                <h6 class="modal-title fw-bold">NOUVELLE DEMANDE D'ACHAT (DA)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <?php if (isset($_GET['from_alerts']) && isset($_GET['items'])):
                    $items_ids = explode(',', $_GET['items']);
                    $placeholders = implode(',', array_fill(0, count($items_ids), '?'));
                    $stmt_prefill = $pdo->prepare("SELECT a.id, a.designation, a.code_article, a.prix_unitaire, (a.point_commande * 2 - a.stock_actuel) as qte_suggeree
                                                  FROM articles a WHERE a.id IN ($placeholders)");
                    $stmt_prefill->execute($items_ids);
                    $prefill_articles = $stmt_prefill->fetchAll();

                    $total_estim = 0;
                    $art_names = [];
                    foreach($prefill_articles as $pa) {
                        $total_estim += ($pa['prix_unitaire'] * max(1, $pa['qte_suggeree']));
                        $art_names[] = $pa['code_article'];
                    }
                ?>
                <div class="alert alert-info py-2 small mb-3">
                    <i class="bi bi-info-circle-fill me-2"></i> Pré-rempli depuis les alertes stock (<?= count($prefill_articles) ?> articles).
                </div>
                <input type="hidden" name="ids_articles_lies" value="<?= htmlspecialchars($_GET['items']) ?>">
                <?php endif; ?>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="small fw-bold text-muted text-uppercase">Référence DA</label>
                        <input type="text" name="numero_da" class="form-control form-control-sm" required placeholder="DA-2024-XXX" value="<?= isset($_GET['from_alerts']) ? 'DA-AUTO-'.date('ymdHi') : '' ?>">
                    </div>
                    <div class="col-6">
                        <label class="small fw-bold text-muted text-uppercase">Localisation / Fosse</label>
                        <select name="location_id" class="form-select form-select-sm">
                            <option value="">Affectation Globale</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['nom_location']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="small fw-bold text-muted text-uppercase">Machine Concernée</label>
                        <select name="machine_id" class="form-select form-select-sm">
                            <option value="">(Non spécifique)</option>
                            <?php foreach ($machines_list as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['code_engin']) ?> - <?= htmlspecialchars($m['designation']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="small fw-bold text-muted text-uppercase">Nature Dépense</label>
                        <select name="nature_depense" class="form-select form-select-sm">
                            <option value="PIÈCES">Pièces</option>
                            <option value="MAIN_DOEUVRE">Main-d'œuvre</option>
                            <option value="PRESTATAIRES">Prestataires</option>
                            <option value="CONSOMMABLES">Consommables</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="small fw-bold text-muted text-uppercase">Objet de la commande</label>
                        <input type="text" name="objet" class="form-control form-control-sm" required placeholder="Ex: Pneumatiques 777D (4 unités)" value="<?= isset($art_names) ? 'Réappro : '.implode(', ', array_slice($art_names, 0, 3)).(count($art_names)>3 ? '...' : '') : '' ?>">
                    </div>
                    <div class="col-7">
                        <label class="small fw-bold text-muted text-uppercase">Fournisseur pressenti</label>
                        <input type="text" name="fournisseur" class="form-control form-control-sm" placeholder="Ex: JA Delmas">
                    </div>
                    <div class="col-5">
                        <label class="small fw-bold text-muted text-uppercase">Montant Estimé HT ($)</label>
                        <input type="number" step="0.01" name="montant" class="form-control form-control-sm" required value="<?= $total_estim ?? '' ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="submit" class="btn bg-emerald text-white w-100 fw-bold py-2">SOUMETTRE LA DEMANDE</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL UPDATE STATUS -->
<div class="modal fade" id="modalUpdatePO" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content border-0 shadow" method="POST">
            <input type="hidden" name="action" value="update_statut">
            <input type="hidden" name="po_id" id="update_po_id">
            <div class="modal-header bg-light py-2 border-0">
                <h6 class="modal-title fw-bold">MISE À JOUR COMMANDE</h6>
            </div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label class="small fw-bold text-muted">Statut</label>
                    <select name="statut" id="update_po_statut" class="form-select">
                        <option value="EN_ATTENTE">EN ATTENTE</option>
                        <option value="APPROUVÉ">APPROUVÉ</option>
                        <option value="COMMANDÉ">COMMANDÉ</option>
                        <option value="LIVRÉ">LIVRÉ</option>
                        <option value="ANNULÉ">ANNULÉ</option>
                    </select>
                </div>
                <div class="mb-0" id="bc_field" style="display: none;">
                    <label class="small fw-bold text-muted">Référence BC (Bon de Commande)</label>
                    <input type="text" name="numero_bc" id="update_po_bc" class="form-control" placeholder="BC-2024-XXX">
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="submit" class="btn btn-etasi-dark w-100 fw-bold py-2 text-white">VALIDER</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPOUpdate(id, statut, bc) {
    document.getElementById('update_po_id').value = id;
    document.getElementById('update_po_statut').value = statut;
    document.getElementById('update_po_bc').value = bc;

    const bcField = document.getElementById('bc_field');
    const select = document.getElementById('update_po_statut');

    const toggleBC = () => {
        if (select.value === 'COMMANDÉ' || select.value === 'LIVRÉ') {
            bcField.style.display = 'block';
        } else {
            bcField.style.display = 'none';
        }
    };

    select.onchange = toggleBC;
    toggleBC();

    new bootstrap.Modal(document.getElementById('modalUpdatePO')).show();
}

<?php if (isset($_GET['from_alerts'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    new bootstrap.Modal(document.getElementById('modalAddPO')).show();
});
<?php endif; ?>
</script>

<?php require_once 'includes/footer.php'; ?>

<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_stock');

$user_id = $_SESSION['user_id'];
$location_id = $_SESSION['location_id'] ?? 0;
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// Gestion des actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('manage_stock');
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_article':
                $target_admin = !empty($_POST['target_admin_id']) ? intval($_POST['target_admin_id']) : $user_id;
                $code = $_POST['code'] ?? '';
                $designation = $_POST['designation'] ?? '';
                $famille = $_POST['famille'] ?? '';
                $sous_famille = $_POST['sous_famille'] ?? '';
                $fabricant = $_POST['fabricant'] ?? '';
                $modele = $_POST['modele_equipement'] ?? '';
                $criticite = $_POST['criticite'] ?? 'Moyenne';

                $ref_oem = $_POST['ref_oem'] ?? '';
                $valeur_oem = !empty($_POST['valeur_oem']) ? floatval($_POST['valeur_oem']) : 0;
                $ref_after = $_POST['ref_aftermarket'] ?? '';
                $valeur_after = !empty($_POST['valeur_aftermarket']) ? floatval($_POST['valeur_aftermarket']) : 0;
                $ref_oes = $_POST['ref_oes'] ?? '';
                $valeur_oes = !empty($_POST['valeur_oes']) ? floatval($_POST['valeur_oes']) : 0;

                $article_location_id = !empty($_POST['location_id']) ? intval($_POST['location_id']) : ($location_id ?: null);
                $seuil = !empty($_POST['seuil']) ? intval($_POST['seuil']) : 5;

                if (!empty($code) && !empty($designation)) {
                    $stmt = $pdo->prepare("INSERT INTO articles (admin_id, location_id, code_article, designation, famille, sous_famille, fabricant, modele_equipement, criticite, ref_oem, valeur_oem, ref_aftermarket, valeur_aftermarket, ref_oes, valeur_oes, seuil_alerte) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$target_admin, $article_location_id, $code, $designation, $famille, $sous_famille, $fabricant, $modele, $criticite, $ref_oem, $valeur_oem, $ref_after, $valeur_after, $ref_oes, $valeur_oes, $seuil]);
                }
                break;

            case 'add_location':
                $nom = $_POST['nom_location'] ?? '';
                $type = $_POST['type_location'] ?? 'LOGISTIQUE';
                $target_admin = !empty($_POST['target_admin_id']) ? intval($_POST['target_admin_id']) : $user_id;
                if (!empty($nom)) {
                    $stmt = $pdo->prepare("INSERT INTO locations (admin_id, nom_location, type_location) VALUES (?, ?, ?)");
                    $stmt->execute([$target_admin, $nom, $type]);
                }
                break;

            case 'mouvement':
                $article_id = intval($_POST['article_id']);
                $type = $_POST['type'];
                $quantite = intval($_POST['quantite']);
                $commentaire = $_POST['commentaire'] ?? '';
                $mvt_location_id = !empty($_POST['location_id']) ? intval($_POST['location_id']) : ($location_id ?: null);

                $check_stmt = $pdo->prepare("SELECT id FROM articles WHERE id = ? AND " . get_isolation_sql());
                $check_stmt->execute([$article_id]);
                if (!$check_stmt->fetch()) {
                    die("Accès non autorisé à cet article.");
                }

                $stmt = $pdo->prepare("INSERT INTO mouvements (article_id, location_id, type_mouvement, quantite, commentaire) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$article_id, $mvt_location_id, $type, $quantite, $commentaire]);

                if ($type === 'ENTREE') {
                    $stmt = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel + ? WHERE id = ?");
                } else {
                    $stmt = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel - ? WHERE id = ?");
                }
                $stmt->execute([$quantite, $article_id]);
                break;
        }
        header('Location: stock.php?success=1' . (!empty($_GET['site_id']) ? '&site_id='.$_GET['site_id'] : ''));
        exit;
    }
}

// Recherche et Filtres
$search = $_GET['q'] ?? '';
$filter_location = $_GET['location_id'] ?? '';
$site_id = !empty($_GET['site_id']) ? intval($_GET['site_id']) : null;

// Détermination du mode de vue (Sites -> Magasins -> Articles)
if (!empty($search)) {
    $view_mode = 'articles';
} elseif (!$site_id) {
    $view_mode = 'sites';
} elseif (!$filter_location) {
    $view_mode = 'locations';
} else {
    $view_mode = 'articles';
}

$active_site_id = $site_id ?: ($is_superadmin ? null : $user_id);

// Récupération des noms pour le fil d'ariane
$current_site_name = "";
if ($active_site_id) {
    $stmt_site = $pdo->prepare("SELECT nom_complet FROM utilisateurs WHERE id = ?");
    $stmt_site->execute([$active_site_id]);
    $current_site_name = $stmt_site->fetchColumn();
}
$current_location_name = "";
if ($filter_location) {
    $stmt_loc_name = $pdo->prepare("SELECT nom_location FROM locations WHERE id = ?");
    $stmt_loc_name->execute([$filter_location]);
    $current_location_name = $stmt_loc_name->fetchColumn();
}

// Chargement des données selon le mode
if ($view_mode === 'sites') {
    $site_cond = ($is_superadmin) ? "1=1" : "u.id = " . intval($user_id);
    $stmt = $pdo->query("SELECT u.id as site_id, u.nom_complet as nom_site, COUNT(a.id) as nb_articles, SUM(CASE WHEN a.stock_actuel <= a.seuil_alerte THEN 1 ELSE 0 END) as nb_alertes FROM utilisateurs u LEFT JOIN articles a ON u.id = a.admin_id WHERE u.role = 'ADMIN' AND $site_cond GROUP BY u.id, u.nom_complet");
    $stats_sites = $stmt->fetchAll();
} elseif ($view_mode === 'locations') {
    $stmt = $pdo->prepare("SELECT l.*, COUNT(a.id) as nb_articles, SUM(CASE WHEN a.stock_actuel <= a.seuil_alerte THEN 1 ELSE 0 END) as nb_alertes FROM locations l LEFT JOIN articles a ON l.id = a.location_id WHERE l.admin_id = ? GROUP BY l.id");
    $stmt->execute([$active_site_id]);
    $locations_list = $stmt->fetchAll();
} else {
    $params = [];
    $query = "SELECT a.*, u.nom_complet as nom_site, l.nom_location
              FROM articles a
              INNER JOIN utilisateurs u ON a.admin_id = u.id
              LEFT JOIN locations l ON a.location_id = l.id";

    $conditions = [get_isolation_sql('a')];
    if ($is_superadmin && $site_id) {
        $conditions[] = "a.admin_id = ?";
        $params[] = $site_id;
    }
    if ($filter_location) {
        $conditions[] = "a.location_id = ?";
        $params[] = intval($filter_location);
    }
    if ($search) {
        $conditions[] = "(a.code_article LIKE ? OR a.designation LIKE ? OR a.ref_oem LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if (!empty($conditions)) {
        $query .= " WHERE " . implode(" AND ", $conditions);
    }
    $query .= " ORDER BY a.designation ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $articles = $stmt->fetchAll();
}

// Pour les menus déroulants dans les modals
$stmt_locs = $pdo->prepare("SELECT * FROM locations WHERE admin_id = ? AND " . get_isolation_sql('locations'));
$stmt_locs->execute([$active_site_id]);
$site_locations = $stmt_locs->fetchAll();

require_once 'includes/header.php';
?>

<style>
    /* Masquer les infos de pagination et de nombre d'entrées de DataTables */
    .dataTables_info, .dataTables_paginate, .dataTables_length {
        display: none !important;
    }
    .dataTables_filter {
        display: none !important;
    }

    /* Style amélioré pour les boutons d'action */
    .btn-action-in {
        background-color: #fef3c7 !important;
        color: #8a6d1d !important;
        border: 1px solid #fcd34d !important;
        transition: all 0.2s;
    }
    .btn-action-in:hover {
        background-color: #fde68a !important;
        color: #78350f !important;
        transform: translateY(-1px);
    }

    .btn-action-out {
        background-color: #fff1f2 !important;
        color: #f43f5e !important;
        border: 1px solid #ffe4e6 !important;
        transition: all 0.2s;
    }
    .btn-action-out:hover {
        background-color: #ffe4e6 !important;
        color: #be123c !important;
        transform: translateY(-1px);
    }

    .table-hover tbody tr:hover {
        background-color: #f8fafc;
    }

    .text-etasi-emerald { color: var(--etasi-emerald) !important; }
    .text-etasi-rose { color: var(--etasi-rose) !important; }
    .bg-etasi-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-etasi-rose { background-color: var(--etasi-rose) !important; }
</style>

<div class="container-fluid p-0" style="background-color: #f1f5f9; min-height: 100vh; font-family: 'Inter', sans-serif;">

    <!-- HEADER DESIGN ETASI -->
    <div class="px-4 py-3 bg-transparent">
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <small class="text-etasi-rose fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 3 — LOGISTIQUE</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.8rem; color: #1e293b;">Gestion des Stocks — Inventaire Central</h2>
                <?php if ($current_site_name): ?>
                    <div class="mt-2"><span class="badge bg-etasi-royal text-white px-2 py-1 shadow-sm" style="font-size: 0.7rem; border-radius: 4px;"><?= htmlspecialchars((string)$current_site_name) ?></span></div>
                <?php endif; ?>
            </div>
            <div class="text-end d-none d-md-block">
                <small class="text-muted" style="font-size: 0.75rem;">Disponibilité en temps réel, alertes de seuil et traçabilité des mouvements.</small>
            </div>
        </div>
    </div>

    <!-- MAIN CARD -->
    <div class="px-4 pb-4">
        <div class="card border-0 shadow-sm" style="border-radius: 8px;">
            <div class="card-body p-4">

                <!-- ENTITÉ & TITRE -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-etasi-emerald text-white me-3 fw-bold px-2 py-1" style="font-size: 0.75rem; border-radius: 4px;">ENTITÉ 3-1</span>
                        <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 1rem;">Catalogue articles et état des stocks</h5>
                    </div>
                    <div class="d-flex align-items-center gap-3 text-muted" style="font-size: 0.7rem;">
                        <span>Écran principal <strong class="text-dark">STOCK_MANAGEMENT</strong></span>
                        <span>Filtres : magasin, famille, criticité</span>
                    </div>
                </div>

                <!-- BREADCRUMB, SEARCH & BUTTONS -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-3">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                                <li class="breadcrumb-item"><a href="stock.php" class="text-decoration-none text-muted">Stock Central</a></li>
                                <?php if ($current_site_name): ?>
                                    <li class="breadcrumb-item"><a href="stock.php?site_id=<?= $active_site_id ?>" class="text-decoration-none text-muted"><?= htmlspecialchars((string)$current_site_name) ?></a></li>
                                <?php endif; ?>
                                <?php if ($current_location_name): ?>
                                    <li class="breadcrumb-item active fw-bold text-dark"><?= htmlspecialchars((string)$current_location_name) ?></li>
                                <?php endif; ?>
                            </ol>
                        </nav>
                        <form method="GET" class="input-group input-group-sm" style="width: 250px;">
                            <?php if ($site_id): ?>
                                <input type="hidden" name="site_id" value="<?= $site_id ?>">
                            <?php endif; ?>
                            <?php if ($filter_location): ?>
                                <input type="hidden" name="location_id" value="<?= $filter_location ?>">
                            <?php endif; ?>
                            <input type="text" name="q" class="form-control bg-light border-end-0" placeholder="Chercher une référence..." value="<?= htmlspecialchars((string)($search ?? '')) ?>">
                            <button type="submit" class="input-group-text bg-light border-start-0 text-muted"><i class="bi bi-search"></i></button>
                        </form>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <a href="stock_alertes.php" class="btn btn-sm btn-outline-warning fw-bold px-3 shadow-sm" style="font-size: 0.75rem;">
                            <i class="bi bi-graph-up me-1"></i> Soldes & Alertes
                        </a>
                        <a href="stock_mouvement_add.php" class="btn btn-sm btn-outline-primary fw-bold px-3 shadow-sm" style="font-size: 0.75rem;">
                            <i class="bi bi-arrow-left-right me-1"></i> Nouveau Mouvement
                        </a>

                        <?php if ($view_mode === 'locations' && ($is_superadmin || $active_site_id == $user_id)): ?>
                            <button class="btn btn-sm btn-outline-dark fw-bold px-3 shadow-sm" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#modalAddLocation">
                                <i class="bi bi-shop me-1"></i> Nouveau Magasin
                            </button>
                        <?php endif; ?>

                        <?php if ($view_mode === 'articles' && $filter_location && ($is_superadmin || $active_site_id == $user_id)): ?>
                            <button class="btn btn-sm text-white px-3 fw-bold shadow-sm" style="background-color: #0f172a; font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#modalAddArticle">
                                <i class="bi bi-plus-lg me-1"></i> Nouvel Article
                            </button>
                        <?php endif; ?>

                        <?php if ($is_superadmin && ($site_id || $search)): ?>
                            <a href="stock.php" class="btn btn-sm btn-white border fw-bold px-3 shadow-sm" style="font-size: 0.75rem;"><i class="bi bi-arrow-left me-1"></i> Retour</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($view_mode === 'sites'): ?>
                    <div class="row">
                        <?php foreach ($stats_sites as $s): ?>
                        <div class="col-md-6 col-xl-3 mb-3">
                            <div class="card h-100 shadow-sm border-0 site-card-mini" style="cursor: pointer; transition: transform 0.2s;" onclick="location.href='stock.php?site_id=<?= $s['site_id'] ?>'">
                                <div class="card-body p-3 text-center">
                                    <div class="bg-light p-3 rounded-circle text-etasi-dark d-inline-block mb-3"><i class="bi bi-geo-alt-fill fs-4"></i></div>
                                    <h6 class="fw-bold text-etasi-dark mb-1"><?= htmlspecialchars((string)($s['nom_site'] ?? '')) ?></h6>
                                    <div class="mb-2">
                                        <?php if ($s['nb_alertes'] > 0): ?>
                                            <span class="badge bg-etasi-rose text-white rounded-pill" style="font-size: 0.6rem;"><?= $s['nb_alertes'] ?> Alertes</span>
                                        <?php else: ?>
                                            <span class="badge bg-etasi-emerald text-white rounded-pill" style="font-size: 0.6rem;">OK</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-muted mb-0" style="font-size: 0.75rem;"><?= $s['nb_articles'] ?> références en stock</p>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($view_mode === 'locations'): ?>
                    <div class="row">
                        <?php foreach ($locations_list as $loc): ?>
                        <div class="col-md-6 col-xl-3 mb-3">
                            <div class="card h-100 shadow-sm border-0" style="cursor: pointer; transition: transform 0.2s;" onclick="location.href='stock.php?site_id=<?= $active_site_id ?>&location_id=<?= $loc['id'] ?>'">
                                <div class="card-body p-3 text-center">
                                    <div class="bg-primary bg-opacity-10 p-3 rounded-circle text-primary d-inline-block mb-3"><i class="bi bi-shop fs-4"></i></div>
                                    <h6 class="fw-bold text-etasi-dark mb-1"><?= htmlspecialchars((string)($loc['nom_location'] ?? '')) ?></h6>
                                    <span class="badge bg-light text-dark border mb-2" style="font-size: 0.6rem;"><?= $loc['type_location'] ?></span>
                                    <p class="text-muted mb-0" style="font-size: 0.75rem;"><?= $loc['nb_articles'] ?> articles</p>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if (empty($locations_list)): ?>
                            <div class="col-12 text-center py-5">
                                <p class="text-muted">Aucun magasin configuré pour ce site.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <!-- ARTICLES VIEW (Same table as before, just filtered) -->
                    <form method="GET" id="filterForm" class="row mb-3 g-2 text-muted fw-bold" style="font-size: 0.7rem; text-transform: uppercase;">
                        <input type="hidden" name="site_id" value="<?= $active_site_id ?>">
                        <div class="col-3">
                            CODE / DESIGNATION<br>
                            <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 text-secondary fw-normal" placeholder="Rechercher..." value="<?= htmlspecialchars((string)($search ?? '')) ?>" onchange="this.form.submit()">
                        </div>
                        <div class="col-3 text-center">
                            MAGASIN<br>
                            <select name="location_id" class="form-select form-select-sm border-0 bg-transparent p-0 text-dark fw-bold text-center w-auto mx-auto" onchange="this.form.submit()" style="font-size: 0.7rem;">
                                <option value="">TOUS LES MAGASINS</option>
                                <?php foreach($site_locations as $loc): ?>
                                    <option value="<?= $loc['id'] ?>" <?= $filter_location == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string)($loc['nom_location'] ?? '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-3 text-center">ÉTAT STOCK<br><span class="text-dark">TOUS LES ARTICLES ▾</span></div>
                        <div class="col-3 text-center">ACTIONS RAPIDES<br><span class="text-dark">FLUX E/S ▾</span></div>
                    </form>

                    <div class="table-responsive">
                        <table class="table align-middle table-hover datatable" style="font-size: 0.75rem; border-top: 1px solid #edf2f7;">
                            <thead class="bg-light text-muted text-uppercase">
                                <tr style="font-size: 0.65rem; letter-spacing: 0.5px;">
                                    <th class="border-0 ps-3">Code Article</th>
                                    <th class="border-0">Désignation</th>
                                    <th class="border-0">Magasin</th>
                                    <th class="border-0 text-center">Stock Actuel</th>
                                    <th class="border-0 text-center">Seuil</th>
                                    <th class="border-0 text-end pe-3">Prix Unit.</th>
                                    <th class="border-0 text-center" style="width: 100px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($articles as $art):
                                    $is_alert = $art['stock_actuel'] <= ($art['seuil_alerte'] ?? 0);
                                ?>
                                <tr class="<?= $is_alert ? 'bg-danger bg-opacity-10' : '' ?>" style="cursor: pointer;" onclick="location.href='article_view.php?id=<?= $art['id'] ?>'">
                                    <td class="ps-3 fw-bold text-etasi-royal"><?= htmlspecialchars((string)($art['code_article'] ?? '')) ?></td>
                                    <td>
                                        <div class="fw-bold"><?= htmlspecialchars((string)($art['designation'] ?? '')) ?></div>
                                        <div class="text-muted" style="font-size: 0.65rem;"><?= htmlspecialchars((string)($art['famille'] ?? '')) ?> / <?= htmlspecialchars((string)($art['sous_famille'] ?? '')) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.65rem;">
                                            <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars((string)($art['nom_location'] ?? 'Non affecté')) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold fs-6 <?= $is_alert ? 'text-etasi-rose' : 'text-etasi-emerald' ?>"><?= $art['stock_actuel'] ?></span>
                                    </td>
                                    <td class="text-center text-muted"><?= $art['seuil_alerte'] ?></td>
                                    <td class="text-end pe-3 fw-bold"><?= number_format($art['valeur_oem'] ?: 0, 0, '.', ' ') ?> <small>FCFA</small></td>
                                    <td class="text-center" onclick="event.stopPropagation();">
                                        <?php if (!$is_superadmin || ($is_superadmin && $active_site_id == $user_id)): ?>
                                            <div class="d-flex justify-content-center gap-2">
                                                <button class="btn btn-sm btn-action-in py-1 px-2 rounded-2 shadow-sm" title="Entrée en stock" onclick="openMvtModal(<?= $art['id'] ?>, '<?= addslashes($art['designation']) ?>', 'ENTREE', '<?= $art['location_id'] ?>')">
                                                    <i class="bi bi-plus-lg"></i>
                                                </button>
                                                <button class="btn btn-sm btn-action-out py-1 px-2 rounded-2 shadow-sm" title="Sortie de stock" onclick="openMvtModal(<?= $art['id'] ?>, '<?= addslashes($art['designation']) ?>', 'SORTIE', '<?= $art['location_id'] ?>')">
                                                    <i class="bi bi-dash-lg"></i>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- SCRIPTS & MODALS (Add Article, Location, Mouvement) -->
<!-- Modal Nouveau Magasin -->
<div class="modal fade" id="modalAddLocation" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="add_location">
            <input type="hidden" name="target_admin_id" value="<?= $active_site_id ?>">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-shop me-2"></i> NOUVEAU MAGASIN / EMPLACEMENT</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted small mb-4">Création d'un nouvel emplacement pour <strong><?= htmlspecialchars((string)$current_site_name) ?></strong></p>
                <div class="mb-3 text-start">
                    <label class="form-label small fw-bold text-muted">NOM DU MAGASIN</label>
                    <input type="text" name="nom_location" class="form-control" placeholder="Ex: Magasin Central, Container A1..." required>
                </div>
                <div class="mb-0 text-start">
                    <label class="form-label small fw-bold text-muted">TYPE D'EMPLACEMENT</label>
                    <select name="type_location" class="form-select">
                        <option value="LOGISTIQUE">LOGISTIQUE / STOCK</option>
                        <option value="ATELIER">ATELIER</option>
                        <option value="FOSSE">FOSSE</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="submit" class="btn btn-dark text-white fw-bold w-100">CRÉER LE MAGASIN</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Nouvel Article -->
<div class="modal fade" id="modalAddArticle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="add_article">
            <input type="hidden" name="target_admin_id" value="<?= $active_site_id ?>">
            <input type="hidden" name="location_id" value="<?= $filter_location ?>">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i> CRÉATION NOUVEL ARTICLE</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">Ajout d'un article dans le magasin <strong><?= htmlspecialchars((string)$current_location_name) ?></strong> de <strong><?= htmlspecialchars((string)$current_site_name) ?></strong></p>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">CODE ARTICLE</label>
                        <input type="text" name="code" class="form-control" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-bold text-muted">DÉSIGNATION</label>
                        <input type="text" name="designation" class="form-control" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">FAMILLE</label>
                        <input type="text" name="famille" class="form-control" placeholder="Ex: Moteur, Hydraulique...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">SOUS-FAMILLE</label>
                        <input type="text" name="sous_famille" class="form-control">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">SEUIL ALERTE</label>
                        <input type="number" name="seuil" class="form-control" value="5">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">CRITICITÉ</label>
                        <select name="criticite" class="form-select">
                            <option value="Faible">Faible</option>
                            <option value="Moyenne" selected>Moyenne</option>
                            <option value="Haute">Haute</option>
                            <option value="Critique">Critique</option>
                        </select>
                    </div>

                    <div class="col-12"><hr class="my-2 text-muted"></div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">RÉF. OEM</label>
                        <input type="text" name="ref_oem" class="form-control">
                        <label class="form-label small text-muted mt-1">Prix OEM (FCFA)</label>
                        <input type="number" name="valeur_oem" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">RÉF. AFTERMARKET</label>
                        <input type="text" name="ref_aftermarket" class="form-control">
                        <label class="form-label small text-muted mt-1">Prix Aftermarket (FCFA)</label>
                        <input type="number" name="valeur_aftermarket" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">RÉF. OES</label>
                        <input type="text" name="ref_oes" class="form-control">
                        <label class="form-label small text-muted mt-1">Prix OES (FCFA)</label>
                        <input type="number" name="valeur_oes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-3 bg-light">
                <button type="submit" class="btn btn-dark text-white fw-bold px-4 shadow-sm">ENREGISTRER L'ARTICLE</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Mouvement (Entrée/Sortie) -->
<div class="modal fade" id="modalMouvement" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="mouvement">
            <input type="hidden" name="article_id" id="mvt_article_id">
            <input type="hidden" name="type" id="mvt_type">

            <div id="mvt_header" class="modal-header py-2 border-0">
                <h6 class="modal-title fw-bold" id="mvt_title">MOUVEMENT STOCK</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <h5 class="fw-bold mb-1" id="mvt_art_name">---</h5>
                <p class="text-muted small mb-4">Enregistrement d'un flux de stock</p>

                <div class="row g-3 text-start">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">QUANTITÉ</label>
                        <input type="number" name="quantite" class="form-control form-control-lg text-center fw-bold" value="1" min="1" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">MAGASIN</label>
                        <select name="location_id" id="mvt_location_id" class="form-select">
                            <?php foreach($site_locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars((string)$loc['nom_location']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold text-muted">COMMENTAIRE / MOTIF</label>
                        <textarea name="commentaire" class="form-control" rows="2" placeholder="Ex: Réception commande #123, Sortie pour OT #45..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="submit" id="mvt_btn_submit" class="btn w-100 fw-bold py-2 shadow-sm">VALIDER LE MOUVEMENT</button>
            </div>
        </form>
    </div>
</div>

<script>
function openMvtModal(id, name, type, currentLocId = '') {
    document.getElementById('mvt_article_id').value = id;
    document.getElementById('mvt_type').value = type;
    document.getElementById('mvt_art_name').innerText = name;
    if (document.getElementById('mvt_location_id')) { document.getElementById('mvt_location_id').value = currentLocId; }
    const h = document.getElementById('mvt_header'), b = document.getElementById('mvt_btn_submit'), t = document.getElementById('mvt_title');
    const sandColor = getComputedStyle(document.documentElement).getPropertyValue('--etasi-sand').trim();

    if(type === 'ENTREE') {
        t.innerHTML = '<i class="bi bi-arrow-down-left-square me-2"></i> ENTRÉE EN STOCK';
        h.style.backgroundColor = sandColor;
        h.className = "modal-header text-dark py-3 border-0";
        b.style.backgroundColor = sandColor;
        b.className = "btn w-100 fw-bold py-2 text-dark shadow-sm border-0";
    }
    else {
        t.innerHTML = '<i class="bi bi-arrow-up-right-square me-2"></i> SORTIE DE STOCK';
        h.style.backgroundColor = '#f43f5e';
        h.className = "modal-header text-white py-3 border-0";
        b.style.backgroundColor = '#f43f5e';
        b.className = "btn w-100 fw-bold py-2 text-white shadow-sm border-0";
    }
    new bootstrap.Modal(document.getElementById('modalMouvement')).show();
}
</script>

<?php require_once 'includes/footer.php'; ?>

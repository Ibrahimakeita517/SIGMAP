<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_stock');

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// Recherche et Filtres
$search = $_GET['q'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_site = $_GET['site_id'] ?? '';

$query = "SELECT m.*, a.designation, a.code_article, l.nom_location, u.nom_complet as nom_site
          FROM mouvements m
          JOIN articles a ON m.article_id = a.id
          LEFT JOIN locations l ON m.location_id = l.id
          JOIN utilisateurs u ON a.admin_id = u.id
          WHERE " . get_isolation_sql('a');

$params = [];
if ($search) {
    $query .= " AND (a.code_article LIKE ? OR a.designation LIKE ? OR m.commentaire LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($filter_type) {
    $query .= " AND m.type_mouvement = ?";
    $params[] = $filter_type;
}
if ($is_superadmin && $filter_site) {
    $query .= " AND a.admin_id = ?";
    $params[] = intval($filter_site);
}

$query .= " ORDER BY m.date_mouvement DESC LIMIT 500";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$mouvements = $stmt->fetchAll();

$sites = $is_superadmin ? $pdo->query("SELECT id, nom_complet FROM utilisateurs WHERE role = 'ADMIN'")->fetchAll() : [];

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f1f5f9; min-height: 100vh; font-family: 'Inter', sans-serif;">

    <!-- HEADER DESIGN ETASI -->
    <div class="px-4 py-3 bg-transparent">
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <small class="text-etasi-rose fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 3 — LOGISTIQUE</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.8rem; color: #1e293b;">Historique des Flux — Traçabilité</h2>
            </div>
            <div class="text-end d-none d-md-block">
                <small class="text-muted" style="font-size: 0.75rem;">Suivi complet des entrées et sorties de stock par site et magasin.</small>
            </div>
        </div>
    </div>

    <!-- MAIN CARD -->
    <div class="px-4 pb-4">
        <div class="card border-0 shadow-sm" style="border-radius: 8px;">
            <div class="card-body p-4">

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-etasi-emerald text-white me-3 fw-bold px-2 py-1" style="font-size: 0.75rem; border-radius: 4px;">FLUX 3-2</span>
                        <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 1rem;">Journal des mouvements de stock</h5>
                    </div>
                    <div>
                        <a href="stock_mouvement_add.php" class="btn btn-sm btn-etasi-emerald text-white fw-bold">
                            <i class="bi bi-plus-lg me-1"></i> Saisir un mouvement
                        </a>
                    </div>
                </div>

                <!-- FILTRES -->
                <form method="GET" class="row g-3 mb-4 align-items-end">
                    <div class="col-md-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1">Recherche</label>
                        <input type="text" name="q" class="form-control form-control-sm bg-light border-0" placeholder="Code, Désignation..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold text-muted text-uppercase mb-1">Type Flux</label>
                        <select name="type" class="form-select form-select-sm bg-light border-0">
                            <option value="">Tous les flux</option>
                            <option value="ENTREE" <?= $filter_type == 'ENTREE' ? 'selected' : '' ?>>ENTRÉES</option>
                            <option value="SORTIE" <?= $filter_type == 'SORTIE' ? 'selected' : '' ?>>SORTIES</option>
                        </select>
                    </div>
                    <?php if($is_superadmin): ?>
                    <div class="col-md-2">
                        <label class="small fw-bold text-muted text-uppercase mb-1">Site</label>
                        <select name="site_id" class="form-select form-select-sm bg-light border-0">
                            <option value="">Tous les sites</option>
                            <?php foreach($sites as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $filter_site == $s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nom_complet']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sm btn-dark w-100 fw-bold">FILTRER</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table align-middle table-hover datatable" style="font-size: 0.75rem;">
                        <thead class="bg-light text-muted text-uppercase">
                            <tr>
                                <th>Date & Heure</th>
                                <th>Article</th>
                                <th>Magasin</th>
                                <?php if($is_superadmin): ?><th>Site</th><?php endif; ?>
                                <th class="text-center">Quantité</th>
                                <th>Note / Justification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($mouvements as $m):
                                $is_in = ($m['type_mouvement'] == 'ENTREE');
                            ?>
                            <tr>
                                <td class="text-muted"><?= date('d/m/Y H:i', strtotime($m['date_mouvement'])) ?></td>
                                <td>
                                    <div class="fw-bold text-etasi-dark"><?= $m['code_article'] ?></div>
                                    <div class="text-muted" style="font-size: 0.65rem;"><?= htmlspecialchars($m['designation']) ?></div>
                                    <?php if(!empty($m['reference_doc'])): ?>
                                        <div class="text-primary mt-1 fw-bold" style="font-size: 0.6rem;">DOC: <?= htmlspecialchars($m['reference_doc']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border px-2 py-1"><?= htmlspecialchars($m['nom_location'] ?: '-') ?></span>
                                    <?php if(!empty($m['intervenant'])): ?>
                                        <div class="text-muted mt-1" style="font-size: 0.6rem;"><i class="bi bi-person me-1"></i><?= htmlspecialchars($m['intervenant']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if($is_superadmin): ?><td><?= htmlspecialchars($m['nom_site']) ?></td><?php endif; ?>
                                <td class="text-center">
                                    <span class="badge <?= $is_in ? 'bg-etasi-emerald' : 'bg-etasi-rose' ?> px-3 py-1 fw-bold" style="font-size: 0.7rem;">
                                        <?= $is_in ? '+' : '-' ?> <?= $m['quantite'] ?>
                                    </span>
                                </td>
                                <td class="text-muted italic"><?= htmlspecialchars($m['commentaire'] ?: '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .text-etasi-rose { color: var(--etasi-rose) !important; }
    .bg-etasi-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-etasi-rose { background-color: var(--etasi-rose) !important; }
</style>

<?php require_once 'includes/footer.php'; ?>

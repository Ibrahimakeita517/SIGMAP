<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');
$filter_site_id = $_GET['site_id'] ?? null;

// Construction de la requête
$search = $_GET['q'] ?? '';
$query = "SELECT m.*, a.designation, a.code_article, u.nom_complet as nom_site, l.nom_location
          FROM mouvements m
          JOIN articles a ON m.article_id = a.id
          JOIN utilisateurs u ON a.admin_id = u.id
          LEFT JOIN locations l ON m.location_id = l.id";

$conditions = [];
$params = [];

if (!$is_superadmin) {
    // Un admin de site ne voit que son propre historique
    $conditions[] = "a.admin_id = ?";
    $params[] = $user_id;
} elseif ($filter_site_id) {
    // Le superadmin peut filtrer par site spécifique
    $conditions[] = "a.admin_id = ?";
    $params[] = $filter_site_id;
}

if ($search) {
    $conditions[] = "(a.code_article LIKE ? OR a.designation LIKE ? OR m.commentaire LIKE ? OR l.nom_location LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY m.date_mouvement DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$mouvements = $stmt->fetchAll();

// Récupération du nom du site pour l'affichage du titre
$titre_site = "Tous les sites";
if ($filter_site_id) {
    $stmt_site = $pdo->prepare("SELECT nom_complet FROM utilisateurs WHERE id = ?");
    $stmt_site->execute([$filter_site_id]);
    $titre_site = $stmt_site->fetchColumn() ?: "Site inconnu";
} elseif (!$is_superadmin) {
    $titre_site = $_SESSION['nom'] ?? 'Site inconnu';
}

require_once 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center pt-3 pb-2 mb-4 border-bottom">
    <h1 class="h2 fw-bold text-etasi-dark"><i class="bi bi-clock-history me-2 text-etasi-gold"></i>Historique des Flux</h1>
    <div class="text-muted fw-bold bg-white px-3 py-2 rounded-3 shadow-sm border">
        <i class="bi bi-geo-alt-fill text-etasi-royal me-2"></i>SITE : <span class="text-etasi-dark"><?= htmlspecialchars($titre_site) ?></span>
    </div>
</div>

<div class="card shadow-sm border-0 overflow-hidden" style="border-radius: 20px;">
    <div class="card-header bg-etasi-dark text-white py-4 px-4 border-0">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Journal des Mouvements</h5>
            <?php if ($is_superadmin): ?>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-light dropdown-toggle fw-bold" type="button" data-bs-toggle="dropdown">
                    Filtrer par site
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                    <li><a class="dropdown-item" href="historique.php">Tous les sites</a></li>
                    <?php
                    $sites_list = $pdo->query("SELECT id, nom_complet FROM utilisateurs WHERE role = 'ADMIN'")->fetchAll();
                    foreach ($sites_list as $sl): ?>
                        <li><a class="dropdown-item" href="historique.php?site_id=<?= $sl['id'] ?>"><?= htmlspecialchars($sl['nom_complet']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 datatable">
                <thead>
                    <tr>
                        <?php if ($is_superadmin && !$filter_site_id): ?>
                        <th class="ps-3">SITE</th>
                        <?php endif; ?>
                        <th class="ps-3">DATE & HEURE</th>
                        <th>LOCALISATION</th>
                        <th>ARTICLE</th>
                        <th>TYPE</th>
                        <th class="text-center">QTÉ</th>
                        <th class="pe-3">COMMENTAIRE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mouvements as $mvt): ?>
                    <tr>
                        <?php if ($is_superadmin && !$filter_site_id): ?>
                        <td class="ps-3"><span class="badge bg-light text-dark border fw-bold" style="font-size: 0.6rem;"><?= htmlspecialchars($mvt['nom_site']) ?></span></td>
                        <?php endif; ?>
                        <td class="ps-3">
                            <div class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= date('d/m/y', strtotime($mvt['date_mouvement'])) ?></div>
                            <small class="text-muted fw-semibold" style="font-size: 0.65rem;"><?= date('H:i', strtotime($mvt['date_mouvement'])) ?></small>
                        </td>
                        <td>
                            <span class="badge bg-etasi-royal bg-opacity-10 text-etasi-royal fw-bold" style="font-size: 0.65rem; border-radius: 4px;">
                                <i class="bi bi-geo-alt-fill me-1"></i><?= htmlspecialchars($mvt['nom_location'] ?: 'Non spécifiée') ?>
                            </span>
                        </td>
                        <td>
                            <div class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($mvt['code_article']) ?></div>
                            <div class="text-muted" style="font-size: 0.65rem;"><?= htmlspecialchars($mvt['designation']) ?></div>
                        </td>
                        <td>
                            <?php if($mvt['type_mouvement'] == 'ENTREE'): ?>
                                <span class="badge bg-success text-white px-2 py-1 fw-bold" style="font-size: 0.6rem;">
                                    <i class="bi bi-arrow-down-left me-1"></i>ENTRÉE
                                </span>
                            <?php else: ?>
                                <span class="badge bg-danger text-white px-2 py-1 fw-bold" style="font-size: 0.6rem;">
                                    <i class="bi bi-arrow-up-right me-1"></i>SORTIE
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="fw-800 <?= $mvt['type_mouvement'] == 'ENTREE' ? 'text-success' : 'text-danger' ?>" style="font-size: 0.9rem;">
                                <?= $mvt['type_mouvement'] == 'ENTREE' ? '+' : '-' ?><?= $mvt['quantite'] ?>
                            </span>
                        </td>
                        <td class="pe-3">
                            <div class="text-muted italic" style="font-size: 0.7rem; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                <?= htmlspecialchars($mvt['commentaire'] ?: '-') ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .bg-success-subtle { background-color: #fef3c7; }
    .bg-danger-subtle { background-color: #fde8e8; }
    .table-hover tbody tr:hover { background-color: #f8fafc; }
    .datatable thead th {
        background-color: #f8fafc;
        text-transform: uppercase;
        font-size: 0.75rem;
        letter-spacing: 0.5px;
        font-weight: 700;
        color: #64748b;
        padding-top: 15px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e2e8f0;
    }
</style>


<?php require_once 'includes/footer.php'; ?>

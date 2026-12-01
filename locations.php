<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

// Traitement de l'ajout d'un site
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_location'])) {
    $admin_id = $_SESSION['user_id'];
    $code = trim($_POST['code_location']);
    $nom = trim($_POST['nom_location']);
    $type = $_POST['type_location'];
    $region = trim($_POST['pays_region'] ?? 'Guinée - Mandiana');
    $devise = $_POST['devise'] ?? 'USD';

    try {
        $stmt = $pdo->prepare("INSERT INTO locations (admin_id, code_location, nom_location, type_location, pays_region, devise, statut) VALUES (?, ?, ?, ?, ?, ?, 'Actif')");
        $stmt->execute([$admin_id, $code, $nom, $type, $region, $devise]);
        header("Location: locations.php?success=1");
        exit;
    } catch (PDOException $e) {
        $error_msg = "Erreur : " . $e->getMessage();
    }
}

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

$search = $_GET['q'] ?? '';
$params = [];
$conditions = [];

$isolation = get_isolation_sql('l');
if ($isolation !== "1=1") {
    $conditions[] = $isolation;
}

if (!empty($search)) {
    $conditions[] = "(l.nom_location LIKE :s1 OR l.code_location LIKE :s2 OR l.pays_region LIKE :s3)";
    $params['s1'] = "%$search%";
    $params['s2'] = "%$search%";
    $params['s3'] = "%$search%";
}

// Utilisation de COALESCE pour éviter les valeurs NULL qui font planter PHP 8.1+
$query = "SELECT l.*,
          COALESCE((SELECT COUNT(*) FROM machines m WHERE m.location_id = l.id), 0) as total_machines,
          COALESCE((SELECT COUNT(*) FROM machines m WHERE m.location_id = l.id AND m.etat = 'OPÉRATIONNEL'), 0) as machines_dispo,
          COALESCE((SELECT SUM(montant_alloue) FROM budgets b WHERE b.location_id = l.id AND b.statut = 'ACTIF'), 0) as budget_total,
          COALESCE((SELECT SUM(montant_consomme) FROM budgets b WHERE b.location_id = l.id AND b.statut = 'ACTIF'), 0) as budget_consomme
          FROM locations l";

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}
$query .= " ORDER BY l.code_location ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$locations = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-etasi-emerald" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 1 · RÉFÉRENTIEL</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-bold text-dark mb-0">Sites et localisations</h2>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px; border-top: 4px solid var(--etasi-emerald) !important;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-etasi-emerald text-white me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 1-1</span>
                <h6 class="mb-0 fw-bold text-dark small">Sites — vue d'ensemble</h6>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="bg-light p-2 border-top border-bottom d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                    <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item active fw-bold text-primary" aria-current="page">Sites et localisations</li>
                </ol>
            </nav>
            <div class="d-flex gap-2">
                <form action="locations.php" method="GET" class="d-flex gap-2">
                    <div class="input-group input-group-sm" style="width: 200px;">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="q" class="form-control border-start-0 ps-0" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                </form>
                <button class="btn btn-sm btn-dark fw-bold text-white px-3" data-bs-toggle="modal" data-bs-target="#modalAddLocation">
                    <i class="bi bi-plus-lg me-1"></i> Nouveau site
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.8rem;">
                <thead class="bg-white text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">
                    <tr>
                        <th class="ps-3 py-3" style="width: 80px;">Code</th>
                        <th>Nom du site / Localisation</th>
                        <th>Région / Pays</th>
                        <th>Devise</th>
                        <th class="text-center">Engins</th>
                        <th>Disponibilité Parc</th>
                        <th>Budget Consommé</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($locations as $loc):
                        // Calcul sécurisé (évite les divisions par zéro et les valeurs nulles)
                        $total_m = (int)$loc['total_machines'];
                        $dispo_m = (int)$loc['machines_dispo'];
                        $b_total = (float)$loc['budget_total'];
                        $b_consomme = (float)$loc['budget_consomme'];

                        $dispo_pct = ($total_m > 0) ? round(($dispo_m / $total_m) * 100) : 0;
                        $budget_pct = ($b_total > 0) ? round(($b_consomme / $b_total) * 100) : 0;

                        $dispo_color = 'var(--etasi-emerald)';
                        if ($dispo_pct < 90) $dispo_color = 'var(--etasi-gold)';
                        if ($dispo_pct < 75) $dispo_color = 'var(--etasi-rose)';

                        $budget_color = '#3b82f6';
                        if ($budget_pct > 80) $budget_color = 'var(--etasi-gold)';
                        if ($budget_pct > 95) $budget_color = 'var(--etasi-rose)';
                    ?>
                    <tr onclick="window.location='location_view.php?id=<?= $loc['id'] ?>'" style="cursor: pointer;">
                        <td class="ps-3"><span class="badge bg-light text-dark border fw-bold"><?= $loc['code_location'] ?></span></td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($loc['nom_location']) ?></div>
                            <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($loc['type_location']) ?></div>
                        </td>
                        <td class="text-muted fw-semibold"><?= htmlspecialchars($loc['pays_region']) ?></td>
                        <td class="text-muted fw-bold"><?= htmlspecialchars($loc['devise'] ?? 'USD') ?></td>
                        <td class="text-center fw-bold"><?= $total_m ?></td>
                        <td style="width: 150px;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <small class="fw-bold"><?= $dispo_pct ?>%</small>
                                <small class="text-muted" style="font-size: 0.6rem;"><?= $dispo_m ?>/<?= $total_m ?></small>
                            </div>
                            <div class="progress" style="height: 4px; border-radius: 10px;">
                                <div class="progress-bar" role="progressbar" style="width: <?= $dispo_pct ?>%; background-color: <?= $dispo_color ?>;"></div>
                            </div>
                        </td>
                        <td style="width: 150px;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <!-- FIX: On s'assure que $b_consomme est un float pour number_format -->
                                <small class="fw-bold"><?= number_format((float)$b_consomme, 0, '.', ' ') ?> <?= htmlspecialchars($loc['devise'] ?? 'USD') ?></small>
                                <small class="text-muted" style="font-size: 0.6rem;"><?= $budget_pct ?>%</small>
                            </div>
                            <div class="progress" style="height: 4px; border-radius: 10px;">
                                <div class="progress-bar" role="progressbar" style="width: <?= $budget_pct ?>%; background-color: <?= $budget_color ?>;"></div>
                            </div>
                        </td>
                        <td class="text-end pe-3">
                            <button class="btn btn-sm btn-light border py-0 px-2 text-muted"><i class="bi bi-three-dots"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    /* Styles additionnels pour forcer le design Premium */
    .card { border-radius: 10px; overflow: hidden; }
    tr[onclick]:hover { background-color: rgba(0, 0, 0, 0.02) !important; }
    .progress { background-color: #f1f5f9; }
    .text-etasi-emerald { color: var(--etasi-emerald) !important; }
</style>

<!-- Modal Nouveau Site -->
<div class="modal fade" id="modalAddLocation" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-geo-alt-fill me-2"></i> CRÉATION DE SITE</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">CODE SITE</label>
                        <input type="text" name="code_location" class="form-control form-control-sm" placeholder="Ex: 1000" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-bold text-muted">NOM DU SITE</label>
                        <input type="text" name="nom_location" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">TYPE</label>
                        <select name="type_location" class="form-select form-select-sm">
                            <option value="FOSSE">FOSSE / MINE</option>
                            <option value="ATELIER">ATELIER</option>
                            <option value="LOGISTIQUE">LOGISTIQUE</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">DEVISE</label>
                        <select name="devise" class="form-select form-select-sm">
                            <option value="USD">USD ($)</option>
                            <option value="GNF">GNF (FG)</option>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold text-muted">PAYS / RÉGION</label>
                        <input type="text" name="pays_region" class="form-control form-control-sm" value="Guinée - Kankan" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="submit" name="add_location" class="btn btn-sm btn-dark text-white fw-bold px-4">ENREGISTRER</button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$page_title = "Budgets de Maintenance";

// Traitement de l'ajout de budget
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_budget') {
    $location_id = intval($_POST['location_id']);
    $exercice = $_POST['exercice_fiscal'];
    $montant = floatval($_POST['montant_alloue']);
    $admin_id = $_SESSION['user_id'];

    $stmt = $pdo->prepare("INSERT INTO budgets (admin_id, location_id, exercice_fiscal, montant_alloue) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$admin_id, $location_id, $exercice, $montant])) {
        header("Location: budgets.php?success=1");
        exit;
    }
}

// Récupération de l'isolation SQL
$isolation = get_isolation_sql('b');

// Si un ID spécifique est demandé
$budget_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if ($budget_id) {
    $stmt = $pdo->prepare("SELECT b.*, l.nom_location
                           FROM budgets b
                           LEFT JOIN locations l ON b.location_id = l.id
                           WHERE b.id = ? AND $isolation");
    $stmt->execute([$budget_id]);
    $budget = $stmt->fetch();
} else {
    // Vue par défaut : on liste tous les budgets disponibles pour l'isolation
    $exercice_filter = "";
    $params = [];
    if (isset($_GET['exercice']) && !empty($_GET['exercice'])) {
        $exercice_filter = " AND b.exercice_fiscal = ?";
        $params[] = $_GET['exercice'];
    }

    $stmt = $pdo->prepare("SELECT b.*, l.nom_location
                           FROM budgets b
                           LEFT JOIN locations l ON b.location_id = l.id
                           WHERE $isolation $exercice_filter
                           ORDER BY b.exercice_fiscal DESC, l.nom_location ASC");
    $stmt->execute($params);
    $all_budgets = $stmt->fetchAll();
    $budget = null; // On force la vue liste
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.7rem; letter-spacing: 1px;">DOMAINE 4 — FINANCE</h6>
        <h1 class="h3 mb-0 fw-800">Budgets & Engagements</h1>
        <p class="text-muted small mb-0">Gestion des enveloppes budgétaires par site et suivi des consommations.</p>
    </div>
    <div class="d-flex gap-2">
        <div class="dropdown">
            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <i class="bi bi-calendar3"></i> <?= isset($_GET['exercice']) ? 'Exercice ' . htmlspecialchars($_GET['exercice']) : 'Période' ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="budgets.php">Tous les exercices</a></li>
                <li><hr class="dropdown-divider"></li>
                <?php
                $years = $pdo->query("SELECT DISTINCT exercice_fiscal FROM budgets ORDER BY exercice_fiscal DESC")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($years as $year): ?>
                    <li><a class="dropdown-item" href="budgets.php?exercice=<?= $year ?>"><?= $year ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <button class="btn btn-etasi-dark btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddBudget">
            <i class="bi bi-plus-lg"></i> Nouveau Budget
        </button>
    </div>
</div>

<!-- Tabs Navigation -->
<ul class="nav nav-tabs border-0 mb-4" style="gap: 20px;">
    <li class="nav-item">
        <a class="nav-link active fw-bold border-0 border-bottom border-primary border-3 px-0 py-2" href="budgets.php" style="color: var(--etasi-dark);">
            <i class="bi bi-pie-chart-fill me-2"></i>SITUATION BUDGÉTAIRE
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-bold border-0 text-muted px-0 py-2" href="engagements.php">
            <i class="bi bi-list-check me-2"></i>DÉTAIL DES ENGAGEMENTS
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-bold border-0 text-muted px-0 py-2" href="depenses_reelles.php">
            <i class="bi bi-truck me-2"></i>ANALYSE PAR MACHINE
        </a>
    </li>
</ul>

<?php if (isset($budget) && $budget):
    $disponible = $budget['montant_alloue'] - ($budget['montant_engage'] + $budget['montant_consomme']);
    $percent_consomme = ($budget['montant_alloue'] > 0) ? ($budget['montant_consomme'] / $budget['montant_alloue']) * 100 : 0;
    $percent_engage = ($budget['montant_alloue'] > 0) ? ($budget['montant_engage'] / $budget['montant_alloue']) * 100 : 0;
    $percent_dispo = 100 - $percent_consomme - $percent_engage;
?>
    <!-- Vue DÉTAILLÉE d'un budget -->
    <div class="mb-3 d-flex align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                <li class="breadcrumb-item"><a href="budgets.php" class="text-decoration-none text-muted">Tous les budgets</a></li>
                <li class="breadcrumb-item active fw-bold text-dark"><?= htmlspecialchars($budget['nom_location']) ?> <?= htmlspecialchars($budget['exercice_fiscal']) ?></li>
            </ol>
        </nav>
        <a href="budgets.php" class="btn btn-sm btn-light border text-muted px-3 fw-bold" style="font-size: 0.7rem;">
            <i class="bi bi-arrow-left me-1"></i> RETOUR À LA LISTE
        </a>
    </div>

    <div class="card border-0 shadow-sm mb-4" style="background: #f8fafc; border-left: 4px solid var(--etasi-gold) !important;">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <span class="badge bg-warning text-dark me-2">ENTITÉ 4-1</span>
                    <span class="fw-bold text-dark">Fiche budget — <?= htmlspecialchars($budget['nom_location']) ?> <?= htmlspecialchars($budget['exercice_fiscal']) ?></span>
                </div>
                <div class="small text-muted">
                    Écran secondaire • Object Page • <b>BUDGETS</b> • Postes et révisions
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-8">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h6 class="text-muted small text-uppercase fw-bold mb-1">BUDGET • EXERCICE <?= htmlspecialchars($budget['exercice_fiscal']) ?> — SITE <?= htmlspecialchars($budget['nom_location']) ?></h6>
                            <h4 class="fw-bold mb-2">Enveloppe maintenance — <?= htmlspecialchars($budget['nom_location']) ?> <?= htmlspecialchars($budget['exercice_fiscal']) ?></h4>
                            <div class="d-flex gap-2">
                                <span class="badge budget-sand-badge rounded-pill">● Ouvert</span>
                                <span class="badge bg-light text-dark border rounded-pill">USD</span>
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill">Révision 1 validée en juillet</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <div class="d-flex justify-content-between mb-1 small">
                            <span>Consommé <?= round($percent_consomme) ?>% — <?= number_format($budget['montant_consomme']/1000, 0) ?> k$</span>
                            <span>Engagé <?= round($percent_engage) ?>% — <?= number_format($budget['montant_engage']/1000, 0) ?> k$</span>
                            <span class="text-muted">Disponible</span>
                        </div>
                        <div class="progress" style="height: 25px; border-radius: 4px;">
                            <div class="progress-bar" role="progressbar" style="width: <?= $percent_consomme ?>%; background-color: #1e293b;" aria-valuenow="<?= $percent_consomme ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            <div class="progress-bar" role="progressbar" style="width: <?= $percent_engage ?>%; background-color: #f59e0b;" aria-valuenow="<?= $percent_engage ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            <div class="progress-bar" role="progressbar" style="width: <?= $percent_dispo ?>%; background-color: #e2e8f0;" aria-valuenow="<?= $percent_dispo ?>" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="row g-3">
                <div class="col-4">
                    <div class="card h-100 border-0 shadow-sm text-center p-2">
                        <div class="text-muted tiny text-uppercase fw-bold">ENVELOPPE</div>
                        <div class="h4 fw-bold mb-0"><?= number_format($budget['montant_alloue']/1000000, 2) ?> <span class="small text-muted">M$</span></div>
                        <div class="tiny text-muted"><?= number_format($budget['montant_alloue'], 0, '.', ' ') ?> $</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="card h-100 border-0 shadow-sm text-center p-2">
                        <div class="text-muted tiny text-uppercase fw-bold">ENGAGÉ + RÉEL</div>
                        <div class="h4 fw-bold mb-0"><?= number_format(($budget['montant_engage'] + $budget['montant_consomme'])/1000000, 2) ?> <span class="small text-muted">M$</span></div>
                        <div class="tiny budget-sand-text fw-bold"><?= round(($budget['montant_engage'] + $budget['montant_consomme'])/$budget['montant_alloue']*100) ?>% de l'enveloppe</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="card h-100 border-0 shadow-sm text-center p-2" style="background: #fffbeb;">
                        <div class="text-muted tiny text-uppercase fw-bold">DISPONIBLE</div>
                        <div class="h4 fw-bold mb-0 text-warning"><?= number_format($disponible/1000, 0) ?> <span class="small">k$</span></div>
                        <div class="tiny text-muted"><?= round($percent_dispo) ?>% restants</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 py-3 text-muted small text-uppercase fw-bold">POSTE</th>
                        <th class="text-end py-3 text-muted small text-uppercase fw-bold">ENVELOPPE</th>
                        <th class="text-end py-3 text-muted small text-uppercase fw-bold">ENGAGÉ</th>
                        <th class="text-end py-3 text-muted small text-uppercase fw-bold">RÉEL</th>
                        <th class="text-end py-3 text-muted small text-uppercase fw-bold">DISPONIBLE</th>
                        <th class="py-3 text-muted small text-uppercase fw-bold">CONSOMMATION</th>
                        <th class="text-center py-3 text-muted small text-uppercase fw-bold">TENDANCE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // En production, ces postes seraient liés à une table 'budget_lines' ou 'postes_analytiques'
                    // Pour la démo, on simule une répartition du budget réel
                    $base_env = $budget['montant_alloue'];
                    $base_cons = $budget['montant_consomme'];
                    $base_eng = $budget['montant_engage'];

                    $postes = [
                        ['nom' => 'Pièces de rechange', 'env' => $base_env * 0.45, 'eng' => $base_eng * 0.5, 'reel' => $base_cons * 0.6],
                        ['nom' => 'Main-d\'œuvre interne', 'env' => $base_env * 0.25, 'eng' => $base_eng * 0.05, 'reel' => $base_cons * 0.25],
                        ['nom' => 'Prestataires', 'env' => $base_env * 0.20, 'eng' => $base_eng * 0.35, 'reel' => $base_cons * 0.1],
                        ['nom' => 'Consommables', 'env' => $base_env * 0.10, 'eng' => $base_eng * 0.1, 'reel' => $base_cons * 0.05],
                    ];

                    foreach ($postes as $p):
                        $p_total_use = $p['reel'] + $p['eng'];
                        $p_dispo = $p['env'] - $p_total_use;
                        $p_percent = ($p['env'] > 0) ? ($p_total_use / $p['env']) * 100 : 0;

                        $tendance = 'Conforme';
                        $color = 'sand';

                        if ($p_percent > 95) {
                            $tendance = 'Dépassement prévu';
                            $color = 'danger';
                        } elseif ($p_percent > 80) {
                            $tendance = 'Sous surveillance';
                            $color = 'warning';
                        }
                    ?>
                    <tr>
                        <td class="ps-3 fw-bold text-dark"><?= $p['nom'] ?></td>
                        <td class="text-end fw-medium"><?= number_format($p['env'], 0, '.', ' ') ?> $</td>
                        <td class="text-end text-muted"><?= number_format($p['eng'], 0, '.', ' ') ?> $</td>
                        <td class="text-end fw-bold"><?= number_format($p['reel'], 0, '.', ' ') ?> $</td>
                        <td class="text-end fw-medium"><?= number_format($p_dispo, 0, '.', ' ') ?> $</td>
                        <td style="width: 200px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height: 6px;">
                                    <div class="progress-bar <?= $color === 'sand' ? 'bg-budget-sand' : 'bg-' . $color ?>" role="progressbar" style="width: <?= $p_percent ?>%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge rounded-pill <?= $color === 'sand' ? 'budget-sand-badge' : 'bg-' . $color . '-subtle text-' . $color . ' border border-' . $color . '-subtle' ?> px-3">
                                <?= $tendance ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- Vue LISTE des budgets par localisation -->
    <div class="row g-4">
        <?php
        // Si la base est vide, on affiche au moins Mandiana et d'autres en démo
        if (empty($all_budgets)) {
            $all_budgets = [[
                'id' => 1,
                'nom_location' => 'Mandiana — fosse principale',
                'exercice_fiscal' => '2026',
                'montant_alloue' => 2050000,
                'montant_consomme' => 1277000,
                'montant_engage' => 329000
            ], [
                'id' => 2,
                'nom_location' => 'Fausse Profondeur — puits',
                'exercice_fiscal' => '2026',
                'montant_alloue' => 1500000,
                'montant_consomme' => 450000,
                'montant_engage' => 100000
            ], [
                'id' => 3,
                'nom_location' => 'ETASI — base logistique',
                'exercice_fiscal' => '2026',
                'montant_alloue' => 800000,
                'montant_consomme' => 210000,
                'montant_engage' => 45000
            ]];
        }

        foreach ($all_budgets as $b):
            $pct = ($b['montant_alloue'] > 0) ? (($b['montant_consomme'] + $b['montant_engage']) / $b['montant_alloue']) * 100 : 0;
            $color = 'sand';
            if ($pct > 75) $color = 'warning';
            if ($pct > 90) $color = 'danger';
        ?>
        <div class="col-md-6 col-lg-4">
            <div class="card border-0 shadow-sm h-100 hover-card" onclick="window.location='budgets.php?id=<?= $b['id'] ?>'" style="cursor: pointer; border-top: 4px solid var(--etasi-<?= $color === 'sand' || $color === 'warning' ? 'gold' : 'rose' ?>) !important;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <span class="badge bg-light text-muted border mb-2 px-2 py-1" style="font-size: 0.6rem;">EXERCICE <?= htmlspecialchars($b['exercice_fiscal']) ?></span>
                            <h5 class="fw-bold text-etasi-dark mb-1"><?= htmlspecialchars($b['nom_location']) ?></h5>
                        </div>
                        <div class="h4 fw-800 <?= $color === 'sand' ? 'budget-sand-text' : 'text-' . $color ?> mb-0"><?= round($pct) ?>%</div>
                    </div>

                    <div class="progress mb-4" style="height: 8px; border-radius: 10px; background-color: #f1f5f9;">
                        <div class="progress-bar <?= $color === 'sand' ? 'bg-budget-sand' : 'bg-' . $color ?>" role="progressbar" style="width: <?= $pct ?>%"></div>
                    </div>

                    <div class="row text-center g-0">
                        <div class="col-4 border-end">
                            <div class="text-muted tiny text-uppercase fw-bold">Alloué</div>
                            <div class="fw-bold small"><?= number_format($b['montant_alloue']/1000, 0) ?> k$</div>
                        </div>
                        <div class="col-4 border-end">
                            <div class="text-muted tiny text-uppercase fw-bold">Consommé</div>
                            <div class="fw-bold small"><?= number_format($b['montant_consomme']/1000, 0) ?> k$</div>
                        </div>
                        <div class="col-4">
                            <div class="text-muted tiny text-uppercase fw-bold">Dispo</div>
                            <div class="fw-bold small"><?= number_format(($b['montant_alloue'] - $b['montant_consomme'] - $b['montant_engage'])/1000, 0) ?> k$</div>
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white border-top-0 p-3 text-center">
                    <span class="text-primary fw-bold small">VOIR LE DÉTAIL <i class="bi bi-arrow-right ms-1"></i></span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
if ($budget_id):
    // ... existant ...
?>
    <!-- Modale Révision Budget (Simulée) -->
    <div class="modal fade" id="modalRevision" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-warning py-3">
                    <h6 class="modal-title fw-bold text-dark"><i class="bi bi-exclamation-triangle-fill me-2"></i>RÉVISION BUDGÉTAIRE REQUISE</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <p>La tendance actuelle sur le poste <b>Pièces de rechange</b> indique un dépassement de 12% d'ici la fin de l'exercice.</p>
                    <div class="alert alert-warning small">
                        Souhaitez-vous initier une demande de réapprovisionnement de l'enveloppe via un transfert inter-postes ou une rallonge budgétaire ?
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-light border fw-bold" data-bs-dismiss="modal">IGNORER</button>
                    <button class="btn btn-warning fw-bold">INITIER LA RÉVISION</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        <?php foreach ($postes as $p): if ($p_percent > 95): ?>
        // Déclenchement automatique si dépassement critique détecté
        var myModal = new bootstrap.Modal(document.getElementById('modalRevision'));
        myModal.show();
        <?php break; endif; endforeach; ?>
    });
    </script>
<?php endif; ?>

<style>
    .fw-800 { font-weight: 800; }
    .tiny { font-size: 0.65rem; }
    .hover-card { transition: all 0.2s ease; }
    .hover-card:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.08) !important; }
    .nav-tabs .nav-link:hover { color: var(--etasi-royal) !important; border-bottom: 2px solid #dee2e6 !important; }
    .budget-sand-text { color: #a16207 !important; }
    .bg-budget-sand { background-color: #d4a72c !important; }
    .budget-sand-badge { background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
</style>

<?php include 'includes/footer.php'; ?>

<!-- Modale Nouveau Budget -->
<div class="modal fade" id="modalAddBudget" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="add_budget">
                <div class="modal-header bg-etasi-dark text-white py-3">
                    <h6 class="modal-title fw-bold"><i class="bi bi-plus-lg me-2"></i>CRÉER UN NOUVEAU BUDGET</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">SITE / LOCALISATION</label>
                        <select name="location_id" class="form-select" required>
                            <option value="">Sélectionner un site...</option>
                            <?php
                            $stmt_loc = $pdo->prepare("SELECT id, nom_location FROM locations WHERE " . get_isolation_sql(''));
                            $stmt_loc->execute();
                            while($loc = $stmt_loc->fetch()): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['nom_location']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label small fw-bold">EXERCICE FISCAL</label>
                                <input type="text" name="exercice_fiscal" class="form-control" placeholder="Ex: 2026" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label small fw-bold">ENVELOPPE (USD)</label>
                                <input type="number" name="montant_alloue" step="0.01" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border fw-bold" data-bs-dismiss="modal">ANNULER</button>
                    <button type="submit" class="btn btn-etasi-dark fw-bold px-4">ENREGISTRER LE BUDGET</button>
                </div>
            </form>
        </div>
    </div>
</div>

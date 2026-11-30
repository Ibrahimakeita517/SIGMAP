<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$plan_id = intval($_GET['id'] ?? 0);

// Récupération des détails du plan et de la machine
$stmt = $pdo->prepare("SELECT p.*, m.numero_parc, m.code_engin, m.designation, m.heures_service, m.marque, m.modele_equipement, m.location_id
                       FROM maintenance_plans p
                       JOIN machines m ON p.machine_id = m.id
                       WHERE p.id = ? AND " . get_isolation_sql('p'));
$stmt->execute([$plan_id]);
$plan = $stmt->fetch();

if (!$plan) {
    header("Location: maintenance_plans.php");
    exit;
}

// Calculs d'échéance
$prochaine_echeance = $plan['derniere_execution_index'] + $plan['recurrence'];
$reste = $prochaine_echeance - $plan['heures_service'];
$jours_estimes = ceil($reste / 8); // Estimation arbitraire (8h/jour)

// Statut et couleurs
$statut_class = "bg-success";
$statut_text = "ACTIF";
if ($reste <= 0) {
    $statut_class = "bg-danger";
    $statut_text = "ÉCHU";
} elseif ($reste < 50) {
    $statut_class = "bg-warning text-dark";
    $statut_text = "IMMINEENT";
}

require_once 'includes/header.php';
?>

<div class="container-fluid px-0">
    <!-- Header Page Detail -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center">
            <span class="badge bg-warning text-dark me-3 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-3</span>
            <h5 class="mb-0 fw-bold text-etasi-dark">Fiche plan <?= htmlspecialchars($plan['nom_plan']) ?> — <?= htmlspecialchars($plan['numero_parc'] ?: $plan['code_engin']) ?></h5>
        </div>
        <div class="text-muted" style="font-size: 0.65rem;">
            Écran secondaire · Object Page &nbsp; <strong class="text-dark">MAINTENANCE_PLANS</strong> &nbsp; Gamme opératoire
        </div>
    </div>

    <!-- Breadcrumb & Actions -->
    <div class="d-flex justify-content-between align-items-center bg-white p-2 border rounded shadow-sm mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                <li class="breadcrumb-item"><a href="maintenance_plans.php" class="text-decoration-none text-muted">Plans</a></li>
                <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page"><?= htmlspecialchars($plan['nom_plan']) ?></li>
                <li class="ms-3"><input type="text" class="form-control form-control-sm py-0" placeholder="Rechercher..." style="width: 150px; font-size: 0.7rem;"></li>
            </ol>
        </nav>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-light border fw-bold px-3" style="font-size: 0.7rem;">Filtre</button>
            <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.7rem;">AD</div>
        </div>
    </div>

    <!-- Titre et Compteurs -->
    <div class="row mb-4 align-items-end">
        <div class="col-md-7">
            <small class="text-muted text-uppercase fw-bold" style="font-size: 0.6rem; letter-spacing: 1px;">PLAN : <?= htmlspecialchars($plan['nom_plan']) ?> · MACHINE <?= htmlspecialchars($plan['numero_parc'] ?: $plan['code_engin']) ?></small>
            <h2 class="fw-800 text-etasi-dark mt-1 mb-3">Entretien <?= $plan['recurrence'] ?> heures — <?= htmlspecialchars($plan['designation']) ?></h2>
            <div class="d-flex gap-2">
                <span class="badge <?= $statut_class ?> px-2 py-1 border-0" style="font-size: 0.65rem;">
                    <i class="bi bi-dot me-1"></i> <?= $statut_text ?> <?= $reste <= 0 ? 'depuis ' . abs($reste) . ' h' : '' ?>
                </span>
                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Correctif : non</span>
                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Durée estimée 8 h</span>
                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">Pièces en stock</span>
            </div>
        </div>
        <div class="col-md-5">
            <div class="d-flex justify-content-end gap-3">
                <div class="card border-0 shadow-sm p-2 text-center" style="min-width: 140px; background-color: #f8fafc;">
                    <small class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">Compteur actuel</small>
                    <div class="fw-800 text-etasi-dark h4 mb-0"><?= number_format($plan['heures_service'], 0, '.', ' ') ?> <small class="fw-normal text-muted" style="font-size: 0.8rem;">h</small></div>
                    <small class="text-muted" style="font-size: 0.55rem;">seuil <?= number_format($prochaine_echeance, 0, '.', ' ') ?> h</small>
                </div>
                <div class="card border-0 shadow-sm p-2 text-center" style="min-width: 140px; background-color: #fffdf5; border: 1px solid #fbbf24 !important;">
                    <small class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">Reste avant échéance</small>
                    <div class="fw-800 text-warning h4 mb-0"><?= $reste ?> <small class="fw-normal text-muted" style="font-size: 0.8rem;">h</small></div>
                    <small class="text-muted" style="font-size: 0.55rem;">≈ <?= $jours_estimes ?> jours</small>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Paramètres du Plan -->
        <div class="col-md-5">
            <div class="d-flex align-items-center mb-3">
                <div style="width: 3px; height: 15px; background-color: #fbbf24;" class="me-2"></div>
                <h6 class="mb-0 fw-bold text-etasi-dark text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Paramètres du plan</h6>
            </div>
            <div class="card border-0 shadow-sm p-3">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Code plan *</label>
                        <div class="fw-bold text-etasi-dark small"><?= htmlspecialchars($plan['nom_plan']) ?></div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Machine / localisation *</label>
                        <div class="fw-bold text-etasi-royal small text-decoration-underline"><?= htmlspecialchars($plan['numero_parc'] ?: $plan['code_engin']) ?></div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Type de déclencheur *</label>
                        <div class="fw-bold text-etasi-dark small">Compteur (<?= strtolower($plan['unite_recurrence']) ?>)</div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Fréquence *</label>
                        <div class="fw-bold text-etasi-dark small"><?= $plan['recurrence'] ?> h</div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Tolérance avant / après</label>
                        <div class="fw-bold text-etasi-dark small">-50 h / +50 h</div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Génération de l'OT</label>
                        <div class="fw-bold text-etasi-dark small">J-7 (70 h avant)</div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Type d'ordre généré</label>
                        <div class="fw-bold text-etasi-dark small">PM02 — Préventif</div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.65rem;">Atelier</label>
                        <div class="fw-bold text-etasi-dark small">ATL-HYD</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gamme Opératoire -->
        <div class="col-md-7">
            <div class="d-flex align-items-center mb-3">
                <div style="width: 3px; height: 15px; background-color: #fbbf24;" class="me-2"></div>
                <h6 class="mb-0 fw-bold text-etasi-dark text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Gamme opératoire</h6>
            </div>
            <div class="card border-0 shadow-sm overflow-hidden">
                <table class="table table-sm table-hover mb-0" style="font-size: 0.7rem;">
                    <thead class="bg-light">
                        <tr class="text-muted">
                            <th class="ps-3 py-2 border-0" style="width: 50px;">N°</th>
                            <th class="py-2 border-0">OPÉRATION</th>
                            <th class="py-2 border-0 text-end" style="width: 100px;">DURÉE</th>
                            <th class="pe-3 py-2 border-0" style="width: 120px;">PIÈCE</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $gamme = [
                            ["010", "Vidange huile moteur", "1,5 h", "FIL-HUI-01"],
                            ["020", "Remplacement filtres carburant", "1,0 h", "FIL-CAR-03"],
                            ["030", "Contrôle pression hydraulique", "1,5 h", "—"],
                            ["040", "Graissage complet", "2,0 h", "GRS-UNIV"],
                            ["050", "Essai en charge", "2,0 h", "—"]
                        ];
                        foreach ($gamme as $item): ?>
                        <tr>
                            <td class="ps-3 py-2 text-muted"><?= $item[0] ?></td>
                            <td class="py-2 fw-semibold text-etasi-dark"><?= $item[1] ?></td>
                            <td class="py-2 text-end text-muted"><?= $item[2] ?></td>
                            <td class="pe-3 py-2 text-muted"><?= $item[3] ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="bg-light fw-bold">
                            <td colspan="2" class="ps-3 py-2 text-etasi-dark">Total</td>
                            <td class="py-2 text-end text-etasi-dark">8,0 h</td>
                            <td class="pe-3 py-2 text-muted">—</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 p-2 bg-success bg-opacity-10 border border-success border-opacity-10 rounded d-flex align-items-center">
                <i class="bi bi-check2-circle text-success me-2 ms-1"></i>
                <small class="text-success fw-bold" style="font-size: 0.65rem;">Contrôle : les 3 pièces de la gamme sont disponibles en magasin 1000. L'OT sera généré avec réservation automatique.</small>
            </div>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #0f172a; }
    .text-etasi-royal { color: #183A9A; }
    .bg-etasi-royal { background-color: #183A9A; }
</style>

<?php require_once 'includes/footer.php'; ?>

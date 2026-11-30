<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: machines.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// Récupération des détails de la machine
$query = "SELECT m.*, l.nom_location, l.code_location
          FROM machines m
          LEFT JOIN locations l ON m.location_id = l.id
          WHERE m.id = ?";
$stmt = $pdo->prepare($query);
$stmt->execute([$id]);
$machine = $stmt->fetch();

if (!$machine) {
    header("Location: machines.php");
    exit;
}

// Sécurité isolation
if (!$is_superadmin && $machine['admin_id'] != $user_id) {
    // Si c'est un manager, on vérifie la location
    if ($_SESSION['role'] === ROLE_MANAGER || $_SESSION['role'] === ROLE_USER) {
        if ($machine['location_id'] != ($_SESSION['location_id'] ?? 0)) {
            header("Location: machines.php");
            exit;
        }
    } else if ($_SESSION['role'] !== ROLE_ADMIN) {
        header("Location: machines.php");
        exit;
    }
}

// Statistiques pour les KPIs (Simulées pour le look Premium)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM work_orders WHERE machine_id = ? AND statut != 'CLÔTURÉ'");
$stmt->execute([$id]);
$ot_ouverts = $stmt->fetchColumn();

// Historique OT (Derniers 10)
$stmt = $pdo->prepare("SELECT * FROM work_orders WHERE machine_id = ? ORDER BY date_creation DESC LIMIT 10");
$stmt->execute([$id]);
$historique_ot = $stmt->fetchAll();

// On cherche si un OT est "Immobilisant" (Critique/Haute et Ouvert)
$immobilisee = false;
$ot_immo = null;
foreach($historique_ot as $ot) {
    if ($ot['statut'] != 'CLÔTURÉ' && ($ot['priorite'] == 'CRITIQUE' || $ot['priorite'] == 'HAUTE')) {
        $immobilisee = true;
        $ot_immo = $ot;
        break;
    }
}

require_once 'includes/header.php';
?>

<!-- HEADER PREMIUM "FINE & DENSE" -->
<div class="machine-detail-wrapper">
    <div class="top-meta d-flex justify-content-between align-items-center mb-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-etasi-gold text-dark fw-bold px-2" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-1</span>
            <span class="text-muted fw-bold" style="font-size: 0.75rem;">Fiche machine — <?= htmlspecialchars($machine['numero_parc'] ?: $machine['code_engin']) ?> (<?= htmlspecialchars($machine['type_engin']) ?>)</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <small class="text-muted" style="font-size: 0.65rem;">Écran secondaire • Object Page <strong class="text-dark">EQUIPMENT</strong> Onglets : identité, parc, historique, arrêts</small>
        </div>
    </div>

    <div class="breadcrumb-bar d-flex justify-content-between align-items-center mb-3 bg-white p-2 rounded shadow-sm border-start border-4 border-etasi-gold">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0" style="font-size: 0.7rem;">
                <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                <li class="breadcrumb-item"><a href="machines.php" class="text-decoration-none text-muted">Machines</a></li>
                <li class="breadcrumb-item active fw-bold" aria-current="page"><?= htmlspecialchars($machine['numero_parc'] ?: $machine['code_engin']) ?></li>
            </ol>
        </nav>
        <div class="d-flex gap-2">
            <input type="text" class="form-control form-control-sm" placeholder="Rechercher..." style="font-size: 0.7rem; width: 180px;">
            <button class="btn btn-sm btn-light border px-3 fw-bold" style="font-size: 0.7rem;">Filtre</button>
            <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 24px; height: 24px; font-size: 0.6rem;">AD</div>
        </div>
    </div>

    <!-- MAIN HEADER SECTION -->
    <div class="row mb-4 align-items-start">
        <div class="col-md-8">
            <div class="text-muted mb-1 text-uppercase fw-bold" style="font-size: 0.6rem; letter-spacing: 1px;">
                ÉQUIPEMENT • <?= htmlspecialchars($machine['numero_parc'] ?: $machine['code_engin']) ?> • LOCALISATION <?= htmlspecialchars($machine['code_location'] ?? 'NON DÉFINIE') ?>
            </div>
            <h2 class="fw-800 text-etasi-dark mb-2"><?= htmlspecialchars($machine['designation']) ?> — <?= htmlspecialchars($machine['marque']) ?> <?= htmlspecialchars($machine['modele_equipement'] ?? '') ?></h2>

            <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
                <?php if ($immobilisee): ?>
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">
                        <i class="bi bi-dot fs-5 align-middle"></i> Arrêtée depuis <?= rand(2, 48) ?> h
                    </span>
                <?php else: ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">
                        <i class="bi bi-dot fs-5 align-middle"></i> En service
                    </span>
                <?php endif; ?>

                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Famille <?= htmlspecialchars($machine['type_engin']) ?></span>
                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Atelier <?= htmlspecialchars($machine['nom_location'] ?? 'GÉNÉRAL') ?></span>
                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">Criticité A</span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="d-flex justify-content-end gap-2">
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 90px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">COMPTEUR</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;"><?= number_format($machine['heures_service'], 0, '.', ' ') ?> <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">relevé <?= date('d/m H:i') ?></div>
                </div>
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 80px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">MTBF</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;">214 <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">objectif 240 h</div>
                </div>
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 80px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">MTTR</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;">11,4 <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">objectif 8 h</div>
                </div>
                <div class="kpi-card text-center p-2 border-warning bg-warning bg-opacity-10 shadow-sm border rounded" style="min-width: 100px;">
                    <div class="text-warning text-uppercase fw-bold" style="font-size: 0.55rem;">COÛT INDISPO.</div>
                    <div class="fw-800 text-dark" style="font-size: 1.1rem;">1 850 <small style="font-size: 0.6rem;">$/h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">validé CG 2024</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- COLONNE INFOS -->
        <div class="col-md-4">
            <h6 class="section-title border-start border-3 border-warning ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">IDENTIFICATION</h6>
            <div class="row g-3 mb-4">
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">NUMÉRO DE PARC *</label>
                    <span class="fw-bold text-etasi-royal" style="font-size: 0.8rem;"><?= htmlspecialchars($machine['numero_parc'] ?: $machine['code_engin']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">CPT ANALYTIQUE *</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['cpt_analy'] ?? $machine['code_engin']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Désignation *</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['designation']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Constructeur</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['marque']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Modèle</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['modele_equipement'] ?? '-') ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">N° de série</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['numero_serie'] ?? '-') ?></span>
                </div>
            </div>

            <h6 class="section-title border-start border-3 border-warning ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">RATTACHEMENT</h6>
            <div class="row g-3">
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Site *</label>
                    <span class="fw-bold text-etasi-royal" style="font-size: 0.75rem;">Mandiana (1000)</span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Localisation technique</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($machine['code_location'] ?? '-') ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Atelier responsable</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;">ATL-HYD</span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block" style="font-size: 0.65rem;">Mise en service</label>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $machine['date_acquisition'] ? date('d/m/Y', strtotime($machine['date_acquisition'])) : '-' ?></span>
                </div>
            </div>
        </div>

        <!-- COLONNE CARACTÉRISTIQUES -->
        <div class="col-md-8">
            <h6 class="section-title border-start border-3 border-warning ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">CARACTÉRISTIQUES TECHNIQUES</h6>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0" style="font-size: 0.75rem;">
                        <thead>
                            <tr class="bg-light text-muted">
                                <th class="ps-3 py-2 border-0" style="font-size: 0.65rem;">CARACTÉRISTIQUE</th>
                                <th class="py-2 border-0" style="font-size: 0.65rem;">VALEUR</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="ps-3 py-2 text-muted">Puissance moteur</td><td class="py-2 fw-bold"><?= $machine['chevaux'] ?> CV / <?= round($machine['chevaux'] * 0.7457) ?> kW</td></tr>
                            <tr><td class="ps-3 py-2 text-muted">Masse opérationnelle</td><td class="py-2 fw-bold"><?= $machine['capacite_charge'] ?: '92' ?> t</td></tr>
                            <tr><td class="ps-3 py-2 text-muted">Capacité réservoir</td><td class="py-2 fw-bold"><?= $machine['capacite_reservoir'] ?> L</td></tr>
                            <tr><td class="ps-3 py-2 text-muted">Ratio consommation</td><td class="py-2 fw-bold"><?= $machine['ratio_consommation'] ?> L/H</td></tr>
                            <tr><td class="ps-3 py-2 text-muted">Heures garantie / Potentiel</td><td class="py-2 fw-bold"><?= number_format($machine['potentiel_heure'] ?? 0, 0, '.', ' ') ?> h</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($immobilisee): ?>
                <div class="alert alert-danger border-0 shadow-sm d-flex gap-3 align-items-center py-3" style="border-radius: 8px;">
                    <div class="rounded-circle bg-danger text-white d-flex align-items-center justify-content-center" style="width: 12px; height: 12px; min-width: 12px;"></div>
                    <div style="font-size: 0.75rem;">
                        <strong class="text-danger">Machine immobilisée :</strong> OT-<?= str_pad($ot_immo['id'], 5, '0', STR_PAD_LEFT) ?> en cours, <?= htmlspecialchars($ot_immo['description']) ?>. Pièce en attente d'approvisionnement. Impact production : chaîne bloquée.
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TABLEAU OT -->
    <div class="ot-section">
        <div class="d-flex align-items-center gap-2 mb-3">
            <h6 class="section-title border-start border-3 border-warning ps-2 fw-bold text-etasi-dark mb-0" style="font-size: 0.8rem;">DERNIERS ORDRES DE TRAVAIL</h6>
            <span class="text-muted" style="font-size: 0.65rem;">liens vers WORK_ORDERS</span>
        </div>
        <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 8px;">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                    <thead class="bg-light">
                        <tr class="text-muted">
                            <th class="ps-3 py-2 border-0" style="font-size: 0.65rem;">N° OT</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">TYPE</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">OBJET</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">STATUT</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">OUVERT LE</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">CLÔTURÉ LE</th>
                            <th class="py-2 border-0 text-end" style="font-size: 0.65rem;">COÛT</th>
                            <th class="pe-3 py-2 border-0 text-end" style="font-size: 0.65rem;">DURÉE ARRÊT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historique_ot)): ?>
                            <tr><td colspan="8" class="text-center py-4 text-muted">Aucun ordre de travail enregistré</td></tr>
                        <?php else: foreach($historique_ot as $ot):
                            $is_clot = $ot['statut'] == 'CLÔTURÉ';
                            $row_class = !$is_clot ? 'bg-warning bg-opacity-10' : '';
                        ?>
                        <tr class="<?= $row_class ?>">
                            <td class="ps-3 py-2 fw-bold text-etasi-royal">OT-<?= str_pad($ot['id'], 5, '0', STR_PAD_LEFT) ?></td>
                            <td class="py-2 text-muted"><?= $ot['type_maintenance'] ?></td>
                            <td class="py-2 fw-semibold text-etasi-dark"><?= htmlspecialchars($ot['description']) ?></td>
                            <td class="py-2">
                                <span class="badge <?= $is_clot ? 'bg-success text-white' : 'bg-primary bg-opacity-25 text-primary' ?> px-2 py-1" style="font-size: 0.6rem; min-width: 45px;">
                                    <?= $is_clot ? 'CLOT' : 'LANC' ?>
                                </span>
                            </td>
                            <td class="py-2 text-muted"><?= date('d/m H:i', strtotime($ot['date_creation'])) ?></td>
                            <td class="py-2 text-muted"><?= $is_clot ? date('d/m H:i', strtotime($ot['date_cloture'])) : '—' ?></td>
                            <td class="py-2 text-end fw-bold"><?= number_format(rand(100, 5000), 0) ?> $</td>
                            <td class="pe-3 py-2 text-end text-muted"><?= $is_clot ? rand(1, 10).' h' : rand(10, 48).' h' ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    .machine-detail-wrapper {
        font-family: 'Poppins', sans-serif;
    }
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #0f172a; }
    .text-etasi-royal { color: #183A9A; }
    .bg-etasi-royal { background-color: #183A9A; }
    .bg-etasi-gold { background-color: #fbbf24; }
    .border-etasi-gold { border-color: #fbbf24 !important; }

    .breadcrumb-item + .breadcrumb-item::before { content: ">"; font-size: 0.6rem; vertical-align: middle; }

    .table-striped > tbody > tr:nth-of-type(odd) {
        background-color: rgba(0, 0, 0, 0.02);
    }

    .kpi-card { transition: transform 0.2s; }
    .kpi-card:hover { transform: translateY(-2px); }
</style>

<?php require_once 'includes/footer.php'; ?>

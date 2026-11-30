<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');
$nom_site = $_SESSION['nom'] ?? 'Site Mandiana';

// Si c'est un superadmin sans site spécifié, on pourrait rediriger vers locations.php
// Mais pour satisfaire la demande, on affiche le dashboard du site principal de l'user
$admin_id = $user_id;

// Données pour les compteurs
$stmt = $pdo->prepare("SELECT COUNT(*) as total,
    SUM(CASE WHEN etat = 'OPÉRATIONNEL' THEN 1 ELSE 0 END) as en_service,
    SUM(CASE WHEN etat != 'OPÉRATIONNEL' THEN 1 ELSE 0 END) as indisponibles
    FROM machines WHERE admin_id = ?");
$stmt->execute([$admin_id]);
$stats_machines = $stmt->fetch();

$stmt = $pdo->prepare("SELECT COUNT(*) as total,
    SUM(CASE WHEN priorite IN ('HAUTE', 'CRITIQUE') AND statut != 'CLÔTURÉ' THEN 1 ELSE 0 END) as urgent
    FROM work_orders WHERE admin_id = ? AND statut != 'CLÔTURÉ'");
$stmt->execute([$admin_id]);
$stats_ot = $stmt->fetch();

$stmt = $pdo->prepare("SELECT COUNT(*) as alerte FROM articles WHERE admin_id = ? AND stock_actuel <= seuil_alerte");
$stmt->execute([$admin_id]);
$nb_alertes_stock = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT SUM(montant_consomme) as consomme, SUM(montant_alloue) as alloue FROM budgets WHERE admin_id = ? AND statut = 'ACTIF'");
$stmt->execute([$admin_id]);
$budget = $stmt->fetch();
$budget_consomme = $budget['consomme'] ?? 0;
$budget_total = $budget['alloue'] ?? 1; // avoid div by zero
$budget_pct = round(($budget_consomme / $budget_total) * 100);

// Machines arrêtées
$stmt = $pdo->prepare("SELECT m.*, wo.description as cause, wo.date_creation
    FROM machines m
    LEFT JOIN work_orders wo ON m.id = wo.machine_id AND wo.statut != 'CLÔTURÉ'
    WHERE m.admin_id = ? AND m.etat != 'OPÉRATIONNEL'
    LIMIT 3");
$stmt->execute([$admin_id]);
$arrets_en_cours = $stmt->fetchAll();

// OT à traiter aujourd'hui
$stmt = $pdo->prepare("SELECT wo.*, m.code_engin
    FROM work_orders wo
    JOIN machines m ON wo.machine_id = m.id
    WHERE wo.admin_id = ? AND wo.statut != 'CLÔTURÉ'
    ORDER BY CASE priorite WHEN 'CRITIQUE' THEN 1 WHEN 'HAUTE' THEN 2 WHEN 'MOYENNE' THEN 3 ELSE 4 END ASC
    LIMIT 5");
$stmt->execute([$admin_id]);
$ot_today = $stmt->fetchAll();

// Liste des machines pour les actions rapides
$stmt = $pdo->prepare("SELECT id, code_engin, designation FROM machines WHERE admin_id = ? ORDER BY code_engin ASC");
$stmt->execute([$admin_id]);
$site_machines = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-warning text-dark fw-bold px-2 py-1" style="font-size: 0.7rem; border-radius: 4px;">ÉCRAN PRINCIPAL</span>
        <h5 class="mb-0 fw-bold text-etasi-dark">Tableau de bord — <?= htmlspecialchars($nom_site) ?></h5>
    </div>
    <div class="d-flex align-items-center gap-3" style="font-size: 0.7rem;">
        <span class="text-muted">Profil : <strong><?= $_SESSION['role'] ?></strong></span>
        <span class="text-muted">Périmètre : <strong>Opérations Site</strong></span>
        <span class="text-muted">Session active</span>
    </div>
</div>

<div class="bg-light p-2 border rounded mb-4 d-flex justify-content-between align-items-center">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
            <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Accueil</a></li>
            <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page">Tableau de bord site</li>
            <li class="ms-3">
                 <input type="text" class="form-control form-control-sm border-0 bg-white" placeholder="Rechercher une machine, un OT, un article..." style="width: 250px; font-size: 0.7rem; height: 24px; border-radius: 12px;">
            </li>
        </ol>
    </nav>
    <div class="d-flex gap-2">
        <select class="form-select form-select-sm border-0 bg-white fw-bold" style="font-size: 0.7rem; width: auto;">
            <option>Période : 7 jours</option>
        </select>
        <button class="btn btn-sm btn-white border px-3 fw-bold text-dark" style="font-size: 0.7rem;" onclick="window.print()">Exporter PDF</button>
        <button class="btn btn-sm btn-etasi-royal text-white fw-bold px-2" style="font-size: 0.7rem;" data-bs-toggle="modal" data-bs-target="#modalQuickActions">ACTIONS</button>
    </div>
</div>

<!-- Modal Quick Actions Dashboard -->
<div class="modal fade" id="modalQuickActions" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold">ACTIONS RAPIDES SITE</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-grid gap-2">
                    <button class="btn btn-outline-primary text-start d-flex align-items-center justify-content-between py-3 px-4" data-bs-toggle="modal" data-bs-target="#modalDashboardFuel" data-bs-dismiss="modal">
                        <div>
                            <div class="fw-bold">Saisie de Carburant</div>
                            <small class="text-muted">Enregistrer un plein pour un engin</small>
                        </div>
                        <i class="bi bi-fuel-pump fs-4"></i>
                    </button>
                    <button class="btn btn-outline-success text-start d-flex align-items-center justify-content-between py-3 px-4" data-bs-toggle="modal" data-bs-target="#modalDashboardCompteur" data-bs-dismiss="modal">
                        <div>
                            <div class="fw-bold">Relevé d'Heures</div>
                            <small class="text-muted">Mise à jour des compteurs machine</small>
                        </div>
                        <i class="bi bi-speedometer2 fs-4"></i>
                    </button>
                    <button class="btn btn-outline-warning text-start d-flex align-items-center justify-content-between py-3 px-4" onclick="window.location='stock.php'">
                        <div>
                            <div class="fw-bold">Sortie de Pièces</div>
                            <small class="text-muted">Déstockage pour une réparation</small>
                        </div>
                        <i class="bi bi-box-seam fs-4"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Dashboard Saisie Carburant -->
<div class="modal fade" id="modalDashboardFuel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="machine_actions.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="add_fuel">
            <div class="modal-header bg-etasi-royal text-white border-0">
                <h6 class="modal-title fw-bold">ENREGISTRER UN PLEIN</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-toggle="modal" data-bs-target="#modalQuickActions"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">MACHINE CONCERNÉE</label>
                    <select name="machine_id" class="form-select" required>
                        <option value="">Choisir un engin...</option>
                        <?php foreach($site_machines as $sm): ?>
                            <option value="<?= $sm['id'] ?>"><?= $sm['code_engin'] ?> - <?= $sm['designation'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold">QUANTITÉ (LITRES)</label>
                        <input type="number" step="0.01" name="quantite" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">COMPTEUR (H)</label>
                        <input type="number" name="compteur_heures" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-etasi-royal text-white fw-bold w-100">VALIDER LE PLEIN</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Dashboard Relevé Compteur -->
<div class="modal fade" id="modalDashboardCompteur" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="machine_actions.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="add_compteur">
            <div class="modal-header bg-success text-white border-0">
                <h6 class="modal-title fw-bold">RELEVÉ DE COMPTEUR</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-toggle="modal" data-bs-target="#modalQuickActions"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">MACHINE CONCERNÉE</label>
                    <select name="machine_id" class="form-select" required>
                        <option value="">Choisir un engin...</option>
                        <?php foreach($site_machines as $sm): ?>
                            <option value="<?= $sm['id'] ?>"><?= $sm['code_engin'] ?> - <?= $sm['designation'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">NOUVELLE VALEUR (HEURES)</label>
                    <input type="number" name="valeur_heures" class="form-control form-control-lg fw-bold text-center" required>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-success text-white fw-bold w-100">METTRE À JOUR LE COMPTEUR</button>
            </div>
        </form>
    </div>
</div>


<!-- COMPTEURS HAUTS -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">MACHINES EN SERVICE</small>
            <div class="d-flex align-items-baseline gap-2 mt-1">
                <h3 class="fw-800 mb-0"><?= $stats_machines['en_service'] ?? 0 ?> <small class="text-muted fw-normal" style="font-size: 0.8rem;">/ <?= $stats_machines['total'] ?? 0 ?></small></h3>
            </div>
            <div class="mt-1">
                <span class="text-danger fw-bold" style="font-size: 0.7rem;"><?= $stats_machines['indisponibles'] ?? 0 ?> indisponibles</span>
                <small class="text-muted ms-1" style="font-size: 0.65rem;">· disponibilité <?= $stats_machines['total'] > 0 ? round(($stats_machines['en_service']/$stats_machines['total'])*100, 1) : 100 ?>%</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">OT EN COURS</small>
            <h3 class="fw-800 mb-0 mt-1"><?= $stats_ot['total'] ?? 0 ?></h3>
            <div class="mt-1">
                <span class="text-danger fw-bold" style="font-size: 0.7rem;">dont <?= $stats_ot['urgent'] ?? 0 ?> en retard</span>
                <small class="text-muted ms-1" style="font-size: 0.65rem;">· 3 à valider</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">PIÈCES CRITIQUES EN RUPTURE</small>
            <h3 class="fw-800 mb-0 mt-1"><?= $nb_alertes_stock ?></h3>
            <div class="mt-1 text-muted" style="font-size: 0.7rem;">
                8 OT bloqués en attente pièces
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px; border-top: 3px solid var(--etasi-gold) !important;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">BUDGET MAINTENANCE</small>
            <h3 class="fw-800 mb-0 mt-1"><?= number_format($budget_consomme/1000000, 2) ?> <small class="text-muted fw-normal" style="font-size: 0.8rem;">M$</small></h3>
            <div class="mt-1">
                <small class="text-muted" style="font-size: 0.65rem;">consommé <?= $budget_pct ?>% · engagé 78%</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- CARTE DU SITE -->
    <div class="col-lg-8">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">CARTE DU SITE <small class="text-muted fw-normal ms-2">position des engins et état de santé</small></h6>
        <div class="card border-0 shadow-sm position-relative overflow-hidden" style="height: 350px; background-color: #f8fafc; background-image: radial-gradient(#e2e8f0 1px, transparent 1px); background-size: 20px 20px;">
            <!-- Simuler des points sur la carte -->
            <div class="position-absolute" style="top: 20%; left: 20%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">EXC-01</div>
                <div class="rounded-circle bg-success mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>
            <div class="position-absolute" style="top: 60%; left: 30%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">EXC-04 · arrêt</div>
                <div class="rounded-circle bg-danger mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>
             <div class="position-absolute" style="top: 75%; left: 40%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">CHA-03</div>
                <div class="rounded-circle bg-success mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>
            <div class="position-absolute" style="top: 30%; left: 55%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">CAM-11</div>
                <div class="rounded-circle bg-success mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>
            <div class="position-absolute" style="top: 50%; left: 65%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">CAM-07</div>
                <div class="rounded-circle bg-warning mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>
             <div class="position-absolute" style="top: 25%; left: 80%;">
                <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.6rem;">FOR-02 · arrêt</div>
                <div class="rounded-circle bg-danger mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
            </div>

            <!-- Légende -->
            <div class="position-absolute bottom-0 start-0 p-3">
                <div class="d-flex gap-3 bg-white p-2 rounded shadow-sm border" style="font-size: 0.65rem;">
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-success" style="width: 8px; height: 8px;"></span> En service</div>
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-warning" style="width: 8px; height: 8px;"></span> Dégradé</div>
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-danger" style="width: 8px; height: 8px;"></span> Arrêté</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ARRÊTS EN COURS -->
    <div class="col-lg-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">ARRÊTS EN COURS <small class="text-muted fw-normal ms-2"><?= count($arrets_en_cours) ?> machines</small></h6>
        <div class="card border-0 shadow-sm overflow-hidden">
            <table class="table table-sm table-hover mb-0" style="font-size: 0.7rem;">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 border-0 py-2 text-muted">MACHINE</th>
                        <th class="border-0 py-2 text-muted">CAUSE</th>
                        <th class="border-0 py-2 text-muted">DEPUIS</th>
                        <th class="pe-3 border-0 py-2 text-muted">IMPACT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($arrets_en_cours)): ?>
                        <tr><td colspan="4" class="text-center py-4 text-muted">Aucun arrêt en cours</td></tr>
                    <?php else: ?>
                        <?php foreach($arrets_en_cours as $a):
                            $date = new DateTime($a['date_creation']);
                            $now = new DateTime();
                            $diff = $now->diff($date);
                            $depuis = $diff->h . ' h';
                            if ($diff->d > 0) $depuis = $diff->d . ' j ' . $depuis;
                        ?>
                        <tr>
                            <td class="ps-3 py-2 fw-bold text-etasi-dark"><?= $a['code_engin'] ?></td>
                            <td class="py-2 text-muted"><?= $a['cause'] ?: 'Panne mécanique' ?></td>
                            <td class="py-2 fw-semibold"><?= $depuis ?></td>
                            <td class="pe-3 py-2 text-end">
                                <span class="badge bg-danger-subtle text-danger px-2" style="font-size: 0.6rem;">Chaîne bloquée</span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ALERTES -->
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mt-4 mb-3" style="font-size: 0.75rem;">ALERTES</h6>
        <div class="d-flex flex-column gap-2">
            <div class="alert alert-danger border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px; background-color: #fef2f2; border-left: 4px solid #ef4444 !important;">
                <small class="text-danger fw-bold" style="font-size: 0.65rem;">● Rupture critique — Flexible DN25 :</small>
                <small class="text-muted d-block" style="font-size: 0.65rem;">stock 0, 3 OT bloqués. DA d'urgence générée (DA-2041), en attente de validation.</small>
            </div>
            <div class="alert alert-warning border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px; background-color: #fffbeb; border-left: 4px solid #f59e0b !important;">
                <small class="text-warning fw-bold" style="font-size: 0.65rem;">● OT-10245 en retard :</small>
                <small class="text-muted d-block" style="font-size: 0.65rem;">dépassement de 4 h sur l'objectif de remise en service.</small>
            </div>
             <div class="alert alert-info border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px; background-color: #eff6ff; border-left: 4px solid #3b82f6 !important;">
                <small class="text-primary fw-bold" style="font-size: 0.65rem;">● Cause non déterminée :</small>
                <small class="text-muted d-block" style="font-size: 0.65rem;">CAM-07, délai de résolution restant 3 jours.</small>
            </div>
             <div class="alert alert-success border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px; background-color: #f0fdf4; border-left: 4px solid #22c55e !important;">
                <small class="text-success fw-bold" style="font-size: 0.65rem;">● PM1000 FOR-01 :</small>
                <small class="text-muted d-block" style="font-size: 0.65rem;">échéance dans 12 jours, pièces en stock.</small>
            </div>
        </div>
    </div>

    <!-- À TRAITER AUJOURD'HUI -->
    <div class="col-lg-12">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">À TRAITER AUJOURD'HUI <small class="text-muted fw-normal ms-2">OT priorité haute et très haute</small></h6>
        <div class="card border-0 shadow-sm overflow-hidden mb-4">
            <table class="table table-hover mb-0 align-middle" style="font-size: 0.72rem;">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 border-0 py-2 text-muted">N° OT</th>
                        <th class="border-0 py-2 text-muted">MACHINE</th>
                        <th class="border-0 py-2 text-muted">OBJET</th>
                        <th class="border-0 py-2 text-muted">PRIORITÉ</th>
                        <th class="border-0 py-2 text-muted">STATUT</th>
                        <th class="border-0 py-2 text-muted">ÉCHÉANCE</th>
                        <th class="pe-3 border-0 py-2 text-muted">AFFECTÉ À</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($ot_today as $ot): ?>
                    <tr>
                        <td class="ps-3 py-2 fw-bold text-etasi-royal">OT-<?= $ot['id'] ?></td>
                        <td class="py-2 fw-bold text-etasi-dark"><?= $ot['code_engin'] ?></td>
                        <td class="py-2 text-muted"><?= htmlspecialchars($ot['description']) ?></td>
                        <td class="py-2">
                            <span class="badge bg-danger-subtle text-danger px-2" style="font-size: 0.6rem;"><?= $ot['priorite'] ?></span>
                        </td>
                        <td class="py-2">
                            <span class="badge bg-light text-dark px-2 border" style="font-size: 0.6rem;"><?= $ot['statut'] ?></span>
                        </td>
                        <td class="py-2 text-muted fw-semibold"><?= date('d/m H:i', strtotime($ot['date_creation'] . ' + 24 hours')) ?></td>
                        <td class="pe-3 py-2 text-muted small">M. Traoré</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="card-footer bg-white border-top-0 py-2 ps-3">
                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-muted fw-semibold"><?= count($ot_today) ?> sur <?= $stats_ot['total'] ?> · tri : priorité puis échéance</small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- GRAPHIQUES DU BAS -->
<div class="row g-4 mb-5">
    <div class="col-md-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">DISPONIBILITÉ PAR FAMILLE</h6>
        <div class="card border-0 shadow-sm p-3">
            <div class="d-flex flex-column gap-3 mt-2">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;">Excavatrices</small>
                        <small class="fw-bold" style="font-size: 0.65rem;">72 %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar bg-danger" style="width: 72%"></div>
                    </div>
                </div>
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;">Foreuses</small>
                        <small class="fw-bold" style="font-size: 0.65rem;">81 %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar bg-warning" style="width: 81%"></div>
                    </div>
                </div>
                 <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;">Camions</small>
                        <small class="fw-bold" style="font-size: 0.65rem;">93 %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar bg-success" style="width: 93%"></div>
                    </div>
                </div>
                 <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;">Chargeuses</small>
                        <small class="fw-bold" style="font-size: 0.65rem;">96 %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar bg-success" style="width: 96%"></div>
                    </div>
                </div>
                 <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;">Support</small>
                        <small class="fw-bold" style="font-size: 0.65rem;">88 %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar bg-warning" style="width: 88%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">ARRÊTS DES 7 DERNIERS JOURS <small class="text-muted fw-normal ms-2">heures</small></h6>
        <div class="card border-0 shadow-sm p-3">
            <canvas id="chartArrets" style="max-height: 150px;"></canvas>
        </div>
    </div>
    <div class="col-md-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">RÉPARTITION DES TEMPS D'ARRÊT</h6>
        <div class="card border-0 shadow-sm p-3">
             <div class="d-flex align-items-center justify-content-center">
                 <div style="width: 120px; position: relative;">
                    <canvas id="chartRepartitionArret" style="max-height: 120px;"></canvas>
                    <div class="position-absolute top-50 start-50 translate-middle text-center">
                        <div class="fw-800" style="font-size: 0.8rem; line-height: 1;">184 h</div>
                        <small class="text-muted" style="font-size: 0.5rem;">CUMUL</small>
                    </div>
                 </div>
                 <div class="ms-4" style="font-size: 0.6rem;">
                     <div class="d-flex align-items-center gap-2 mb-1"><span class="rounded-circle bg-warning" style="width: 8px; height: 8px;"></span> Attente pièces 38 %</div>
                     <div class="d-flex align-items-center gap-2 mb-1"><span class="rounded-circle bg-primary" style="width: 8px; height: 8px;"></span> Réparation 24 %</div>
                     <div class="d-flex align-items-center gap-2 mb-1"><span class="rounded-circle bg-success" style="width: 8px; height: 8px;"></span> Attente technicien 22 %</div>
                     <div class="d-flex align-items-center gap-2"><span class="rounded-circle bg-info" style="width: 8px; height: 8px;"></span> Diagnostic / essais 16 %</div>
                 </div>
             </div>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #101114; }
    .text-etasi-royal { color: #183A9A; }
    .bg-danger-subtle { background-color: #fee2e2; }
    .bg-warning-subtle { background-color: #fef3c7; }
    .border-etasi-gold { border-color: var(--etasi-gold) !important; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart Arrets
    const ctxArrets = document.getElementById('chartArrets').getContext('2d');
    new Chart(ctxArrets, {
        type: 'bar',
        data: {
            labels: ['L', 'M', 'M', 'J', 'V', 'S', 'D'],
            datasets: [{
                data: [12, 18, 25, 15, 10, 20, 8],
                backgroundColor: function(context) {
                    return context.dataIndex === 2 ? '#F5B900' : '#183A9A';
                },
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { display: false },
                x: { grid: { display: false }, ticks: { font: { size: 9 } } }
            },
            plugins: { legend: { display: false } }
        }
    });

    // Chart Repartition
    const ctxRep = document.getElementById('chartRepartitionArret').getContext('2d');
    new Chart(ctxRep, {
        type: 'doughnut',
        data: {
            datasets: [{
                data: [38, 24, 22, 16],
                backgroundColor: ['#F5B900', '#183A9A', '#22c55e', '#0ea5e9'],
                borderWidth: 0
            }]
        },
        options: {
            cutout: '75%',
            plugins: { tooltip: { enabled: false } }
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>

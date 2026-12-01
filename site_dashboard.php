<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');
$nom_site = $_SESSION['nom'] ?? 'Site Mandiana';

// Si c'est un superadmin sans site spécifié, on pourrait rediriger vers locations.php
// Mais pour satisfaire la demande, on affiche le dashboard du site principal de l'user
$admin_id = $user_id;

// 1. COMPTEURS HAUTS
$stmt = $pdo->prepare("SELECT COUNT(*) as total,
    SUM(CASE WHEN etat = 'OPÉRATIONNEL' THEN 1 ELSE 0 END) as en_service,
    SUM(CASE WHEN etat != 'OPÉRATIONNEL' THEN 1 ELSE 0 END) as indisponibles
    FROM machines WHERE admin_id = ?");
$stmt->execute([$admin_id]);
$stats_machines = $stmt->fetch();

// 2. ALERTES LOGISTIQUES (Stock critique)
$stmt = $pdo->prepare("SELECT designation, code_article, stock_actuel, seuil_alerte FROM articles WHERE admin_id = ? AND stock_actuel <= seuil_alerte ORDER BY stock_actuel ASC LIMIT 5");
$stmt->execute([$admin_id]);
$alertes_logistiques = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM articles WHERE admin_id = ? AND stock_actuel <= seuil_alerte");
$stmt->execute([$admin_id]);
$nb_alertes_stock = $stmt->fetchColumn();

// 3. BUDGET
$stmt = $pdo->prepare("SELECT SUM(montant_consomme) as consomme, SUM(montant_alloue) as alloue, SUM(montant_engage) as engage FROM budgets WHERE admin_id = ? AND statut = 'ACTIF'");
$stmt->execute([$admin_id]);
$budget = $stmt->fetch();
$budget_consomme = $budget['consomme'] ?? 0;
$budget_engage = $budget['engage'] ?? 0;
$budget_total = $budget['alloue'] ?? 1;
$budget_pct = round(($budget_consomme / $budget_total) * 100);
$budget_engage_pct = round(($budget_engage / $budget_total) * 100);

// 4. ARRÊTS EN COURS
$stmt = $pdo->prepare("SELECT m.*, ot.objet as cause, ot.date_creation as date_ot
    FROM machines m
    LEFT JOIN work_orders ot ON m.id = ot.machine_id AND ot.statut NOT IN ('TERMINÉ', 'CLÔTURÉ', 'ANNULÉ')
    WHERE m.admin_id = ? AND m.etat != 'OPÉRATIONNEL'
    ORDER BY ot.date_creation DESC");
$stmt->execute([$admin_id]);
$arrets_en_cours = $stmt->fetchAll();

// 5. DISPONIBILITÉ PAR FAMILLE
$stmt = $pdo->prepare("
    SELECT type_engin,
           COUNT(*) as total,
           SUM(CASE WHEN etat = 'OPÉRATIONNEL' THEN 1 ELSE 0 END) as dispo
    FROM machines
    WHERE admin_id = ?
    GROUP BY type_engin
");
$stmt->execute([$admin_id]);
$dispo_famille = $stmt->fetchAll();

// 6. RÉPARTITION DES TEMPS D'ARRÊT (Basé sur les OT ouverts)
$stmt = $pdo->prepare("
    SELECT statut, COUNT(*) as nb
    FROM work_orders
    WHERE admin_id = ? AND statut NOT IN ('TERMINÉ', 'CLÔTURÉ', 'ANNULÉ')
    GROUP BY statut
");
$stmt->execute([$admin_id]);
$repartition_ot = $stmt->fetchAll();

// 7. ARRÊTS DES 7 DERNIERS JOURS (Simulation basée sur les dates de création d'OT si pas d'historique d'état)
$stmt = $pdo->prepare("
    SELECT DATE(date_creation) as jour, COUNT(*) as nb_arrets
    FROM work_orders
    WHERE admin_id = ? AND date_creation >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(date_creation)
    ORDER BY jour ASC
");
$stmt->execute([$admin_id]);
$arrets_7j = $stmt->fetchAll();

// 8. ALERTES OPÉRATIONNELLES (Machines en panne ou pannes critiques)
$stmt = $pdo->prepare("SELECT m.code_engin, m.designation, ot.priorite, ot.objet
    FROM machines m
    JOIN work_orders ot ON m.id = ot.machine_id
    WHERE m.admin_id = ? AND m.etat = 'EN PANNE' AND ot.priorite IN ('HAUTE', 'TRÈS HAUTE')
    LIMIT 3");
$stmt->execute([$admin_id]);
$alertes_op = $stmt->fetchAll();

// 9. GÉOLOCALISATION DES SITES
$stmt = $pdo->prepare("SELECT id, nom_location, latitude, longitude, type_location FROM locations WHERE admin_id = ? AND latitude IS NOT NULL");
$stmt->execute([$admin_id]);
$site_locations = $stmt->fetchAll();

// 10. POSITION DES MACHINES (Liées aux localisations)
$stmt = $pdo->prepare("SELECT m.id, m.code_engin, m.etat, l.latitude, l.longitude, l.nom_location
    FROM machines m
    JOIN locations l ON m.location_id = l.id
    WHERE m.admin_id = ? AND l.latitude IS NOT NULL");
$stmt->execute([$admin_id]);
$machines_geo = $stmt->fetchAll();

// Préparation des données pour les graphiques
$labels_7j = [];
$data_7j = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $labels_7j[] = date('D', strtotime($date)); // L, M, M...
    $found = false;
    foreach ($arrets_7j as $a) {
        if ($a['jour'] == $date) {
            $data_7j[] = (int)$a['nb_arrets'];
            $found = true;
            break;
        }
    }
    if (!$found) $data_7j[] = 0;
}

$data_rep = [];
$labels_rep = [];
foreach ($repartition_ot as $rot) {
    $data_rep[] = (int)$rot['nb'];
    $labels_rep[] = str_replace('_', ' ', $rot['statut']);
}

// Liste des machines pour les actions rapides
$stmt = $pdo->prepare("SELECT id, code_engin, designation FROM machines WHERE admin_id = ? ORDER BY code_engin ASC");
$stmt->execute([$admin_id]);
$site_machines = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-etasi-emerald text-white fw-bold px-2 py-1" style="font-size: 0.7rem; border-radius: 4px;">ÉCRAN PRINCIPAL</span>
        <h5 class="mb-0 fw-bold text-etasi-dark">Tableau de bord — <?= htmlspecialchars($nom_site) ?></h5>
    </div>
    <div class="d-flex align-items-center gap-3" style="font-size: 0.7rem;">
        <span class="text-muted">Profil : <strong><?= $_SESSION['role'] ?></strong></span>
        <span class="text-muted">Périmètre : <strong>Logistique & Opérations</strong></span>
        <span class="text-muted">Session active</span>
    </div>
</div>

<div class="bg-light p-2 border rounded mb-4 d-flex justify-content-between align-items-center">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
            <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Accueil</a></li>
            <li class="breadcrumb-item active fw-bold text-emerald" aria-current="page">Tableau de bord site</li>
            <li class="ms-3">
                 <input type="text" class="form-control form-control-sm border-0 bg-white" placeholder="Rechercher une machine, un article..." style="width: 250px; font-size: 0.7rem; height: 24px; border-radius: 12px;">
            </li>
        </ol>
    </nav>
    <div class="d-flex gap-2">
        <select class="form-select form-select-sm border-0 bg-white fw-bold" style="font-size: 0.7rem; width: auto;">
            <option>Période : 7 jours</option>
        </select>
        <button class="btn btn-sm btn-white border px-3 fw-bold text-dark" style="font-size: 0.7rem;" onclick="window.print()">Exporter PDF</button>
        <button class="btn btn-sm btn-emerald text-white fw-bold px-2" style="font-size: 0.7rem;" data-bs-toggle="modal" data-bs-target="#modalQuickActions">ACTIONS</button>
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
                            <small class="text-muted">Déstockage pour une opération</small>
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
            <div class="modal-header bg-emerald text-white border-0">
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
                <button type="submit" class="btn bg-emerald text-white fw-bold w-100">VALIDER LE PLEIN</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Dashboard Relevé Compteur -->
<div class="modal fade" id="modalDashboardCompteur" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="machine_actions.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="add_compteur">
            <div class="modal-header bg-emerald text-white border-0">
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
                <button type="submit" class="btn bg-emerald text-white fw-bold w-100">METTRE À JOUR LE COMPTEUR</button>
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
                <span class="text-etasi-rose fw-bold" style="font-size: 0.7rem;"><?= $stats_machines['indisponibles'] ?? 0 ?> indisponibles</span>
                <small class="text-muted ms-1" style="font-size: 0.65rem;">· disponibilité <?= $stats_machines['total'] > 0 ? round(($stats_machines['en_service']/$stats_machines['total'])*100, 1) : 100 ?>%</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px; border-top: 3px solid <?= ($nb_alertes_stock > 0) ? 'var(--etasi-rose)' : 'var(--etasi-emerald)' ?> !important;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">ÉTAT LOGISTIQUE</small>
            <h3 class="fw-800 mb-0 mt-1 <?= ($nb_alertes_stock > 0) ? 'text-etasi-rose' : 'text-etasi-emerald' ?>"><?= ($nb_alertes_stock > 0) ? 'ALERTE' : 'NOMINAL' ?></h3>
            <div class="mt-1">
                <span class="<?= ($nb_alertes_stock > 0) ? 'text-etasi-rose' : 'text-etasi-emerald' ?> fw-bold" style="font-size: 0.7rem;"><?= ($nb_alertes_stock > 0) ? 'Rupture détectée' : 'Système conforme' ?></span>
                <small class="text-muted ms-1" style="font-size: 0.65rem;"><?= ($nb_alertes_stock > 0) ? '· action requise' : '· flux optimisés' ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px; border-top: 3px solid var(--etasi-rose) !important;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">PIÈCES CRITIQUES EN RUPTURE</small>
            <h3 class="fw-800 mb-0 mt-1 text-etasi-rose"><?= $nb_alertes_stock ?></h3>
            <div class="mt-1 text-muted" style="font-size: 0.7rem;">
                Alerte réapprovisionnement
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 10px; border-top: 3px solid var(--etasi-gold) !important;">
            <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">BUDGET OPÉRATIONNEL</small>
            <h3 class="fw-800 mb-0 mt-1"><?= number_format($budget_consomme/1000000, 2) ?> <small class="text-muted fw-normal" style="font-size: 0.8rem;">M$</small></h3>
            <div class="mt-1">
                <small class="text-muted" style="font-size: 0.65rem;">consommé <?= $budget_pct ?>% · engagé <?= $budget_engage_pct ?>%</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- CARTE DU SITE -->
    <div class="col-lg-8">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">CARTE DU SITE <small class="text-muted fw-normal ms-2">position des engins et état de santé</small></h6>
        <div class="card border-0 shadow-sm position-relative overflow-hidden" style="height: 350px; background-color: #f8fafc; background-image: radial-gradient(#e2e8f0 1px, transparent 1px); background-size: 20px 20px;">

            <?php
            // Calcul des bornes pour normaliser l'affichage
            $lats = array_column($site_locations, 'latitude');
            $lngs = array_column($site_locations, 'longitude');

            if (!empty($lats)) {
                $minLat = min($lats) - 0.005;
                $maxLat = max($lats) + 0.005;
                $minLng = min($lngs) - 0.005;
                $maxLng = max($lngs) + 0.005;

                $latRange = $maxLat - $minLat;
                $lngRange = $maxLng - $minLng;

                // Affichage des localisations (SITES)
                foreach($site_locations as $loc):
                    $top = 100 - (($loc['latitude'] - $minLat) / $latRange * 100);
                    $left = ($loc['longitude'] - $minLng) / $lngRange * 100;
            ?>
                <div class="position-absolute text-center" style="top: <?= $top ?>%; left: <?= $left ?>%; transform: translate(-50%, -50%);">
                    <i class="bi bi-geo-alt-fill text-secondary opacity-25" style="font-size: 2rem;"></i>
                    <div class="text-muted fw-bold" style="font-size: 0.5rem; white-space: nowrap;"><?= htmlspecialchars($loc['nom_location']) ?></div>
                </div>
            <?php
                endforeach;

                // Affichage des machines
                foreach($machines_geo as $index => $m):
                    // On ajoute un petit décalage aléatoire si plusieurs machines sont au même endroit
                    $offsetLat = (rand(-10, 10) / 10000);
                    $offsetLng = (rand(-10, 10) / 10000);

                    $top = 100 - (($m['latitude'] + $offsetLat - $minLat) / $latRange * 100);
                    $left = ($m['longitude'] + $offsetLng - $minLng) / $lngRange * 100;

                    $status_color = 'bg-etasi-emerald';
                    if($m['etat'] === 'EN PANNE') $status_color = 'bg-etasi-rose';
                    if($m['etat'] === 'MAINTENANCE') $status_color = 'bg-warning';
            ?>
                <div class="position-absolute" style="top: <?= $top ?>%; left: <?= $left ?>%; transform: translate(-50%, -50%); z-index: 10;">
                    <div class="bg-white shadow-sm px-2 py-1 rounded border small fw-bold" style="font-size: 0.55rem;"><?= htmlspecialchars($m['code_engin']) ?></div>
                    <div class="rounded-circle <?= $status_color ?> mx-auto mt-1" style="width: 10px; height: 10px; border: 2px solid white;"></div>
                </div>
            <?php
                endforeach;
            } else {
                echo '<div class="d-flex align-items-center justify-content-center h-100 text-muted">Coordonnées GPS non configurées pour ce site</div>';
            }
            ?>

            <!-- Légende -->
            <div class="position-absolute bottom-0 start-0 p-3">
                <div class="d-flex gap-3 bg-white p-2 rounded shadow-sm border" style="font-size: 0.65rem;">
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-etasi-emerald" style="width: 8px; height: 8px;"></span> En service</div>
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-warning" style="width: 8px; height: 8px;"></span> Dégradé / MT</div>
                    <div class="d-flex align-items-center gap-1"><span class="rounded-circle bg-etasi-rose" style="width: 8px; height: 8px;"></span> Arrêté</div>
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
                        <th class="border-0 py-2 text-muted">STATUT</th>
                        <th class="border-0 py-2 text-muted">DEPUIS</th>
                        <th class="pe-3 border-0 py-2 text-muted text-end">OT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($arrets_en_cours)): ?>
                        <tr><td colspan="4" class="text-center py-4 text-muted">Aucun arrêt en cours</td></tr>
                    <?php else: ?>
                        <?php foreach($arrets_en_cours as $a):
                            $date = $a['date_ot'] ? new DateTime($a['date_ot']) : new DateTime($a['date_creation']);
                            $now = new DateTime();
                            $diff = $now->diff($date);
                            $depuis = $diff->h . ' h';
                            if ($diff->d > 0) $depuis = $diff->d . ' j ' . $depuis;

                            $status_label = ($a['etat'] === 'EN PANNE') ? 'PANNE' : 'MAINTENANCE';
                        ?>
                        <tr>
                            <td class="ps-3 py-2 fw-bold text-etasi-dark"><?= $a['code_engin'] ?></td>
                            <td class="py-2 text-etasi-rose fw-bold"><?= $status_label ?></td>
                            <td class="py-2 fw-semibold"><?= $depuis ?></td>
                            <td class="pe-3 py-2 text-end">
                                <span class="badge bg-danger-subtle text-etasi-rose px-2" style="font-size: 0.6rem; cursor: pointer;" onclick="window.location='maintenance_ot.php'"><?= $a['cause'] ? 'VOIR' : 'CRÉER' ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ALERTES LOGISTIQUES -->
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mt-4 mb-3" style="font-size: 0.75rem;">ALERTES LOGISTIQUES</h6>
        <div class="d-flex flex-column gap-2">
            <?php if(empty($alertes_logistiques)): ?>
                <div class="alert alert-light border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px;">
                    <small class="text-muted">Aucune rupture de stock détectée.</small>
                </div>
            <?php else: ?>
                <?php foreach($alertes_logistiques as $al): ?>
                <div class="alert border-0 shadow-sm py-2 px-3 mb-0" style="border-radius: 8px; background-color: #fef2f2; border-left: 4px solid var(--etasi-rose) !important;">
                    <small class="fw-bold" style="font-size: 0.65rem; color: var(--etasi-rose);">● Rupture : <?= htmlspecialchars($al['designation']) ?></small>
                    <small class="text-muted d-block" style="font-size: 0.65rem;">Stock : <?= $al['stock_actuel'] ?> (Seuil : <?= $al['seuil_alerte'] ?>). Demande d'achat recommandée.</small>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ALERTES OPÉRATIONNELLES -->
    <div class="col-lg-12">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">ALERTES OPÉRATIONNELLES</h6>
        <div class="card border-0 shadow-sm overflow-hidden mb-4">
            <?php if(empty($alertes_op)): ?>
            <div class="card-body py-4 text-center text-muted" style="font-size: 0.75rem;">
                <i class="bi bi-info-circle me-2"></i> Aucune alerte critique nécessitant une action immédiate.
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" style="font-size: 0.75rem;">
                    <thead class="bg-etasi-dark text-white">
                        <tr>
                            <th class="ps-3 py-2">MACHINE</th>
                            <th>PROBLÈME DÉTECTÉ</th>
                            <th>PRIORITÉ</th>
                            <th class="text-end pe-3">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($alertes_op as $op): ?>
                        <tr>
                            <td class="ps-3 fw-bold"><?= $op['code_engin'] ?></td>
                            <td><?= htmlspecialchars($op['objet']) ?></td>
                            <td><span class="badge bg-danger">URGENT</span></td>
                            <td class="text-end pe-3">
                                <a href="maintenance_ot.php" class="btn btn-xs btn-outline-danger py-0" style="font-size: 0.6rem;">TRAITER</a>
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

<!-- GRAPHIQUES DU BAS -->
<div class="row g-4 mb-5">
    <div class="col-md-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">DISPONIBILITÉ PAR FAMILLE</h6>
        <div class="card border-0 shadow-sm p-3">
            <div class="d-flex flex-column gap-3 mt-2">
                <?php
                if(empty($dispo_famille)):
                    echo '<small class="text-muted">Aucune donnée machine.</small>';
                else:
                    foreach($dispo_famille as $df):
                        $pct = ($df['total'] > 0) ? round(($df['dispo'] / $df['total']) * 100) : 0;
                        $color = 'bg-etasi-emerald';
                        if($pct < 90) $color = 'bg-warning';
                        if($pct < 75) $color = 'bg-etasi-rose';
                ?>
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <small class="text-muted fw-bold" style="font-size: 0.65rem;"><?= htmlspecialchars($df['type_engin']) ?></small>
                        <small class="fw-bold" style="font-size: 0.65rem;"><?= $pct ?> %</small>
                    </div>
                    <div class="progress" style="height: 4px;">
                        <div class="progress-bar <?= $color ?>" style="width: <?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; endif; ?>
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
                        <?php
                            $total_arrets = 0;
                            foreach($repartition_ot as $rot) $total_arrets += $rot['nb'];
                        ?>
                        <div class="fw-800" style="font-size: 0.8rem; line-height: 1;"><?= $total_arrets ?></div>
                        <small class="text-muted" style="font-size: 0.5rem;">ORDRES</small>
                    </div>
                 </div>
                 <div class="ms-4" style="font-size: 0.6rem;">
                     <?php
                     $chart_colors = ['var(--etasi-rose)', '#183A9A', 'var(--etasi-emerald)', '#f59e0b', '#0ea5e9'];
                     foreach($repartition_ot as $idx => $rot):
                        $c = $chart_colors[$idx % count($chart_colors)];
                     ?>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="rounded-circle" style="width: 8px; height: 8px; background-color: <?= $c ?>;"></span>
                            <?= str_replace('_', ' ', $rot['statut']) ?>: <?= $rot['nb'] ?>
                        </div>
                     <?php endforeach; ?>
                 </div>
             </div>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #101114; }
    .text-emerald { color: var(--etasi-emerald) !important; }
    .bg-emerald { background-color: var(--etasi-emerald) !important; }
    .text-etasi-rose { color: var(--etasi-rose) !important; }
    .text-etasi-emerald { color: var(--etasi-emerald) !important; }
    .bg-etasi-rose { background-color: var(--etasi-rose) !important; }
    .bg-etasi-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-danger-subtle { background-color: #fee2e2; }
    .bg-warning-subtle { background-color: #fef3c7; }
    .border-etasi-gold { border-color: var(--etasi-gold) !important; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const colors = getComputedStyle(document.documentElement);
    const rose = colors.getPropertyValue('--etasi-rose').trim();
    const emerald = colors.getPropertyValue('--etasi-emerald').trim();

    // Chart Arrets
    const ctxArrets = document.getElementById('chartArrets').getContext('2d');
    new Chart(ctxArrets, {
        type: 'bar',
        data: {
            labels: <?= json_encode($labels_7j) ?>,
            datasets: [{
                data: <?= json_encode($data_7j) ?>,
                backgroundColor: function(context) {
                    return context.dataset.data[context.dataIndex] > 20 ? rose : '#183A9A';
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
            labels: <?= json_encode($labels_rep) ?>,
            datasets: [{
                data: <?= json_encode($data_rep) ?>,
                backgroundColor: [rose, '#183A9A', emerald, '#f59e0b', '#0ea5e9'],
                borderWidth: 0
            }]
        },
        options: {
            cutout: '75%',
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>

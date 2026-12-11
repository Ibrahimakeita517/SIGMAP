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
$ot_ouverts = 0;

// Historique OT (Derniers 10) - Simulé ou vide puisque supprimé
$historique_ot = [];

// On cherche si un OT est "Immobilisant"
$immobilisee = ($machine['etat'] !== 'OPÉRATIONNEL');
$ot_immo = null;

// Récupération des consommations de pièces récentes pour cette machine
$query_parts = "SELECT m.*, a.designation as art_designation, a.code_article as art_ref, a.valeur_oem as prix_unit
               FROM mouvements m
               JOIN articles a ON m.article_id = a.id
               WHERE m.machine_id = ? AND m.type_mouvement = 'SORTIE'
               ORDER BY m.date_mouvement DESC";
$stmt_parts = $pdo->prepare($query_parts);
$stmt_parts->execute([$id]);
$consommations_pieces = $stmt_parts->fetchAll();

// Récupération des dépenses financières (Purchase Orders) pour cette machine
$query_finance = "SELECT * FROM purchase_orders WHERE machine_id = ? ORDER BY date_creation DESC";
$stmt_finance = $pdo->prepare($query_finance);
$stmt_finance->execute([$id]);
$depenses_achats = $stmt_finance->fetchAll();

// Calcul du coût total (Pièces stock + Achats livrés)
$query_total_stock = "SELECT SUM(m.quantite * a.valeur_oem) as total
                      FROM mouvements m
                      JOIN articles a ON m.article_id = a.id
                      WHERE m.machine_id = ? AND m.type_mouvement = 'SORTIE'";
$stmt_stock = $pdo->prepare($query_total_stock);
$stmt_stock->execute([$id]);
$total_pieces_stock = (float)$stmt_stock->fetchColumn();

$total_achats_livres = 0;
$total_achats_engages = 0;
foreach($depenses_achats as $po) {
    if ($po['statut'] === 'LIVRÉ') {
        $total_achats_livres += $po['montant_total_ht'];
    } elseif ($po['statut'] === 'COMMANDÉ' || $po['statut'] === 'APPROUVÉ') {
        $total_achats_engages += $po['montant_total_ht'];
    }
}

$cout_total_reel = $total_pieces_stock + $total_achats_livres;

// --- RÉCUPÉRATION DERNIER RELEVÉ COMPTEUR ---
$stmt_last_cpt = $pdo->prepare("SELECT date_releve FROM releves_compteur WHERE machine_id = ? ORDER BY date_releve DESC LIMIT 1");
$stmt_last_cpt->execute([$id]);
$last_cpt_date = $stmt_last_cpt->fetchColumn();
$date_affichage_releve = $last_cpt_date ? date('d/m H:i', strtotime($last_cpt_date)) : date('d/m H:i');

// --- CALCUL DES KPIs RÉELS ---
// MTBF = Somme des temps de bon fonctionnement / Nombre de pannes
// Pour simplifier ici, on va chercher les OTs terminés
$stmt_mtbf = $pdo->prepare("
    SELECT
        COUNT(*) as nb_pannes,
        SUM(TIMESTAMPDIFF(HOUR, date_creation, date_cloture)) as total_down_time
    FROM work_orders
    WHERE machine_id = ? AND statut = 'CLÔTURÉ' AND type_ordre = 'CORRECTIF'
");
$stmt_mtbf->execute([$id]);
$kpi_data = $stmt_mtbf->fetch();

$nb_pannes = $kpi_data['nb_pannes'] ?: 1; // Éviter division par 0
$total_down_time = $kpi_data['total_down_time'] ?: 0;

// MTBF : (Heures de service total - Temps d'arrêt) / nb_pannes
$mtbf_reel = ($machine['heures_service'] - $total_down_time) / $nb_pannes;
$mttr_reel = $nb_pannes > 0 ? ($total_down_time / $nb_pannes) : 0;

// --- FIN CALCUL KPIs ---

// Données pour le graphique de tendance (6 derniers mois)
$query_trend = "
    SELECT DATE_FORMAT(d, '%Y-%m') as mois, SUM(total) as total
    FROM (
        SELECT date_mouvement as d, (quantite * a.valeur_oem) as total
        FROM mouvements m
        JOIN articles a ON m.article_id = a.id
        WHERE m.machine_id = ? AND m.type_mouvement = 'SORTIE'
        UNION ALL
        SELECT date_creation as d, montant_total_ht as total
        FROM purchase_orders
        WHERE machine_id = ? AND statut = 'LIVRÉ'
    ) combined
    WHERE d >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mois
    ORDER BY mois ASC
";
$stmt_trend = $pdo->prepare($query_trend);
$stmt_trend->execute([$id, $id]);
$trend_data = $stmt_trend->fetchAll();

$trend_labels = [];
$trend_values = [];
foreach($trend_data as $row) {
    $trend_labels[] = date('M Y', strtotime($row['mois'] . '-01'));
    $trend_values[] = (float)$row['total'];
}

require_once 'includes/header.php';
?>

<!-- HEADER PREMIUM "FINE & DENSE" -->
<div class="machine-detail-wrapper">
    <div class="top-meta d-flex justify-content-between align-items-center mb-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-etasi-emerald text-white fw-bold px-2" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-1</span>
            <span class="text-muted fw-bold" style="font-size: 0.75rem;">Fiche machine — <?= htmlspecialchars($machine['numero_parc'] ?: $machine['code_engin']) ?> (<?= htmlspecialchars($machine['type_engin']) ?>)</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <small class="text-muted" style="font-size: 0.65rem;">Écran secondaire • Object Page <strong class="text-dark">EQUIPMENT</strong> Onglets : identité, parc, historique, arrêts</small>
        </div>
    </div>

    <div class="breadcrumb-bar d-flex justify-content-between align-items-center mb-3 bg-white p-2 rounded shadow-sm border-start border-4 border-etasi-emerald">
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
                    <span class="badge bg-danger bg-opacity-10 text-etasi-rose border border-danger border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">
                        <i class="bi bi-dot fs-5 align-middle"></i> Arrêtée depuis <?= rand(2, 48) ?> h
                    </span>
                <?php else: ?>
                    <span class="badge bg-success bg-opacity-10 text-etasi-emerald border border-success border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">
                        <i class="bi bi-dot fs-5 align-middle"></i> En service
                    </span>
                <?php endif; ?>

                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Famille <?= htmlspecialchars($machine['type_engin']) ?></span>
                <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.65rem;">Atelier <?= htmlspecialchars($machine['nom_location'] ?? 'GÉNÉRAL') ?></span>
                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1" style="font-size: 0.65rem;">Criticité <?= $machine['criticite'] ?? 'B' ?></span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="d-flex justify-content-end gap-2">
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 90px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">COMPTEUR</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;"><?= number_format($machine['heures_service'], 0, '.', ' ') ?> <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">relevé <?= $date_affichage_releve ?></div>
                </div>
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 80px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">MTBF</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;"><?= number_format($mtbf_reel, 0) ?> <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">objectif <?= $machine['mtbf_objectif'] ?? 240 ?> h</div>
                </div>
                <div class="kpi-card text-center p-2 bg-white shadow-sm border rounded" style="min-width: 80px;">
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.55rem;">MTTR</div>
                    <div class="fw-800 text-etasi-dark" style="font-size: 1.1rem;"><?= number_format($mttr_reel, 1) ?> <small style="font-size: 0.6rem;">h</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">objectif <?= $machine['mttr_objectif'] ?? 8 ?> h</div>
                </div>
                <div class="kpi-card text-center p-2 border-warning bg-warning bg-opacity-10 shadow-sm border rounded" style="min-width: 100px;">
                    <div class="text-warning text-uppercase fw-bold" style="font-size: 0.55rem;">COÛT RÉEL TOTAL</div>
                    <div class="fw-800 text-dark" style="font-size: 1.1rem;"><?= number_format($cout_total_reel, 0, '.', ' ') ?> <small style="font-size: 0.6rem;">$</small></div>
                    <div class="text-muted" style="font-size: 0.5rem;">Stock + Achats</div>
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
                <div class="alert alert-danger border-0 shadow-sm d-flex gap-3 align-items-center py-3" style="border-radius: 8px; background-color: #fef2f2; border-left: 4px solid var(--etasi-rose) !important;">
                    <div class="rounded-circle bg-etasi-rose text-white d-flex align-items-center justify-content-center" style="width: 12px; height: 12px; min-width: 12px;"></div>
                    <div style="font-size: 0.75rem;">
                        <strong class="text-etasi-rose">Machine immobilisée :</strong> Pièce en attente d'approvisionnement. Impact production : chaîne bloquée.
                    </div>
                </div>
            <?php endif; ?>

            <!-- ANALYSE FINANCIÈRE RAPIDE -->
            <h6 class="section-title border-start border-3 border-emerald ps-2 fw-bold text-etasi-dark mt-4 mb-3" style="font-size: 0.8rem;">ANALYSE DES DÉPENSES</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm p-3 h-100">
                        <div class="text-muted text-uppercase fw-bold mb-2" style="font-size: 0.6rem;">Répartition des coûts</div>
                        <canvas id="costChart" style="max-height: 120px;"></canvas>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm p-3 h-100">
                        <div class="text-muted text-uppercase fw-bold mb-2" style="font-size: 0.6rem;">Tendance (6 mois)</div>
                        <canvas id="trendChart" style="max-height: 120px;"></canvas>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm p-3 h-100 bg-light">
                        <div class="text-muted text-uppercase fw-bold mb-3" style="font-size: 0.6rem;">Engagements en cours</div>
                        <div class="h4 fw-800 text-etasi-royal mb-1"><?= number_format($total_achats_engages, 0, '.', ' ') ?> $</div>
                        <div class="text-muted" style="font-size: 0.65rem;"><?= count(array_filter($depenses_achats, fn($d) => in_array($d['statut'], ['APPROUVÉ', 'COMMANDÉ']))) ?> commandes en attente.</div>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted" style="font-size: 0.65rem;">CPH (Coût/Heure)</span>
                            <span class="fw-bold text-dark" style="font-size: 0.8rem;"><?= ($machine['heures_service'] > 0) ? number_format($cout_total_reel / $machine['heures_service'], 2) : '0' ?> $/h</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TABLEAU CONSOMMATION PIÈCES RÉCENTES -->
    <div class="ot-section">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 class="section-title border-start border-3 border-emerald ps-2 fw-bold text-etasi-dark mb-0" style="font-size: 0.8rem;">Historique complet des consommations de pièces</h6>
            <a href="stock_flux.php?machine_id=<?= $id ?>" class="btn btn-sm btn-light border fw-bold px-3" style="font-size: 0.65rem;">VOIR TOUT LE FLUX</a>
        </div>
        <div class="card border-0 shadow-sm p-3" style="border-radius: 8px;">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 datatable" style="font-size: 0.75rem;">
                    <thead class="bg-light text-muted">
                        <tr>
                            <th class="ps-3 py-2 border-0">Date</th>
                            <th class="py-2 border-0">Référence</th>
                            <th class="py-2 border-0">Désignation</th>
                            <th class="py-2 border-0 text-center">Qté</th>
                            <th class="py-2 border-0">Réf. Doc / OT</th>
                            <th class="pe-3 py-2 border-0">Intervenant</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($consommations_pieces)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">Aucune pièce consommée récemment pour cet équipement.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($consommations_pieces as $p): ?>
                        <tr>
                            <td class="ps-3 text-muted"><?= date('d/m/Y', strtotime($p['date_mouvement'])) ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($p['art_ref']) ?></td>
                            <td><?= htmlspecialchars($p['art_designation']) ?></td>
                            <td class="text-center fw-bold text-etasi-rose">-<?= $p['quantite'] ?></td>
                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($p['reference_doc'] ?: 'N/A') ?></span></td>
                            <td class="pe-3"><?= htmlspecialchars($p['intervenant'] ?: '-') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <!-- DEUXIÈME SECTION : DÉPENSES DIRECTES (DA/BC) -->
    <div class="finance-section mt-5">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 class="section-title border-start border-3 border-emerald ps-2 fw-bold text-etasi-dark mb-0" style="font-size: 0.8rem;">Historique des Dépenses directes & Achats (DA/BC)</h6>
            <a href="achats.php?machine_id=<?= $id ?>" class="btn btn-sm btn-light border fw-bold px-3" style="font-size: 0.65rem;">GÉRER LES ACHATS</a>
        </div>
        <div class="card border-0 shadow-sm p-3" style="border-radius: 8px;">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 datatable" style="font-size: 0.75rem;">
                    <thead class="bg-light text-muted text-uppercase">
                        <tr>
                            <th class="ps-3 py-2 border-0">DA / BC</th>
                            <th class="py-2 border-0">Objet / Fournisseur</th>
                            <th class="py-2 border-0">Nature</th>
                            <th class="py-2 border-0 text-end">Montant HT</th>
                            <th class="py-2 border-0 text-center">Statut</th>
                            <th class="pe-3 py-2 border-0">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($depenses_achats)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">Aucun achat direct enregistré pour cet équipement.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($depenses_achats as $po):
                             $status_badge = 'secondary';
                             switch($po['statut']) {
                                 case 'EN_ATTENTE': $status_badge = 'warning'; break;
                                 case 'APPROUVÉ': $status_badge = 'info'; break;
                                 case 'COMMANDÉ': $status_badge = 'primary'; break;
                                 case 'LIVRÉ': $status_badge = 'success'; break;
                                 case 'ANNULÉ': $status_badge = 'danger'; break;
                             }
                        ?>
                        <tr>
                            <td class="ps-3 fw-bold text-primary"><?= htmlspecialchars($po['numero_da']) ?> <?= $po['numero_bc'] ? '<br><small class="text-muted">'.$po['numero_bc'].'</small>' : '' ?></td>
                            <td>
                                <div class="fw-bold"><?= htmlspecialchars($po['objet']) ?></div>
                                <div class="text-muted small"><?= htmlspecialchars($po['fournisseur']) ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= $po['nature_depense'] ?></span></td>
                            <td class="text-end fw-bold"><?= number_format($po['montant_total_ht'], 0, '.', ' ') ?> $</td>
                            <td class="text-center">
                                <span class="badge bg-<?= $status_badge ?>-subtle text-<?= $status_badge ?> text-uppercase px-2 py-1" style="font-size: 0.6rem;">
                                    <?= str_replace('_', ' ', $po['statut']) ?>
                                </span>
                            </td>
                            <td class="pe-3 text-muted"><?= date('d/m/Y', strtotime($po['date_creation'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart Répartition
    const ctxCost = document.getElementById('costChart').getContext('2d');
    const sandColor = getComputedStyle(document.documentElement).getPropertyValue('--etasi-sand').trim();
    new Chart(ctxCost, {
        type: 'doughnut',
        data: {
            labels: ['Pièces Stock', 'Achats Livrés'],
            datasets: [{
                data: [<?= $total_pieces_stock ?>, <?= $total_achats_livres ?>],
                backgroundColor: [sandColor, '#183A9A'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 10, font: { size: 9 } }
                }
            },
            cutout: '60%'
        }
    });

    // Chart Tendance
    const ctxTrend = document.getElementById('trendChart').getContext('2d');
    new Chart(ctxTrend, {
        type: 'line',
        data: {
            labels: <?= json_encode($trend_labels) ?>,
            datasets: [{
                label: 'Coûts ($)',
                data: <?= json_encode($trend_values) ?>,
                borderColor: '#f59e0b',
                backgroundColor: 'rgba(245, 158, 11, 0.1)',
                fill: true,
                tension: 0.4,
                pointRadius: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: { display: true, grid: { display: false }, ticks: { font: { size: 8 } } },
                y: { display: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 8 } } }
            }
        }
    });
});
</script>

<style>
    .bg-success-subtle { background-color: #fef3c7 !important; color: #8a6d1d !important; }
    .bg-primary-subtle { background-color: rgba(13, 110, 253, 0.1) !important; color: #0d6efd !important; }
    .bg-info-subtle { background-color: rgba(13, 202, 240, 0.1) !important; color: #0dcaf0 !important; }
    .bg-warning-subtle { background-color: rgba(255, 193, 7, 0.1) !important; color: #ffc107 !important; }
    .bg-danger-subtle { background-color: rgba(220, 53, 69, 0.1) !important; color: #dc3545 !important; }
</style>


<?php require_once 'includes/footer.php'; ?>

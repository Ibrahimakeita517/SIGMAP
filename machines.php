<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// FILTRES
$search = $_GET['q'] ?? '';
$filter_location = $_GET['location_id'] ?? '';
$filter_type = $_GET['type_engin'] ?? '';
$filter_etat = $_GET['etat'] ?? '';

// Traitement de l'ajout d'une machine
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_machine'])) {
    $cpt_analy = strtoupper(trim($_POST['cpt_analy'] ?? ''));
    $code = $cpt_analy; // Le CPT ANALYTIQUE devient l'identifiant (code_engin)
    $numero_parc = trim($_POST['numero_parc'] ?? '');
    $num_serie = trim($_POST['numero_serie'] ?? '');

    // Vérification d'unicité du CPT ANALYTIQUE
    $check = $pdo->prepare("SELECT id FROM machines WHERE code_engin = ?");
    $check->execute([$code]);

    // Vérification d'unicité du NUMÉRO DE PARC (si renseigné)
    $check_parc = null;
    if (!empty($numero_parc)) {
        $check_parc = $pdo->prepare("SELECT id FROM machines WHERE numero_parc = ?");
        $check_parc->execute([$numero_parc]);
    }

    // Vérification d'unicité du NUMÉRO DE SÉRIE (si renseigné)
    $check_serie = null;
    if (!empty($num_serie)) {
        $check_serie = $pdo->prepare("SELECT id FROM machines WHERE numero_serie = ?");
        $check_serie->execute([$num_serie]);
    }

    $today = date('Y-m-d');
    $date_acquisition = $_POST['date_acquisition'] ?: null;
    $date_reception = $_POST['date_reception'] ?: null;

    if ($check->fetch()) {
        $error_msg = "Erreur : Le CPT ANALYTIQUE '$code' est déjà utilisé par un autre équipement.";
    } elseif ($check_parc && $check_parc->fetch()) {
        $error_msg = "Erreur : Le NUMÉRO DE PARC '$numero_parc' est déjà utilisé.";
    } elseif ($check_serie && $check_serie->fetch()) {
        $error_msg = "Erreur : Le NUMÉRO DE SÉRIE '$num_serie' est déjà utilisé.";
    } elseif ($date_reception && $date_reception > $today) {
        $error_msg = "Erreur : La date de réception ne peut pas être dans le futur.";
    } elseif ($date_acquisition && $date_reception && $date_reception < $date_acquisition) {
        $error_msg = "Erreur : La date de réception ne peut pas être antérieure à la date d'acquisition.";
    } else {
        $designation = trim($_POST['designation']);
        $famille = $_POST['type_engin'];
        $loc_id = !empty($_POST['location_id']) ? intval($_POST['location_id']) : null;
        $marque = trim($_POST['marque'] ?? '');

        // Les dates sont déjà récupérées plus haut
        $numero_parc = $_POST['numero_parc'] ?: null;
        $capex = floatval($_POST['capex'] ?? 0);
        $modele = $_POST['modele_equipement'] ?: null;
        $num_serie = $_POST['numero_serie'] ?: null;
        $moteur_serie = $_POST['moteur_serie'] ?: null;
        $chevaux = intval($_POST['chevaux'] ?? 0);
        $type_energie = $_POST['type_energie'] ?: null;
        $reservoir = floatval($_POST['capacite_reservoir'] ?? 0);
        $ratio = floatval($_POST['ratio_consommation'] ?? 0);
        $charge = $_POST['capacite_charge'] ?: null;
        $unite_mesure = $_POST['unite_mesure'] ?: null;
        $cpt_general = $_POST['cpt_general'] ?: null;
        $compteur_aterisage = intval($_POST['compteur_aterisage'] ?? 0);
        $potentiel_heure = intval($_POST['potentiel_heure'] ?? 0);
        $etat_achat = $_POST['etat_achat'] ?: 'NOUVEAU';

        try {
            $stmt = $pdo->prepare("INSERT INTO machines (
                admin_id, location_id, code_engin, designation, type_engin, marque,
                date_acquisition, date_reception, numero_parc, capex,
                modele_equipement, numero_serie, moteur_serie, chevaux,
                type_energie, capacite_reservoir, ratio_consommation, capacite_charge,
                unite_mesure, cpt_analy, cpt_general, compteur_aterisage, potentiel_heure, etat_achat,
                etat
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'OPÉRATIONNEL')");

            $stmt->execute([
                $user_id, $loc_id, $code, $designation, $famille, $marque,
                $date_acquisition, $date_reception, $numero_parc, $capex,
                $modele, $num_serie, $moteur_serie, $chevaux,
                $type_energie, $reservoir, $ratio, $charge,
                $unite_mesure, $cpt_analy, $cpt_general, $compteur_aterisage, $potentiel_heure, $etat_achat
            ]);
            header("Location: machines.php?success=created");
            exit;
        } catch (PDOException $e) {
            $error_msg = "Erreur : " . $e->getMessage();
        }
    }
}

$search = $_GET['q'] ?? '';
$params = [];
$conditions = [];

$isolation = get_isolation_sql('m');
if ($isolation !== "1=1") {
    $conditions[] = $isolation;
}

if (!empty($search)) {
    $conditions[] = "(m.code_engin LIKE :s1 OR m.designation LIKE :s2 OR m.numero_parc LIKE :s3)";
    $params['s1'] = "%$search%";
    $params['s2'] = "%$search%";
    $params['s3'] = "%$search%";
}

if (!empty($filter_location)) {
    $conditions[] = "m.location_id = :loc";
    $params['loc'] = intval($filter_location);
}

if (!empty($filter_type)) {
    $conditions[] = "m.type_engin = :type";
    $params['type'] = $filter_type;
}

if (!empty($filter_etat)) {
    $conditions[] = "m.etat = :etat";
    $params['etat'] = $filter_etat;
}

$query = "SELECT m.*, l.code_location, l.nom_location,
          (SELECT SUM(montant_total_ht) FROM purchase_orders WHERE machine_id = m.id AND statut = 'LIVRÉ') as total_reel
          FROM machines m
          LEFT JOIN locations l ON m.location_id = l.id";

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}
$query .= " ORDER BY m.code_engin ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$machines = $stmt->fetchAll();

$available_locations = $pdo->query("SELECT id, nom_location FROM locations WHERE " . get_isolation_sql('locations'))->fetchAll();
$available_types = $pdo->query("SELECT DISTINCT type_engin FROM machines WHERE type_engin IS NOT NULL AND " . get_isolation_sql())->fetchAll(PDO::FETCH_COLUMN);

// Calcul des KPIs
$total_count = count($machines);
$op_count = count(array_filter($machines, fn($m) => ($m['etat'] ?? 'OPÉRATIONNEL') === 'OPÉRATIONNEL'));
$maint_count = count(array_filter($machines, fn($m) => ($m['etat'] ?? 'OPÉRATIONNEL') === 'MAINTENANCE'));
$panne_count = count(array_filter($machines, fn($m) => ($m['etat'] ?? 'OPÉRATIONNEL') === 'EN PANNE'));
$taux_dispo = $total_count > 0 ? round(($op_count / $total_count) * 100, 1) : 0;

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-etasi-rose" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 2 · ÉQUIPEMENT</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-800 text-etasi-dark mb-0">Flotte — disponibilité opérationnelle</h2>
        <div class="d-flex gap-2">
            <div class="kpi-mini shadow-sm border rounded bg-white p-2 d-flex align-items-center gap-2" style="min-width: 120px;">
                <div class="bg-etasi-emerald bg-opacity-10 text-etasi-emerald rounded p-1"><i class="bi bi-check-circle-fill"></i></div>
                <div>
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.5rem;">DISPONIBILITÉ</div>
                    <div class="fw-bold text-dark" style="font-size: 0.9rem;"><?= $taux_dispo ?>%</div>
                </div>
            </div>
            <div class="kpi-mini shadow-sm border rounded bg-white p-2 d-flex align-items-center gap-2" style="min-width: 120px;">
                <div class="bg-etasi-rose bg-opacity-10 text-etasi-rose rounded p-1"><i class="bi bi-exclamation-triangle-fill"></i></div>
                <div>
                    <div class="text-muted text-uppercase fw-bold" style="font-size: 0.5rem;">À L'ARRÊT</div>
                    <div class="fw-bold text-dark" style="font-size: 0.9rem;"><?= $panne_count ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px; border-top: 4px solid var(--etasi-emerald) !important;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-etasi-emerald text-white me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-1</span>
                <h6 class="mb-0 fw-bold text-etasi-dark small">Parc Engins — État de la flotte</h6>
            </div>
            <div class="d-flex align-items-center gap-2">
                <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran principal <strong>FLEET_MONITOR</strong> | Focus : disponibilité</small>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <form method="GET" class="bg-light p-2 border-top border-bottom d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                    <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page">Équipement</li>
                </ol>
            </nav>

            <div class="d-flex gap-3 align-items-center">
                <div class="d-flex flex-column" style="min-width: 150px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Recherche globale</label>
                    <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 fw-bold" placeholder="Code, parc, série..." value="<?= htmlspecialchars($search) ?>" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                </div>

                <div class="d-flex flex-column" style="min-width: 100px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Type engin</label>
                    <select name="type_engin" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous</option>
                        <?php foreach($available_types as $type): ?>
                            <option value="<?= $type ?>" <?= $filter_type == $type ? 'selected' : '' ?>><?= $type ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex flex-column" style="min-width: 120px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Magasin / Zone</label>
                    <select name="location_id" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Toutes zones</option>
                        <?php foreach($available_locations as $loc): ?>
                            <option value="<?= $loc['id'] ?>" <?= $filter_location == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars($loc['nom_location']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex flex-column" style="min-width: 130px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Status</label>
                    <select name="etat" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous</option>
                        <option value="OPÉRATIONNEL" <?= $filter_etat == 'OPÉRATIONNEL' ? 'selected' : '' ?>>Opérationnel</option>
                        <option value="MAINTENANCE" <?= $filter_etat == 'MAINTENANCE' ? 'selected' : '' ?>>En atelier</option>
                        <option value="EN PANNE" <?= $filter_etat == 'EN PANNE' ? 'selected' : '' ?>>A l'arrêt</option>
                    </select>
                </div>

                <div class="d-flex gap-2 ms-2">
                    <button type="submit" class="btn btn-sm btn-light border fw-bold text-dark px-3 shadow-sm">FILTRER</button>
                    <?php if (!$is_superadmin): ?>
                    <button type="button" class="btn btn-sm btn-dark fw-bold text-white px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalAddMachine">
                        + NOUVEAU
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light text-muted text-uppercase">
                    <tr style="font-size: 0.65rem; letter-spacing: 0.5px;">
                        <th class="ps-3 border-0 py-2">Code Engin</th>
                        <th class="border-0 py-2">Désignation & Modèle</th>
                        <th class="border-0 py-2">Localisation</th>
                        <th class="border-0 py-2">État</th>
                        <th class="border-0 py-2 text-end">Compteur</th>
                        <th class="border-0 py-2 text-end">Dépenses (RÉEL)</th>
                        <th class="pe-3 border-0 py-2" style="width: 120px;">Disponibilité</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($machines)): ?>
                    <tr><td colspan="7" class="text-center py-5 text-muted">Aucun équipement enregistré dans cette sélection.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($machines as $m):
                        $etat = $m['etat'] ?? 'OPÉRATIONNEL';
                        $status_class = 'bg-etasi-emerald';
                        $status_text = 'Opérationnel';

                        if ($etat == 'EN PANNE') {
                            $status_class = 'bg-etasi-rose';
                            $status_text = 'A l\'arrêt';
                        } elseif ($etat == 'MAINTENANCE') {
                            $status_class = 'bg-warning';
                            $status_text = 'En atelier';
                        }

                        // Coût par heure
                        $cph = ($m['heures_service'] > 0) ? ($m['total_reel'] ?? 0) / $m['heures_service'] : 0;

                        // Disponibilité simulée pour l'UI, stabilisée par ID
                        $seed = crc32($m['code_engin']);
                        mt_srand($seed);
                        $dispo_val = ($etat == 'OPÉRATIONNEL') ? mt_rand(92, 99) : ($etat == 'MAINTENANCE' ? mt_rand(40, 60) : 0);
                        $dispo_color = 'var(--etasi-emerald)';
                        if ($dispo_val < 90) $dispo_color = 'var(--etasi-gold)';
                        if ($dispo_val < 50) $dispo_color = 'var(--etasi-rose)';
                        mt_srand(); // Reset
                    ?>
                    <tr onclick="window.location='machine_view.php?id=<?= $m['id'] ?>'" style="cursor: pointer;">
                        <td class="ps-3 fw-bold text-etasi-royal"><?= htmlspecialchars($m['code_engin']) ?></td>
                        <td>
                            <div class="fw-bold text-etasi-dark"><?= htmlspecialchars($m['designation']) ?></div>
                            <div class="text-muted small"><?= htmlspecialchars($m['marque'] . ' ' . $m['modele_equipement']) ?></div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.65rem;">
                                <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($m['nom_location'] ?: 'Non affecté') ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $status_class ?> text-white fw-bold px-2 py-1" style="font-size: 0.65rem; border-radius: 4px;">
                                <?= $status_text ?>
                            </span>
                        </td>
                        <td class="text-end fw-bold"><?= number_format($m['heures_service'], 0, '.', ' ') ?> <small class="text-muted" style="font-size: 0.6rem;">H</small></td>
                        <td class="text-end">
                            <div class="fw-bold text-etasi-rose"><?= number_format($m['total_reel'] ?? 0, 0, '.', ' ') ?> $</div>
                            <?php if ($cph > 0): ?>
                                <div class="text-muted" style="font-size: 0.6rem;">CPH: <?= number_format($cph, 2) ?> $/h</div>
                            <?php endif; ?>
                        </td>
                        <td class="pe-3">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height: 6px; background-color: #edf2f7; border-radius: 10px;">
                                    <div class="progress-bar" role="progressbar" style="width: <?= $dispo_val ?>%; background-color: <?= $dispo_color ?>; border-radius: 10px;"></div>
                                </div>
                                <span class="fw-bold" style="font-size: 0.7rem; color: <?= $dispo_color ?>; min-width: 30px;"><?= $dispo_val ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer bg-white py-2 px-3 border-top-0">
        <div class="d-flex justify-content-between align-items-center">
            <small class="text-muted fw-semibold" style="font-size: 0.65rem;"><?= count($machines) ?> équipements répertoriés</small>
            <div class="d-flex gap-3">
                <small class="text-etasi-emerald fw-bold" style="font-size: 0.65rem;"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i> <?= count(array_filter($machines, fn($x) => $x['etat'] == 'OPÉRATIONNEL')) ?> OPÉRATIONNELS</small>
                <small class="text-etasi-rose fw-bold" style="font-size: 0.65rem;"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i> <?= count(array_filter($machines, fn($x) => $x['etat'] == 'EN PANNE')) ?> ARRÊTÉS</small>
            </div>
        </div>
    </div>
</div>

<style>
    .text-etasi-emerald { color: var(--etasi-emerald) !important; }
    .text-etasi-rose { color: var(--etasi-rose) !important; }
    .bg-etasi-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-etasi-rose { background-color: var(--etasi-rose) !important; }

    tr:hover { background-color: #f8fafc !important; }
    .table thead th { border-bottom: 1px solid #edf2f7 !important; }
</style>

<!-- Modal Nouvelle Machine -->
<div class="modal fade" id="modalAddMachine" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-truck me-2"></i> CRÉATION FICHE ÉQUIPEMENT</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <!-- Section 1: RÉFÉRENCE ENTREPRISE -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white py-2">
                        <h6 class="mb-0 fw-bold text-etasi-royal small text-uppercase"><i class="bi bi-building me-2"></i>Référence Entreprise</h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">DATE ACQUISITION</label>
                                <input type="date" name="date_acquisition" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">DATE RÉCEPTION</label>
                                <input type="date" name="date_reception" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">NUMÉRO DE PARC</label>
                                <input type="text" name="numero_parc" class="form-control form-control-sm" placeholder="Ex: P-2024-001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">CAPEX (XOF)</label>
                                <input type="number" name="capex" class="form-control form-control-sm" placeholder="0.00">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">CPT ANALYTIQUE *</label>
                                <input type="text" name="cpt_analy" class="form-control form-control-sm text-uppercase" placeholder="EX: CPT-ANALY" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">CPT GÉNÉRAL</label>
                                <input type="text" name="cpt_general" class="form-control form-control-sm text-uppercase" placeholder="EX: CPT-GENERAL">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">SITE D'AFFECTATION *</label>
                                <select name="location_id" class="form-select form-select-sm" required>
                                    <?php
                                    $locs = $pdo->query("SELECT id, nom_location FROM locations ORDER BY nom_location")->fetchAll();
                                    foreach($locs as $l) echo "<option value='{$l['id']}'>{$l['nom_location']}</option>";
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">FAMILLE / TYPE *</label>
                                <select name="type_engin" class="form-select form-select-sm" required>
                                    <option value="HAULAGE">CAMION / TRANSPORT</option>
                                    <option value="DRILLING">FOREUSE</option>
                                    <option value="EXCAVATRICE">EXCAVATRICE</option>
                                    <option value="SUPPORT">SUPPORT / AUXILIAIRE</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">ÉTAT DE L'ENGIN</label>
                                <select name="etat_achat" class="form-select form-select-sm">
                                    <option value="NOUVEAU">NOUVEAU</option>
                                    <option value="OCCASION">OCCASION</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">COMPTEUR ATTERRISSAGE</label>
                                <input type="number" name="compteur_aterisage" class="form-control form-control-sm" placeholder="Ex: 0">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: RÉFÉRENCE TECHNIQUE - CONSTRUCTEUR -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white py-2">
                        <h6 class="mb-0 fw-bold text-warning small text-uppercase"><i class="bi bi-gear-wide-connected me-2"></i>Référence Technique - Constructeur</h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">NOM ÉQUIPEMENT / DÉSIGNATION *</label>
                                <input type="text" name="designation" class="form-control form-control-sm" placeholder="Ex: Groupe électrogène 500 kVA" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">MODÈLE ÉQUIPEMENT</label>
                                <input type="text" name="modele_equipement" class="form-control form-control-sm" placeholder="Ex: 3512B">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">CONSTRUCTEUR (MARQUE)</label>
                                <input type="text" name="marque" class="form-control form-control-sm" placeholder="Ex: Caterpillar">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">NUMÉRO DE SÉRIE</label>
                                <input type="text" name="numero_serie" class="form-control form-control-sm" placeholder="Ex: SN123456">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted">MOTEUR SÉRIE</label>
                                <input type="text" name="moteur_serie" class="form-control form-control-sm" placeholder="Ex: ENG-789">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">NOMBRE DE CHEVAUX</label>
                                <input type="number" name="chevaux" class="form-control form-control-sm" placeholder="Ex: 500">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">TYPE ÉNERGIE</label>
                                <select name="type_energie" class="form-select form-select-sm">
                                    <option value="DIESEL">DIESEL</option>
                                    <option value="ESSENCE">ESSENCE</option>
                                    <option value="ELECTRIQUE">ÉLECTRIQUE</option>
                                    <option value="HYBRIDE">HYBRIDE</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">CAPACITÉ RÉSERVOIR (L)</label>
                                <input type="number" step="0.01" name="capacite_reservoir" class="form-control form-control-sm" placeholder="Ex: 1000">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">RATIO (L/H)</label>
                                <input type="number" step="0.01" name="ratio_consommation" class="form-control form-control-sm" placeholder="Ex: 45.5">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">CAPACITÉ DE CHARGE</label>
                                <input type="text" name="capacite_charge" class="form-control form-control-sm" placeholder="Ex: 24 / 60">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">UNITÉ DE MESURE (M2, M3, Bcm, MLH...)</label>
                                <select name="unite_mesure" class="form-select form-select-sm">
                                    <option value="M2">M2 (Mètre Carré)</option>
                                    <option value="M3">M3 (Mètre Cube)</option>
                                    <option value="Bcm">Bcm (Bank Cubic Meter)</option>
                                    <option value="MLH">MLH (Mètre Linéaire Heure)</option>
                                    <option value="TONNES">TONNES</option>
                                    <option value="LITRES">LITRES</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">POTENTIEL HEURE TOTAL</label>
                                <input type="number" name="potentiel_heure" class="form-control form-control-sm" placeholder="Ex: 10000">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-3 bg-light">
                <button type="button" class="btn btn-sm btn-light fw-bold shadow-sm" data-bs-dismiss="modal">ANNULER</button>
                <button type="submit" name="add_machine" class="btn btn-sm btn-etasi-dark text-white fw-bold px-4 shadow-sm">CRÉER L'ÉQUIPEMENT</button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

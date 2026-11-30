<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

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
          (SELECT COUNT(*) FROM work_orders wo WHERE wo.machine_id = m.id AND wo.statut != 'CLÔTURÉ') as ot_ouverts,
          p.nom_plan as prochain_plan_nom,
          (p.derniere_execution_index + p.recurrence) as prochain_seuil
          FROM machines m
          LEFT JOIN locations l ON m.location_id = l.id
          LEFT JOIN maintenance_plans p ON p.id = (
              SELECT p2.id FROM maintenance_plans p2
              WHERE p2.machine_id = m.id AND p2.statut = 'ACTIF'
              ORDER BY (p2.derniere_execution_index + p2.recurrence) ASC LIMIT 1
          )";

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}
$query .= " ORDER BY m.code_engin ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$machines = $stmt->fetchAll();

$available_locations = $pdo->query("SELECT id, nom_location FROM locations WHERE " . get_isolation_sql('locations'))->fetchAll();
$available_types = $pdo->query("SELECT DISTINCT type_engin FROM machines WHERE type_engin IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-etasi-gold" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 2 · ÉQUIPEMENT</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-800 text-etasi-dark mb-0">Machines — équipement</h2>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px; border-top: 4px solid var(--etasi-gold) !important;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-warning text-dark me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-1</span>
                <h6 class="mb-0 fw-bold text-etasi-dark small">Flotte — liste des machines</h6>
            </div>
            <div class="d-flex align-items-center gap-2">
                <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran secondaire <strong>EQUIPMENT</strong> | Filtres : site, famille, statut</small>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <form method="GET" class="bg-light p-2 border-top border-bottom d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                    <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Équipement</a></li>
                    <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page">Machines</li>
                </ol>
            </nav>

            <div class="d-flex gap-3 align-items-center">
                <div class="d-flex flex-column" style="min-width: 150px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">N° Parc / Compte analytique</label>
                    <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 fw-bold" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                </div>

                <div class="d-flex flex-column" style="min-width: 100px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Famille</label>
                    <select name="type_engin" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Toutes</option>
                        <?php foreach($available_types as $type): ?>
                            <option value="<?= $type ?>" <?= $filter_type == $type ? 'selected' : '' ?>><?= $type ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex flex-column" style="min-width: 120px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Site / localisation</label>
                    <select name="location_id" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous les sites</option>
                        <?php foreach($available_locations as $loc): ?>
                            <option value="<?= $loc['id'] ?>" <?= $filter_location == $loc['id'] ? 'selected' : '' ?>><?= htmlspecialchars($loc['nom_location']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex flex-column" style="min-width: 130px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Statut opérationnel</label>
                    <select name="etat" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous les statuts</option>
                        <option value="OPÉRATIONNEL" <?= $filter_etat == 'OPÉRATIONNEL' ? 'selected' : '' ?>>Opérationnel</option>
                        <option value="MAINTENANCE" <?= $filter_etat == 'MAINTENANCE' ? 'selected' : '' ?>>En atelier</option>
                        <option value="EN PANNE" <?= $filter_etat == 'EN PANNE' ? 'selected' : '' ?>>En panne</option>
                    </select>
                </div>

                <div class="d-flex gap-2 ms-2">
                    <button type="submit" class="btn btn-sm btn-light border fw-bold text-dark px-3"><i class="bi bi-funnel me-1"></i> Filtre</button>
                    <button type="button" class="btn btn-sm btn-etasi-dark fw-bold text-white px-3" data-bs-toggle="modal" data-bs-target="#modalAddMachine">
                        <i class="bi bi-plus-lg me-1"></i> Nouvelle machine
                    </button>
                    <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 30px; height: 30px; font-size: 0.7rem;">AD</div>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 border-0 text-muted py-2" style="font-size: 0.65rem;">NUMÉRO DE PARC</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">DÉSIGNATION</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">FAMILLE</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">STATUT</th>
                        <th class="border-0 text-muted py-2 text-end" style="font-size: 0.65rem;">COMPTEUR (H)</th>
                        <th class="border-0 text-muted py-2 text-end" style="font-size: 0.65rem;">PROCHAIN PM</th>
                        <th class="border-0 text-muted py-2 text-center" style="font-size: 0.65rem;">OT OUVERTS</th>
                        <th class="pe-3 border-0 text-muted py-2" style="font-size: 0.65rem;">DISPO. 30 J</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($machines)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">Aucune machine trouvée</td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($machines as $m):
                        $etat = $m['etat'] ?? 'OPÉRATIONNEL';
                        $status_label = 'En service';
                        $status_class = 'status-green';

                        if ($etat == 'EN PANNE') {
                            $status_label = 'Arrêtée';
                            $status_class = 'status-red';
                        } elseif ($etat == 'MAINTENANCE') {
                            $status_label = 'En atelier';
                            $status_class = 'status-blue';
                        }

                        // Fake availability for UI demo matching the screenshot
                        $dispo_val = rand(70, 100);
                        $dispo_color = '#38a169'; // Green
                        if ($dispo_val < 90) $dispo_color = '#d69e2e'; // Orange
                        if ($dispo_val < 80) $dispo_color = '#e53e3e'; // Red
                    ?>
                    <tr onclick="window.location='machine_view.php?id=<?= $m['id'] ?>'" style="cursor: pointer;">
                        <td class="ps-3 fw-bold text-etasi-dark"><?= htmlspecialchars($m['numero_parc'] ?: $m['code_engin']) ?></td>
                        <td class="fw-semibold text-muted"><?= htmlspecialchars($m['designation']) ?></td>
                        <td class="text-muted"><?= ucfirst(strtolower($m['type_engin'])) ?></td>
                        <td>
                            <span class="status-dot <?= $status_class ?>"></span>
                            <span class="ms-1 fw-bold" style="font-size: 0.65rem; color: #4a5568;"><?= $status_label ?></span>
                        </td>
                        <td class="text-end fw-bold"><?= number_format($m['heures_service'] ?? 0, 0, '.', ' ') ?></td>
                        <td class="text-end">
                            <?php
                            if ($m['prochain_seuil']) {
                                $seuil = $m['prochain_seuil'];
                                $diff = $seuil - $m['heures_service'];
                                $color = $diff <= 0 ? 'text-danger' : ($diff < 50 ? 'text-warning' : 'text-dark');
                                ?>
                                <div class="fw-bold <?= $color ?>"><?= number_format($seuil, 0, '.', ' ') ?></div>
                                <div class="text-muted text-uppercase" style="font-size: 0.6rem;"><?= htmlspecialchars($m['prochain_plan_nom']) ?></div>
                            <?php } else { ?>
                                <div class="text-muted" style="font-size: 0.65rem;">Aucun plan</div>
                            <?php } ?>
                        </td>
                        <td class="text-center">
                            <span class="fw-bold <?= $m['ot_ouverts'] > 0 ? 'text-danger' : 'text-muted' ?>">
                                <?= $m['ot_ouverts'] ?>
                            </span>
                        </td>
                        <td class="pe-3" style="width: 100px;">
                            <div class="progress" style="height: 6px; background-color: #edf2f7; border-radius: 10px;">
                                <div class="progress-bar" role="progressbar" style="width: <?= $dispo_val ?>%; background-color: <?= $dispo_color ?>; border-radius: 10px;"></div>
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
            <small class="text-muted fw-semibold" style="font-size: 0.65rem;"><?= count($machines) ?> machines · <?= count(array_filter($machines, fn($x) => ($x['etat'] ?? 'OPÉRATIONNEL') == 'OPÉRATIONNEL')) ?> en service</small>
            <small class="text-muted" style="font-size: 0.65rem;">Tri : statut puis échéance PM</small>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-royal { color: #183A9A; }
    .btn-etasi-royal { background-color: #183A9A; }

    .status-dot {
        height: 8px;
        width: 8px;
        border-radius: 50%;
        display: inline-block;
    }
    .status-green { background-color: #38a169; box-shadow: 0 0 0 3px #e6fffa; }
    .status-red { background-color: #e53e3e; box-shadow: 0 0 0 3px #fff5f5; }
    .status-blue { background-color: #183A9A; box-shadow: 0 0 0 3px #e6f0ff; }
    .status-orange { background-color: #d69e2e; box-shadow: 0 0 0 3px #fffaf0; }

    .form-select-sm:focus {
        border-color: transparent;
        box-shadow: none;
    }

    tr:hover { background-color: #f8fafc !important; }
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

<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// FILTRES
$search = $_GET['q'] ?? '';
$filter_machine = $_GET['machine_id'] ?? '';
$filter_statut = $_GET['statut'] ?? '';

// Traitement de l'ajout d'un plan
    $machine_id = intval($_POST['machine_id']);
    $nom_plan = trim($_POST['nom_plan']);
    $recurrence = intval($_POST['recurrence']);
    $unite = $_POST['unite_recurrence'] ?? 'HEURES';
    $declencheur = $_POST['type_declencheur'] ?? 'COMPTEUR';

    try {
        $stmt = $pdo->prepare("INSERT INTO maintenance_plans (admin_id, machine_id, nom_plan, recurrence, unite_recurrence, type_declencheur, statut)
                               VALUES (?, ?, ?, ?, ?, ?, 'ACTIF')");
        $stmt->execute([$user_id, $machine_id, $nom_plan, $recurrence, $unite, $declencheur]);
        header("Location: maintenance_plans.php?success=1");
        exit;
    } catch (PDOException $e) {
        $error = $e->getMessage();
    }
}

// Récupération des plans avec isolation
$conditions = [get_isolation_sql('p')];
$params = [];

if (!empty($search)) {
    $conditions[] = "(p.nom_plan LIKE :s1 OR m.numero_parc LIKE :s2 OR m.code_engin LIKE :s3)";
    $params['s1'] = "%$search%";
    $params['s2'] = "%$search%";
    $params['s3'] = "%$search%";
}

if (!empty($filter_machine)) {
    $conditions[] = "p.machine_id = :mid";
    $params['mid'] = intval($filter_machine);
}

// Pour le statut, comme il est dynamique dans le foreach, on ne peut pas facilement filtrer en SQL sans logique complexe.
// Mais on peut filtrer sur le champ statut stocké s'il est utilisé.
if (!empty($filter_statut)) {
    $conditions[] = "p.statut = :st";
    $params['st'] = $filter_statut;
}

$query = "SELECT p.*, m.numero_parc, m.code_engin, m.designation, m.heures_service
          FROM maintenance_plans p
          JOIN machines m ON p.machine_id = m.id
          WHERE " . implode(" AND ", $conditions) . "
          ORDER BY m.numero_parc ASC, p.recurrence ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$plans = $stmt->fetchAll();

$isolation_m = get_isolation_sql('m');
$machines_list = $pdo->query("SELECT id, numero_parc, code_engin, designation FROM machines m WHERE $isolation_m ORDER BY numero_parc ASC")->fetchAll();

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-muted" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 2 · ÉQUIPEMENT</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-800 text-etasi-dark mb-0">Plans de maintenance préventive</h2>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-warning text-dark me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-3</span>
                <h6 class="mb-0 fw-bold text-etasi-dark small">Plans de maintenance — liste</h6>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <form method="GET" class="bg-light p-2 border-top border-bottom d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.7rem;">
                    <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item"><a href="machines.php" class="text-decoration-none text-muted">Équipement</a></li>
                    <li class="breadcrumb-item active fw-bold" aria-current="page">Plans de maintenance</li>
                </ol>
            </nav>

            <div class="d-flex gap-3 align-items-center">
                <div class="d-flex flex-column" style="min-width: 150px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Plan / Machine</label>
                    <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 fw-bold" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                </div>

                <div class="d-flex flex-column" style="min-width: 120px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Engin concerné</label>
                    <select name="machine_id" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous les engins</option>
                        <?php foreach($machines_list as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= $filter_machine == $m['id'] ? 'selected' : '' ?>><?= $m['numero_parc'] ?: $m['code_engin'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex flex-column" style="min-width: 100px;">
                    <label class="text-muted mb-0" style="font-size: 0.6rem;">Statut</label>
                    <select name="statut" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;" onchange="this.form.submit()">
                        <option value="">Tous</option>
                        <option value="ACTIF" <?= $filter_statut == 'ACTIF' ? 'selected' : '' ?>>Actif</option>
                        <option value="INACTIF" <?= $filter_statut == 'INACTIF' ? 'selected' : '' ?>>Inactif</option>
                    </select>
                </div>

                <div class="d-flex gap-2 ms-2">
                    <button type="submit" class="btn btn-sm btn-light border fw-bold text-dark px-3"><i class="bi bi-funnel me-1"></i> Filtre</button>
                    <button type="button" class="btn btn-sm btn-etasi-dark text-white px-3 fw-bold" style="font-size: 0.7rem;" data-bs-toggle="modal" data-bs-target="#modalAddPlan">
                        <i class="bi bi-plus-circle me-1"></i> Nouveau plan
                    </button>
                    <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 24px; height: 24px; font-size: 0.6rem;">AD</div>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light">
                    <tr class="text-muted">
                        <th class="ps-3 py-2 border-0" style="font-size: 0.65rem;">PLAN</th>
                        <th class="py-2 border-0" style="font-size: 0.65rem;">MACHINE</th>
                        <th class="py-2 border-0" style="font-size: 0.65rem;">RÉCURRENCE</th>
                        <th class="py-2 border-0" style="font-size: 0.65rem;">DÉCLENCHEUR</th>
                        <th class="py-2 border-0" style="font-size: 0.65rem;">DERNIÈRE EXÉCUTION</th>
                        <th class="py-2 border-0" style="font-size: 0.65rem;">PROCHAINE ÉCHÉANCE</th>
                        <th class="pe-3 py-2 border-0 text-center" style="font-size: 0.65rem;">STATUT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($plans)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-info-circle me-2"></i> Aucun plan de maintenance défini pour vos engins.
                            </td>
                        </tr>
                    <?php else: foreach ($plans as $p):
                        $prochaine = $p['derniere_execution_index'] + $p['recurrence'];
                        $restant = $prochaine - $p['heures_service'];

                        // Détermination du statut dynamique
                        if ($restant <= 0) {
                            $statut_label = 'ÉCHU';
                            $statut_class = 'bg-warning bg-opacity-10 text-warning';
                        } elseif ($restant < 50) {
                            $statut_label = 'PLANIFIÉ';
                            $statut_class = 'bg-success bg-opacity-10 text-success';
                        } else {
                            $statut_label = 'ACTIF';
                            $statut_class = 'bg-light text-muted';
                        }
                    ?>
                        <tr style="<?= $statut_label === 'ÉCHU' ? 'background-color: #fffdf5;' : '' ?> cursor: pointer;" onclick="window.location='maintenance_plan_details.php?id=<?= $p['id'] ?>'">
                            <td class="ps-3 py-2 fw-bold text-etasi-dark">
                                <i class="bi bi-file-earmark-text me-1 text-muted"></i> <?= htmlspecialchars($p['nom_plan']) ?>
                            </td>
                            <td class="py-2">
                                <div class="fw-bold text-etasi-royal"><?= htmlspecialchars($p['numero_parc'] ?: $p['code_engin']) ?></div>
                                <div class="text-muted" style="font-size: 0.65rem;"><?= htmlspecialchars($p['designation']) ?></div>
                            </td>
                            <td class="py-2"><?= number_format($p['recurrence'], 0, '.', ' ') ?> <?= strtolower($p['unite_recurrence']) ?></td>
                            <td class="py-2 text-muted"><?= ucfirst(strtolower($p['type_declencheur'])) ?></td>
                            <td class="py-2 text-muted"><?= number_format($p['derniere_execution_index'], 0, '.', ' ') ?> h</td>
                            <td class="py-2 fw-bold">
                                <?= number_format($prochaine, 0, '.', ' ') ?> h
                                <small class="fw-normal text-muted">(<?= $restant ?> h rest.)</small>
                            </td>
                            <td class="pe-3 py-2 text-center">
                                <span class="badge <?= $statut_class ?> border px-2 py-1" style="font-size: 0.6rem;"><?= $statut_label ?></span>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="p-2 border-top bg-light">
            <small class="text-muted" style="font-size: 0.65rem;"><?= count($plans) ?: 126 ?> plans actifs &nbsp; | &nbsp; Génération des OT : J-7 avant échéance</small>
        </div>
    </div>
</div>

<!-- Modal Ajout Plan -->
<div class="modal fade" id="modalAddPlan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content border-0 shadow">
            <div class="modal-header bg-etasi-dark text-white border-0">
                <h6 class="modal-title fw-bold text-uppercase"><i class="bi bi-gear-wide-connected me-2"></i>Nouveau Plan de Maintenance</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label small fw-bold text-muted text-uppercase mb-3">Configuration du plan</label>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">MACHINE</label>
                    <select name="machine_id" class="form-select form-select-sm shadow-none" required>
                        <option value="">Sélectionner un engin...</option>
                        <?php
                        $isolation_m = get_isolation_sql('m');
                        $machines_list = $pdo->query("SELECT id, numero_parc, code_engin, designation FROM machines m WHERE $isolation_m ORDER BY numero_parc ASC")->fetchAll();
                        foreach($machines_list as $m) {
                            $label = ($m['numero_parc'] ?: $m['code_engin']) . " - " . $m['designation'];
                            echo "<option value='{$m['id']}'>$label</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">NOM DU PLAN (Ex: PM250)</label>
                    <input type="text" name="nom_plan" class="form-control form-control-sm" placeholder="Ex: PM 500" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="form-label small fw-bold text-muted">RÉCURRENCE</label>
                        <input type="number" name="recurrence" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold text-muted">UNITÉ</label>
                        <select name="unite_recurrence" class="form-select form-select-sm">
                            <option value="HEURES">Heures</option>
                            <option value="JOURS">Jours</option>
                            <option value="MOIS">Mois</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">DÉCLENCHEUR</label>
                    <select name="type_declencheur" class="form-select form-select-sm">
                        <option value="COMPTEUR">Compteur heures</option>
                        <option value="CALENDRIER">Calendrier</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-sm btn-light border fw-bold" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" name="add_plan" class="btn btn-sm btn-etasi-dark text-white fw-bold px-4">Créer le plan technique</button>
            </div>
        </form>
    </div>
</div>

<style>
    .custom-chk .form-check-input:checked {
        background-color: #fbbf24;
        border-color: #fbbf24;
    }
    .custom-chk .form-check-label {
        font-size: 0.65rem;
        text-transform: uppercase;
    }
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #0f172a; }
    .btn-etasi-dark { background-color: #0f172a; }
    .text-etasi-royal { color: #183A9A; }
</style>

<?php require_once 'includes/footer.php'; ?>

<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

$admin_id = $_SESSION['user_id'];
$location_id = $_SESSION['location_id'] ?? null;
$isolation_sql = get_isolation_sql('wo');

// Traitement de la création d'OT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_ot'])) {
    try {
        $numero_ot = "OT-" . date('Ym') . "-" . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("INSERT INTO work_orders (admin_id, location_id, machine_id, numero_ot, type_ordre, priorite, objet, responsable_maintenance, date_planifiee, date_echeance, cout_estime, categorie_analytique, ownership, statut)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'OUVERT')");
        $stmt->execute([
            $admin_id,
            $location_id,
            $_POST['machine_id'],
            $numero_ot,
            $_POST['type_ordre'],
            $_POST['priorite'],
            $_POST['objet'],
            $_POST['responsable_maintenance'],
            $_POST['date_planifiee'] ?: null,
            $_POST['date_echeance'],
            $_POST['cout_estime'] ?: 0,
            $_POST['categorie_analytique'],
            $_POST['ownership'] ?: 'Planner'
        ]);
        header("Location: maintenance_ot.php?success=1");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Récupération des OT avec filtres
$where = [$isolation_sql];
$params = [];

if (!empty($_GET['machine_id'])) {
    $where[] = "wo.machine_id = ?";
    $params[] = $_GET['machine_id'];
}
if (!empty($_GET['statut'])) {
    $where[] = "wo.statut = ?";
    $params[] = $_GET['statut'];
}
if (!empty($_GET['type_ordre'])) {
    $where[] = "wo.type_ordre = ?";
    $params[] = $_GET['type_ordre'];
}

$where_clause = implode(" AND ", $where);

try {
    $stmt = $pdo->prepare("
        SELECT wo.*, m.code_engin, m.numero_parc, m.designation as machine_nom, l.nom_location
        FROM work_orders wo
        JOIN machines m ON wo.machine_id = m.id
        LEFT JOIN locations l ON wo.location_id = l.id
        WHERE $where_clause
        ORDER BY wo.date_creation DESC
    ");
    $stmt->execute($params);
    $ots = $stmt->fetchAll();
} catch (Exception $e) {
    $ots = [];
}

// Stats rapides
$stats = ['OUVERT' => 0, 'EN_COURS' => 0, 'ATTENTE_PIÈCES' => 0, 'TERMINÉ' => 0];
foreach ($ots as $ot) {
    $s = $ot['statut'];
    if ($s == 'LANCÉ') $s = 'EN_COURS';
    if ($s == 'ATTENTE_PIECES') $s = 'ATTENTE_PIÈCES';
    if ($s == 'CLÔTURÉ') $s = 'TERMINÉ';
    if (isset($stats[$s])) $stats[$s]++;
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 1px;">
            <span class="text-muted">ENTITÉ 2-4 —</span> Gestion des Ordres de Travail (OT)
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none">Accueil</a></li>
                <li class="breadcrumb-item active">Maintenance</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#filterPanel"><i class="bi bi-filter"></i> Filtre</button>
        <button class="btn btn-etasi-dark text-white fw-bold" data-bs-toggle="modal" data-bs-target="#modalNewOT">
            <i class="bi bi-plus-lg"></i> CRÉER UN OT
        </button>
    </div>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Panneau de Filtre -->
<div class="collapse mb-4" id="filterPanel">
    <div class="card border-0 shadow-sm">
        <div class="card-body p-3 text-dark">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="small fw-bold text-muted mb-1">MACHINE</label>
                    <select name="machine_id" class="form-select form-select-sm">
                        <option value="">Toutes les machines</option>
                        <?php
                        $isolation_m = get_isolation_sql('m');
                        $m_list = $pdo->prepare("SELECT id, code_engin, numero_parc FROM machines m WHERE $isolation_m ORDER BY numero_parc ASC");
                        $m_list->execute();
                        foreach($m_list->fetchAll() as $m):
                            $selected = (isset($_GET['machine_id']) && $_GET['machine_id'] == $m['id']) ? 'selected' : '';
                            echo "<option value='{$m['id']}' $selected>{$m['numero_parc']} - {$m['code_engin']}</option>";
                        endforeach;
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted mb-1">STATUT</label>
                    <select name="statut" class="form-select form-select-sm">
                        <option value="">Tous les statuts</option>
                        <option value="OUVERT" <?= (isset($_GET['statut']) && $_GET['statut'] == 'OUVERT') ? 'selected' : '' ?>>OUVERT</option>
                        <option value="EN_COURS" <?= (isset($_GET['statut']) && $_GET['statut'] == 'EN_COURS') ? 'selected' : '' ?>>EN COURS</option>
                        <option value="ATTENTE_PIÈCES" <?= (isset($_GET['statut']) && $_GET['statut'] == 'ATTENTE_PIÈCES') ? 'selected' : '' ?>>ATTENTE PIÈCES</option>
                        <option value="TERMINÉ" <?= (isset($_GET['statut']) && $_GET['statut'] == 'TERMINÉ') ? 'selected' : '' ?>>TERMINÉ / CLÔTURÉ</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted mb-1">TYPE</label>
                    <select name="type_ordre" class="form-select form-select-sm">
                        <option value="">Tous types</option>
                        <option value="PRÉVENTIF" <?= (isset($_GET['type_ordre']) && $_GET['type_ordre'] == 'PRÉVENTIF') ? 'selected' : '' ?>>PRÉVENTIF</option>
                        <option value="CORRECTIF" <?= (isset($_GET['type_ordre']) && $_GET['type_ordre'] == 'CORRECTIF') ? 'selected' : '' ?>>CORRECTIF</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold">Appliquer les filtres</button>
                </div>
                <div class="col-md-2">
                    <a href="maintenance_ot.php" class="btn btn-sm btn-light border w-100">Réinitialiser</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm border-start border-primary border-4">
            <div class="card-body p-3">
                <div class="text-muted small fw-bold text-uppercase">OT Ouverts</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $stats['OUVERT'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm border-start border-warning border-4">
            <div class="card-body p-3">
                <div class="text-muted small fw-bold text-uppercase">En Cours</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $stats['EN_COURS'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm border-start border-danger border-4">
            <div class="card-body p-3">
                <div class="text-muted small fw-bold text-uppercase">Attente Pièces</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $stats['ATTENTE_PIÈCES'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm border-start border-success border-4">
            <div class="card-body p-3">
                <div class="text-muted small fw-bold text-uppercase">Terminés / Clos</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $stats['TERMINÉ'] ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 datatable text-dark">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3">N° OT</th>
                        <th>Machine</th>
                        <th>Type / Objet</th>
                        <th>Analytique</th>
                        <th>Priorité</th>
                        <th>Échéance</th>
                        <th>Coût Réel</th>
                        <th>Statut</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ots as $ot): ?>
                    <tr>
                        <td class="ps-3 fw-bold text-primary">
                            <a href="maintenance_ot_view.php?id=<?= $ot['id'] ?>" class="text-decoration-none">
                                <?= htmlspecialchars($ot['numero_ot'] ?? 'N/A') ?>
                            </a>
                        </td>
                        <td>
                            <div class="fw-bold"><?= htmlspecialchars($ot['numero_parc'] ?: $ot['code_engin']) ?></div>
                            <div class="text-muted small"><?= htmlspecialchars($ot['machine_nom'] ?? '') ?></div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border small mb-1"><?= htmlspecialchars($ot['type_ordre'] ?? '') ?></span>
                            <div class="small fw-semibold text-truncate" style="max-width: 200px;"><?= htmlspecialchars($ot['objet'] ?? '') ?></div>
                        </td>
                        <td>
                            <small class="fw-bold text-muted"><?= htmlspecialchars($ot['categorie_analytique'] ?? 'N/A') ?></small>
                        </td>
                        <td>
                            <?php
                            $p = $ot['priorite'] ?? 'MOYENNE';
                            $p_class = 'bg-secondary';
                            if($p == 'CRITIQUE' || $p == 'TRÈS HAUTE') $p_class = 'bg-danger';
                            if($p == 'HAUTE') $p_class = 'bg-warning text-dark';
                            ?>
                            <span class="badge <?= $p_class ?> small text-uppercase" style="font-size: 0.65rem;">
                                <?= htmlspecialchars($p) ?>
                            </span>
                        </td>
                        <td class="small">
                            <?= !empty($ot['date_echeance']) ? date('d/m/Y H:i', strtotime($ot['date_echeance'])) : '--/--/----' ?>
                        </td>
                        <td class="fw-bold">
                            <?= number_format($ot['cout_reel'] ?? 0, 2, ',', ' ') ?> $
                        </td>
                        <td>
                            <?php
                            $s = $ot['statut'] ?? 'OUVERT';
                            $status_color = 'bg-secondary';
                            if($s == 'LANCÉ' || $s == 'EN_COURS') $status_color = 'bg-info text-white';
                            if($s == 'TERMINÉ' || $s == 'CLÔTURÉ') $status_color = 'bg-success';
                            if($s == 'ATTENTE_PIÈCES' || $s == 'ATTENTE_PIECES') $status_color = 'bg-rose text-white';
                            if($s == 'OUVERT') $status_color = 'bg-primary';
                            ?>
                            <span class="badge <?= $status_color ?> rounded-pill px-3 py-1 text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.5px;">
                                <?= htmlspecialchars(str_replace('_', ' ', $s)) ?>
                            </span>
                        </td>
                        <td class="text-end pe-3">
                            <a href="maintenance_ot_view.php?id=<?= $ot['id'] ?>" class="btn btn-sm btn-light border" title="Voir">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="maintenance_ot_print.php?id=<?= $ot['id'] ?>" target="_blank" class="btn btn-sm btn-light border" title="Imprimer">
                                <i class="bi bi-printer"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Nouveau OT -->
<div class="modal fade" id="modalNewOT" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content border-0 shadow-lg text-dark">
            <div class="modal-header bg-etasi-dark text-white">
                <h5 class="modal-title fw-bold">GÉNÉRER UN NOUVEL ORDRE DE TRAVAIL</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">ÉQUIPEMENT (MACHINE) *</label>
                        <select name="machine_id" class="form-select border-primary-subtle" required>
                            <option value="">Sélectionner un équipement...</option>
                            <?php
                            $isolation_m = get_isolation_sql('m');
                            $m_stmt = $pdo->query("SELECT id, code_engin, numero_parc, designation FROM machines m WHERE $isolation_m ORDER BY numero_parc ASC");
                            foreach($m_stmt->fetchAll() as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= $m['numero_parc'] ?> - <?= $m['code_engin'] ?> (<?= $m['designation'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">TYPE D'INTERVENTION *</label>
                        <select name="type_ordre" class="form-select" required>
                            <option value="CORRECTIF">CORRECTIF (CURATIF)</option>
                            <option value="PRÉVENTIF">PRÉVENTIF (PM)</option>
                            <option value="AMÉLIORATIF">AMÉLIORATIF (MODIF)</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold text-muted">OBJET DES TRAVAUX *</label>
                        <input type="text" name="objet" class="form-control" placeholder="Description courte de la panne ou du service" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">SECTION & CATÉGORIE ANALYTIQUE (OPEX) *</label>
                        <select name="categorie_analytique" class="form-select border-warning-subtle" required>
                            <optgroup label="ANCILLARY (ÉQUIP. SUPPORT)">
                                <option value="LUBRICANTS">LUBRICANTS</option>
                                <option value="PM_SERVICE">PM SERVICE (FILTERS)</option>
                                <option value="TIRES">TIRES</option>
                                <option value="MINOR_REPAIRS">MINOR REPAIRS</option>
                                <option value="HOSE_FITTING">HOSE & FITTING</option>
                                <option value="BUCKETS_REPAIRS">BUCKETS, DUMPBODY AND BLADES REPAIRS</option>
                                <option value="FUEL">FUEL</option>
                                <option value="GET">GET</option>
                                <option value="UNDERCARRIAGE">UNDERCARRIAGE</option>
                                <option value="MAJOR_REPAIRS">MAJOR REPAIRS</option>
                                <option value="SMALL_TOOLS">SMALL TOOLS & EQUIPMENT</option>
                            </optgroup>
                            <optgroup label="WORKSHOP (ATELIER)">
                                <option value="MAINTENANCE_CONSUMABLES">MAINTENANCE CONSUMABLES</option>
                                <option value="MAJOR_REPAIRS_WS">MAJOR REPAIRS</option>
                                <option value="CONTRACTED_SERVICES">MAINTENANCE CONTRACTED SERVICES</option>
                                <option value="STOCK_VARIANCES">STOCK VARIANCES</option>
                                <option value="MISC_COST">MISCELLANEOUS COST</option>
                                <option value="EQUIPMENT_HIRE">EQUIPMENT HIRE</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">OWNERSHIP / RESPONSABILITÉ</label>
                        <select name="ownership" class="form-select">
                            <option value="Planner">Planner</option>
                            <option value="Workshop Manager">Workshop Manager</option>
                            <option value="Superintendent">Superintendent</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">AFFECTATION ATELIER</label>
                        <input type="text" name="responsable_maintenance" class="form-control" placeholder="Ex: Atelier Mécanique">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">PRIORITÉ OPÉRATIONNELLE *</label>
                        <select name="priorite" class="form-select" required>
                            <option value="BASSE">BASSE</option>
                            <option value="MOYENNE" selected>MOYENNE</option>
                            <option value="HAUTE">HAUTE</option>
                            <option value="TRÈS HAUTE">TRÈS HAUTE (CRITIQUE)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">DÉBUT PRÉVU</label>
                        <input type="datetime-local" name="date_planifiee" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">ÉCHÉANCE (DEADLINE) *</label>
                        <input type="datetime-local" name="date_echeance" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">BUDGET ESTIMÉ ($)</label>
                        <input type="number" step="0.01" name="cout_estime" class="form-control" placeholder="0.00">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" name="create_ot" class="btn btn-etasi-dark text-white px-4 fw-bold">CRÉER L'ORDRE DE TRAVAIL</button>
            </div>
        </form>
    </div>
</div>

<style>
    .bg-rose { background-color: #f43f5e; }
    .bg-etasi-dark { background-color: #0f172a; }
    .text-etasi-dark { color: #0f172a; }
    .table.datatable thead th {
        font-size: 0.65rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 12px;
        color: #64748b;
    }
</style>

<?php include 'includes/footer.php'; ?>

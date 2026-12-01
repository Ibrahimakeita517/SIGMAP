<?php
session_start();
require_once 'config/db.php';
include 'includes/header.php';

$code = $_GET['code'] ?? '';

if (empty($code)) {
    echo "<div class='alert alert-danger'>Code circuit manquant.</div>";
    include 'includes/footer.php';
    exit;
}

// 1. Récupération des données du circuit depuis approval_workflows
$stmt = $pdo->prepare("SELECT * FROM approval_workflows WHERE code_circuit = ?");
$stmt->execute([$code]);
$workflow = $stmt->fetch();

if (!$workflow) {
    echo "<div class='alert alert-danger'>Circuit introuvable.</div>";
    include 'includes/footer.php';
    exit;
}

// 2. Récupération des étapes depuis approval_steps
$stmt = $pdo->prepare("SELECT * FROM approval_steps WHERE workflow_id = ? ORDER BY rang ASC");
$stmt->execute([$workflow['id']]);
$steps = $stmt->fetchAll();

// Traitement POST pour ajouter une étape
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_step') {
    $rang = $_POST['rang'];
    $libelle = $_POST['libelle_etape'];
    $role = $_POST['role_validateur'];
    $min = $_POST['montant_seuil_min'] ?: 0;
    $max = $_POST['montant_seuil_max'] ?: 0;
    $sla = $_POST['sla_heures'] ?: 24;
    $relance = $_POST['relance_heures'] ?: 12;
    $escalade = $_POST['escalade_role'] ?: '';

    $ins = $pdo->prepare("INSERT INTO approval_steps (workflow_id, rang, libelle_etape, role_validateur, montant_seuil_min, montant_seuil_max, sla_heures, relance_heures, escalade_role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->execute([$workflow['id'], $rang, $libelle, $role, $min, $max, $sla, $relance, $escalade]);
    header("Location: workflow_steps.php?code=" . urlencode($code));
    exit;
}
?>

<style>
    .wf-card { background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; padding: 20px; margin-bottom: 20px; }
    .section-title { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #1e293b; border-left: 3px solid #3b82f6; padding-left: 10px; margin-bottom: 15px; }
    .info-rule { background-color: #f0f7ff; border-radius: 6px; padding: 10px 15px; font-size: 0.75rem; border-left: 4px solid #3b82f6; }
    .table-steps { font-size: 0.8rem; }
    .table-steps thead th { background: #f8fafc; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 0.65rem; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="background-color: #d97706 !important;">ENTITÉ 6-2</span>
        <h5 class="mb-0 fw-bold">Étapes et niveaux de décision — <?= htmlspecialchars($workflow['code_circuit']) ?></h5>
    </div>
    <div class="text-muted small">
        Écran secondaire <b>APPROVAL_STEPS</b> <span class="ms-3">Plage de montant et SLA par étape</span>
    </div>
    <div>
        <button class="btn btn-sm btn-emerald text-white fw-bold px-3" data-bs-toggle="modal" data-bs-target="#modalAddStep">NOUVELLE ÉTAPE</button>
        <span class="badge bg-etasi-dark p-2 ms-2">AD</span>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="workflow_config.php" class="text-decoration-none text-muted">Accueil</a></li>
        <li class="breadcrumb-item"><a href="workflow_config.php" class="text-decoration-none text-muted">Workflow</a></li>
        <li class="breadcrumb-item active fw-bold text-dark"><?= htmlspecialchars($workflow['code_circuit']) ?></li>
        <li class="ms-auto text-muted"><i class="bi bi-search"></i> Rechercher...</li>
    </ol>
</nav>

<div class="wf-card shadow-sm">
    <div class="row g-4">
        <!-- Règle du circuit -->
        <div class="col-md-4">
            <div class="section-title">Règle du circuit</div>
            <div class="row g-3 small">
                <div class="col-6">
                    <label class="text-muted d-block">Code circuit *</label>
                    <span class="fw-bold"><?= htmlspecialchars($workflow['code_circuit']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block">Objet *</label>
                    <span class="fw-bold"><?= htmlspecialchars($workflow['objet_concerne']) ?></span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block">Montant mini *</label>
                    <span class="fw-bold"><?= number_format($workflow['montant_min'], 0, '.', ' ') ?> $</span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block">Montant maxi *</label>
                    <span class="fw-bold"><?= number_format($workflow['montant_max'], 0, '.', ' ') ?> $</span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block">Devise</label>
                    <span class="fw-bold">USD</span>
                </div>
                <div class="col-6">
                    <label class="text-muted d-block">Statut</label>
                    <span class="badge bg-success-subtle text-success border border-success px-2 rounded-pill"><?= htmlspecialchars($workflow['statut']) ?></span>
                </div>
            </div>

            <div class="info-rule mt-4">
                <i class="bi bi-info-circle-fill me-2"></i>
                <strong>Règle du premier votant :</strong> si les deux étapes visent le même valideur, une seule signature suffit.
            </div>
        </div>

        <!-- Étapes -->
        <div class="col-md-8">
            <div class="section-title" style="border-left-color: #f59e0b;">Étapes</div>
            <div class="table-responsive">
                <table class="table table-hover table-steps align-middle">
                    <thead>
                        <tr>
                            <th>Rang</th>
                            <th>Valideur / Libellé</th>
                            <th>Plage</th>
                            <th>SLA</th>
                            <th>Relance</th>
                            <th>Escalade</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($steps)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted small">Aucune étape définie pour ce circuit.</td></tr>
                        <?php else: ?>
                            <?php foreach ($steps as $step): ?>
                            <tr>
                                <td class="fw-bold"><?= $step['rang'] ?></td>
                                <td>
                                    <div class="fw-bold text-primary"><?= htmlspecialchars($step['role_validateur']) ?></div>
                                    <div class="text-muted" style="font-size: 0.65rem;"><?= htmlspecialchars($step['libelle_etape']) ?></div>
                                </td>
                                <td><?= number_format($step['montant_seuil_min'], 0) ?> — <?= number_format($step['montant_seuil_max'], 0) ?> $</td>
                                <td><?= $step['sla_heures'] ?> h</td>
                                <td><?= $step['relance_heures'] ?> h</td>
                                <td class="text-muted"><?= htmlspecialchars($step['escalade_role']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted mt-2">Chaque étape est une ligne : rang, valideur, plage de montant, délai et règles de relance.</div>
        </div>
    </div>
</div>

<!-- Modal Ajouter Étape -->
<div class="modal fade" id="modalAddStep" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add_step">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold">AJOUTER UNE ÉTAPE AU CIRCUIT</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-4">
                        <label class="form-label small fw-bold">RANG *</label>
                        <input type="number" name="rang" class="form-control" placeholder="10" required>
                    </div>
                    <div class="col-8">
                        <label class="form-label small fw-bold">RÔLE VALIDEUR *</label>
                        <select name="role_validateur" class="form-select" required>
                            <option value="Chef de département">Chef de département</option>
                            <option value="Responsable maintenance">Responsable maintenance</option>
                            <option value="Contrôle de gestion">Contrôle de gestion</option>
                            <option value="Direction technique">Direction technique</option>
                            <option value="Direction financière">Direction financière</option>
                            <option value="Gérant">Gérant</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">LIBELLÉ DE L'ÉTAPE</label>
                        <input type="text" name="libelle_etape" class="form-control" placeholder="Ex: Vérification technique">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">MIN ($)</label>
                        <input type="number" name="montant_seuil_min" class="form-control" value="0">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">MAX ($)</label>
                        <input type="number" name="montant_seuil_max" class="form-control" value="0">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold">SLA (H)</label>
                        <input type="number" name="sla_heures" class="form-control" value="48">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold">RELANCE (H)</label>
                        <input type="number" name="relance_heures" class="form-control" value="24">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold">ESCALADE</label>
                        <input type="text" name="escalade_role" class="form-control" placeholder="Rôle">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ANNULER</button>
                <button type="submit" class="btn btn-emerald text-white fw-bold">ENREGISTRER L'ÉTAPE</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

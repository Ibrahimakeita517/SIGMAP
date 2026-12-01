<?php
session_start();
require_once 'config/db.php';
include 'includes/header.php';

$admin_id = $_SESSION['user_id'];

// Traitement de la création
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_workflow'])) {
    $stmt = $pdo->prepare("INSERT INTO approval_workflows (admin_id, code_circuit, objet_concerne, montant_min, montant_max, sla_heures, statut) VALUES (?, ?, ?, ?, ?, ?, 'BROUILLON')");
    $stmt->execute([$admin_id, $_POST['code_circuit'], $_POST['objet_concerne'], $_POST['montant_min'], $_POST['montant_max'], $_POST['sla_heures']]);
    header("Location: workflow_config.php?success=1");
    exit;
}

// Récupération réelle
$stmt = $pdo->prepare("SELECT w.*, (SELECT COUNT(*) FROM approval_steps s WHERE s.workflow_id = w.id) as etapes FROM approval_workflows w WHERE admin_id = ? ORDER BY code_circuit ASC");
$stmt->execute([$admin_id]);
$workflows = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="background-color: #d97706 !important;">ENTITÉ 6-1</span>
        <h5 class="mb-0 fw-bold">Paramétrage des circuits — vue d'ensemble</h5>
    </div>
    <div class="text-muted small">
        Écran secondaire — vue d'ensemble <b>APPROVAL_WORKFLOWS</b> <span class="ms-3">Trois circuits actifs</span>
    </div>
    <div>
        <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="collapse" data-bs-target="#filterPanel"><i class="bi bi-filter"></i> Filtre</button>
        <button class="btn btn-sm btn-etasi-dark px-3" style="background-color: #0f172a;" data-bs-toggle="modal" data-bs-target="#modalNewWorkflow">+ Nouveau circuit</button>
        <span class="badge bg-etasi-dark p-2 ms-2">AD</span>
    </div>
</div>

<div class="collapse mb-4" id="filterPanel">
    <div class="card card-body shadow-sm border-0">
        <form class="row g-3" method="GET">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Objet</label>
                <select name="objet" class="form-select form-select-sm">
                    <option value="">Tous</option>
                    <option value="Demande d'achat">Demande d'achat</option>
                    <option value="Bon de commande">Bon de commande</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-sm btn-primary">Appliquer</button>
            </div>
        </form>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
        <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Workflow</a></li>
        <li class="breadcrumb-item active fw-bold text-dark">Paramétrage des circuits</li>
        <li class="ms-auto">
            <div class="input-group input-group-sm" style="width: 250px;">
                <input type="text" class="form-control border-end-0" placeholder="Rechercher...">
                <span class="input-group-text bg-white border-start-0"><i class="bi bi-search text-muted"></i></span>
            </div>
        </li>
    </ol>
</nav>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.8rem;">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">Circuit</th>
                        <th class="py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">Objet concerné</th>
                        <th class="py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">Plage de montant</th>
                        <th class="py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">Nombre d'étapes</th>
                        <th class="py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">SLA</th>
                        <th class="py-3" style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;">Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workflows as $wf): ?>
                    <tr onclick="window.location='workflow_steps.php?code=<?= urlencode($wf['code_circuit']) ?>'" style="cursor: pointer;">
                        <td class="ps-3 fw-bold text-primary"><?= htmlspecialchars($wf['code_circuit'] ?? '') ?></td>
                        <td><?= htmlspecialchars($wf['objet_concerne'] ?? '') ?></td>
                        <td><?= number_format($wf['montant_min'], 0) ?> — <?= number_format($wf['montant_max'], 0) ?> $</td>
                        <td><?= $wf['etapes'] ?></td>
                        <td><?= $wf['sla_heures'] ?> h</td>
                        <td>
                            <?php if ($wf['statut'] == 'ACTIF'): ?>
                                <span class="badge bg-success-subtle text-success border border-success px-3 rounded-pill" style="font-size: 0.65rem;">Actif</span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning border border-warning px-3 rounded-pill" style="font-size: 0.65rem;">Brouillon</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer bg-white border-0 py-3">
        <div class="small text-muted">5 circuits - 4 actifs. Prêts à confirmer en lecture.</div>
    </div>
</div>

<!-- Modal Nouveau Circuit -->
<div class="modal fade" id="modalNewWorkflow" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Nouveau Circuit de Validation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Code Circuit</label>
                        <input type="text" name="code_circuit" class="form-control" placeholder="ex: WF-DA-04" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Objet Concerné</label>
                        <select name="objet_concerne" class="form-select" required>
                            <option value="Demande d'achat">Demande d'achat (DA)</option>
                            <option value="Bon de commande">Bon de commande (BC)</option>
                            <option value="Facture">Facture</option>
                        </select>
                    </div>
                    <div class="row mb-3">
                        <div class="col">
                            <label class="form-label small fw-bold">Montant Min ($)</label>
                            <input type="number" name="montant_min" class="form-control" value="0" required>
                        </div>
                        <div class="col">
                            <label class="form-label small fw-bold">Montant Max ($)</label>
                            <input type="number" name="montant_max" class="form-control" value="1000" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">SLA (Heures)</label>
                        <input type="number" name="sla_heures" class="form-control" value="24" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-toggle="modal">Annuler</button>
                    <button type="submit" name="create_workflow" class="btn btn-etasi-dark text-white">Créer le circuit</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
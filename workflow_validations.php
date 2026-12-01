<?php
session_start();
require_once 'config/db.php';
include 'includes/header.php';

$admin_id = $_SESSION['user_id'];

// Récupération des instances en attente pour l'utilisateur
$id_filter = $_GET['id'] ?? null;
$type_filter = $_GET['type'] ?? '';

$sql = "
    SELECT ai.*, aw.code_circuit, aw.objet_concerne,
           COALESCE(da.objet, bc.objet) as objet_doc,
           COALESCE(da.montant_total_ht, bc.montant_total_ht) as montant_doc,
           COALESCE(da.numero_da, bc.numero_bc) as numero_doc,
           da.fournisseur as fournisseur_da,
           bc.fournisseur as fournisseur_bc
    FROM approval_instances ai
    JOIN approval_workflows aw ON ai.workflow_id = aw.id
    LEFT JOIN purchase_orders da ON ai.document_type = 'DA' AND ai.document_id = da.id
    LEFT JOIN purchase_orders bc ON ai.document_type = 'BC' AND ai.document_id = bc.id
    WHERE ai.statut_actuel = 'EN_ATTENTE'
    AND aw.admin_id = ?
";

if ($type_filter) {
    $sql .= " AND ai.document_type = " . $pdo->quote($type_filter);
}

$stmt = $pdo->prepare($sql);
$stmt->execute([$admin_id]);
$validations = $stmt->fetchAll();

$selected = null;
if ($id_filter) {
    foreach ($validations as $v) {
        if ($v['id'] == $id_filter) {
            $selected = $v;
            break;
        }
    }
}
if (!$selected && !empty($validations)) {
    $selected = $validations[0];
}

// Comptage pour les stats
$count_urgent = 0;
foreach($validations as $v) {
    if ((strtotime('now') - strtotime($v['date_creation'])) > 86400) $count_urgent++;
}
?>

<style>
    .stat-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; background: #fff; }
    .stat-card .value { font-size: 1.5rem; font-weight: 800; display: block; }
    .stat-card .label { font-size: 0.65rem; font-weight: 700; text-transform: uppercase; color: #64748b; }

    .master-detail-container { display: flex; gap: 20px; height: calc(100vh - 300px); min-height: 500px; }
    .master-list { width: 40%; overflow-y: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
    .detail-view { width: 60%; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 25px; overflow-y: auto; }

    .list-item { padding: 15px; border-bottom: 1px solid #f1f5f9; cursor: pointer; transition: background 0.2s; }
    .list-item:hover { background: #f8fafc; }
    .list-item.active { background: #f1f5f9; border-left: 4px solid #1e293b; }

    .budget-tag { background: #f0fdf4; color: #16a34a; padding: 4px 10px; border-radius: 4px; font-weight: 600; font-size: 0.75rem; }
    .btn-approve { background-color: #0f172a; color: #fff; font-weight: 700; border-radius: 6px; padding: 10px 25px; }
    .btn-reject { background-color: #fff; color: #0f172a; border: 1px solid #e2e8f0; font-weight: 700; border-radius: 6px; padding: 10px 20px; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="background-color: #d97706 !important;">ENTITÉ 6-3</span>
        <h5 class="mb-0 fw-bold">Mes validations — boîte de réception</h5>
    </div>
    <div class="text-muted small">
        Écran secondaire - Master Detail <b>APPROVAL_INSTANCES</b> <span class="ms-3">Décision en un clic</span>
    </div>
    <div>
        <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="collapse" data-bs-target="#filterPanel"><i class="bi bi-filter"></i> Filtre</button>
        <span class="badge bg-etasi-dark p-2 ms-2">AD</span>
    </div>
</div>

<div class="collapse mb-4" id="filterPanel">
    <div class="card card-body shadow-sm border-0">
        <form class="row g-3" method="GET">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Type de Document</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Tous</option>
                    <option value="DA">Demande d'achat</option>
                    <option value="BC">Bon de commande</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-sm btn-primary">Filtrer</button>
            </div>
        </form>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
        <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Workflow</a></li>
        <li class="breadcrumb-item active fw-bold text-dark">Mes validations</li>
        <li class="ms-auto">
            <div class="input-group input-group-sm" style="width: 250px;">
                <input type="text" class="form-control border-end-0" placeholder="Rechercher...">
                <span class="input-group-text bg-white border-start-0"><i class="bi bi-search text-muted"></i></span>
            </div>
        </li>
    </ol>
</nav>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card shadow-sm">
            <span class="label">EN ATTENTE</span>
            <span class="value"><?= count($validations) ?></span>
            <span class="small text-muted">dont <?= $count_urgent ?> urgente(s)</span>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card shadow-sm">
            <span class="label">PROCHE DE L'ÉCHÉANCE</span>
            <span class="value">2</span>
            <span class="small text-muted">moins de 8 h</span>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card shadow-sm">
            <span class="label">DÉLAI MOYEN DE DÉCISION</span>
            <span class="value">11 <small class="fw-normal text-muted">h.</small></span>
            <span class="small text-muted">objectif 24 h</span>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card shadow-sm">
            <span class="label text-danger">EN RETARD</span>
            <span class="value text-danger">0</span>
            <span class="small text-muted">sur les 30 derniers jours</span>
        </div>
    </div>
</div>

<div class="master-detail-container">
    <!-- MASTER LIST -->
    <div class="master-list shadow-sm">
        <div class="p-3 bg-light border-bottom fw-bold text-uppercase small text-muted">Documents à valider</div>
        <?php if(empty($validations)): ?>
            <div class="p-4 text-center text-muted small">Aucun document en attente.</div>
        <?php endif; ?>
        <?php foreach ($validations as $v): ?>
        <div class="list-item <?= ($selected && $v['id'] == $selected['id']) ? 'active' : '' ?>" onclick="window.location='workflow_validations.php?id=<?= $v['id'] ?>'">
            <div class="d-flex justify-content-between align-items-start mb-1">
                <span class="fw-bold text-primary"><?= htmlspecialchars($v['numero_doc']) ?></span>
                <span class="fw-bold"><?= number_format($v['montant_doc'], 2) ?> $</span>
            </div>
            <div class="small fw-semibold mb-1"><?= htmlspecialchars($v['objet_doc']) ?></div>
            <div class="d-flex justify-content-between align-items-center small text-muted">
                <span>Reçu le <?= date('d/11', strtotime($v['date_creation'])) ?></span>
                <span><?= $v['document_type'] ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- DETAIL VIEW -->
    <div class="detail-view shadow-sm">
        <?php if($selected): ?>
        <div class="d-flex justify-content-between align-items-start mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h4 class="mb-0 fw-bold"><?= $selected['numero_doc'] ?> — <?= $selected['objet_concerne'] ?></h4>
                </div>
                <div class="text-muted small"><?= htmlspecialchars($selected['objet_doc']) ?></div>
            </div>
            <div class="text-end">
                <div class="text-muted small mb-1">Montant</div>
                <div class="h4 fw-extrabold mb-0"><?= number_format($selected['montant_doc'], 2) ?> $</div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-6 border-end">
                <div class="small text-muted mb-1">Fournisseur</div>
                <div class="fw-bold"><?= htmlspecialchars($selected['fournisseur_da'] ?: $selected['fournisseur_bc']) ?></div>
            </div>
        </div>

        <div class="d-flex justify-content-center gap-3 pt-4 border-top">
            <form method="POST" action="workflow_action.php" class="d-flex gap-2">
                <input type="hidden" name="instance_id" value="<?= $selected['id'] ?>">
                <button type="submit" name="action" value="APPROUVÉ" class="btn btn-approve">Approuver</button>
                <button type="button" class="btn btn-reject" data-bs-toggle="modal" data-bs-target="#modalReject">Rejeter avec motif</button>
            </form>
        </div>

        <!-- Modal Rejet -->
        <div class="modal fade" id="modalReject" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="workflow_action.php" class="modal-content">
                    <input type="hidden" name="instance_id" value="<?= $selected['id'] ?>">
                    <input type="hidden" name="action" value="REJETÉ">
                    <div class="modal-header bg-danger text-white border-0">
                        <h6 class="modal-title fw-bold text-uppercase">Motif du rejet</h6>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <label class="form-label small fw-bold">POURQUOI REJETER CE DOCUMENT ?</label>
                        <textarea name="commentaire" class="form-control" rows="4" placeholder="Ex: Prix trop élevé, fournisseur non référencé..." required></textarea>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">ANNULER</button>
                        <button type="submit" class="btn btn-danger fw-bold">CONFIRMER LE REJET</button>
                    </div>
                </form>
            </div>
        </div>
        <?php else: ?>
            <div class="h-100 d-flex align-items-center justify-content-center text-muted">
                Sélectionnez un document pour voir les détails
            </div>
        <?php endif; ?>
    </div>
</div>
        <div class="text-center mt-3 text-muted" style="font-size: 0.65rem;">
            Un rejet exige un motif. Une approbation est immédiate et journalisée.
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
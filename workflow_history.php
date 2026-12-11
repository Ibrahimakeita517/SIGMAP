<?php
session_start();
require_once 'config/db.php';
include 'includes/header.php';

$admin_id = $_SESSION['user_id'];
$doc_id = $_GET['doc_id'] ?? null;

// Données réelles
$audit = null;
$decisions = [];
$chronologie = [];

if ($doc_id) {
    $stmt = $pdo->prepare("
        SELECT ai.*, aw.code_circuit, aw.objet_concerne,
               COALESCE(da.numero_da, bc.numero_bc) as numero_doc,
               COALESCE(da.montant_total_ht, bc.montant_total_ht) as montant_doc
        FROM approval_instances ai
        JOIN approval_workflows aw ON ai.workflow_id = aw.id
        LEFT JOIN purchase_orders da ON ai.document_type = 'DA' AND ai.document_id = da.id
        LEFT JOIN purchase_orders bc ON ai.document_type = 'BC' AND ai.document_id = bc.id
        WHERE ai.id = ?
    ");
    $stmt->execute([$doc_id]);
    $audit = $stmt->fetch();

    if ($audit) {
        $stmt = $pdo->prepare("
            SELECT ah.*, u.nom_complet as valideur
            FROM approval_history ah
            JOIN utilisateurs u ON ah.validateur_id = u.id
            WHERE ah.instance_id = ?
            ORDER BY ah.date_action ASC
        ");
        $stmt->execute([$doc_id]);
        $decisions = $stmt->fetchAll();
    }
}
?>

<style>
    .audit-card { background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; padding: 25px; margin-bottom: 25px; }
    .section-title { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #1e293b; border-left: 3px solid #f59e0b; padding-left: 10px; margin-bottom: 20px; }

    .timeline-audit { position: relative; padding-left: 35px; border-left: 2px solid #e2e8f0; margin-left: 10px; }
    .timeline-audit-item { position: relative; margin-bottom: 25px; }
    .timeline-audit-item::before {
        content: ''; position: absolute; left: -42px; top: 0; width: 14px; height: 14px;
        border-radius: 50%; background: #d4a72c; border: 3px solid #fff; box-shadow: 0 0 0 2px #d4a72c;
    }
    .timeline-audit-item.success::before { background: #b8871c; box-shadow: 0 0 0 2px #b8871c; }

    .info-box-audit { background-color: #f0f7ff; border-radius: 8px; padding: 15px; border-left: 4px solid #3b82f6; font-size: 0.8rem; }

    .badge-approuve { background-color: #fef3c7; color: #78350f; border: 1px solid #fcd34d; font-size: 0.65rem; padding: 4px 12px; border-radius: 4px; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="background-color: #d97706 !important;">ENTITÉ 6-4</span>
        <h5 class="mb-0 fw-bold">Historique des décisions — piste d'audit</h5>
    </div>
    <div class="text-muted small">
        Écran secondaire - traçabilité <b>APPROVAL_HISTORY</b> <span class="ms-3">Filtre et export</span>
    </div>
    <div>
        <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="collapse" data-bs-target="#filterPanel"><i class="bi bi-filter"></i> Filtre</button>
        <a href="export.php?type=workflow_history&id=<?= $doc_id ?>" class="btn btn-sm btn-etasi-dark px-3" style="background-color: #1e293b;">Exporter pour audit</a>
        <span class="badge bg-etasi-dark p-2 ms-2">AD</span>
    </div>
</div>

<div class="collapse mb-4" id="filterPanel">
    <div class="card card-body shadow-sm border-0">
        <form class="row g-3" method="GET">
            <div class="col-md-4">
                <label class="form-label small fw-bold">ID Instance</label>
                <input type="text" name="doc_id" class="form-control form-control-sm" value="<?= htmlspecialchars($doc_id ?? '') ?>">
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-sm btn-primary">Rechercher</button>
            </div>
        </form>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
        <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Workflow</a></li>
        <li class="breadcrumb-item active fw-bold text-dark">Historique des décisions</li>
        <li class="ms-auto">
            <div class="input-group input-group-sm" style="width: 250px;">
                <input type="text" class="form-control border-end-0" placeholder="Rechercher...">
                <span class="input-group-text bg-white border-start-0"><i class="bi bi-search text-muted"></i></span>
            </div>
        </li>
    </ol>
</nav>

<div class="audit-card shadow-sm">
    <?php if ($audit): ?>
    <div class="row g-5">
        <!-- Infos Document -->
        <div class="col-md-5 border-end">
            <div class="section-title">Document Audité</div>
            <div class="row g-4 mb-5">
                <div class="col-6">
                    <div class="text-muted small mb-1">Document</div>
                    <div class="fw-extrabold h5 mb-0 text-primary"><?= htmlspecialchars($audit['numero_doc']) ?></div>
                </div>
                <div class="col-6 text-end">
                    <div class="text-muted small mb-1">Montant</div>
                    <div class="fw-extrabold h5 mb-0"><?= number_format($audit['montant_doc'], 2) ?> $</div>
                </div>
                <div class="col-6">
                    <div class="text-muted small mb-1">Circuit appliqué</div>
                    <div class="fw-bold"><?= htmlspecialchars($audit['code_circuit']) ?></div>
                </div>
                <div class="col-6 text-end">
                    <div class="text-muted small mb-1">Résultat</div>
                    <span class="badge bg-success-subtle text-success border border-success px-3"><?= $audit['statut_actuel'] ?></span>
                </div>
            </div>

            <div class="section-title">Décisions</div>
            <table class="table table-sm table-hover align-middle" style="font-size: 0.75rem;">
                <thead>
                    <tr class="text-muted">
                        <th>DATE</th>
                        <th>VALIDEUR</th>
                        <th>DÉCISION</th>
                        <th>NOTE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($decisions as $d): ?>
                    <tr>
                        <td class="text-muted"><?= date('d/m H:i', strtotime($d['date_action'])) ?></td>
                        <td class="fw-bold"><?= htmlspecialchars($d['valideur']) ?></td>
                        <td><span class="badge-approuve"><?= $d['decision'] ?></span></td>
                        <td class="text-muted italic"><?= htmlspecialchars($d['commentaire'] ?? '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="col-md-7">
             <div class="section-title" style="border-left-color: #d4a72c;">Statut du Workflow</div>
             <div class="p-3 bg-light rounded small">
                 Étape actuelle : <strong><?= $audit['etape_actuelle'] ?></strong><br>
                 Date de lancement : <?= date('d/m/Y H:i', strtotime($audit['date_creation'])) ?>
             </div>
        </div>
    </div>
    <?php else: ?>
        <div class="text-center p-5 text-muted">Veuillez rechercher un document via son ID pour voir l'historique d'audit.</div>
    <?php endif; ?>
</div>

<div class="row mt-4">
    <div class="col-md-6">
        <div class="card bg-dark text-white p-3 border-0 shadow">
            <div class="small fw-bold text-uppercase opacity-50 mb-2">Points de conception</div>
            <div class="small mb-1"><b class="text-warning">Frise et tableau —</b> La frise raconte, le tableau prouve. L'auditeur a besoin des deux.</div>
            <div class="small mb-1"><b class="text-warning">Contrôle de conformité —</b> Le système compare le circuit réellement suivi au circuit théorique.</div>
            <div class="small"><b class="text-warning">Export —</b> Un export horodaté est plus convaincant qu'une capture d'écran lors d'un audit.</div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
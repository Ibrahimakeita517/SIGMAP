<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$page_title = "Suivi des Engagements";

// Récupération de l'isolation SQL
$isolation = get_isolation_sql('po');

// Récupération des données réelles depuis la base de données
$stmt = $pdo->prepare("
    SELECT
        po.*,
        l.nom_location,
        COALESCE(po.numero_bc, po.numero_da) as ref_doc
    FROM purchase_orders po
    LEFT JOIN locations l ON po.location_id = l.id
    WHERE $isolation
    ORDER BY po.date_creation DESC
");
$stmt->execute();
$db_engagements = $stmt->fetchAll();

$total_engage = 0;
$total_consomme = 0;

$engagements = [];
foreach ($db_engagements as $row) {
    $montant = (float)$row['montant_total_ht'];
    $is_consomme = ($row['statut'] === 'LIVRÉ');
    $is_engage = ($row['statut'] === 'COMMANDÉ');

    if ($is_engage) $total_engage += $montant;
    if ($is_consomme) $total_consomme += $montant;

    $statut_text = str_replace('_', ' ', $row['statut']);
    $statut_color = 'secondary';
    switch($row['statut']) {
        case 'EN_ATTENTE': $statut_color = 'gold'; break;
        case 'APPROUVÉ': $statut_color = 'emerald'; break;
        case 'COMMANDÉ': $statut_color = 'primary'; break;
        case 'LIVRÉ': $statut_color = 'emerald'; break;
        case 'ANNULÉ': $statut_color = 'rose'; break;
    }

    $engagements[] = [
        'document' => $row['ref_doc'],
        'objet' => $row['objet'],
        'poste' => 'À définir', // Pourrait être lié à une colonne 'poste' si elle existait
        'montant' => $montant,
        'statut' => $statut_text,
        'statut_color' => $statut_color,
        'date' => date('d/m', strtotime($row['date_creation'])),
        'echeance' => '-',
        'consomme' => $is_consomme ? $montant : 0
    ];
}

// Fallback demo data if empty
if (empty($engagements)) {
    // ... (keep the previous demo data logic if needed, or just let it be empty)
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.7rem; letter-spacing: 1px;">DOMAINE 4 — FINANCE</h6>
        <h1 class="h3 mb-0 fw-800">Engagements budgétaires — suivi</h1>
        <p class="text-muted small mb-0">Suivi détaillé des engagements par document (DA/BC) et imputation par poste.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar3"></i> Période</button>
        <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Exporter</button>
        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 30px; height: 30px; font-size: 0.7rem;">FD</div>
    </div>
</div>

<!-- Header Info Bar -->
<div class="card border-0 shadow-sm mb-4" style="background: #f8fafc; border-left: 4px solid var(--etasi-gold) !important;">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <span class="badge bg-warning text-dark me-2">ENTITÉ 4-2</span>
                <span class="fw-bold text-dark">Engagements budgétaires — suivi</span>
            </div>
            <div class="small text-muted">
                Écran secondaire • <b>BUDGET_COMMITMENTS</b> • Détail par document
            </div>
        </div>
    </div>
</div>

<!-- Tabs Navigation -->
<ul class="nav nav-tabs border-0 mb-4" style="gap: 20px;">
    <li class="nav-item">
        <a class="nav-link fw-bold border-0 text-muted px-0 py-2" href="budgets.php">
            <i class="bi bi-pie-chart-fill me-2"></i>SITUATION BUDGÉTAIRE
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link active fw-bold border-0 border-bottom border-primary border-3 px-0 py-2" href="engagements.php" style="color: var(--etasi-dark);">
            <i class="bi bi-list-check me-2"></i>DÉTAIL DES ENGAGEMENTS
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-bold border-0 text-muted px-0 py-2" href="depenses_reelles.php">
            <i class="bi bi-truck me-2"></i>ANALYSE PAR MACHINE
        </a>
    </li>
</ul>

<div class="card border-0 shadow-sm overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="ps-4 py-3 text-muted small text-uppercase fw-bold">DOCUMENT</th>
                    <th class="py-3 text-muted small text-uppercase fw-bold">OBJET</th>
                    <th class="py-3 text-muted small text-uppercase fw-bold">POSTE</th>
                    <th class="text-end py-3 text-muted small text-uppercase fw-bold">MONTANT</th>
                    <th class="py-3 text-muted small text-uppercase fw-bold">STATUT APPROBATION</th>
                    <th class="text-center py-3 text-muted small text-uppercase fw-bold">DATE</th>
                    <th class="text-center py-3 text-muted small text-uppercase fw-bold">ÉCHÉANCE</th>
                    <th class="text-end pe-4 py-3 text-muted small text-uppercase fw-bold">CONSOMMÉ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($engagements as $e): ?>
                <tr>
                    <td class="ps-4 fw-bold text-dark"><?= $e['document'] ?></td>
                    <td><?= $e['objet'] ?></td>
                    <td class="text-muted fw-medium"><?= $e['poste'] ?></td>
                    <td class="text-end fw-bold"><?= number_format($e['montant'], 0, '.', ' ') ?> $</td>
                    <td>
                        <span class="badge rounded-pill bg-<?= $e['statut_color'] ?>-subtle text-<?= $e['statut_color'] ?> border border-<?= $e['statut_color'] ?>-subtle px-3" style="font-size: 0.7rem;">
                            <?= $e['statut'] ?>
                        </span>
                    </td>
                    <td class="text-center text-muted"><?= $e['date'] ?></td>
                    <td class="text-center text-muted"><?= $e['echeance'] ?></td>
                    <td class="text-end pe-4 fw-bold"><?= number_format($e['consomme'], 0, '.', ' ') ?> $</td>
                </tr>
                <?php endforeach; ?>

                <tr class="table-light fw-bold" style="border-top: 2px solid #e2e8f0;">
                    <td colspan="3" class="ps-4 py-3 text-end">Total engagé ouvert</td>
                    <td class="text-end py-3"><?= number_format($total_engage, 0, '.', ' ') ?> $</td>
                    <td colspan="3"></td>
                    <td class="text-end pe-4 py-3"><?= number_format($total_consomme, 0, '.', ' ') ?> $</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4 ps-2">
    <p class="text-muted small">
        <i class="bi bi-info-circle me-1"></i> Un engagement reste ouvert jusqu'à réception et facture. &nbsp;&nbsp;
        <i class="bi bi-cursor-fill me-1 small"></i> Cliquer un document ouvre son circuit d'approbation.
    </p>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .table thead th {
        font-size: 0.65rem;
        letter-spacing: 0.5px;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .table tbody td {
        font-size: 0.8rem;
        padding-top: 12px;
        padding-bottom: 12px;
    }
    .bg-gold-subtle { background-color: rgba(245, 158, 11, 0.1) !important; }
    .text-gold { color: #d97706 !important; }
    .border-gold-subtle { border-color: rgba(245, 158, 11, 0.2) !important; }

    .bg-emerald-subtle { background-color: rgba(16, 185, 129, 0.1) !important; }
    .text-emerald { color: #059669 !important; }
    .border-emerald-subtle { border-color: rgba(16, 185, 129, 0.2) !important; }

    .bg-rose-subtle { background-color: rgba(244, 63, 94, 0.1) !important; }
    .text-rose { color: #e11d48 !important; }
    .border-rose-subtle { border-color: rgba(244, 63, 94, 0.2) !important; }
</style>

<?php include 'includes/footer.php'; ?>

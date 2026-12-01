<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_achats');

$fournisseurId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$fournisseur = null;
$supplierOrders = [];
$supplierOrderMetrics = ['total' => 0, 'delivered' => 0, 'with_order_number' => 0];
$supplierTotalsByCurrency = [];

if (is_int($fournisseurId) && $fournisseurId > 0) {
    $supplierStmt = $pdo->prepare(
        "SELECT * FROM fournisseurs WHERE id = ? AND " . get_isolation_sql() . " LIMIT 1"
    );
    $supplierStmt->execute([$fournisseurId]);
    $fournisseur = $supplierStmt->fetch();
}

if ($fournisseur) {
    $supplierOrderCondition = "
        " . get_isolation_sql('po') . "
        AND (
            LOWER(TRIM(po.fournisseur)) = LOWER(TRIM(?))
            OR (COALESCE(?, '') <> '' AND LOWER(TRIM(po.fournisseur)) = LOWER(TRIM(?)))
        )
    ";
    $supplierIdentity = [
        $fournisseur['nom'],
        $fournisseur['code_fournisseur'] ?? '',
        $fournisseur['code_fournisseur'] ?? '',
    ];

    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN po.statut = 'LIVRÉ' THEN 1 ELSE 0 END) AS delivered,
            SUM(CASE WHEN COALESCE(po.numero_bc, '') <> '' THEN 1 ELSE 0 END) AS with_order_number
        FROM purchase_orders po
        WHERE $supplierOrderCondition
    ");
    $stmt->execute($supplierIdentity);
    $supplierOrderMetrics = $stmt->fetch() ?: $supplierOrderMetrics;

    $stmt = $pdo->prepare("
        SELECT po.devise, SUM(po.montant_total_ht) AS total
        FROM purchase_orders po
        WHERE $supplierOrderCondition
          AND po.statut NOT IN ('BROUILLON', 'ANNULÉ')
        GROUP BY po.devise
        ORDER BY po.devise
    ");
    $stmt->execute($supplierIdentity);
    $supplierTotalsByCurrency = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT po.numero_da, po.numero_bc, po.objet, po.montant_total_ht,
               po.devise, po.statut, po.date_creation
        FROM purchase_orders po
        WHERE $supplierOrderCondition
        ORDER BY po.date_creation DESC
        LIMIT 20
    ");
    $stmt->execute($supplierIdentity);
    $supplierOrders = $stmt->fetchAll();
} else {
    http_response_code($fournisseurId ? 404 : 400);
}

require_once 'includes/header.php';
?>

<div class="px-4 py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <small class="text-emerald fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 5 — ACHATS</small>
            <h2 class="fw-bold text-etasi-dark mb-1 mt-1" style="font-size: 1.8rem;">Suivi fournisseur</h2>
            <p class="text-muted small mb-0">Commandes, cotations, factures et paiements disponibles.</p>
        </div>
        <a href="fournisseurs.php" class="btn btn-sm btn-light border fw-bold">
            <i class="bi bi-arrow-left me-1"></i>Retour aux fournisseurs
        </a>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <?php if ($fournisseur): ?>
                <div>
                    <small class="text-muted text-uppercase">Fournisseur <?= htmlspecialchars($fournisseur['code_fournisseur'] ?: '—') ?></small>
                    <h4 class="fw-bold text-etasi-dark mb-2"><?= htmlspecialchars($fournisseur['nom']) ?></h4>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge rounded-pill bg-<?= $fournisseur['statut'] === 'ACTIF' ? 'success' : 'secondary' ?>-subtle text-<?= $fournisseur['statut'] === 'ACTIF' ? 'success' : 'secondary' ?>">
                            <?= htmlspecialchars($fournisseur['statut']) ?>
                        </span>
                        <?php if (!empty($fournisseur['contact_nom'])): ?>
                            <span class="badge rounded-pill bg-light text-dark border"><?= htmlspecialchars($fournisseur['contact_nom']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="text-md-end small text-muted">
                    <?php if (!empty($fournisseur['email'])): ?>
                        <div><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($fournisseur['email']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($fournisseur['telephone'])): ?>
                        <div><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($fournisseur['telephone']) ?></div>
                    <?php endif; ?>
                    <?php if (empty($fournisseur['email']) && empty($fournisseur['telephone'])): ?>
                        <div>Coordonnées non renseignées</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div>
                    <h4 class="fw-bold text-etasi-dark mb-1">Fournisseur introuvable</h4>
                    <p class="text-muted small mb-0">Le fournisseur demandé n’existe pas ou vous n’avez pas accès à sa fiche.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($fournisseur): ?>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-bold">Commandes enregistrées</small>
                    <div class="fs-4 fw-bold text-etasi-dark"><?= (int)$supplierOrderMetrics['total'] ?></div>
                    <small class="text-muted">Demandes et bons liés à ce fournisseur</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-bold">Commandes livrées</small>
                    <div class="fs-4 fw-bold text-success"><?= (int)$supplierOrderMetrics['delivered'] ?></div>
                    <small class="text-muted">Statut de livraison enregistré</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-bold">Montants commandés</small>
                    <?php if (empty($supplierTotalsByCurrency)): ?>
                        <div class="fs-5 fw-bold text-etasi-dark">—</div>
                        <small class="text-muted">Aucun montant de commande à afficher</small>
                    <?php else: ?>
                        <?php foreach ($supplierTotalsByCurrency as $total): ?>
                            <div class="fw-bold text-etasi-dark">
                                <?= number_format((float)$total['total'], 2, ',', ' ') ?>
                                <?= htmlspecialchars($total['devise'] ?: 'USD') ?>
                            </div>
                        <?php endforeach; ?>
                        <small class="text-muted">Hors brouillons et commandes annulées</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold text-etasi-dark text-uppercase mb-3">Commandes et rapprochement disponible</h6>
                    <?php if (empty($supplierOrders)): ?>
                        <div class="alert alert-light border mb-0 small">
                            Aucune commande n’est actuellement associée à ce fournisseur. Les commandes sont rapprochées au nom ou au code fournisseur.
                        </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Demande / BC</th>
                                    <th>Objet</th>
                                    <th>Statut</th>
                                    <th>Date</th>
                                    <th class="text-end">Montant</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($supplierOrders as $order): ?>
                                <tr>
                                    <td>
                                        <span class="fw-semibold"><?= htmlspecialchars($order['numero_da'] ?: '—') ?></span>
                                        <small class="d-block text-muted"><?= htmlspecialchars($order['numero_bc'] ?: 'BC non attribué') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($order['objet'] ?: '—') ?></td>
                                    <td><span class="badge text-bg-light border"><?= htmlspecialchars($order['statut']) ?></span></td>
                                    <td><?= $order['date_creation'] ? date('d/m/Y', strtotime($order['date_creation'])) : '—' ?></td>
                                    <td class="text-end text-nowrap">
                                        <?= number_format((float)$order['montant_total_ht'], 2, ',', ' ') ?>
                                        <?= htmlspecialchars($order['devise'] ?: 'USD') ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                    <?php if ((int)$supplierOrderMetrics['with_order_number'] > 0): ?>
                        <small class="d-block text-muted mt-2"><?= (int)$supplierOrderMetrics['with_order_number'] ?> bon(s) de commande référencé(s).</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <h6 class="fw-bold text-etasi-dark text-uppercase mb-2">Cotations comparatives</h6>
                    <div class="text-muted small">
                        <i class="bi bi-info-circle me-1"></i>
                        Aucune cotation distincte n’est enregistrée dans la base actuelle.
                    </div>
                </div>
            </div>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <h6 class="fw-bold text-etasi-dark text-uppercase mb-2">Factures et paiements</h6>
                    <div class="text-muted small">
                        <i class="bi bi-info-circle me-1"></i>
                        Les factures, échéances et paiements ne sont pas encore suivis dans la base.
                    </div>
                </div>
            </div>
            <div class="alert alert-success small mb-0">
                <i class="bi bi-check-circle-fill me-1"></i>
                Les commandes affichées proviennent des données réelles associées au fournisseur sélectionné.
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>

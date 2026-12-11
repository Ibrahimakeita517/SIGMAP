<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

$ot_id = $_GET['id'] ?? 1;

// Récupération des données réelles de l'OT
$stmt = $pdo->prepare("SELECT wo.*, m.code_engin, m.designation as machine_nom, l.nom_location
                       FROM work_orders wo
                       JOIN machines m ON wo.machine_id = m.id
                       LEFT JOIN locations l ON wo.location_id = l.id
                       WHERE wo.id = ?");
$stmt->execute([$ot_id]);
$ot_db = $stmt->fetch();

if (!$ot_db) {
    die("Ordre de travail non trouvé.");
}

$ot = [
    'id' => $ot_db['id'],
    'numero_ot' => $ot_db['numero_ot'] ?? "OT-" . str_pad($ot_db['id'], 5, '0', STR_PAD_LEFT),
    'machine_code' => $ot_db['code_engin'],
    'objet' => $ot_db['objet'] ?? $ot_db['description'],
    'type_ordre' => $ot_db['type_ordre'],
    'localisation' => $ot_db['nom_location'] ?? 'N/A',
    'atelier' => $ot_db['responsable_maintenance'] ?? 'Atelier Central',
    'priorite' => $ot_db['priorite'],
    'affecte' => $ot_db['responsable_maintenance'] ?? 'Non affecté',
    'date_planifiee' => $ot_db['date_planifiee'] ? date('d/m H:i', strtotime($ot_db['date_planifiee'])) : 'N/A',
    'date_echeance' => $ot_db['date_echeance'] ? date('d/m H:i', strtotime($ot_db['date_echeance'])) : 'N/A',
    'cout_estime' => $ot_db['cout_estime'],
    'cout_reel' => $ot_db['cout_reel'],
    'variation' => $ot_db['cout_estime'] > 0 ? round((($ot_db['cout_reel'] - $ot_db['cout_estime']) / $ot_db['cout_estime']) * 100, 1) . '%' : '0%',
    'categorie_analytique' => $ot_db['categorie_analytique'],
    'ownership' => $ot_db['ownership'],
    'statut' => $ot_db['statut'],
    'alerte_statut' => ($ot_db['statut'] == 'ATTENTE_PIECES' ? 'Pièce en attente' : '')
];

// Récupération des opérations (simulées si table vide pour l'instant)
$stmt_ops = $pdo->prepare("SELECT * FROM work_order_operations WHERE ot_id = ?");
$stmt_ops->execute([$ot_id]);
$ops_db = $stmt_ops->fetchAll();

$operations = [];
if (empty($ops_db)) {
    // Simulation pour démo si pas d'opérations en base
    $operations = [
        ['n' => '010', 'op' => 'Dépose flexible HS', 'h_prev' => 2.0, 'h_reel' => 1.5, 'tech' => 1, 'statut' => 'Terminée', 'color' => 'success'],
        ['n' => '020', 'op' => 'Contrôle pompe et raccords', 'h_prev' => 1.5, 'h_reel' => 1.0, 'tech' => 1, 'statut' => 'Terminée', 'color' => 'success'],
    ];
} else {
    foreach ($ops_db as $op) {
        $color = 'secondary';
        if ($op['statut'] == 'TERMINÉ') $color = 'success';
        if ($op['statut'] == 'BLOQUÉ') $color = 'danger';
        if ($op['statut'] == 'EN_COURS') $color = 'warning';

        $operations[] = [
            'n' => $op['numero_op'],
            'op' => $op['designation'],
            'h_prev' => $op['heures_prevues'],
            'h_reel' => $op['heures_reelles'],
            'tech' => $op['technicien'],
            'statut' => $op['statut'],
            'color' => $color
        ];
    }
}

// Récupération des pièces réelles
$stmt_parts = $pdo->prepare("SELECT p.*, a.code_article, a.stock_actuel
                             FROM work_order_parts p
                             JOIN articles a ON p.article_id = a.id
                             WHERE p.work_order_id = ?");
$stmt_parts->execute([$ot_id]);
$parts_db = $stmt_parts->fetchAll();

$pieces = [];
$has_reliquat = false;
foreach ($parts_db as $p) {
    $statut_txt = 'Réservé';
    $color = 'primary';

    if ($p['decision'] == 'CONSOMMÉE_261') {
        $statut_txt = 'Consommée';
        $color = 'success';
    } elseif ($p['decision'] == 'RETOUR_262') {
        $statut_txt = 'Retour Magasin';
        $color = 'info';
    } elseif ($p['decision'] == 'PERDU') {
        $statut_txt = 'Perte';
        $color = 'dark';
    } elseif ($p['statut'] == 'RUPTURE') {
        $statut_txt = 'Rupture';
        $color = 'danger';
    }

    if (($p['quantite'] - $p['quantite_sortie']) > 0 && ($p['decision'] == 'EN_ATTENTE_APPRO' || $p['decision'] == null)) {
        $has_reliquat = true;
    }

    $pieces[] = [
        'code' => $p['code_article'],
        'res' => $p['quantite'],
        'sort' => $p['quantite_sortie'],
        'stock' => $p['stock_actuel'],
        'statut' => $statut_txt,
        'color' => $color
    ];
}

// Traitement du passage en TECO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'teco') {
    if (!$has_reliquat) {
        $stmt_teco = $pdo->prepare("UPDATE work_orders SET statut = 'CLÔTURÉ', date_cloture = NOW(), date_fin_reel = NOW() WHERE id = ?");
        $stmt_teco->execute([$ot_id]);

        // Notification MEC-MIN (Simulation d'envoi de mail ou log)
        // error_log("NOTIF: OT " . $ot['numero_ot'] . " clôturé techniquement. Alerte envoyée au groupe MEC-MIN.");

        header("Location: maintenance_ot_view.php?id=" . $ot_id . "&teco=success");
        exit;
    }
}

include 'includes/header.php';
?>

<style>
    .ot-header-card { background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; padding: 20px; margin-bottom: 20px; }
    .stat-box { text-align: center; padding: 10px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; min-width: 120px; }
    .stat-value { font-size: 1.2rem; font-weight: 800; color: #0f172a; }
    .stat-label { font-size: 0.65rem; text-transform: uppercase; color: #64748b; font-weight: 700; }
    .timeline-item { position: relative; padding-left: 30px; margin-bottom: 15px; border-left: 2px solid #e2e8f0; }
    .timeline-item::before { content: ''; position: absolute; left: -7px; top: 0; width: 12px; height: 12px; border-radius: 50%; background: #cbd5e1; border: 2px solid #fff; }
    .timeline-item.active::before { background: #d4a72c; }
    .timeline-item.pending::before { background: #f59e0b; }
    .section-title { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #1e293b; border-left: 3px solid #f59e0b; padding-left: 10px; margin-bottom: 15px; }
    .table-ot { font-size: 0.75rem; }
    .table-ot thead th { background: #f8fafc; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 0.65rem; }
    .bg-rose-light { background-color: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <span class="badge bg-warning text-dark me-2 px-2 py-1" style="font-size: 0.65rem;">ENTITÉ 2-4</span>
        <h5 class="mb-0 fw-bold">Fiche ordre de travail — <?= $ot['numero_ot'] ?></h5>
    </div>
    <div class="text-muted small">
        Écran secondaire - Object Page <b>WORK_ORDERS</b> <span class="ms-3">Onglets : suivi, opérations, pièces, temps, historique</span>
    </div>
    <div>
        <a href="maintenance_ot_print.php?id=<?= $ot['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary me-1">
            <i class="bi bi-printer me-1"></i> Imprimer
        </a>
        <a href="maintenance_ot.php" class="btn btn-sm btn-outline-secondary me-1"><i class="bi bi-filter"></i> Filtre</a>
        <span class="badge bg-etasi-dark p-2">AD</span>
    </div>
</div>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="maintenance_ot.php">Accueil</a></li>
        <li class="breadcrumb-item"><a href="maintenance_ot.php">Ordres de travail</a></li>
        <li class="breadcrumb-item active"><?= $ot['numero_ot'] ?></li>
        <li class="ms-auto text-muted"><i class="bi bi-search"></i> Rechercher...</li>
    </ol>
</nav>

<div class="ot-header-card shadow-sm">
    <div class="row align-items-center">
        <div class="col-md-7">
            <div class="text-muted small mb-1">ORDRE DE TRAVAIL - <?= $ot['numero_ot'] ?> - TYPE <?= $ot['type_ordre'] ?></div>
            <h3 class="fw-extrabold mb-2"><?= $ot['objet'] ?> — <span class="text-primary"><?= $ot['machine_code'] ?></span></h3>
            <div class="d-flex gap-2 align-items-center">
                <span class="badge bg-primary px-3"><i class="bi bi-check-circle-fill me-1"></i> <?= $ot['statut'] ?></span>
                <span class="badge bg-danger"><?= $ot['priorite'] ?></span>
                <span class="badge bg-light text-dark border"><?= $ot['localisation'] ?></span>
                <span class="badge bg-light text-dark border">Affecté: <?= $ot['affecte'] ?></span>
                <?php if ($ot['alerte_statut']): ?>
                    <span class="badge bg-warning text-dark"><?= $ot['alerte_statut'] ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-5">
            <div class="d-flex justify-content-end gap-3">
                <div class="stat-box">
                    <div class="stat-label">Coût Estimé</div>
                    <div class="stat-value"><?= number_format($ot['cout_estime'], 0, ',', ' ') ?> $</div>
                    <div class="small text-muted" style="font-size: 0.6rem;">devis interne</div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Coût Réel</div>
                    <div class="stat-value"><?= number_format($ot['cout_reel'], 0, ',', ' ') ?> $</div>
                    <div class="small <?= $ot['cout_reel'] > $ot['cout_estime'] ? 'text-danger' : 'text-success' ?> fw-bold" style="font-size: 0.6rem;"><?= $ot['variation'] ?> vs estimé</div>
                </div>
                <div class="stat-box border-warning" style="background: #fffbeb;">
                    <div class="stat-label text-warning">Échéance</div>
                    <div class="stat-value text-warning"><?= explode(' ', $ot['date_echeance'])[0] ?></div>
                    <div class="small text-warning fw-bold" style="font-size: 0.6rem;"><?= explode(' ', $ot['date_echeance'])[1] ?? '' ?></div>
                </div>
            </div>
        </div>
    </div>

    <hr class="my-4 opacity-50">

    <div class="row g-4">
        <!-- Identification -->
        <div class="col-md-4">
            <div class="section-title">Identification</div>
            <div class="row g-2 small">
                <div class="col-6 text-muted">N° OT *</div>
                <div class="col-6 fw-bold"><?= $ot['numero_ot'] ?></div>
                <div class="col-6 text-muted">Machine *</div>
                <div class="col-6 fw-bold text-primary"><?= $ot['machine_code'] ?></div>
                <div class="col-6 text-muted">Atelier</div>
                <div class="col-6 fw-bold"><?= $ot['atelier'] ?></div>
                <div class="col-6 text-muted">Date planifiée</div>
                <div class="col-6 fw-bold"><?= $ot['date_planifiee'] ?></div>

                <div class="col-6 text-muted mt-2">Type d'ordre *</div>
                <div class="col-6 fw-bold"><?= $ot['type_ordre'] ?></div>
                <div class="col-6 text-muted">Localisation</div>
                <div class="col-6 fw-bold"><?= $ot['localisation'] ?></div>
                <div class="col-6 text-muted">Priorité</div>
                <div class="col-6 fw-bold text-danger"><?= $ot['priorite'] ?></div>
                <div class="col-6 text-muted">Analytique</div>
                <div class="col-6 fw-bold"><?= $ot['categorie_analytique'] ?></div>
                <div class="col-6 text-muted">Ownership</div>
                <div class="col-6 fw-bold"><?= $ot['ownership'] ?></div>
                <div class="col-6 text-muted">Échéance</div>
                <div class="col-6 fw-bold text-danger"><?= $ot['date_echeance'] ?></div>
            </div>
        </div>

        <!-- Suivi des Statuts -->
        <div class="col-md-8">
            <div class="section-title" style="border-left-color: #d4a72c;">Suivi des statuts</div>
            <div class="row">
                <div class="col-md-6">
                    <div class="timeline-item active small">
                        <div class="fw-bold">OUVERT — créé par SYSTEM</div>
                        <div class="text-muted">Initialisation du système</div>
                    </div>
                    <?php if ($ot['statut'] != 'OUVERT'): ?>
                    <div class="timeline-item active small">
                        <div class="fw-bold">En cours / Lancé</div>
                        <div class="text-muted">Intervention démarrée</div>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <div class="timeline-item <?= $has_reliquat ? 'pending' : '' ?> small">
                        <div class="fw-bold <?= $has_reliquat ? 'text-warning' : '' ?>">Traitement du reliquat</div>
                        <div class="text-muted"><?= $has_reliquat ? 'Reliquat en attente de décision' : 'Toutes les pièces sont soldées' ?></div>
                    </div>
                    <div class="timeline-item small text-muted">
                        <div>TECO — Clôture technique</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Opérations -->
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="section-title">Opérations</div>
                <table class="table table-sm table-ot table-hover align-middle">
                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Opération</th>
                            <th class="text-center">H. Prév.</th>
                            <th class="text-center">H. Réelles</th>
                            <th class="text-center">Tech.</th>
                            <th>Avancement</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($operations as $op): ?>
                        <tr>
                            <td><?= $op['n'] ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($op['op']) ?></td>
                            <td class="text-center"><?= number_format($op['h_prev'], 1) ?></td>
                            <td class="text-center"><?= number_format($op['h_reel'], 1) ?></td>
                            <td class="text-center"><?= htmlspecialchars($op['tech']) ?></td>
                            <td>
                                <span class="badge bg-<?= $op['color'] ?>-subtle text-<?= $op['color'] ?> border border-<?= $op['color'] ?> px-2" style="font-size: 0.65rem;">
                                    <?= $op['statut'] ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pièces -->
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="section-title" style="border-left-color: #3b82f6;">Pièces de l'OT <span class="text-muted ms-2 fw-normal" style="font-size: 0.6rem;">WORK_ORDER_PARTS</span></div>
                <table class="table table-sm table-ot table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Article</th>
                            <th class="text-center">Qté rés.</th>
                            <th class="text-center">Qté sortie</th>
                            <th class="text-center">Stock</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($pieces as $p): ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= htmlspecialchars($p['code']) ?></td>
                            <td class="text-center"><?= $p['res'] ?></td>
                            <td class="text-center"><?= $p['sort'] ?></td>
                            <td class="text-center <?= $p['stock'] <= 0 ? 'text-danger fw-bold' : '' ?>"><?= $p['stock'] ?></td>
                            <td>
                                <span class="badge bg-<?= $p['color'] ?>-subtle text-<?= $p['color'] ?> rounded-pill px-3" style="font-size: 0.65rem;">
                                    <?= $p['statut'] ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($pieces)): ?>
                            <tr><td colspan="5" class="text-center text-muted">Aucune pièce réservée.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php if ($has_reliquat): ?>
                <div class="alert bg-rose-light p-2 mt-3 mb-0 d-flex align-items-center" style="font-size: 0.7rem;">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
                    <div class="flex-grow-1">
                        <b class="text-uppercase">Clôture impossible :</b> Des pièces réservées ne sont pas encore soldées. Retour 262, Consommation 261 ou passage en perte requis avant la clôture.
                    </div>
                    <a href="maintenance_ot_reliquat.php?id=<?= $ot_id ?>" class="btn btn-sm btn-danger ms-2" style="font-size: 0.6rem;">TRAITER LE RELIQUAT</a>
                </div>
                <?php else: ?>
                <div class="alert alert-success p-2 mt-3 mb-0 d-flex align-items-center" style="font-size: 0.7rem;">
                    <i class="bi bi-check-circle-fill me-2 fs-6"></i>
                    <div class="flex-grow-1">
                        Toutes les pièces sont soldées. L'OT peut être clôturé techniquement (TECO).
                    </div>
                    <?php if ($ot['statut'] != 'CLÔTURÉ'): ?>
                        <form method="POST" action="maintenance_ot_view.php?id=<?= $ot_id ?>" class="d-inline">
                            <input type="hidden" name="action" value="teco">
                            <button type="submit" class="btn btn-sm btn-success ms-2" style="font-size: 0.6rem;">PASSER EN TECO</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>


<?php include 'includes/footer.php'; ?>
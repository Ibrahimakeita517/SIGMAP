<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$page_title = "Analyse des Dépenses par Machine";

// Récupération de l'isolation SQL
$isolation_po = get_isolation_sql('po');
$isolation_m = get_isolation_sql('m');

// 1. Répartition par nature (Détail des dépenses réelles)
// On filtre sur les PO livrées (dépenses réelles)
$stmt_nature = $pdo->prepare("
    SELECT nature_depense, SUM(montant_total_ht) as total
    FROM purchase_orders po
    WHERE $isolation_po AND statut = 'LIVRÉ'
    GROUP BY nature_depense
");
$stmt_nature->execute();
$natures_raw = $stmt_nature->fetchAll(PDO::FETCH_KEY_PAIR);

$nature_labels = [
    'PIÈCES' => 'Pièces',
    'MAIN_DOEUVRE' => 'Main-d\'œuvre',
    'PRESTATAIRES' => 'Prestataires',
    'CONSOMMABLES' => 'Consommables'
];

$nature_data = [];
foreach ($nature_labels as $key => $label) {
    $nature_data[$label] = $natures_raw[$key] ?? 0;
}

// 2. Coût par machine - TOP 4
$stmt_top_machines = $pdo->prepare("
    SELECT
        m.code_engin,
        m.heures_service,
        SUM(po.montant_total_ht) as cout_total
    FROM machines m
    JOIN purchase_orders po ON m.id = po.machine_id
    WHERE $isolation_m AND po.statut = 'LIVRÉ'
    GROUP BY m.id
    ORDER BY cout_total DESC
    LIMIT 4
");
$stmt_top_machines->execute();
$top_machines = $stmt_top_machines->fetchAll();

// 3. Écart Budget / Réel (Données mensuelles simulées basées sur l'année en cours)
$current_year = date('Y');
$stmt_monthly = $pdo->prepare("
    SELECT MONTH(date_creation) as mois, SUM(montant_total_ht) as total
    FROM purchase_orders po
    WHERE $isolation_po AND YEAR(date_creation) = ? AND statut IN ('COMMANDÉ', 'LIVRÉ')
    GROUP BY mois
");
$stmt_monthly->execute([$current_year]);
$monthly_real = $stmt_monthly->fetchAll(PDO::FETCH_KEY_PAIR);

// Simulation du budget mensuel (lissage de l'alloué global / 12)
$stmt_budget_total = $pdo->prepare("SELECT SUM(montant_alloue) FROM budgets b WHERE " . get_isolation_sql('b') . " AND exercice_fiscal = ?");
$stmt_budget_total->execute([$current_year]);
$total_alloue = (float)$stmt_budget_total->fetchColumn();
$monthly_budget_val = $total_alloue / 12;

$months = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];
$budget_chart = array_fill(0, 12, $monthly_budget_val);
$real_chart = [];
for ($i = 1; $i <= 12; $i++) {
    $real_chart[] = $monthly_real[$i] ?? 0;
}

// Trouver le mois avec la dépense la plus élevée pour le commentaire dynamique
$max_spending = 0;
$peak_month = 0;
foreach ($monthly_real as $mois => $total) {
    if ($total > $max_spending) {
        $max_spending = $total;
        $peak_month = $mois;
    }
}

$peak_comment = "Aucune dépense majeure enregistrée.";
if ($peak_month > 0) {
    $month_names = [1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre'];
    $peak_month_name = $month_names[$peak_month];

    $stmt_peak_po = $pdo->prepare("
        SELECT objet
        FROM purchase_orders po
        WHERE $isolation_po AND YEAR(date_creation) = ? AND MONTH(date_creation) = ? AND statut IN ('COMMANDÉ', 'LIVRÉ')
        ORDER BY montant_total_ht DESC
        LIMIT 1
    ");
    $stmt_peak_po->execute([$current_year, $peak_month]);
    $top_po_objet = $stmt_peak_po->fetchColumn();

    if ($top_po_objet) {
        $peak_comment = "Le pic de $peak_month_name correspond à : " . htmlspecialchars($top_po_objet);
    }
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.7rem; letter-spacing: 1px;">DOMAINE 4 — FINANCE</h6>
        <h1 class="h3 mb-0 fw-800">Dépenses réelles — analyse par machine</h1>
        <p class="text-muted small mb-0">Analyse détaillée des coûts de maintenance et possession par équipement.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar3"></i> Période</button>
        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 30px; height: 30px; font-size: 0.7rem;">FD</div>
    </div>
</div>

<!-- Header Info Bar -->
<div class="card border-0 shadow-sm mb-4" style="background: #f8fafc; border-left: 4px solid var(--etasi-gold) !important;">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <span class="badge bg-warning text-dark me-2">ENTITÉ 4-3</span>
                <span class="fw-bold text-dark">Dépenses réelles — analyse par machine</span>
            </div>
            <div class="small text-muted">
                Écran secondaire • analyse <b>ACTUAL_EXPENSES</b> • Coût de possession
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
        <a class="nav-link fw-bold border-0 text-muted px-0 py-2" href="engagements.php">
            <i class="bi bi-list-check me-2"></i>DÉTAIL DES ENGAGEMENTS
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link active fw-bold border-0 border-bottom border-primary border-3 px-0 py-2" href="depenses_reelles.php" style="color: var(--etasi-dark);">
            <i class="bi bi-truck me-2"></i>ANALYSE PAR MACHINE
        </a>
    </li>
</ul>

<!-- Breadcrumb & Search -->
<div class="d-flex align-items-center gap-3 mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
            <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Accueil</a></li>
            <li class="breadcrumb-item"><a href="#" class="text-decoration-none text-muted">Finance</a></li>
            <li class="breadcrumb-item active fw-bold text-dark">Dépenses réelles</li>
        </ol>
    </nav>
    <div class="input-group input-group-sm" style="width: 250px;">
        <input type="text" class="form-control border-end-0 bg-white" placeholder="Rechercher...">
        <span class="input-group-text bg-white border-start-0 text-muted"><i class="bi bi-search"></i></span>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- RÉPARTITION PAR NATURE -->
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h6 class="fw-bold text-uppercase text-muted mb-4" style="font-size: 0.75rem; border-left: 3px solid var(--etasi-gold); padding-left: 10px;">RÉPARTITION PAR NATURE</h6>
                <?php
                $max_nature = max($nature_data) ?: 1;
                foreach ($nature_data as $label => $val):
                    $pct = ($val / $max_nature) * 100;
                ?>
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-medium"><?= $label ?></span>
                        <span class="fw-bold small"><?= number_format($val/1000, 0) ?> k $</span>
                    </div>
                    <div class="progress" style="height: 8px; background-color: #f1f5f9; border-radius: 4px;">
                        <div class="progress-bar" style="width: <?= $pct ?>%; background-color: #183A9A; border-radius: 4px;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- COÛT PAR MACHINE — TOP 4 -->
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="p-3">
                    <h6 class="fw-bold text-uppercase text-muted mb-0" style="font-size: 0.75rem; border-left: 3px solid var(--etasi-gold); padding-left: 10px;">COÛT PAR MACHINE — TOP 4</h6>
                </div>
                <table class="table table-hover align-middle mb-0" style="font-size: 0.8rem;">
                    <thead class="bg-light">
                        <tr style="font-size: 0.65rem;">
                            <th class="ps-3 text-muted fw-bold">MACHINE</th>
                            <th class="text-end text-muted fw-bold">COÛT <?= $current_year ?></th>
                            <th class="text-end pe-3 text-muted fw-bold">$/H</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_machines as $tm):
                            $sph = $tm['heures_service'] > 0 ? $tm['cout_total'] / $tm['heures_service'] : 0;
                        ?>
                        <tr>
                            <td class="ps-3 fw-bold"><?= $tm['code_engin'] ?></td>
                            <td class="text-end fw-medium"><?= number_format($tm['cout_total'], 0, '.', ' ') ?> $</td>
                            <td class="text-end pe-3 fw-bold text-etasi-royal"><?= number_format($sph, 1) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($top_machines)): ?>
                            <tr><td colspan="3" class="text-center py-4 text-muted small">Aucune donnée disponible</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ÉCART BUDGET / RÉEL -->
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h6 class="fw-bold text-uppercase text-muted mb-3" style="font-size: 0.75rem; border-left: 3px solid var(--etasi-gold); padding-left: 10px;">ÉCART BUDGET / RÉEL</h6>
                <div style="height: 180px;">
                    <canvas id="chartEcart"></canvas>
                </div>
                <div class="mt-3 small text-muted">
                    Mois en k$ - <?= $peak_comment ?>.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- POINT DE CONCEPTION -->
<div class="card border-0 shadow-sm" style="background: #0f172a; color: white;">
    <div class="card-body p-3">
        <h6 class="text-warning fw-bold mb-2" style="font-size: 0.7rem; letter-spacing: 1px;">POINTS DE CONCEPTION</h6>
        <div class="row">
            <div class="col-md-6">
                <p class="mb-1 small"><b class="text-white">Coût par machine</b> — C'est la vue qui alimente les arbitrages de renouvellement : un coût horaire qui monte au-delà de la moyenne de flotte annonce une réforme.</p>
            </div>
            <div class="col-md-6">
                <p class="mb-0 small"><b class="text-white">Écart mensuel</b> — Le mois en cours est mis en évidence en orange pour distinguer une projection d'un réalisé.</p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('chartEcart').getContext('2d');
    const currentMonthIndex = new Date().getMonth();

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($months) ?>,
            datasets: [{
                data: <?= json_encode(array_map(fn($v) => round($v/1000), $real_chart)) ?>,
                backgroundColor: <?= json_encode(array_map(fn($i) => ($i === ($peak_month - 1) ? '#f59e0b' : '#1e293b'), range(0, 11))) ?>,
                borderRadius: 4
            }]
        },
        options: {
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { display: false, beginAtZero: true },
                x: { grid: { display: false }, ticks: { font: { size: 10 } } }
            }
        }
    });
});
</script>

<style>
    .fw-800 { font-weight: 800; }
    .table thead th {
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding-top: 10px;
        padding-bottom: 10px;
    }
    .text-etasi-royal { color: #183A9A !important; }
</style>

<?php include 'includes/footer.php'; ?>

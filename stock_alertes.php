<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_stock');

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// 1. Calcul des indicateurs (KPI)
$stats = $pdo->query("
    SELECT
        COUNT(*) as total_refs,
        SUM(CASE WHEN stock_actuel <= seuil_alerte THEN 1 ELSE 0 END) as nb_rupture,
        SUM(CASE WHEN stock_actuel > point_commande * 5 THEN 1 ELSE 0 END) as nb_surstock,
        SUM(valeur_oem * stock_actuel) as valeur_totale
    FROM articles
    WHERE " . get_isolation_sql()
)->fetch();

$taux_rupture = $stats['total_refs'] > 0 ? round(($stats['nb_rupture'] / $stats['total_refs']) * 100, 1) : 0;

// 2. Récupération des articles avec calculs de stock
// Note: 'EN CMD' et 'RÉSERVÉ' sont simulés ici ou calculés si les tables existent
$query = "
    SELECT a.*, l.nom_location,
           (SELECT IFNULL(SUM(quantite - quantite_sortie), 0) FROM work_order_parts WHERE article_id = a.id AND statut = 'RESERVÉ') as reserve,
           0 as en_commande -- A lier avec purchase_order_items si disponible
    FROM articles a
    LEFT JOIN locations l ON a.location_id = l.id
    WHERE " . get_isolation_sql('a') . "
    ORDER BY (a.stock_actuel <= a.seuil_alerte) DESC, a.designation ASC
";
$articles = $pdo->query($query)->fetchAll();

// 3. Répartition par famille pour le mini-graphique
$familles = $pdo->query("SELECT famille, COUNT(*) as nb, SUM(CASE WHEN stock_actuel <= seuil_alerte THEN 1 ELSE 0 END) as ruptures FROM articles GROUP BY famille LIMIT 4")->fetchAll();

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f8fafc; min-height: 100vh; font-family: 'Inter', sans-serif;">
    <!-- HEADER -->
    <div class="px-4 py-3 bg-white border-bottom shadow-sm">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <small class="text-warning fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">ENTITÉ 3-4</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.5rem;">Soldes et alertes stock — tableau analytique</h2>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span class="text-muted small me-3">Écran secondaire - analyse <strong class="text-dark">STOCK_BALANCES</strong></span>
                <button class="btn btn-sm btn-outline-secondary px-3 fw-bold">Filtre</button>
                <button class="btn btn-sm btn-warning px-3 fw-bold shadow-sm" id="btnCreateDA" disabled>Créer des DA</button>
                <button class="btn btn-sm btn-white border px-3 fw-bold shadow-sm">Demander un transfert</button>
                <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold ms-2" style="width: 32px; height: 32px; font-size: 0.7rem;">AD</div>
            </div>
        </div>
    </div>

    <div class="p-4">
        <!-- BREADCRUMB -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
                <li class="breadcrumb-item"><a href="stock.php" class="text-decoration-none text-muted">Stock</a></li>
                <li class="breadcrumb-item active fw-bold text-dark">Soldes et alertes</li>
                <li class="ms-auto"><input type="text" class="form-control form-control-sm border-0 bg-light" placeholder="Rechercher..." style="width: 250px;"></li>
            </ol>
        </nav>

        <!-- KPI CARDS -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3" style="border-radius: 12px; border-left: 4px solid #f43f5e;">
                    <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">Taux de rupture</small>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold mb-0"><?= $taux_rupture ?>%</h3>
                    </div>
                    <small class="text-danger" style="font-size: 0.7rem;"><?= $stats['nb_rupture'] ?> références critiques</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3" style="border-radius: 12px;">
                    <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">Stock dormant > 12 mois</small>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold mb-0">120 <small class="fs-6">k$</small></h3>
                    </div>
                    <small class="text-muted" style="font-size: 0.7rem;">immobilisation à arbitrer</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3" style="border-radius: 12px;">
                    <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">DA en souffrance</small>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold mb-0">7</h3>
                    </div>
                    <small class="text-muted" style="font-size: 0.7rem;">3 en attente de validation</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3" style="border-radius: 12px;">
                    <small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">Précision d'inventaire</small>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold mb-0 text-etasi-emerald">96,8%</h3>
                    </div>
                    <small class="text-muted" style="font-size: 0.7rem;">objectif 98%</small>
                </div>
            </div>
        </div>

        <!-- CATEGORY BARS -->
        <div class="card border-0 shadow-sm mb-4 p-3" style="border-radius: 12px;">
            <?php foreach($familles as $f):
                $perc = $stats['total_refs'] > 0 ? ($f['nb'] / $stats['total_refs']) * 100 : 0;
                $color = ($f['ruptures'] > 0) ? '#b45309' : '#1e293b';
                if($f['famille'] == 'Hydraulique') $color = '#991b1b';
            ?>
            <div class="d-flex align-items-center mb-2">
                <div style="width: 120px;" class="small fw-bold text-muted"><?= $f['famille'] ?: 'Non classé' ?></div>
                <div class="flex-grow-1 mx-3">
                    <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                        <div class="progress-bar" style="width: <?= $perc ?>%; background-color: <?= $color ?>;"></div>
                    </div>
                </div>
                <div style="width: 50px;" class="text-end small fw-bold"><?= round($perc, 1) ?>%</div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- MAIN TABLE -->
        <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 12px;">
            <table class="table align-middle mb-0 datatable" style="font-size: 0.75rem;">
                <thead class="bg-light">
                    <tr class="text-muted small text-uppercase fw-bold" style="font-size: 0.65rem;">
                        <th class="ps-4" style="width: 40px;"><input type="checkbox" class="form-check-input" id="checkAll"></th>
                        <th>Article</th>
                        <th>Désignation</th>
                        <th>Magasin</th>
                        <th class="text-center">Dispo.</th>
                        <th class="text-center">Mini</th>
                        <th class="text-center">Point CMD</th>
                        <th class="text-center">Réservé</th>
                        <th class="text-center">En CMD</th>
                        <th class="pe-4 text-center">Alerte</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($articles as $art):
                        $status = 'Conforme';
                        $badge_class = 'bg-success bg-opacity-10 text-success';

                        if ($art['stock_actuel'] <= $art['seuil_alerte']) {
                            $status = 'Rupture';
                            $badge_class = 'bg-danger bg-opacity-10 text-danger';
                        } elseif ($art['stock_actuel'] <= $art['point_commande']) {
                            $status = 'Sous point';
                            $badge_class = 'bg-warning bg-opacity-10 text-warning';
                        } elseif ($art['stock_actuel'] > $art['point_commande'] * 5) {
                            $status = 'Sur-stockage';
                            $badge_class = 'bg-primary bg-opacity-10 text-primary';
                        }
                    ?>
                    <tr class="<?= ($status == 'Rupture' || $status == 'Sous point') ? 'bg-orange-light' : '' ?>">
                        <td class="ps-4"><input type="checkbox" class="form-check-input art-check" value="<?= $art['id'] ?>"></td>
                        <td class="fw-bold text-etasi-royal"><?= htmlspecialchars($art['code_article']) ?></td>
                        <td><?= htmlspecialchars($art['designation']) ?></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($art['nom_location'] ?: '-') ?></span></td>
                        <td class="text-center fw-bold"><?= $art['stock_actuel'] ?></td>
                        <td class="text-center text-muted"><?= $art['seuil_alerte'] ?></td>
                        <td class="text-center text-muted"><?= $art['point_commande'] ?></td>
                        <td class="text-center text-muted"><?= $art['reserve'] ?></td>
                        <td class="text-center text-muted"><?= $art['en_commande'] ?></td>
                        <td class="pe-4 text-center">
                            <span class="badge rounded-pill <?= $badge_class ?> px-2 py-1" style="font-size: 0.65rem;">
                                ● <?= $status ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="p-2 bg-light border-top text-muted small ps-4" id="selectionStatus">
                0 lignes sélectionnées - montant estimé 0 $
            </div>
        </div>
    </div>
</div>

<style>
    .bg-orange-light { background-color: #fffaf0 !important; }
    .text-etasi-royal { color: #1e40af !important; }
    .text-etasi-emerald { color: var(--etasi-sand) !important; }
    .form-check-input:checked { background-color: #1e293b; border-color: #1e293b; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checks = document.querySelectorAll('.art-check');
    const checkAll = document.getElementById('checkAll');
    const btnCreateDA = document.getElementById('btnCreateDA');
    const selectionStatus = document.getElementById('selectionStatus');

    function updateStatus() {
        const count = document.querySelectorAll('.art-check:checked').length;
        btnCreateDA.disabled = count === 0;
        selectionStatus.innerText = count + ' lignes sélectionnées - montant estimé ' + (count * 150) + ' $';
        selectionStatus.classList.toggle('fw-bold', count > 0);
    }

    btnCreateDA.addEventListener('click', function() {
        const selected = Array.from(document.querySelectorAll('.art-check:checked')).map(c => c.value);
        if (selected.length > 0) {
            window.location.href = 'achats.php?from_alerts=1&items=' + selected.join(',');
        }
    });

    checks.forEach(c => c.addEventListener('change', updateStatus));
});
</script>

<?php require_once 'includes/footer.php'; ?>

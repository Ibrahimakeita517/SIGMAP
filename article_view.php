<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_stock');

$article_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Récupération de l'article
$stmt = $pdo->prepare("SELECT a.*, l.nom_location, u.nom_complet as nom_site
                       FROM articles a
                       LEFT JOIN locations l ON a.location_id = l.id
                       LEFT JOIN utilisateurs u ON a.admin_id = u.id
                       WHERE a.id = ? AND " . get_isolation_sql('a'));
$stmt->execute([$article_id]);
$article = $stmt->fetch();

if (!$article) {
    die("Article non trouvé ou accès refusé.");
}

// Récupération des mouvements récents
$stmt_mvt = $pdo->prepare("SELECT m.*, l.nom_location, u.nom_complet as nom_utilisateur
                           FROM mouvements m
                           INNER JOIN articles a ON m.article_id = a.id
                           LEFT JOIN locations l ON m.location_id = l.id
                           LEFT JOIN utilisateurs u ON a.admin_id = u.id
                           WHERE m.article_id = ?
                           ORDER BY m.date_mouvement DESC
                           LIMIT 10");
$stmt_mvt->execute([$article_id]);
$mouvements = $stmt_mvt->fetchAll();

// Simulation de situation par magasin (si on avait une table de stock par magasin, ici on simule avec les données de l'article)
$stocks_magasins = [
    ['nom' => $article['nom_location'] ?: 'Magasin Central', 'dispo' => $article['stock_actuel'], 'reserve' => 0, 'commande' => 0, 'alerte' => $article['stock_actuel'] <= $article['seuil_alerte'] ? 'Rupture' : 'Conforme']
];

require_once 'includes/header.php';
?>

<style>
    .text-etasi-emerald { color: var(--etasi-emerald) !important; }
    .text-etasi-rose { color: var(--etasi-rose) !important; }
    .bg-etasi-emerald { background-color: var(--etasi-emerald) !important; }
    .bg-etasi-rose { background-color: var(--etasi-rose) !important; }
    .bg-etasi-gold { background-color: var(--etasi-gold) !important; }

    .status-badge {
        font-size: 0.65rem;
        padding: 4px 12px;
        border-radius: 4px;
        font-weight: 700;
        text-transform: uppercase;
    }

    .info-label {
        font-size: 0.65rem;
        color: #94a3b8;
        text-transform: uppercase;
        font-weight: 700;
        margin-bottom: 2px;
    }

    .info-value {
        font-size: 0.85rem;
        font-weight: 600;
        color: #1e293b;
    }

    .section-title {
        font-size: 0.75rem;
        font-weight: 800;
        color: #1e293b;
        text-transform: uppercase;
        border-left: 3px solid var(--etasi-gold);
        padding-left: 10px;
        margin-bottom: 20px;
    }
</style>

<div class="container-fluid p-0" style="background-color: #f1f5f9; min-height: 100vh;">
    <!-- HEADER -->
    <div class="px-4 py-3 bg-transparent">
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <small class="text-etasi-gold fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 3 — STOCK</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.8rem; color: #1e293b;">Articles — pièces de rechange</h2>
            </div>
            <div class="text-end d-none d-md-block">
                <small class="text-muted" style="font-size: 0.75rem;">Une fiche article porte à la fois la technique (référence, criticité) et l'économie (prix, seuils).</small>
            </div>
        </div>
    </div>

    <!-- MAIN CARD -->
    <div class="px-4 pb-4">
        <div class="card border-0 shadow-sm" style="border-radius: 8px;">
            <div class="card-body p-4">

                <!-- ENTITÉ & TITRE -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-etasi-gold text-white me-3 fw-bold px-2 py-1" style="font-size: 0.75rem; border-radius: 4px;">ENTITÉ 3-1</span>
                        <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 1rem;">Fiche article — <?= htmlspecialchars($article['code_article']) ?></h5>
                    </div>
                    <div class="d-flex align-items-center gap-3 text-muted" style="font-size: 0.7rem;">
                        <span>Écran secondaire : Object Page</span>
                        <span><strong>ITEMS</strong> Onglets : identification, stock, valorisation</span>
                    </div>
                </div>

                <!-- BREADCRUMB, SEARCH & BUTTONS -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-3">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                                <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                                <li class="breadcrumb-item"><a href="stock.php" class="text-decoration-none text-muted">Stock</a></li>
                                <li class="breadcrumb-item active fw-bold text-dark">Articles</li>
                                <li class="breadcrumb-item active text-muted"><?= htmlspecialchars($article['code_article']) ?></li>
                            </ol>
                        </nav>
                        <div class="input-group input-group-sm" style="width: 250px;">
                            <input type="text" class="form-control bg-light border-end-0" placeholder="Rechercher...">
                            <span class="input-group-text bg-light border-start-0 text-muted"><i class="bi bi-search"></i></span>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-sm btn-outline-dark fw-bold px-3">Filtre</button>
                        <button class="btn btn-sm btn-etasi-dark text-white px-3 fw-bold">AD</button>
                    </div>
                </div>

                <div class="row mb-5">
                    <div class="col-md-8">
                        <small class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem;">ARTICLE <?= htmlspecialchars($article['code_article']) ?> · FAMILLE <?= htmlspecialchars($article['famille'] ?: 'N/A') ?></small>
                        <h3 class="fw-bold mt-1 mb-3"><?= htmlspecialchars($article['designation']) ?></h3>

                        <div class="d-flex gap-2">
                            <?php if ($article['stock_actuel'] <= 0): ?>
                                <span class="status-badge bg-etasi-rose text-white">● Rupture</span>
                            <?php elseif ($article['stock_actuel'] <= $article['seuil_alerte']): ?>
                                <span class="status-badge bg-etasi-gold text-white">● Sous seuil</span>
                            <?php else: ?>
                                <span class="status-badge bg-etasi-emerald text-white">● Conforme</span>
                            <?php endif; ?>

                            <span class="status-badge bg-light text-dark border">Criticité <?= htmlspecialchars($article['criticite'] ?: 'A') ?></span>
                            <span class="status-badge bg-light text-dark border">Unité : pièce</span>
                            <span class="status-badge bg-etasi-gold bg-opacity-10 text-etasi-gold border-0">3 OT bloqués</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-end gap-3">
                            <div class="text-center border rounded p-2 px-4 bg-light">
                                <div class="info-label">STOCK DISPONIBLE</div>
                                <div class="fs-4 fw-bold <?= $article['stock_actuel'] <= $article['seuil_alerte'] ? 'text-etasi-rose' : 'text-etasi-dark' ?>"><?= $article['stock_actuel'] ?></div>
                                <div class="text-muted" style="font-size: 0.6rem;">seuil sécurité <?= $article['seuil_alerte'] ?></div>
                            </div>
                            <div class="text-center border rounded p-2 px-4 bg-light">
                                <div class="info-label">RÉSERVÉ</div>
                                <div class="fs-4 fw-bold text-etasi-dark">0</div>
                                <div class="text-muted" style="font-size: 0.6rem;">sur 0 OT</div>
                            </div>
                            <div class="text-center border rounded p-2 px-4" style="background-color: #fffbeb; border-color: #fef3c7 !important;">
                                <div class="info-label text-warning-emphasis">PRIX UNITAIRE</div>
                                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($article['valeur_oem'] ?: 0, 0, '.', ' ') ?> <small style="font-size: 0.6rem;">$</small></div>
                                <div class="text-muted" style="font-size: 0.6rem;">dernier achat 11/2023</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <!-- IDENTIFICATION -->
                    <div class="col-md-4">
                        <div class="section-title">IDENTIFICATION</div>
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="info-label">Référence *</div>
                                <div class="info-value"><?= htmlspecialchars($article['code_article']) ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Désignation *</div>
                                <div class="info-value"><?= htmlspecialchars($article['designation']) ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Famille</div>
                                <div class="info-value"><?= htmlspecialchars($article['famille'] ?: 'N/A') ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Unité *</div>
                                <div class="info-value">Pièce</div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Constructeur</div>
                                <div class="info-value"><?= htmlspecialchars($article['fabricant'] ?: 'N/A') ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Réf. constructeur</div>
                                <div class="info-value"><?= htmlspecialchars($article['ref_oem'] ?: 'N/A') ?></div>
                            </div>
                        </div>

                        <div class="section-title mt-5">GESTION DES SEUILS</div>
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="info-label">Stock mini *</div>
                                <div class="info-value"><?= $article['seuil_alerte'] ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Point de commande *</div>
                                <div class="info-value"><?= $article['seuil_alerte'] * 2 ?></div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Stock maxi</div>
                                <div class="info-value">30</div>
                            </div>
                            <div class="col-6">
                                <div class="info-label">Criticité *</div>
                                <div class="info-value"><?= htmlspecialchars($article['criticite'] ?: 'A') ?> — Immobilise la machine</div>
                            </div>
                        </div>
                    </div>

                    <!-- SITUATION PAR MAGASIN -->
                    <div class="col-md-8">
                        <div class="section-title">SITUATION PAR MAGASIN</div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" style="font-size: 0.75rem;">
                                <thead class="bg-light text-muted text-uppercase">
                                    <tr style="font-size: 0.65rem;">
                                        <th class="border-0">MAGASIN</th>
                                        <th class="border-0">DISPO.</th>
                                        <th class="border-0">RÉSERVÉ</th>
                                        <th class="border-0">EN COMMANDE</th>
                                        <th class="border-0">ALERTE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($stocks_magasins as $sm): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($sm['nom']) ?></td>
                                        <td><?= $sm['dispo'] ?></td>
                                        <td><?= $sm['reserve'] ?></td>
                                        <td><?= $sm['commande'] ?></td>
                                        <td>
                                            <?php if($sm['alerte'] === 'Rupture'): ?>
                                                <span class="badge bg-etasi-rose bg-opacity-10 text-etasi-rose border-0 w-100">Rupture</span>
                                            <?php elseif($sm['alerte'] === 'Sous seuil'): ?>
                                                <span class="badge bg-etasi-gold bg-opacity-10 text-etasi-gold border-0 w-100">Sous seuil</span>
                                            <?php else: ?>
                                                <span class="badge bg-etasi-emerald bg-opacity-10 text-etasi-emerald border-0 w-100">Conforme</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($article['stock_actuel'] <= $article['seuil_alerte']): ?>
                        <div class="alert alert-danger border-0 bg-danger bg-opacity-10 text-danger p-3 d-flex align-items-start gap-3 mt-3" style="font-size: 0.75rem;">
                            <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                            <div>
                                <strong class="text-uppercase">Rupture ou stock bas sur ce magasin :</strong>
                                DA-2041 générée automatiquement (8 pièces, 1 488 $) et transmise aux achats.
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="section-title mt-5">DERNIERS MOUVEMENTS <small class="text-muted fw-normal ms-2">STOCK_MOVEMENTS</small></div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" style="font-size: 0.75rem;">
                                <thead class="bg-light text-muted text-uppercase">
                                    <tr style="font-size: 0.65rem;">
                                        <th class="border-0">DATE</th>
                                        <th class="border-0">TYPE</th>
                                        <th class="border-0">MAGASIN</th>
                                        <th class="border-0 text-center">QUANTITÉ</th>
                                        <th class="border-0">OT / DOCUMENT</th>
                                        <th class="border-0">UTILISATEUR</th>
                                        <th class="border-0 text-end">SOLDE APRÈS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($mouvements)): ?>
                                        <tr><td colspan="7" class="text-center text-muted py-3">Aucun mouvement enregistré.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($mouvements as $mvt): ?>
                                        <tr>
                                            <td class="text-muted"><?= date('d/m H:i', strtotime($mvt['date_mouvement'])) ?></td>
                                            <td>
                                                <span class="badge <?= $mvt['type_mouvement'] == 'ENTREE' ? 'bg-etasi-emerald' : 'bg-etasi-rose' ?> bg-opacity-10 <?= $mvt['type_mouvement'] == 'ENTREE' ? 'text-etasi-emerald' : 'text-etasi-rose' ?> border-0">
                                                    <?= $mvt['type_mouvement'] == 'ENTREE' ? 'Entrée 101' : 'Sortie 201' ?>
                                                </span>
                                            </td>
                                            <td class="text-muted"><?= htmlspecialchars($mvt['nom_location'] ?: 'Central') ?></td>
                                            <td class="text-center fw-bold <?= $mvt['type_mouvement'] == 'ENTREE' ? 'text-etasi-emerald' : 'text-etasi-rose' ?>">
                                                <?= $mvt['type_mouvement'] == 'ENTREE' ? '+' : '-' ?><?= $mvt['quantite'] ?>
                                            </td>
                                            <td class="text-muted"><?= $mvt['commentaire'] ?: '---' ?></td>
                                            <td class="text-muted"><?= htmlspecialchars($mvt['nom_utilisateur'] ?: 'Système') ?></td>
                                            <td class="text-end fw-bold">?</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

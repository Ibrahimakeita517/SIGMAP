<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

// Seul le Superadmin peut faire des transferts inter-sites
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'SUPERADMIN') {
    header('Location: index.php');
    exit;
}

$message = "";
$error = "";

// Traitement du transfert
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'transfert') {
    $source_article_id = intval($_POST['source_article_id']);
    $dest_site_id = intval($_POST['dest_site_id']);
    $quantite = intval($_POST['quantite']);

    try {
        $pdo->beginTransaction();

        // 1. Vérifier l'article source
        $stmt = $pdo->prepare("SELECT a.*, u.nom_complet as nom_site FROM articles a JOIN utilisateurs u ON a.admin_id = u.id WHERE a.id = ?");
        $stmt->execute([$source_article_id]);
        $art_source = $stmt->fetch();

        if (!$art_source || $art_source['stock_actuel'] < $quantite) {
            throw new Exception("Stock insuffisant ou article introuvable sur le site source.");
        }

        // 2. Vérifier si l'article existe sur le site destination (par code_article)
        // On pourrait aussi vouloir spécifier la localisation de destination ici,
        // mais pour simplifier on va chercher l'article global du site ou en créer un sans localisation précise par défaut
        $stmt = $pdo->prepare("SELECT id FROM articles WHERE admin_id = ? AND code_article = ?");
        $stmt->execute([$dest_site_id, $art_source['code_article']]);
        $art_dest_id = $stmt->fetchColumn();

        if (!$art_dest_id) {
            // Créer l'article sur le site de destination s'il n'existe pas
            $stmt = $pdo->prepare("INSERT INTO articles (admin_id, location_id, code_article, designation, categorie, prix_unitaire, stock_actuel, seuil_alerte)
                                   VALUES (?, NULL, ?, ?, ?, ?, 0, ?)");
            $stmt->execute([
                $dest_site_id,
                $art_source['code_article'],
                $art_source['designation'],
                $art_source['categorie'],
                $art_source['prix_unitaire'],
                $art_source['seuil_alerte']
            ]);
            $art_dest_id = $pdo->lastInsertId();
        }

        // 3. Effectuer la sortie sur le site source
        $stmt = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel - ? WHERE id = ?");
        $stmt->execute([$quantite, $source_article_id]);

        $stmt = $pdo->prepare("INSERT INTO mouvements (article_id, location_id, type_mouvement, quantite, commentaire) VALUES (?, ?, 'SORTIE', ?, ?)");
        $stmt->execute([$source_article_id, $art_source['location_id'], $quantite, "TRANSFERT VERS " . $dest_site_id]);

        // 4. Effectuer l'entrée sur le site destination
        $stmt = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel + ? WHERE id = ?");
        $stmt->execute([$quantite, $art_dest_id]);

        $stmt = $pdo->prepare("INSERT INTO mouvements (article_id, location_id, type_mouvement, quantite, commentaire) VALUES (?, NULL, 'ENTREE', ?, ?)");
        $stmt->execute([$art_dest_id, $quantite, "TRANSFERT DEPUIS " . $art_source['nom_site']]);

        $pdo->commit();
        $message = "Transfert de $quantite unité(s) réussi !";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Liste des sites pour les sélecteurs
$sites = $pdo->query("SELECT id, nom_complet AS nom_site FROM utilisateurs WHERE role = 'ADMIN'")->fetchAll();

// Liste des articles par site pour le sélecteur source (via AJAX ou préchargé)
$articles_par_site = [];
foreach ($sites as $site) {
    $stmt = $pdo->prepare("SELECT id, code_article, designation, stock_actuel FROM articles WHERE admin_id = ? AND stock_actuel > 0");
    $stmt->execute([$site['id']]);
    $articles_par_site[$site['id']] = $stmt->fetchAll();
}

require_once 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center pt-3 pb-2 mb-4 border-bottom">
    <h1 class="h2 fw-bold text-etasi-dark"><i class="bi bi-arrow-left-right me-2 text-emerald"></i>Transfert Inter-Sites</h1>
    <a href="stock.php" class="btn btn-outline-dark fw-bold px-3"><i class="bi bi-box-seam me-2"></i>RETOUR AUX STOCKS</a>
</div>

<div class="row justify-content-center">
    <div class="col-xl-8">
        <div class="card border-0 shadow-lg overflow-hidden" style="border-radius: 24px;">
            <div class="card-header bg-etasi-dark text-white py-4 px-4 border-0">
                <div class="d-flex align-items-center">
                    <div class="bg-emerald text-white rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="bi bi-arrow-left-right fs-5"></i>
                    </div>
                    <div>
                        <h5 class="mb-0 fw-bold">Nouveau Transfert Logistique</h5>
                        <small class="text-white-50">Déplacez du matériel entre vos différents sites d'exploitation</small>
                    </div>
                </div>
            </div>
            <div class="card-body p-4">
                <form method="POST" id="transferForm">
                    <input type="hidden" name="action" value="transfert">

                    <div class="row g-3">
                        <!-- SOURCE -->
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 bg-light border-start border-4 border-emerald h-100">
                                <label class="small fw-bold text-emerald mb-2 d-block text-uppercase" style="font-size: 0.65rem;">SITE SOURCE (DÉPART)</label>
                                <select class="form-select form-select-sm border-0 shadow-sm" id="source_site" required onchange="updateArticles()">
                                    <option value="">Origine...</option>
                                    <?php foreach ($sites as $site): ?>
                                        <option value="<?= $site['id'] ?>"><?= htmlspecialchars($site['nom_site']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- DESTINATION -->
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 bg-light border-start border-4 border-primary h-100">
                                <label class="small fw-bold text-primary mb-2 d-block text-uppercase" style="font-size: 0.65rem;">SITE DESTINATION (ARRIVÉE)</label>
                                <select name="dest_site_id" class="form-select form-select-sm border-0 shadow-sm" required>
                                    <option value="">Destination...</option>
                                    <?php foreach ($sites as $site): ?>
                                        <option value="<?= $site['id'] ?>"><?= htmlspecialchars($site['nom_site']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- ARTICLE -->
                        <div class="col-12">
                            <label class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.65rem;">Pièce / Article à transférer</label>
                            <select name="source_article_id" id="source_article" class="form-select form-select-sm border-2 shadow-sm" required disabled onchange="updateMaxQty()">
                                <option value="">Sélectionnez un site source...</option>
                            </select>
                            <div id="stock_info" class="mt-1"></div>
                        </div>

                        <!-- QUANTITÉ -->
                        <div class="col-md-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.65rem;">Quantité</label>
                            <div class="input-group input-group-sm shadow-sm">
                                <span class="input-group-text bg-white"><i class="bi bi-hash"></i></span>
                                <input type="number" name="quantite" id="quantite" class="form-control" required min="1" disabled placeholder="0">
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="alert bg-light border-0 rounded-3 p-3 d-flex align-items-start mb-0">
                                <i class="bi bi-info-circle-fill text-emerald fs-5 me-2"></i>
                                <div style="font-size: 0.75rem;">
                                    <span class="fw-bold text-emerald d-block mb-1">Règle de Gestion</span>
                                    L'identification se fait par le <strong>Code Article</strong>. Le stock sera déduit de la source et ajouté à la destination instantanément.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="btn bg-emerald text-white w-100 py-2 fw-bold shadow-sm">
                            <i class="bi bi-arrow-left-right me-2"></i> CONFIRMER LE TRANSFERT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    .bg-emerald { background-color: var(--etasi-emerald) !important; }
    .text-emerald { color: var(--etasi-emerald) !important; }
    .border-emerald { border-color: var(--etasi-emerald) !important; }
    .bg-primary-subtle { background-color: #e0e7ff; }
    .form-select-lg, .form-control-lg { font-size: 1rem; }
    .form-label { letter-spacing: 0.5px; }
</style>


<script>
const articlesData = <?= json_encode($articles_par_site) ?>;

function updateArticles() {
    const siteId = document.getElementById('source_site').value;
    const articleSelect = document.getElementById('source_article');
    const qtyInput = document.getElementById('quantite');

    articleSelect.innerHTML = '<option value="">Choisir l\'article...</option>';

    if (siteId && articlesData[siteId]) {
        articlesData[siteId].forEach(art => {
            const opt = document.createElement('option');
            opt.value = art.id;
            opt.dataset.stock = art.stock_actuel;
            opt.textContent = `${art.code_article} - ${art.designation} (Stock: ${art.stock_actuel})`;
            articleSelect.appendChild(opt);
        });
        articleSelect.disabled = false;
        qtyInput.disabled = false;
    } else {
        articleSelect.disabled = true;
        qtyInput.disabled = true;
    }
    updateMaxQty();
}

function updateMaxQty() {
    const articleSelect = document.getElementById('source_article');
    const qtyInput = document.getElementById('quantite');
    const stockInfo = document.getElementById('stock_info');

    const selectedOption = articleSelect.options[articleSelect.selectedIndex];
    if (selectedOption && selectedOption.dataset.stock) {
        const stock = selectedOption.dataset.stock;
        qtyInput.max = stock;
        stockInfo.innerHTML = `<span class="badge bg-emerald">Stock disponible: ${stock}</span>`;
    } else {
        stockInfo.innerHTML = '';
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>

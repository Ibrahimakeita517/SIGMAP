<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('manage_stock');

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type_mouvement = $_POST['type_mouvement'] ?? 'SORTIE';
    $location_id = $_POST['location_id'] ?? null;
    $date_mouvement = $_POST['date_mouvement'] ?? date('Y-m-d H:i:s');
    $reference_doc = $_POST['reference_doc'] ?? '';
    $machine_id = !empty($_POST['machine_id']) ? intval($_POST['machine_id']) : null;
    $intervenant = $_POST['intervenant'] ?? '';

    $articles_ids = $_POST['articles'] ?? [];
    $quantites = $_POST['quantites'] ?? [];

    if (!empty($articles_ids)) {
        try {
            $pdo->beginTransaction();

            $stmt_mvt = $pdo->prepare("INSERT INTO mouvements (article_id, location_id, type_mouvement, quantite, machine_id, reference_doc, intervenant, date_mouvement) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_update = $pdo->prepare("UPDATE articles SET stock_actuel = stock_actuel " . ($type_mouvement === 'ENTREE' ? '+' : '-') . " ? WHERE id = ?");

            // Préparation pour la mise à jour du coût de l'OT
            $stmt_get_price = $pdo->prepare("SELECT prix_unitaire FROM articles WHERE id = ?");
            $stmt_upd_ot_cost = null;
            if (!empty($reference_doc) && ($type_mouvement === 'SORTIE' || $type_mouvement === 'RETOUR')) {
                $op = ($type_mouvement === 'SORTIE') ? '+' : '-';
                $stmt_upd_ot_cost = $pdo->prepare("UPDATE work_orders SET cout_reel = cout_reel $op ? WHERE numero_ot = ?");
            }

            foreach ($articles_ids as $index => $art_id) {
                $qty = intval($quantites[$index]);
                if ($qty <= 0) continue;

                $stmt_mvt->execute([$art_id, $location_id, $type_mouvement, $qty, $machine_id, $reference_doc, $intervenant, $date_mouvement]);
                $stmt_update->execute([$qty, $art_id]);

                // Mise à jour du coût réel de l'OT si applicable
                if ($stmt_upd_ot_cost) {
                    $stmt_get_price->execute([$art_id]);
                    $prix = $stmt_get_price->fetchColumn() ?: 0;
                    $stmt_upd_ot_cost->execute([$prix * $qty, $reference_doc]);
                }
            }

            $pdo->commit();
            header("Location: stock_flux.php?success=1");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// Données pour les selects
$locations = $pdo->prepare("SELECT id, nom_location FROM locations WHERE " . get_isolation_sql());
$locations->execute();
$locations = $locations->fetchAll();

$machines = $pdo->prepare("SELECT id, designation, code_engin FROM machines WHERE " . get_isolation_sql());
$machines->execute();
$machines = $machines->fetchAll();

// On récupère la liste des articles pour le sélecteur
$all_articles = $pdo->prepare("SELECT id, code_article, designation, stock_actuel FROM articles WHERE " . get_isolation_sql());
$all_articles->execute();
$all_articles = $all_articles->fetchAll();

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f8fafc; min-height: 100vh; font-family: 'Inter', sans-serif;">
    <!-- HEADER -->
    <div class="px-4 py-3 bg-white border-bottom shadow-sm">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <small class="text-etasi-rose fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 3 — STOCK</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.5rem;">Mouvements de stock — entrée, sortie, retour</h2>
            </div>
            <div class="text-end">
                <small class="text-muted" style="font-size: 0.75rem;">Un seul écran de saisie, quatre types de mouvement : le document généré dépend du type choisi.</small>
            </div>
        </div>
    </div>

    <div class="p-4">
        <form method="POST" id="mouvementForm">
            <!-- ENTITÉ INFO & ACTIONS -->
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="d-flex align-items-center">
                            <span class="badge bg-warning text-dark me-3 fw-bold px-2 py-1" style="font-size: 0.75rem; border-radius: 4px;">ENTITÉ 3-3</span>
                            <h5 class="mb-0 fw-bold text-etasi-dark" style="font-size: 1rem;">Saisie d'un mouvement</h5>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <span class="text-muted small me-3">Écran secondaire - saisie rapide <strong class="text-dark">STOCK_MOVEMENTS</strong></span>
                            <button type="button" class="btn btn-sm btn-outline-secondary px-3 fw-bold">Filtre</button>
                            <button type="submit" class="btn btn-sm btn-etasi-dark px-4 fw-bold text-white" style="background-color: #1e293b;">Enregistrer</button>
                            <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 32px; height: 32px; font-size: 0.7rem;">AD</div>
                        </div>
                    </div>

                    <nav aria-label="breadcrumb" class="mb-4">
                        <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
                            <li class="breadcrumb-item"><a href="stock.php" class="text-decoration-none text-muted">Stock</a></li>
                            <li class="breadcrumb-item active fw-bold text-dark">Mouvements</li>
                            <li class="ms-auto"><input type="text" class="form-control form-control-sm border-0 bg-light" placeholder="Rechercher..." style="width: 200px;"></li>
                        </ol>
                    </nav>

                    <div class="row g-4">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Type de mouvement *</label>
                            <select name="type_mouvement" class="form-select border-0 bg-light fw-bold" required>
                                <option value="SORTIE">Sortie sur ordre (261)</option>
                                <option value="ENTREE">Entrée sur commande (101)</option>
                                <option value="RETOUR">Retour magasin (262)</option>
                                <option value="TRANSFERT">Transfert inter-site</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Magasin *</label>
                            <select name="location_id" class="form-select border-0 bg-light fw-bold" required>
                                <?php foreach($locations as $loc): ?>
                                    <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['nom_location']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Date</label>
                            <input type="date" name="date_mouvement" class="form-control border-0 bg-light fw-bold" value="<?= date('Y-m-d') ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Ordre de travail *</label>
                            <input type="text" name="reference_doc" class="form-control border-0 bg-light text-primary fw-bold" placeholder="Ex: OT-10245" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Machine</label>
                            <select name="machine_id" class="form-select border-0 bg-light fw-bold">
                                <option value="">-- Sélectionner une machine --</option>
                                <?php foreach($machines as $m): ?>
                                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['code_engin'] . ' - ' . $m['designation']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Réceptionné par</label>
                            <input type="text" name="intervenant" class="form-control border-0 bg-light fw-bold" placeholder="Nom de l'agent">
                        </div>
                    </div>
                </div>
            </div>

            <!-- TABLEAU DES ARTICLES -->
            <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 12px;">
                <table class="table align-middle mb-0" id="articlesTable">
                    <thead class="bg-light">
                        <tr class="text-muted small text-uppercase fw-bold" style="font-size: 0.65rem;">
                            <th class="ps-4 py-3" style="width: 200px;">Article</th>
                            <th class="py-3">Désignation</th>
                            <th class="py-3 text-center">Réservé</th>
                            <th class="py-3 text-center" style="width: 120px;">Quantité *</th>
                            <th class="py-3 text-center">Dispo. après</th>
                            <th class="py-3 text-center">Contrôle</th>
                            <th class="py-3 pe-4 text-end" style="width: 50px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="article-row">
                            <td class="ps-4">
                                <select name="articles[]" class="form-select form-select-sm border-0 bg-transparent fw-bold article-select" onchange="updateRow(this)">
                                    <option value="">Sélectionner...</option>
                                    <?php foreach($all_articles as $art): ?>
                                        <option value="<?= $art['id'] ?>" data-designation="<?= htmlspecialchars($art['designation']) ?>" data-stock="<?= $art['stock_actuel'] ?>">
                                            <?= htmlspecialchars($art['code_article']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="text-muted small designation-cell">-</td>
                            <td class="text-center text-muted small">-</td>
                            <td class="text-center">
                                <input type="number" name="quantites[]" class="form-control form-control-sm text-center border-0 bg-light fw-bold qty-input" value="0" min="0" oninput="updateRow(this)">
                            </td>
                            <td class="text-center fw-bold dispo-cell">-</td>
                            <td class="text-center control-cell">
                                <span class="badge bg-light text-muted">En attente</span>
                            </td>
                            <td class="pe-4 text-end">
                                <button type="button" class="btn btn-sm text-danger border-0" onclick="removeRow(this)"><i class="bi bi-trash"></i></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="p-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="addRow()">
                        <i class="bi bi-plus-lg me-1"></i> Ajouter une ligne
                    </button>
                </div>
            </div>

            <!-- ALERTES ET BLOCAGE -->
            <div id="alertContainer" class="mt-4">
                <!-- Les alertes s'afficheront ici dynamiquement -->
            </div>
        </form>
    </div>
</div>

<style>
    .form-select, .form-control { border-radius: 6px; }
    .bg-etasi-emerald { background-color: var(--etasi-sand) !important; }
    .bg-etasi-rose { background-color: #f43f5e !important; }
    .text-etasi-rose { color: #f43f5e !important; }
    .badge-conforme { background-color: #fef3c7; color: #78350f; }
    .badge-insuffisant { background-color: #fee2e2; color: #991b1b; }
    .row-insuffisant { background-color: #fff7ed; }
</style>

<script>
function addRow() {
    const tbody = document.querySelector('#articlesTable tbody');
    const firstRow = tbody.querySelector('tr');
    const newRow = firstRow.cloneNode(true);

    newRow.querySelectorAll('input').forEach(input => input.value = '0');
    newRow.querySelectorAll('select').forEach(select => select.selectedIndex = 0);
    newRow.querySelector('.designation-cell').innerText = '-';
    newRow.querySelector('.dispo-cell').innerText = '-';
    newRow.querySelector('.control-cell').innerHTML = '<span class="badge bg-light text-muted">En attente</span>';
    newRow.classList.remove('row-insuffisant');

    tbody.appendChild(newRow);
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.article-row');
    if (rows.length > 1) {
        btn.closest('tr').remove();
        checkGlobalStock();
    }
}

function updateRow(el) {
    const row = el.closest('tr');
    const select = row.querySelector('.article-select');
    const qtyInput = row.querySelector('.qty-input');
    const option = select.options[select.selectedIndex];

    if (option && option.value !== "") {
        const designation = option.getAttribute('data-designation');
        const stockActuel = parseInt(option.getAttribute('data-stock'));
        const qty = parseInt(qtyInput.value) || 0;
        const type = document.querySelector('[name="type_mouvement"]').value;

        row.querySelector('.designation-cell').innerText = designation;

        let dispoApres;
        if (type === 'SORTIE') {
            dispoApres = stockActuel - qty;
        } else {
            dispoApres = stockActuel + qty;
        }

        const dispoCell = row.querySelector('.dispo-cell');
        dispoCell.innerText = dispoApres;

        const controlCell = row.querySelector('.control-cell');
        if (type === 'SORTIE' && dispoApres < 0) {
            controlCell.innerHTML = '<span class="badge badge-insuffisant">Stock insuffisant</span>';
            row.classList.add('row-insuffisant');
            dispoCell.classList.add('text-etasi-rose');
        } else {
            controlCell.innerHTML = '<span class="badge badge-conforme">Conforme</span>';
            row.classList.remove('row-insuffisant');
            dispoCell.classList.remove('text-etasi-rose');
        }
    }

    checkGlobalStock();
}

function checkGlobalStock() {
    const alertContainer = document.getElementById('alertContainer');
    const insuffisantRows = document.querySelectorAll('.row-insuffisant');

    if (insuffisantRows.length > 0) {
        let msg = '<div class="alert alert-danger border-0 shadow-sm d-flex align-items-center" style="background-color: #fee2e2; color: #991b1b; border-radius: 8px;">';
        msg += '<i class="bi bi-exclamation-circle-fill me-3 fs-4"></i>';
        msg += '<div><strong class="d-block">Écart bloquant :</strong> quantité demandée supérieure au disponible. La ligne ne peut pas être validée.</div>';
        msg += '</div>';
        alertContainer.innerHTML = msg;
        document.querySelector('button[type="submit"]').disabled = true;
    } else {
        alertContainer.innerHTML = '';
        document.querySelector('button[type="submit"]').disabled = false;
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>

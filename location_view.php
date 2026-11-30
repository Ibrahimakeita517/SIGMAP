<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

// Récupérer les détails de la localisation avec les stats
$query = "SELECT l.*,
          (SELECT COUNT(*) FROM machines m WHERE m.location_id = l.id) as total_machines,
          (SELECT COUNT(*) FROM machines m WHERE m.location_id = l.id AND m.etat = 'EN PANNE') as machines_arretees,
          (SELECT COUNT(*) FROM machines m WHERE m.location_id = l.id AND m.etat = 'OPÉRATIONNEL') as machines_dispo,
          (SELECT SUM(montant_alloue) FROM budgets b WHERE b.location_id = l.id AND b.statut = 'ACTIF') as budget_total,
          (SELECT SUM(montant_consomme) FROM budgets b WHERE b.location_id = l.id AND b.statut = 'ACTIF') as budget_consomme,
          (SELECT COUNT(*) FROM articles a WHERE a.location_id = l.id) as total_magasins,
          (SELECT COUNT(*) FROM purchase_orders po WHERE po.location_id = l.id AND po.statut NOT IN ('LIVRÉ', 'ANNULÉ')) as da_en_cours
          FROM locations l
          WHERE l.id = ?";

$stmt = $pdo->prepare($query);
$stmt->execute([$id]);
$loc = $stmt->fetch();

if (!$loc) {
    header("Location: locations.php");
    exit;
}

// Sécurité RBAC
if (!$is_superadmin && $loc['admin_id'] != $user_id) {
    die("Accès non autorisé.");
}

$dispo_pct = $loc['total_machines'] > 0 ? round(($loc['machines_dispo'] / $loc['total_machines']) * 100, 1) : 100;
$budget_pct = ($loc['budget_total'] > 0) ? round(($loc['budget_consomme'] / $loc['budget_total']) * 100) : 0;

require_once 'includes/header.php';
?>

<!-- FIL D'ARIANE & TOOLS -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-3">
        <span class="badge bg-warning text-dark fw-bold px-2 py-1" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 1-1</span>
        <h6 class="mb-0 fw-bold text-etasi-dark small">Fiche site — <?= htmlspecialchars($loc['nom_location']) ?></h6>
    </div>
    <div class="d-flex align-items-center gap-2">
        <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran secondaire · Object Page <strong>SITES</strong> | Onglets : identité, périmètre, budget</small>
    </div>
</div>

<div class="bg-light p-2 border rounded mb-4 d-flex justify-content-between align-items-center">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
            <li class="breadcrumb-item"><a href="locations.php" class="text-decoration-none text-muted">Sites</a></li>
            <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page"><?= $loc['code_location'] ?></li>
            <li class="ms-3">
                 <input type="text" class="form-control form-control-sm border-0 bg-white" placeholder="Rechercher..." style="width: 150px; font-size: 0.7rem; height: 24px; border-radius: 12px;">
            </li>
        </ol>
    </nav>
    <div class="d-flex gap-2">
        <button class="btn btn-sm btn-white border px-3 fw-bold text-dark" style="font-size: 0.7rem;">Filtre</button>
        <button class="btn btn-sm btn-etasi-dark text-white fw-bold px-2" style="font-size: 0.7rem;">AD</button>
    </div>
</div>

<!-- HEADER SITE -->
<div class="row mb-4">
    <div class="col-md-8">
        <small class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem; letter-spacing: 1px;">SITE - CODE <?= $loc['code_location'] ?> - ENTITÉ JURIDIQUE <?= $loc['code_location'] ?></small>
        <h2 class="fw-800 text-etasi-dark mb-2"><?= htmlspecialchars($loc['nom_location']) ?></h2>
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge bg-success-subtle text-success border border-success px-2 py-1" style="font-size: 0.65rem; border-radius: 10px;">● Actif</span>
            <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.65rem; border-radius: 4px;"><?= $loc['devise'] ?></span>
            <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.65rem; border-radius: 4px;"><?= $loc['total_machines'] ?> machines</span>
            <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.65rem; border-radius: 4px;"><?= $loc['total_magasins'] ?> magasins</span>
            <span class="badge bg-warning-subtle text-warning border border-warning px-2 py-1" style="font-size: 0.65rem; border-radius: 4px;">Budget 2024 ouvert</span>
        </div>
    </div>
    <div class="col-md-4">
        <div class="d-flex gap-2 justify-content-end">
            <div class="card shadow-sm border-0 text-center p-2" style="width: 110px; border-radius: 8px;">
                <small class="text-muted fw-bold" style="font-size: 0.55rem; display: block;">DISPONIBILITÉ</small>
                <div class="fw-800 text-etasi-dark fs-5"><?= $dispo_pct ?> <small style="font-size: 0.6rem;">%</small></div>
                <small class="text-muted" style="font-size: 0.5rem;">objectif 92 %</small>
            </div>
            <div class="card shadow-sm border-0 text-center p-2" style="width: 110px; border-radius: 8px;">
                <small class="text-muted fw-bold" style="font-size: 0.55rem; display: block;">MACHINES ARRÊTÉES</small>
                <div class="fw-800 text-danger fs-5"><?= $loc['machines_arretees'] ?></div>
                <small class="text-danger" style="font-size: 0.5rem;">2 critiques</small>
            </div>
            <div class="card shadow-sm border-0 p-2 position-relative" style="width: 160px; border-radius: 8px; border-top: 3px solid var(--etasi-gold) !important;">
                <small class="text-muted fw-bold" style="font-size: 0.55rem; display: block;">BUDGET CONSOMMÉ</small>
                <div class="d-flex justify-content-between align-items-end">
                    <div class="fw-800 text-etasi-dark fs-5"><?= $budget_pct ?> <small style="font-size: 0.6rem;">%</small></div>
                </div>
                <div class="progress mt-1" style="height: 4px;">
                    <div class="progress-bar bg-warning" style="width: <?= $budget_pct ?>%"></div>
                </div>
                <small class="text-muted" style="font-size: 0.5rem;"><?= number_format($loc['budget_consomme']/1000000, 2) ?> M$ / <?= number_format($loc['budget_total']/1000000, 2) ?> M$</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- COLONNE GAUCHE: IDENTIFICATION & ADRESSE -->
    <div class="col-lg-4">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">IDENTIFICATION</h6>
        <div class="row mb-3">
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Code site *</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['code_location'] ?></span>
            </div>
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Société comptable</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['societe_comptable'] ?: 'SGMD' ?></span>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Nom du site *</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= htmlspecialchars($loc['nom_location']) ?></span>
            </div>
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Périmètre analytique</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['perimetre_analytique'] ?: 'K100' ?></span>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Pays</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;">Guinée</span>
            </div>
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Région</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;">Kankan</span>
            </div>
        </div>
        <div class="row mb-4">
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Devise locale *</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['devise'] ?></span>
            </div>
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Fuseau horaire</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['fuseau_horaire'] ?></span>
            </div>
        </div>

        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">ADRESSE ET POSITION</h6>
        <div class="mb-3">
            <small class="text-muted d-block" style="font-size: 0.65rem;">Adresse</small>
            <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['adresse'] ?: 'Route de Kankan, PK 42' ?></span>
        </div>
        <div class="row mb-3">
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Latitude</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['latitude'] ?: '10,6521' ?></span>
            </div>
            <div class="col-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Longitude</small>
                <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;"><?= $loc['longitude'] ?: '-8,7014' ?></span>
            </div>
        </div>
    </div>

    <!-- COLONNE DROITE: RESPONSABLES & PÉRIMÈTRE -->
    <div class="col-lg-8">
        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">POSTE DE TRAVAIL — REPÈRES DU SITE</h6>
        <div class="row mb-4">
            <div class="col-md-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Responsable de site *</small>
                <a href="#" class="fw-bold text-etasi-royal text-decoration-none" style="font-size: 0.75rem; border-bottom: 1px dashed;"><?= $loc['responsable_site'] ?: 'I. Camara' ?></a>
                <div class="mt-2">
                    <small class="text-muted d-block" style="font-size: 0.65rem;">Groupe de planification</small>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;">MEC-MIN</span>
                </div>
            </div>
            <div class="col-md-6">
                <small class="text-muted d-block" style="font-size: 0.65rem;">Responsable maintenance</small>
                <a href="#" class="fw-bold text-etasi-royal text-decoration-none" style="font-size: 0.75rem; border-bottom: 1px dashed;"><?= $loc['responsable_maintenance'] ?: 'A. Diallo' ?></a>
                <div class="mt-2">
                    <small class="text-muted d-block" style="font-size: 0.65rem;">Atelier référent</small>
                    <span class="fw-bold text-etasi-dark" style="font-size: 0.75rem;">ATL-MEC</span>
                </div>
            </div>
        </div>

        <h6 class="fw-bold text-etasi-dark border-start border-etasi-gold border-3 ps-2 mb-3" style="font-size: 0.75rem;">PÉRIMÈTRE RATTACHÉ</h6>
        <div class="card shadow-none border-0 bg-light rounded-0">
            <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.75rem;">
                <thead>
                    <tr class="text-muted" style="font-size: 0.65rem;">
                        <th class="border-0 bg-light ps-3">OBJET</th>
                        <th class="border-0 bg-light">NOMBRE</th>
                        <th class="border-0 bg-light text-end pe-3">VOIR</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="ps-3 border-0 py-2">Machines installées</td>
                        <td class="border-0 py-2 fw-bold"><?= $loc['total_machines'] ?></td>
                        <td class="border-0 py-2 text-end pe-3"><a href="machines.php?loc_id=<?= $loc['id'] ?>" class="text-etasi-royal text-decoration-none small">Fiche machine →</a></td>
                    </tr>
                    <tr>
                        <td class="ps-3 border-0 py-2">Magasins</td>
                        <td class="border-0 py-2 fw-bold"><?= $loc['total_magasins'] ?></td>
                        <td class="border-0 py-2 text-end pe-3"><a href="stock.php?location_id=<?= $loc['id'] ?>" class="text-etasi-royal text-decoration-none small">Fiche magasin →</a></td>
                    </tr>
                    <tr>
                        <td class="ps-3 border-0 py-2">Budgets ouverts</td>
                        <td class="border-0 py-2 fw-bold">1</td>
                        <td class="border-0 py-2 text-end pe-3"><a href="achats.php?loc_id=<?= $loc['id'] ?>" class="text-etasi-royal text-decoration-none small">Fiche budget →</a></td>
                    </tr>
                    <tr>
                        <td class="ps-3 border-0 py-2">Utilisateurs rattachés</td>
                        <td class="border-0 py-2 fw-bold">37</td>
                        <td class="border-0 py-2 text-end pe-3"><a href="#" class="text-etasi-royal text-decoration-none small">Gestion des rôles →</a></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="alert alert-warning border-0 shadow-sm mt-4 d-flex align-items-center py-2 px-3" style="border-radius: 8px; background-color: #fef3c7;">
            <i class="bi bi-exclamation-triangle-fill text-warning fs-5 me-3"></i>
            <div>
                <small class="fw-bold text-dark d-block" style="font-size: 0.7rem;">Suppression impossible :</small>
                <small class="text-muted" style="font-size: 0.65rem;">le site porte encore <?= $loc['total_machines'] ?> machines, <?= $loc['total_magasins'] ?> magasins, 1 budget et <?= $loc['da_en_cours'] ?> demandes d'achat en cours.</small>
            </div>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #101114; }
    .text-etasi-royal { color: #183A9A; }
    .bg-success-subtle { background-color: #f0fdf4; }
    .bg-warning-subtle { background-color: #fffbeb; }
    .border-etasi-gold { border-color: var(--etasi-gold) !important; }
    .btn-white:hover { background: #f8fafc; }
</style>

<?php require_once 'includes/footer.php'; ?>

<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: users.php");
    exit;
}

// Récupération des infos de l'utilisateur
$stmt = $pdo->prepare("SELECT u.*, l.nom_location, l.code_location
                       FROM utilisateurs u
                       LEFT JOIN locations l ON u.location_id = l.id
                       WHERE u.id = ?");
$stmt->execute([$id]);
$u = $stmt->fetch();

if (!$u) {
    die("Utilisateur non trouvé.");
}

// Stats fictives ou réelles (selon les tables existantes)
// Pour l'instant, on va chercher le nombre d'OT assignés
$stmt_ot = $pdo->prepare("SELECT COUNT(*) FROM work_orders WHERE admin_id = ? AND statut != 'CLÔTURÉ'");
$stmt_ot->execute([$id]);
$ot_assignes = $stmt_ot->fetchColumn();

// On peut aussi imaginer des droits statiques ou une table de droits
$droits = [
    ['module' => 'Ordres de travail', 'droit' => 'Créer - saisir temps', 'color' => 'success'],
    ['module' => 'Plus-value de planning', 'droit' => 'Aucun', 'color' => 'danger'],
    ['module' => 'Stock', 'droit' => 'Consulter - demander', 'color' => 'primary'],
    ['module' => 'Demandes d\'achat', 'droit' => 'Créer (brouillon)', 'color' => 'primary'],
    ['module' => 'Budget', 'droit' => 'Aucun', 'color' => 'danger'],
    ['module' => 'Validation', 'droit' => 'Aucun', 'color' => 'danger'],
];

require_once 'includes/header.php';
?>

<div class="mb-3">
    <div class="d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center">
            <span class="badge bg-warning text-dark me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 1-2</span>
            <h6 class="mb-0 fw-bold text-etasi-dark">Fiche utilisateur — <?= htmlspecialchars($u['nom_complet']) ?></h6>
        </div>
        <div class="d-flex align-items-center gap-2">
            <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran secondaire · Object Page <strong>USERS</strong> | Onglets : profil, droits, historique</small>
            <button class="btn btn-sm btn-light border px-2 py-1"><i class="bi bi-filter"></i></button>
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; font-size: 0.7rem; font-weight: 800;">
                <?= substr($u['username'], 0, 2) ?>
            </div>
        </div>
    </div>
</div>

<div class="bg-white border rounded shadow-sm mb-4">
    <div class="p-2 border-bottom bg-light d-flex justify-content-between align-items-center">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
                <li class="breadcrumb-item"><a href="users.php" class="text-decoration-none text-muted">Utilisateurs</a></li>
                <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page"><?= htmlspecialchars($u['username']) ?></li>
            </ol>
        </nav>
        <div style="width: 200px;">
            <input type="text" class="form-control form-control-sm bg-transparent border-0" placeholder="Rechercher..." style="font-size: 0.75rem;">
        </div>
    </div>

    <div class="p-4">
        <div class="row align-items-start mb-4">
            <div class="col-md-8">
                <small class="text-muted text-uppercase fw-bold" style="font-size: 0.6rem; letter-spacing: 1px;">UTILISATEUR · <?= htmlspecialchars($u['username']) ?> · MATRICULE <?= htmlspecialchars($u['matricule'] ?? 'NON DÉFINI') ?></small>
                <h2 class="fw-800 text-etasi-dark mt-1"><?= htmlspecialchars($u['nom_complet']) ?> — <span class="text-muted fw-normal"><?= htmlspecialchars($u['role']) ?></span></h2>

                <div class="d-flex gap-2 mt-2">
                    <span class="badge bg-success-subtle text-success border border-success-subtle d-flex align-items-center">
                        <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem;"></i> Compte actif
                    </span>
                    <span class="badge bg-light text-muted border px-2">Site <?= $u['code_location'] ?? '1000' ?></span>
                    <span class="badge bg-light text-muted border px-2">Atelier <?= htmlspecialchars($u['atelier'] ?? 'NON ASSIGNÉ') ?></span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2">OT assignés : <?= $ot_assignes ?></span>
                </div>
            </div>
            <div class="col-md-4 d-flex justify-content-end gap-3">
                <div class="card border-0 bg-light p-2 text-center" style="min-width: 100px;">
                    <small class="text-muted fw-bold" style="font-size: 0.6rem; text-transform: uppercase;">Heures saisies (mois)</small>
                    <div class="fw-800 h4 mb-0">148</div>
                    <small class="text-muted" style="font-size: 0.6rem;">capacité 174 h</small>
                </div>
                <div class="card border-0 bg-light p-2 text-center" style="min-width: 100px;">
                    <small class="text-muted fw-bold" style="font-size: 0.6rem; text-transform: uppercase;">OT Traités (30 J)</small>
                    <div class="fw-800 h4 mb-0">22</div>
                    <small class="text-danger" style="font-size: 0.6rem;">dont 2 en retard</small>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-7">
                <div class="mb-4">
                    <h6 class="fw-800 text-etasi-dark mb-3 border-start border-4 border-warning ps-2">IDENTITÉ</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">IDENTIFIANT *</label>
                            <span class="fw-semibold"><?= htmlspecialchars($u['username']) ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">NOM *</label>
                            <span class="fw-semibold"><?= htmlspecialchars($u['nom'] ?? explode(' ', $u['nom_complet'])[1] ?? $u['nom_complet']) ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">PRÉNOM *</label>
                            <span class="fw-semibold"><?= htmlspecialchars($u['prenom'] ?? explode(' ', $u['nom_complet'])[0] ?? '') ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">COURRIEL *</label>
                            <span class="text-muted"><?= htmlspecialchars($u['email'] ?? strtolower($u['username']).'@etasi-mining.com') ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">TÉLÉPHONE</label>
                            <span class="text-muted"><?= htmlspecialchars($u['telephone'] ?? '+224 622 ...') ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">MATRICULE</label>
                            <span class="text-muted"><?= htmlspecialchars($u['matricule'] ?? '004512') ?></span>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <h6 class="fw-800 text-etasi-dark mb-3 border-start border-4 border-warning ps-2">RATTACHEMENT OPÉRATIONNEL</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">SITE *</label>
                            <a href="location_view.php?id=<?= $u['location_id'] ?>" class="text-etasi-royal fw-bold text-decoration-none border-bottom border-primary"><?= htmlspecialchars($u['nom_location'] ?? 'Mandiana (1000)') ?></a>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">ATELIER *</label>
                            <span class="fw-semibold"><?= htmlspecialchars($u['atelier'] ?? 'ATL-HYD') ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">RÔLE *</label>
                            <span class="fw-semibold"><?= htmlspecialchars($u['role']) ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">VALIDE JUSQU'AU</label>
                            <span class="fw-semibold"><?= $u['date_validite'] ? date('d/m/Y', strtotime($u['date_validite'])) : '31/12/2026' ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">PLAFOND D'ENGAGEMENT</label>
                            <span class="text-muted"><?= $u['plafond'] > 0 ? number_format($u['plafond'], 0, '.', ' ') . ' $' : 'Non applicable' ?></span>
                        </div>
                        <div class="col-md-4">
                            <label class="text-muted small fw-bold d-block mb-1">COMPTE</label>
                            <span class="fw-semibold"><?= $u['statut'] ?? 'Actif' ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-5">
                <h6 class="fw-800 text-etasi-dark mb-3 border-start border-4 border-warning ps-2">DROITS ACCORDÉS</h6>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover mb-0" style="font-size: 0.75rem;">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-3 py-2 text-muted">MODULE</th>
                                <th class="py-2 text-muted">DROIT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($droits as $d): ?>
                            <tr>
                                <td class="ps-3 py-2 fw-semibold text-etasi-dark"><?= $d['module'] ?></td>
                                <td class="py-2">
                                    <span class="badge bg-<?= $d['color'] ?>-subtle text-<?= $d['color'] ?> px-2 py-1" style="border-radius: 10px;">
                                        <?= $d['droit'] ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 p-3 bg-primary-subtle rounded border border-primary-subtle d-flex align-items-start">
                    <i class="bi bi-info-circle-fill text-primary me-2 mt-1"></i>
                    <div style="font-size: 0.75rem;">
                        <strong class="text-primary">Cloisonnement :</strong> cet utilisateur ne voit que le site <?= $u['code_location'] ?? '1000' ?>. Il ne peut pas créer d'OT sur une machine de Fausse Profondeur.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-royal { color: #183A9A; }
    .bg-success-subtle { background-color: #e6fffa; color: #38a169; }
    .bg-primary-subtle { background-color: #e6f0ff; color: #183A9A; }
    .bg-danger-subtle { background-color: #fff5f5; color: #e53e3e; }
    .text-success { color: #38a169 !important; }
    .text-primary { color: #183A9A !important; }
    .text-danger { color: #e53e3e !important; }
    .border-success-subtle { border-color: #b2f5ea !important; }
    .border-primary-subtle { border-color: #c3dafe !important; }
</style>

<?php require_once 'includes/footer.php'; ?>

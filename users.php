<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

// Traitement de l'ajout d'un utilisateur
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $username = strtoupper(trim($_POST['username']));
    $nom = trim($_POST['nom_complet']);
    $role = $_POST['role'];
    $atelier = $_POST['atelier'];
    $plafond = floatval($_POST['plafond']);
    $loc_id = intval($_POST['location_id']);
    $password = password_hash('8322', PASSWORD_DEFAULT); // Mot de passe par défaut

    try {
        $stmt = $pdo->prepare("INSERT INTO utilisateurs (username, password, nom_complet, role, location_id, atelier, plafond, statut) VALUES (?, ?, ?, ?, ?, ?, ?, 'Actif')");
        $stmt->execute([$username, $password, $nom, $role, $loc_id, $atelier, $plafond]);
        header("Location: users.php?success=user_created");
        exit;
    } catch (PDOException $e) {
        $error_msg = "Erreur : " . $e->getMessage();
    }
}

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN');

$search = $_GET['q'] ?? '';
$role_filter = $_GET['role'] ?? '';
$loc_filter = $_GET['location_id'] ?? '';
$status_filter = $_GET['statut'] ?? '';

$params = [];
$conditions = [];

// Isolation des données par site si non superadmin
if (!$is_superadmin) {
    $loc_id = intval($_SESSION['location_id'] ?? 0);
    if ($loc_id > 0) {
        $conditions[] = "(u.location_id = :loc_id_iso OR u.id = :aid_self)";
        $params['loc_id_iso'] = $loc_id;
    } else {
        $conditions[] = "u.id = :aid_self";
    }
    $params['aid_self'] = $user_id;
}

if (!empty($search)) {
    $conditions[] = "(u.username LIKE :s1 OR u.nom_complet LIKE :s2 OR u.role LIKE :s3)";
    $params['s1'] = "%$search%";
    $params['s2'] = "%$search%";
    $params['s3'] = "%$search%";
}

if (!empty($role_filter)) {
    $conditions[] = "u.role = :role_f";
    $params['role_f'] = $role_filter;
}

if (!empty($loc_filter)) {
    $conditions[] = "u.location_id = :loc_f";
    $params['loc_f'] = $loc_filter;
}

if (!empty($status_filter)) {
    $conditions[] = "u.statut = :status_f";
    $params['status_f'] = $status_filter;
}

$query = "SELECT u.*, l.code_location, l.nom_location
          FROM utilisateurs u
          LEFT JOIN locations l ON u.location_id = l.id";

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}
$query .= " ORDER BY u.nom_complet ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Récupérer les rôles et sites pour les filtres
$all_roles = $pdo->query("SELECT DISTINCT role FROM utilisateurs WHERE role IS NOT NULL AND role != '' ORDER BY role")->fetchAll(PDO::FETCH_COLUMN);
$all_locations = $pdo->query("SELECT id, nom_location, code_location FROM locations ORDER BY nom_location")->fetchAll();

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-etasi-emerald" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 1 · RÉFÉRENTIEL</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-800 text-etasi-dark mb-0">Utilisateurs et rôles</h2>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px; border-top: 4px solid var(--etasi-emerald) !important;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-etasi-emerald text-white me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 1-2</span>
                <h6 class="mb-0 fw-bold text-etasi-dark small">Gestion des utilisateurs — liste</h6>
            </div>
            <div class="d-flex align-items-center gap-2">
                <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran secondaire <strong>USERS</strong> | Filtres : rôle, site, statut</small>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="bg-light p-2 border-top border-bottom">
            <form method="GET" action="users.php" class="d-flex justify-content-between align-items-center w-100">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0" style="font-size: 0.75rem;">
                        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Accueil</a></li>
                        <li class="breadcrumb-item active fw-bold text-etasi-royal" aria-current="page">Utilisateurs et rôles</li>
                    </ol>
                </nav>

                <div class="d-flex gap-3 align-items-center">
                    <div class="d-flex flex-column" style="min-width: 150px;">
                        <label class="text-muted mb-0" style="font-size: 0.6rem;">Identifiant / nom</label>
                        <input type="text" name="q" class="form-control form-control-sm border-0 bg-transparent p-0 fw-bold" placeholder="Rechercher..." style="font-size: 0.75rem; box-shadow: none;" value="<?= htmlspecialchars($search) ?>">
                    </div>

                    <div class="d-flex flex-column" style="min-width: 100px;">
                        <label class="text-muted mb-0" style="font-size: 0.6rem;">Rôle</label>
                        <select name="role" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;">
                            <option value="">Tous les rôles</option>
                            <?php foreach($all_roles as $r): ?>
                                <option value="<?= htmlspecialchars($r) ?>" <?= $role_filter == $r ? 'selected' : '' ?>><?= htmlspecialchars($r) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-flex flex-column" style="min-width: 120px;">
                        <label class="text-muted mb-0" style="font-size: 0.6rem;">Site de rattachement</label>
                        <select name="location_id" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;">
                            <option value="">Tous les sites</option>
                            <?php foreach($all_locations as $l): ?>
                                <option value="<?= $l['id'] ?>" <?= $loc_filter == $l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['nom_location']) ?> (<?= $l['code_location'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-flex flex-column" style="min-width: 80px;">
                        <label class="text-muted mb-0" style="font-size: 0.6rem;">Statut du compte</label>
                        <select name="statut" class="form-select form-select-sm border-0 bg-transparent p-0 fw-bold" style="font-size: 0.75rem; box-shadow: none;">
                            <option value="">Tous</option>
                            <option value="Actif" <?= $status_filter == 'Actif' ? 'selected' : '' ?>>Actif</option>
                            <option value="Verrouillé" <?= $status_filter == 'Verrouillé' ? 'selected' : '' ?>>Verrouillé</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2 ms-2">
                        <button type="submit" class="btn btn-sm btn-light border fw-bold text-dark px-3"><i class="bi bi-funnel me-1"></i> Filtre</button>
                        <button type="button" class="btn btn-sm btn-etasi-dark fw-bold text-white px-3" data-bs-toggle="modal" data-bs-target="#modalAddUser">
                            <i class="bi bi-plus-lg me-1"></i> Nouvel utilisateur
                        </button>
                        <button type="button" class="btn btn-sm btn-etasi-royal text-white fw-bold px-2">AD</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3 border-0 text-muted py-2" style="font-size: 0.65rem;">IDENTIFIANT</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">NOM</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">RÔLE</th>
                        <th class="border-0 text-muted py-2 text-center" style="font-size: 0.65rem;">SITE</th>
                        <th class="border-0 text-muted py-2" style="font-size: 0.65rem;">ATELIER</th>
                        <th class="border-0 text-muted py-2 text-end" style="font-size: 0.65rem;">PLAFOND</th>
                        <th class="border-0 text-muted py-2 text-center" style="font-size: 0.65rem;">STATUT</th>
                        <th class="pe-3 border-0 text-muted py-2 text-end" style="font-size: 0.65rem;">DERNIÈRE CONNEXION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">Aucun utilisateur trouvé</td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($users as $u):
                        $status_class = ($u['statut'] == 'Actif') ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger';
                        $plafond_val = ($u['plafond'] > 0) ? number_format($u['plafond'], 0, '.', ' ') . ' $' : '—';
                        $last_login = $u['derniere_connexion'] ? date('d/m H:i', strtotime($u['derniere_connexion'])) : '—';

                        // Gestion de l'affichage "Aujourd'hui / Hier" pour le style Premium
                        if ($u['derniere_connexion']) {
                            $d = date('Y-m-d', strtotime($u['derniere_connexion']));
                            if ($d == date('Y-m-d')) $last_login = "auj. " . date('H:i', strtotime($u['derniere_connexion']));
                            else if ($d == date('Y-m-d', strtotime('-1 day'))) $last_login = "hier " . date('H:i', strtotime($u['derniere_connexion']));
                        }
                    ?>
                    <tr onclick="window.location='user_view.php?id=<?= $u['id'] ?>'" style="cursor: pointer;">
                        <td class="ps-3 fw-bold text-etasi-dark text-uppercase"><?= htmlspecialchars($u['username']) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($u['nom_complet']) ?></td>
                        <td class="text-muted"><?= htmlspecialchars($u['role']) ?></td>
                        <td class="text-center text-muted"><?= $u['code_location'] ?? '1000' ?></td>
                        <td class="text-muted"><?= htmlspecialchars($u['atelier'] ?? '—') ?></td>
                        <td class="text-end fw-bold"><?= $plafond_val ?></td>
                        <td class="text-center">
                            <span class="badge <?= $status_class ?> px-2 py-1" style="font-size: 0.65rem; border-radius: 6px;">
                                <?= $u['statut'] ?? 'Actif' ?>
                            </span>
                        </td>
                        <td class="pe-3 text-end text-muted"><?= $last_login ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer bg-white py-2 px-3 border-top-0">
        <div class="d-flex justify-content-between align-items-center">
            <small class="text-muted fw-semibold" style="font-size: 0.65rem;"><?= count($users) ?> utilisateur(s) trouvé(s)</small>
            <small class="text-muted" style="font-size: 0.65rem;">Un compte inactif ne peut ni saisir ni valider</small>
        </div>
    </div>
</div>

<style>
    .bg-success-subtle { background-color: rgba(16, 185, 129, 0.1); color: var(--etasi-emerald); }
    .bg-danger-subtle { background-color: rgba(244, 63, 94, 0.1); color: var(--etasi-rose); }
    .fw-800 { font-weight: 800; }
    .text-etasi-emerald { color: var(--etasi-emerald); }
    .text-etasi-royal { color: #183A9A; }
    .btn-etasi-royal { background-color: #183A9A; }

    /* Style pour les selects sans bordure dans la barre de filtre */
    .form-select-sm:focus {
        border-color: transparent;
        box-shadow: none;
    }
</style>

<!-- Modal Nouvel Utilisateur -->
<div class="modal fade" id="modalAddUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-person-plus me-2"></i> CRÉATION UTILISATEUR</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">IDENTIFIANT (Trigramme)</label>
                        <input type="text" name="username" class="form-control form-control-sm text-uppercase" placeholder="EX: ADIALLO" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">NOM COMPLET</label>
                        <input type="text" name="nom_complet" class="form-control form-control-sm" placeholder="Prénom Nom" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold text-muted">RÔLE / FONCTION</label>
                        <input type="text" name="role" class="form-control form-control-sm" placeholder="Ex: Responsable Maintenance" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">SITE DE RATTACHEMENT</label>
                        <select name="location_id" class="form-select form-select-sm" required>
                            <?php
                            $locs = $pdo->query("SELECT id, nom_location FROM locations ORDER BY nom_location")->fetchAll();
                            foreach($locs as $l) echo "<option value='{$l['id']}'>{$l['nom_location']}</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">ATELIER / MAGASIN</label>
                        <input type="text" name="atelier" class="form-control form-control-sm" placeholder="Ex: ATL-MEC">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold text-muted">PLAFOND DE VALIDATION ($)</label>
                        <input type="number" name="plafond" class="form-control form-control-sm" value="0">
                    </div>
                </div>
                <div class="mt-3 p-2 bg-light rounded">
                    <small class="text-muted"><i class="bi bi-info-circle me-1"></i> Le mot de passe par défaut sera <strong>8322</strong>.</small>
                </div>
            </div>
            <div class="modal-footer border-0 p-3">
                <button type="button" class="btn btn-sm btn-light fw-bold" data-bs-dismiss="modal">ANNULER</button>
                <button type="submit" name="add_user" class="btn btn-sm btn-etasi-dark text-white fw-bold px-4">CRÉER LE COMPTE</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if(isset($_GET['success']) && $_GET['success'] === 'user_created'): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'success',
            title: 'Utilisateur créé',
            text: 'Le compte Mandiana est actif. Code d\'accès : 8322',
            confirmButtonColor: '#183A9A'
        });
    });
</script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>

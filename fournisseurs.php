<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_achats'); // Utilise la même permission que les achats pour l'instant

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// Création de la table si elle n'existe pas (Migration simple)
$pdo->exec("CREATE TABLE IF NOT EXISTS fournisseurs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    nom VARCHAR(255) NOT NULL,
    code_fournisseur VARCHAR(50),
    contact_nom VARCHAR(255),
    email VARCHAR(150),
    telephone VARCHAR(50),
    adresse TEXT,
    statut ENUM('ACTIF', 'INACTIF') DEFAULT 'ACTIF',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Gestion des actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $nom = $_POST['nom'];
                $code = $_POST['code_fournisseur'];
                $contact = $_POST['contact_nom'];
                $email = $_POST['email'];
                $tel = $_POST['telephone'];
                $adresse = $_POST['adresse'];

                $stmt = $pdo->prepare("INSERT INTO fournisseurs (admin_id, nom, code_fournisseur, contact_nom, email, telephone, adresse) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $nom, $code, $contact, $email, $tel, $adresse]);
                header("Location: fournisseurs.php?success=1");
                exit;

            case 'edit':
                $id = intval($_POST['id']);
                $nom = $_POST['nom'];
                $code = $_POST['code_fournisseur'];
                $contact = $_POST['contact_nom'];
                $email = $_POST['email'];
                $tel = $_POST['telephone'];
                $adresse = $_POST['adresse'];
                $statut = $_POST['statut'];

                $stmt = $pdo->prepare("UPDATE fournisseurs SET nom=?, code_fournisseur=?, contact_nom=?, email=?, telephone=?, adresse=?, statut=? WHERE id=? AND " . get_isolation_sql());
                $stmt->execute([$nom, $code, $contact, $email, $tel, $adresse, $statut, $id]);
                header("Location: fournisseurs.php?success=1");
                exit;
        }
    }
}

$search = $_GET['q'] ?? '';
$query = "SELECT * FROM fournisseurs WHERE " . get_isolation_sql();
$params = [];

if (!empty($search)) {
    $query .= " AND (nom LIKE ? OR code_fournisseur LIKE ? OR contact_nom LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}

$query .= " ORDER BY nom ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$fournisseurs = $stmt->fetchAll();

require_once 'includes/header.php';
?>

    <!-- HEADER -->
    <div class="px-4 py-3 bg-transparent">
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <small class="text-emerald fw-bold text-uppercase" style="letter-spacing: 1.5px; font-size: 0.65rem;">DOMAINE 5 — ACHATS</small>
                <h2 class="fw-bold text-etasi-dark mb-0 mt-1" style="font-size: 1.8rem; color: #1e293b;">Fournisseurs, cotations, factures et paiements</h2>
            </div>
            <div class="text-end d-none d-md-block">
                <small class="text-muted" style="font-size: 0.75rem;">Suivi des fournisseurs et des commandes disponibles.</small>
            </div>
        </div>
    </div>

    <div class="px-4 pb-4">
        <!-- TABS NAVIGATION -->
        <div class="d-flex gap-2 mb-4">
            <a href="achats.php" class="btn btn-sm btn-white border px-4 fw-bold shadow-sm text-muted">
                <i class="bi bi-file-earmark-text me-2"></i>1. DEMANDES & COMMANDES
            </a>
            <a href="fournisseurs.php" class="btn btn-sm btn-emerald text-white px-4 fw-bold shadow-sm">
                <i class="bi bi-shop me-2"></i>2. FOURNISSEURS
            </a>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold text-etasi-dark">Liste des Fournisseurs</h5>
            <button class="btn btn-sm btn-etasi-dark shadow-sm text-white px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#modalAddFournisseur">
                <i class="bi bi-plus-lg me-2"></i>Nouveau Fournisseur
            </button>
        </div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="p-3 border-bottom bg-light">
            <form method="GET" class="row g-2">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <input type="text" name="q" class="form-control" placeholder="Rechercher un fournisseur..." value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-3">Code</th>
                        <th>Nom / Raison Sociale</th>
                        <th>Contact Principal</th>
                        <th>Email & Téléphone</th>
                        <th>Statut</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($fournisseurs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">Aucun fournisseur trouvé.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($fournisseurs as $f): ?>
                    <tr>
                        <td class="ps-3 fw-bold text-primary"><?= htmlspecialchars($f['code_fournisseur'] ?: '-') ?></td>
                        <td>
                            <div class="fw-bold"><?= htmlspecialchars($f['nom']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($f['adresse'] ?: '') ?></small>
                        </td>
                        <td><?= htmlspecialchars($f['contact_nom'] ?: '-') ?></td>
                        <td>
                            <div><?= htmlspecialchars($f['email'] ?: '-') ?></div>
                            <small class="text-muted"><?= htmlspecialchars($f['telephone'] ?: '-') ?></small>
                        </td>
                        <td>
                            <span class="badge bg-<?= $f['statut'] === 'ACTIF' ? 'emerald' : 'secondary' ?>-subtle text-<?= $f['statut'] === 'ACTIF' ? 'emerald' : 'secondary' ?> px-2 py-1" style="font-size: 0.65rem;">
                                <?= $f['statut'] ?>
                            </span>
                        </td>
                        <td class="text-end pe-3">
                            <a class="btn btn-sm btn-light border" href="fournisseur_suivi.php?id=<?= (int)$f['id'] ?>" title="Voir le suivi fournisseur" aria-label="Voir le suivi de <?= htmlspecialchars($f['nom']) ?>">
                                <i class="bi bi-graph-up"></i>
                            </a>
                            <button class="btn btn-sm btn-light border" onclick='editFournisseur(<?= json_encode($f) ?>)'>
                                <i class="bi bi-pencil"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Ajout -->
<div class="modal fade" id="modalAddFournisseur" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title">Ajouter un Fournisseur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Code Fournisseur</label>
                        <input type="text" name="code_fournisseur" class="form-control form-control-sm" placeholder="F-001">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nom / Raison Sociale</label>
                        <input type="text" name="nom" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Contact Principal</label>
                        <input type="text" name="contact_nom" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Email</label>
                        <input type="email" name="email" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Téléphone</label>
                        <input type="text" name="telephone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Adresse</label>
                        <textarea name="adresse" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-etasi-dark btn-sm text-white">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit -->
<div class="modal fade" id="modalEditFournisseur" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h5 class="modal-title">Modifier Fournisseur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Code Fournisseur</label>
                        <input type="text" name="code_fournisseur" id="edit_code" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nom / Raison Sociale</label>
                        <input type="text" name="nom" id="edit_nom" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Contact Principal</label>
                        <input type="text" name="contact_nom" id="edit_contact" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Statut</label>
                        <select name="statut" id="edit_statut" class="form-select form-select-sm">
                            <option value="ACTIF">ACTIF</option>
                            <option value="INACTIF">INACTIF</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Email</label>
                        <input type="email" name="email" id="edit_email" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Téléphone</label>
                        <input type="text" name="telephone" id="edit_tel" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Adresse</label>
                        <textarea name="adresse" id="edit_adresse" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-etasi-dark btn-sm text-white">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<script>
function editFournisseur(f) {
    document.getElementById('edit_id').value = f.id;
    document.getElementById('edit_nom').value = f.nom;
    document.getElementById('edit_code').value = f.code_fournisseur;
    document.getElementById('edit_contact').value = f.contact_nom;
    document.getElementById('edit_email').value = f.email;
    document.getElementById('edit_tel').value = f.telephone;
    document.getElementById('edit_adresse').value = f.adresse;
    document.getElementById('edit_statut').value = f.statut;

    new bootstrap.Modal(document.getElementById('modalEditFournisseur')).show();
}
</script>

<?php require_once 'includes/footer.php'; ?>

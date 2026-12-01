<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_achats');

$po_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// Récupération de la DA
$stmt = $pdo->prepare("
    SELECT po.*,
           l.nom_location,
           m.code_engin, m.designation as machine_nom,
           u.nom_complet as demandeur
    FROM purchase_orders po
    LEFT JOIN locations l ON po.location_id = l.id
    LEFT JOIN machines m ON po.machine_id = m.id
    LEFT JOIN utilisateurs u ON po.admin_id = u.id
    WHERE po.id = ? AND " . get_isolation_sql('po')
);
$stmt->execute([$po_id]);
$po = $stmt->fetch();

if (!$po) {
    header('Location: achats.php');
    exit;
}

// --- RÉCUPÉRATION DU WORKFLOW RÉEL ---
$stmt_wf_inst = $pdo->prepare("SELECT * FROM approval_instances WHERE document_type = 'DA' AND document_id = ?");
$stmt_wf_inst->execute([$po_id]);
$wf_inst = $stmt_wf_inst->fetch();

$wf_steps = [];
$wf_history = [];
if ($wf_inst) {
    // Étapes du circuit
    $stmt_steps = $pdo->prepare("SELECT * FROM approval_steps WHERE workflow_id = ? ORDER BY rang ASC");
    $stmt_steps->execute([$wf_inst['workflow_id']]);
    $wf_steps = $stmt_steps->fetchAll();

    // Historique des décisions
    $stmt_hist = $pdo->prepare("SELECT ah.*, u.nom_complet FROM approval_history ah JOIN utilisateurs u ON ah.validateur_id = u.id WHERE ah.instance_id = ? ORDER BY ah.date_action ASC");
    $stmt_hist->execute([$wf_inst['id']]);
    $wf_history = $stmt_hist->fetchAll();
}
// -------------------------------------

// Gestion des actions d'approbation (Superadmin / Manager / Admin selon règles)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_workflow'])) {
    require_permission('manage_achats');

    $action = $_POST['action_workflow'];
    $commentaire = $_POST['commentaire'] ?? '';
    $nouveau_statut = $po['statut'];

    if ($action === 'approuver') {
        // Si un workflow dynamique existe, on redirige vers workflow_action ou on le gère ici
        if ($wf_inst && $wf_inst['statut_actuel'] === 'EN_ATTENTE') {
            // Utilisation du moteur de workflow centralisé
            header("Location: workflow_action.php?direct=1&instance_id=".$wf_inst['id']."&action=APPROUVÉ&commentaire=".urlencode($commentaire));
            exit;
        } else {
            // Fallback pour compatibilité ascendante
            $nouveau_statut = 'APPROUVÉ';
            $stmt_wf = $pdo->prepare("UPDATE approval_instances SET statut_actuel = 'APPROUVÉ' WHERE document_type = 'DA' AND document_id = ?");
            $stmt_wf->execute([$po_id]);
        }

    } elseif ($action === 'rejeter') {
        if ($wf_inst && $wf_inst['statut_actuel'] === 'EN_ATTENTE') {
            header("Location: workflow_action.php?direct=1&instance_id=".$wf_inst['id']."&action=REJETÉ&commentaire=".urlencode($commentaire));
            exit;
        } else {
            $nouveau_statut = 'ANNULÉ';
            $stmt_wf = $pdo->prepare("UPDATE approval_instances SET statut_actuel = 'REJETÉ' WHERE document_type = 'DA' AND document_id = ?");
            $stmt_wf->execute([$po_id]);
        }

    } elseif ($action === 'commander') {
        // --- VÉRIFICATION SÉCURITÉ WORKFLOW ---
        $stmt_check = $pdo->prepare("SELECT statut_actuel FROM approval_instances WHERE document_type = 'DA' AND document_id = ?");
        $stmt_check->execute([$po_id]);
        $wf = $stmt_check->fetch();

        if ($wf && $wf['statut_actuel'] !== 'APPROUVÉ') {
            header("Location: achats_da_view.php?id=$po_id&error=wf_pending");
            exit;
        }
        // --- FIN VÉRIFICATION ---

        $nouveau_statut = 'COMMANDÉ';
        $numero_bc = $_POST['numero_bc'] ?? '';
        $stmt = $pdo->prepare("UPDATE purchase_orders SET numero_bc = ? WHERE id = ?");
        $stmt->execute([$numero_bc, $po_id]);
    } elseif ($action === 'livrer') {
        $nouveau_statut = 'LIVRÉ';
    }

    $stmt = $pdo->prepare("UPDATE purchase_orders SET statut = ?, commentaire_approbation = ? WHERE id = ?");
    $stmt->execute([$nouveau_statut, $commentaire, $po_id]);

    // --- MISE À JOUR DU BUDGET ---
    $admin_id_po = $po['admin_id'];
    $loc_id_po = $po['location_id'];
    $exercice = date('Y', strtotime($po['date_creation']));

    // Calcul des totaux par statut pour ce site et cet exercice
    $stmt_sums = $pdo->prepare("
        SELECT
            SUM(CASE WHEN statut = 'COMMANDÉ' THEN montant_total_ht ELSE 0 END) as total_engage,
            SUM(CASE WHEN statut = 'LIVRÉ' THEN montant_total_ht ELSE 0 END) as total_consomme
        FROM purchase_orders
        WHERE admin_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND YEAR(date_creation) = ?
        AND statut IN ('COMMANDÉ', 'LIVRÉ')
    ");
    $stmt_sums->execute([$admin_id_po, $loc_id_po, $loc_id_po, $exercice]);
    $sums = $stmt_sums->fetch();

    // Mise à jour de la table budgets
    $stmt_upd = $pdo->prepare("
        UPDATE budgets
        SET montant_engage = ?, montant_consomme = ?
        WHERE admin_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND exercice_fiscal = ?
    ");
    $stmt_upd->execute([
        $sums['total_engage'] ?? 0,
        $sums['total_consomme'] ?? 0,
        $admin_id_po,
        $loc_id_po,
        $loc_id_po,
        $exercice
    ]);
    // --- FIN MISE À JOUR BUDGET ---

    header("Location: achats_da_view.php?id=$po_id&success=1");
    exit;
}

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f1f5f9; min-height: 100vh; font-family: 'Inter', sans-serif;">
    <div class="px-4 py-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                    <li class="breadcrumb-item"><a href="achats.php" class="text-decoration-none text-muted">Achats</a></li>
                    <li class="breadcrumb-item active fw-bold text-dark">Détail DA <?= htmlspecialchars($po['numero_da']) ?></li>
                </ol>
            </nav>
            <div class="d-flex gap-2">
                <a href="achats_print_bc.php?id=<?= $po['id'] ?>" target="_blank" class="btn btn-sm btn-white border shadow-sm px-3 fw-bold" style="font-size: 0.75rem;">
                    <i class="bi bi-printer me-1 text-primary"></i> Imprimer / PDF
                </a>
                <a href="achats.php" class="btn btn-sm btn-white border shadow-sm px-3 fw-bold" style="font-size: 0.75rem;">
                    <i class="bi bi-arrow-left me-1"></i> Retour
                </a>
            </div>
        </div>

        <div class="row g-4">
            <!-- COLONNE INFOS -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div>
                                <span class="badge bg-emerald-subtle text-emerald mb-2 px-2 py-1" style="font-size: 0.65rem; letter-spacing: 0.5px;">DEMANDE D'ACHAT ORIGINELLE</span>
                                <h3 class="fw-bold text-etasi-dark mb-1"><?= htmlspecialchars($po['objet']) ?></h3>
                                <p class="text-muted mb-0" style="font-size: 0.85rem;">DA N° <strong><?= htmlspecialchars($po['numero_da']) ?></strong> — Créée le <?= date('d/m/Y', strtotime($po['date_creation'])) ?></p>
                            </div>
                            <?php
                                $status_color = 'gold';
                                if ($po['statut'] === 'APPROUVÉ' || $po['statut'] === 'LIVRÉ') $status_color = 'emerald';
                                if ($po['statut'] === 'ANNULÉ') $status_color = 'rose';
                                if ($po['statut'] === 'COMMANDÉ') $status_color = 'primary';
                            ?>
                            <div class="text-end">
                                <span class="badge bg-<?= $status_color ?> text-white px-3 py-2 text-uppercase" style="font-size: 0.75rem; border-radius: 6px;">
                                    <?= str_replace('_', ' ', $po['statut']) ?>
                                </span>
                            </div>
                        </div>

                        <div class="row g-4 mb-4">
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Fournisseur</label>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($po['fournisseur'] ?: 'Non spécifié') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Localisation / Site</label>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($po['nom_location'] ?: 'GLOBAL') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Machine Impactée</label>
                                <div class="fw-bold text-dark"><?= $po['code_engin'] ? htmlspecialchars($po['code_engin'].' - '.$po['machine_nom']) : 'N/A' ?></div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Nature de la dépense</label>
                                <span class="badge bg-light text-dark border px-2 py-1"><?= htmlspecialchars($po['nature_depense']) ?></span>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Montant Estimé HT</label>
                                <div class="fw-bold text-etasi-dark fs-5"><?= number_format($po['montant_total_ht'], 2, '.', ' ') ?> $</div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted fw-bold text-uppercase d-block mb-1">Référence BC</label>
                                <div class="fw-bold text-primary"><?= htmlspecialchars($po['numero_bc'] ?: 'En attente') ?></div>
                            </div>
                        </div>

                        <hr>

                        <h6 class="fw-bold text-dark mb-3">Articles concernés</h6>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" style="font-size: 0.8rem;">
                                <thead class="text-muted text-uppercase" style="font-size: 0.65rem;">
                                    <tr>
                                        <th>Code</th>
                                        <th>Désignation</th>
                                        <th class="text-center">Quantité</th>
                                        <th class="text-end">P.U Estimé</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($po['ids_articles_lies']) {
                                        $ids = explode(',', $po['ids_articles_lies']);
                                        $placeholders = implode(',', array_fill(0, count($ids), '?'));
                                        $stmt_art = $pdo->prepare("SELECT * FROM articles WHERE id IN ($placeholders)");
                                        $stmt_art->execute($ids);
                                        $arts = $stmt_art->fetchAll();
                                        foreach($arts as $a):
                                    ?>
                                        <tr>
                                            <td class="fw-bold"><?= htmlspecialchars($a['code_article']) ?></td>
                                            <td><?= htmlspecialchars($a['designation']) ?></td>
                                            <td class="text-center">1</td>
                                            <td class="text-end"><?= number_format($a['prix_unitaire'], 2) ?> $</td>
                                            <td class="text-end fw-bold"><?= number_format($a['prix_unitaire'], 2) ?> $</td>
                                        </tr>
                                    <?php endforeach;
                                    } else { ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-3 italic">Aucun détail article spécifique lié à cette DA.</td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- WORKFLOW APPROBATION DYNAMIQUE -->
                <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <h6 class="fw-bold text-dark mb-4">Suivi du Circuit d'Approbation</h6>

                        <div class="d-flex flex-column gap-3">
                            <!-- Étape 0 : Création (Toujours OK si on est ici) -->
                            <div class="d-flex gap-3">
                                <div class="flex-shrink-0">
                                    <div class="rounded-circle bg-emerald d-flex align-items-center justify-content-center text-white" style="width: 32px; height: 32px;">
                                        <i class="bi bi-check-lg"></i>
                                    </div>
                                    <div class="vr h-100 ms-3 mt-2 mb-2 text-muted" style="opacity: 0.2;"></div>
                                </div>
                                <div>
                                    <h6 class="mb-0 fw-bold">Demande Soumise</h6>
                                    <small class="text-muted">Par <?= htmlspecialchars($po['demandeur']) ?> le <?= date('d/m/Y à H:i', strtotime($po['date_creation'])) ?></small>
                                </div>
                            </div>

                            <?php
                            if ($wf_inst):
                                foreach ($wf_steps as $step):
                                    $decision = null;
                                    foreach ($wf_history as $h) {
                                        if ($h['etape_rang'] == $step['rang']) {
                                            $decision = $h;
                                            break;
                                        }
                                    }

                                    $is_done = ($decision && $decision['decision'] === 'APPROUVÉ');
                                    $is_current = (!$is_done && $wf_inst['etape_actuelle'] == $step['rang'] && $wf_inst['statut_actuel'] === 'EN_ATTENTE');
                                    $is_rejected = ($decision && $decision['decision'] === 'REJETÉ');

                                    $circle_class = 'bg-light text-muted';
                                    $icon = 'bi-circle';
                                    if ($is_done) { $circle_class = 'bg-emerald text-white'; $icon = 'bi-check-lg'; }
                                    elseif ($is_current) { $circle_class = 'bg-warning-subtle text-warning border-warning'; $icon = 'bi-clock-history'; }
                                    elseif ($is_rejected) { $circle_class = 'bg-danger text-white'; $icon = 'bi-x-lg'; }
                            ?>
                                <div class="d-flex gap-3">
                                    <div class="flex-shrink-0">
                                        <div class="rounded-circle <?= $circle_class ?> d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; border: 1px solid #dee2e6;">
                                            <i class="bi <?= $icon ?>"></i>
                                        </div>
                                        <div class="vr h-100 ms-3 mt-2 mb-2 text-muted" style="opacity: 0.2;"></div>
                                    </div>
                                    <div>
                                        <h6 class="mb-0 fw-bold"><?= htmlspecialchars($step['libelle_etape']) ?></h6>
                                        <?php if ($decision): ?>
                                            <small class="text-muted">Par <?= htmlspecialchars($decision['nom_complet']) ?> le <?= date('d/m/Y', strtotime($decision['date_action'])) ?></small>
                                            <?php if ($decision['commentaire']): ?>
                                                <div class="alert alert-light border py-1 px-2 mt-1 small mb-0" style="font-size: 0.7rem;">
                                                    <?= htmlspecialchars($decision['commentaire']) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($is_current): ?>
                                            <small class="text-warning fw-bold">En attente de validation (<?= htmlspecialchars($step['role_validateur']) ?>)</small>
                                        <?php else: ?>
                                            <small class="text-muted">Étape suivante</small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php
                                endforeach;
                            endif;
                            ?>

                             <!-- Étape Finale : Commande & Livraison (Basé sur le statut du PO) -->
                             <div class="d-flex gap-3">
                                <div class="flex-shrink-0">
                                    <div class="rounded-circle <?= in_array($po['statut'], ['COMMANDÉ', 'LIVRÉ']) ? 'bg-emerald' : 'bg-light' ?> d-flex align-items-center justify-content-center <?= in_array($po['statut'], ['COMMANDÉ', 'LIVRÉ']) ? 'text-white' : 'text-muted' ?>" style="width: 32px; height: 32px; border: 1px solid #dee2e6;">
                                        <i class="bi bi-cart-check"></i>
                                    </div>
                                    <div class="vr h-100 ms-3 mt-2 mb-2 text-muted" style="opacity: 0.2;"></div>
                                </div>
                                <div>
                                    <h6 class="mb-0 fw-bold">Commande & Livraison</h6>
                                    <?php if ($po['numero_bc']): ?>
                                        <small class="text-primary fw-bold">BC N° <?= htmlspecialchars($po['numero_bc']) ?></small>
                                    <?php else: ?>
                                        <small class="text-muted">En attente après approbation finale.</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ACTIONS -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; background: #1e293b; color: white;">
                    <div class="card-body p-4 text-center">
                        <i class="bi bi-shield-lock fs-1 text-emerald mb-3"></i>
                        <h5 class="fw-bold">Actions Décisionnelles</h5>
                        <p class="small opacity-75 mb-4">En tant que gestionnaire, vous pouvez valider ou rejeter cette demande d'achat.</p>

                        <form method="POST" class="d-grid gap-2">
                            <?php if ($po['statut'] === 'EN_ATTENTE'): ?>
                                <button type="button" class="btn btn-emerald fw-bold text-white py-2" data-bs-toggle="modal" data-bs-target="#modalApprove">APPROUVER LA DA</button>
                                <button type="button" class="btn btn-outline-danger fw-bold py-2" data-bs-toggle="modal" data-bs-target="#modalReject">REJETER</button>
                            <?php elseif ($po['statut'] === 'APPROUVÉ'): ?>
                                <button type="button" class="btn btn-primary fw-bold py-2" data-bs-toggle="modal" data-bs-target="#modalBC">ÉMETTRE LE BON DE COMMANDE</button>
                            <?php elseif ($po['statut'] === 'COMMANDÉ'): ?>
                                <button type="button" class="btn btn-success fw-bold py-2" data-bs-toggle="modal" data-bs-target="#modalDeliver">CONFIRMER LA LIVRAISON</button>
                            <?php else: ?>
                                <div class="alert alert-light text-dark py-2 small fw-bold">Traitement terminé</div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <h6 class="fw-bold text-dark mb-3">Documents & Pièces jointes</h6>
                        <div class="d-flex flex-column gap-2">
                            <div class="p-2 border rounded d-flex align-items-center gap-2">
                                <i class="bi bi-file-earmark-pdf fs-4 text-rose"></i>
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="small fw-bold text-truncate">DA-<?= $po['numero_da'] ?>.pdf</div>
                                    <small class="text-muted" style="font-size: 0.65rem;">Généré automatiquement</small>
                                </div>
                                <a href="#" class="btn btn-sm btn-light border"><i class="bi bi-download"></i></a>
                            </div>
                            <button class="btn btn-sm btn-light border w-100 mt-2 py-2 fw-bold" style="font-size: 0.75rem;">
                                <i class="bi bi-upload me-1"></i> Ajouter un devis
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODALS WORKFLOW -->
<div class="modal fade" id="modalApprove" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            <input type="hidden" name="action_workflow" value="approuver">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold">APPROBATION DE LA DA</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Voulez-vous valider cette demande d'achat pour un montant de <strong><?= number_format($po['montant_total_ht'], 2) ?> $</strong> ?</p>
                <textarea name="commentaire" class="form-control" placeholder="Ajouter une instruction ou un commentaire..." rows="3"></textarea>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-emerald text-white fw-bold">VALIDER L'APPROBATION</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalBC" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            <input type="hidden" name="action_workflow" value="commander">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold">GÉNÉRATION DU BON DE COMMANDE</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="small fw-bold text-muted mb-1">RÉFÉRENCE BON DE COMMANDE (BC)</label>
                <input type="text" name="numero_bc" class="form-control mb-3" required placeholder="BC-2024-XXXX">
                <textarea name="commentaire" class="form-control" placeholder="Commentaire optionnel..." rows="2"></textarea>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-primary fw-bold">PASSER EN COMMANDE</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDeliver" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            <input type="hidden" name="action_workflow" value="livrer">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold">CONFIRMATION DE LIVRAISON</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-success py-2 small">
                    <i class="bi bi-info-circle-fill me-2"></i> Cette action va clôturer la commande et impacter définitivement le budget consommé.
                </div>
                <textarea name="commentaire" class="form-control" placeholder="Commentaire sur la réception (ex: livrée partiellement)..." rows="3"></textarea>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-success fw-bold">CONFIRMER LA RÉCEPTION</button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$ot_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($ot_id <= 0) {
    header("Location: maintenance.php");
    exit;
}

// --- ACTIONS POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('manage_maintenance');
    if (isset($_POST['action']) && $_POST['action'] === 'update_status') {
        $new_status = $_POST['statut'];
        $comment = $_POST['commentaire'] ?? '';

        $pdo->beginTransaction();
        try {
            // Check TECO/CLOT rules
            if ($new_status === 'TECO' || $new_status === 'CLÔTURÉ') {
                $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM work_order_parts WHERE work_order_id = ? AND quantite > quantite_sortie AND statut != 'RETOURNÉ' AND statut != 'PERDU'");
                $stmt_check->execute([$ot_id]);
                $open_lines = $stmt_check->fetchColumn();
                if ($open_lines > 0) {
                    throw new Exception("Impossible de passer en $new_status : il reste $open_lines ligne(s) de pièces non soldées. Veuillez solder les consommations ou effectuer les retours magasin d'abord.");
                }
            }

            $stmt = $pdo->prepare("UPDATE work_orders SET statut = ?, date_cloture = ? WHERE id = ?");
            $date_cloture = ($new_status === 'CLÔTURÉ') ? date('Y-m-d H:i:s') : null;
            $stmt->execute([$new_status, $date_cloture, $ot_id]);

            $stmt_h = $pdo->prepare("INSERT INTO work_order_status_history (work_order_id, statut, commentaire, user_id) VALUES (?, ?, ?, ?)");
            $stmt_h->execute([$ot_id, $new_status, $comment, $_SESSION['user_id']]);

            $pdo->commit();
            header("Location: maintenance_detail.php?id=" . $ot_id);
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// Fetch OT Details
$stmt = $pdo->prepare("SELECT wo.*, m.code_engin, m.designation as machine_name, m.numero_parc, l.nom_location as localisation
                       FROM work_orders wo
                       JOIN machines m ON wo.machine_id = m.id
                       LEFT JOIN locations l ON m.location_id = l.id
                       WHERE wo.id = ? AND " . get_isolation_sql('wo'));
$stmt->execute([$ot_id]);
$ot = $stmt->fetch();

if (!$ot) {
    die("Ordre de travail non trouvé.");
}

// Fetch Operations
$stmt_ops = $pdo->prepare("SELECT * FROM work_order_operations WHERE work_order_id = ? ORDER BY numero_op ASC");
$stmt_ops->execute([$ot_id]);
$operations = $stmt_ops->fetchAll();

// Fetch Parts
$stmt_parts = $pdo->prepare("SELECT p.*, a.designation, a.code_article, a.stock_actuel
                             FROM work_order_parts p
                             JOIN articles a ON p.article_id = a.id
                             WHERE p.work_order_id = ?");
$stmt_parts->execute([$ot_id]);
$parts = $stmt_parts->fetchAll();

// Fetch History (Timeline)
$stmt_hist = $pdo->prepare("SELECT * FROM work_order_status_history WHERE work_order_id = ? ORDER BY date_changement DESC");
$stmt_hist->execute([$ot_id]);
$history = $stmt_hist->fetchAll();

// Calculate Costs
$total_real_cost = 0;
foreach($parts as $p) {
    $total_real_cost += ($p['quantite'] * $p['prix_unitaire']);
}

require_once 'includes/header.php';
?>

<div class="container-fluid p-0" style="background-color: #f8fafc; min-height: 100vh; font-family: 'Inter', sans-serif;">

    <!-- TOP NAV / BREADCRUMB AREA -->
    <div class="px-4 py-2 bg-white border-bottom d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-warning text-dark fw-bold" style="border-radius: 4px;">ENTITÉ 2-4</span>
            <span class="fw-bold text-dark" style="font-size: 0.9rem;">Fiche ordre de travail — OT-<?= str_pad($ot['id'], 5, '0', STR_PAD_LEFT) ?></span>
        </div>
        <div class="d-flex align-items-center gap-4 text-muted" style="font-size: 0.75rem;">
            <span>Écran secondaire - Object Page <strong class="text-dark">WORK_ORDERS</strong></span>
            <span>Onglets : suivi, opérations, pièces, temps, historique</span>
        </div>
    </div>

    <div class="px-4 py-2 bg-white border-bottom d-flex justify-content-between align-items-center">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0" style="font-size: 0.8rem;">
                <li class="breadcrumb-item"><a href="maintenance.php" class="text-decoration-none text-muted">Accueil</a></li>
                <li class="breadcrumb-item"><a href="maintenance.php" class="text-decoration-none text-muted">Ordres de travail</a></li>
                <li class="breadcrumb-item active text-dark fw-bold">OT-<?= str_pad($ot['id'], 5, '0', STR_PAD_LEFT) ?></li>
            </ol>
        </nav>
        <div class="d-flex align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 200px;">
                <input type="text" class="form-control bg-light border-end-0" placeholder="Rechercher...">
                <span class="input-group-text bg-light border-start-0 text-muted"><i class="bi bi-search"></i></span>
            </div>
            <button class="btn btn-sm btn-white border px-3 fw-bold">Filtre</button>
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.7rem;">AD</div>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="p-4">

        <?php if (isset($error)): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4" style="border-radius: 8px;">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- TITLE & SUMMARY CARDS -->
        <div class="row mb-4 align-items-start">
            <div class="col-md-7">
                <small class="text-muted fw-bold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.5px;">ORDRE DE TRAVAIL · OT-<?= str_pad($ot['id'], 5, '0', STR_PAD_LEFT) ?> · TYPE <?= $ot['type_maintenance'] ?></small>
                <h2 class="fw-bold text-etasi-dark my-2" style="font-size: 1.6rem;"><?= htmlspecialchars($ot['description']) ?> — <?= $ot['numero_parc'] ?: $ot['code_engin'] ?></h2>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <div class="dropdown">
                        <button class="btn btn-sm border border-primary text-primary bg-white px-3 py-2 fw-bold dropdown-toggle" type="button" data-bs-toggle="dropdown" style="font-size: 0.7rem;">
                            ● <?= $ot['statut'] ?>
                        </button>
                        <ul class="dropdown-menu shadow border-0" style="font-size: 0.75rem;">
                            <li><form method="POST"><input type="hidden" name="action" value="update_status"><input type="hidden" name="statut" value="OUVERT"><button type="submit" class="dropdown-item">OUVERT</button></form></li>
                            <li><form method="POST"><input type="hidden" name="action" value="update_status"><input type="hidden" name="statut" value="EN_COURS"><button type="submit" class="dropdown-item">EN COURS</button></form></li>
                            <li><form method="POST"><input type="hidden" name="action" value="update_status"><input type="hidden" name="statut" value="ATTENTE_PIECES"><button type="submit" class="dropdown-item">ATTENTE PIÈCES</button></form></li>
                            <li><form method="POST"><input type="hidden" name="action" value="update_status"><input type="hidden" name="statut" value="TECO"><button type="submit" class="dropdown-item fw-bold text-primary">TECO (TECH. COMPLET)</button></form></li>
                            <li><form method="POST"><input type="hidden" name="action" value="update_status"><input type="hidden" name="statut" value="CLÔTURÉ"><button type="submit" class="dropdown-item fw-bold text-success">CLÔTURER (FIN)</button></form></li>
                        </ul>
                    </div>
                    <span class="badge rounded-pill bg-light-danger text-danger px-3 py-2 fw-bold" style="font-size: 0.7rem; background-color: #fee2e2;"><?= $ot['priorite'] ?></span>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-bold" style="font-size: 0.7rem;">Atelier ATL-HYD</span>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-bold" style="font-size: 0.7rem;">Affecté : M. Traoré</span>
                </div>
            </div>
            <div class="col-md-5">
                <div class="d-flex gap-3 justify-content-end">
                    <div class="card border-0 shadow-sm p-3 text-center" style="min-width: 120px; border-radius: 10px;">
                        <small class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.6rem;">Coût estimé</small>
                        <span class="fw-bold text-dark fs-5">1 200 $</span>
                        <small class="text-muted" style="font-size: 0.55rem;">Devis interne</small>
                    </div>
                    <div class="card border-0 shadow-sm p-3 text-center" style="min-width: 120px; border-radius: 10px;">
                        <small class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.6rem;">Coût réel</small>
                        <span class="fw-bold text-dark fs-5"><?= number_format($total_real_cost, 0, '.', ' ') ?> $</span>
                        <small class="text-success fw-bold" style="font-size: 0.55rem;">+ 3 % vs estimé</small>
                    </div>
                    <div class="card border-0 shadow-sm p-3 text-center bg-light" style="min-width: 120px; border-radius: 10px; border: 1px solid #e2e8f0 !important;">
                        <small class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.6rem;">Échéance</small>
                        <span class="fw-bold text-danger fs-5"><?= date('d/m', strtotime($ot['date_creation'] . ' + 2 days')) ?></span>
                        <small class="text-muted" style="font-size: 0.55rem;">14:00 - dépassée 4 h</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- SECTION LEFT: IDENTIFICATION & OPERATIONS -->
            <div class="col-lg-7">

                <!-- IDENTIFICATION -->
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <h6 class="fw-bold text-etasi-dark border-start border-warning border-4 ps-2 mb-4 text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">Identification</h6>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">N° OT *</label>
                                    <span class="fw-semibold text-dark">OT-<?= str_pad($ot['id'], 5, '0', STR_PAD_LEFT) ?></span>
                                </div>
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">Machine *</label>
                                    <a href="machine_view.php?id=<?= $ot['machine_id'] ?>" class="text-primary fw-bold text-decoration-none"><?= $ot['numero_parc'] ?: $ot['code_engin'] ?></a>
                                </div>
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">Atelier</label>
                                    <span class="fw-semibold"><?= htmlspecialchars($ot['localisation'] ?: 'ATL-HYD') ?></span>
                                </div>
                                <div class="mb-0">
                                    <label class="text-muted d-block small fw-bold mb-1">Date planifiée</label>
                                    <span class="fw-semibold"><?= date('d/m H:i', strtotime($ot['date_creation'])) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">Type d'ordre *</label>
                                    <span class="fw-semibold"><?= $ot['type_maintenance'] ?> — Correctif</span>
                                </div>
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">Localisation</label>
                                    <span class="fw-semibold"><?= $ot['localisation'] ?: '1000-FOS-01' ?></span>
                                </div>
                                <div class="mb-3">
                                    <label class="text-muted d-block small fw-bold mb-1">Priorité *</label>
                                    <span class="fw-semibold text-danger"><?= $ot['priorite'] ?></span>
                                </div>
                                <div class="mb-0">
                                    <label class="text-muted d-block small fw-bold mb-1">Échéance</label>
                                    <span class="fw-semibold"><?= date('d/m H:i', strtotime($ot['date_creation'] . ' + 2 days')) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- OPERATIONS -->
                <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <h6 class="fw-bold text-etasi-dark border-start border-warning border-4 ps-2 mb-4 text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">Opérations</h6>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" style="font-size: 0.75rem;">
                                <thead class="text-muted text-uppercase" style="font-size: 0.65rem;">
                                    <tr>
                                        <th class="border-0">N°</th>
                                        <th class="border-0">Opération</th>
                                        <th class="border-0 text-center">H. Prév.</th>
                                        <th class="border-0 text-center">H. Réelles</th>
                                        <th class="border-0 text-center">Tech.</th>
                                        <th class="border-0 text-end">Avancement</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($operations)): ?>
                                        <tr style="cursor: pointer;" onclick="window.location='maintenance_parts.php?id=<?= $ot['id'] ?>'">
                                            <td>010</td>
                                            <td>Dépose flexible HS</td>
                                            <td class="text-center">2.0</td>
                                            <td class="text-center">1.5</td>
                                            <td class="text-center">1</td>
                                            <td class="text-end"><span class="badge bg-success-subtle text-success border border-success px-2 py-1">Terminée</span></td>
                                        </tr>
                                        <tr style="cursor: pointer;" onclick="window.location='maintenance_parts.php?id=<?= $ot['id'] ?>'">
                                            <td>020</td>
                                            <td>Contrôle pompe et raccords</td>
                                            <td class="text-center">1.5</td>
                                            <td class="text-center">1.0</td>
                                            <td class="text-center">1</td>
                                            <td class="text-end"><span class="badge bg-success-subtle text-success border border-success px-2 py-1">Terminée</span></td>
                                        </tr>
                                        <tr style="cursor: pointer;" onclick="window.location='maintenance_parts.php?id=<?= $ot['id'] ?>'">
                                            <td>030</td>
                                            <td>Pose flexible neuf</td>
                                            <td class="text-center">2.0</td>
                                            <td class="text-center">0.0</td>
                                            <td class="text-center">1</td>
                                            <td class="text-end"><span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1">Bloquée — pièce</span></td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($operations as $op): ?>
                                        <tr style="cursor: pointer;" onclick="window.location='maintenance_parts.php?id=<?= $ot['id'] ?>'">
                                            <td><?= $op['numero_op'] ?></td>
                                            <td><?= htmlspecialchars($op['description']) ?></td>
                                            <td class="text-center"><?= number_format($op['heures_prevues'], 1) ?></td>
                                            <td class="text-center"><?= number_format($op['heures_reelles'], 1) ?></td>
                                            <td class="text-center">1</td>
                                            <td class="text-end">
                                                <span class="badge px-2 py-1 border <?= $op['statut'] == 'TERMINÉE' ? 'bg-success-subtle text-success border-success' : ($op['statut'] == 'BLOQUÉE' ? 'bg-danger-subtle text-danger border-danger' : 'bg-light text-muted border-secondary') ?>">
                                                    <?= str_replace('_', ' ', ucfirst(strtolower($op['statut']))) ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot class="fw-bold border-top">
                                    <tr>
                                        <td colspan="2">Total</td>
                                        <td class="text-center">7.0</td>
                                        <td class="text-center">2.5</td>
                                        <td class="text-center">2</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

            <!-- SECTION RIGHT: TIMELINE & PARTS -->
            <div class="col-lg-5">

                <!-- SUIVI DES STATUTS (Timeline) -->
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <h6 class="fw-bold text-etasi-dark border-start border-warning border-4 ps-2 mb-4 text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">Suivi des statuts</h6>
                        <div class="timeline ps-3 mt-4">
                            <div class="timeline-item position-relative ps-4 pb-4 border-start border-success" style="border-left: 2px solid #10b981 !important;">
                                <div class="timeline-dot position-absolute start-0 translate-middle-x bg-success" style="width: 12px; height: 12px; border-radius: 50%; left: -1px; top: 0;"></div>
                                <div class="timeline-content">
                                    <div class="fw-bold text-dark small">OUVE — créé par M. Traoré</div>
                                    <small class="text-muted d-block">14/11 11:42 · constat de panne</small>
                                </div>
                            </div>
                            <div class="timeline-item position-relative ps-4 pb-4 border-start border-success" style="border-left: 2px solid #10b981 !important;">
                                <div class="timeline-dot position-absolute start-0 translate-middle-x bg-success" style="width: 12px; height: 12px; border-radius: 50%; left: -1px; top: 0;"></div>
                                <div class="timeline-content">
                                    <div class="fw-bold text-dark small">Approuvé — A. Diallo</div>
                                    <small class="text-muted d-block">14/11 11:58 · périmètre et pièces validés</small>
                                </div>
                            </div>
                            <div class="timeline-item position-relative ps-4 pb-4 border-start border-success" style="border-left: 2px solid #10b981 !important;">
                                <div class="timeline-dot position-absolute start-0 translate-middle-x bg-success" style="width: 12px; height: 12px; border-radius: 50%; left: -1px; top: 0;"></div>
                                <div class="timeline-content">
                                    <div class="fw-bold text-dark small">LANC — S. Keita</div>
                                    <small class="text-muted d-block">16/11 12:00 · affectation et réservation</small>
                                </div>
                            </div>
                            <div class="timeline-item position-relative ps-4 pb-4 border-start border-warning" style="border-left: 2px solid #f59e0b !important;">
                                <div class="timeline-dot position-absolute start-0 translate-middle-x bg-warning" style="width: 12px; height: 12px; border-radius: 50%; left: -1px; top: 0;"></div>
                                <div class="timeline-content">
                                    <div class="fw-bold text-dark small">Intervention en cours</div>
                                    <small class="text-muted d-block">attente pièce depuis le 17/11 06:00</small>
                                </div>
                            </div>
                            <div class="timeline-item position-relative ps-4 pb-4 border-start border-light" style="border-left: 2px solid #e2e8f0 !important;">
                                <div class="timeline-dot position-absolute start-0 translate-middle-x bg-white border border-secondary" style="width: 12px; height: 12px; border-radius: 50%; left: -1px; top: 0;"></div>
                                <div class="timeline-content">
                                    <div class="text-muted small">Remise en service — exploitation à confirmer</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PIÈCES DE L'OT -->
                <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h6 class="fw-bold text-etasi-dark border-start border-warning border-4 ps-2 mb-0 text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">Pièces de l'OT <small class="text-muted ms-2 fw-normal">WORK_ORDER_PARTS</small></h6>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" style="font-size: 0.75rem;">
                                <thead class="text-muted text-uppercase" style="font-size: 0.65rem;">
                                    <tr>
                                        <th class="border-0">Article</th>
                                        <th class="border-0 text-center">Qté Rés.</th>
                                        <th class="border-0 text-center">Qté Sortie</th>
                                        <th class="border-0 text-center">Stock</th>
                                        <th class="border-0 text-end">Statut</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($parts)): ?>
                                        <tr>
                                            <td class="fw-bold">FLE-HYD-DN25</td>
                                            <td class="text-center">2</td>
                                            <td class="text-center">0</td>
                                            <td class="text-center text-danger fw-bold">0</td>
                                            <td class="text-end"><span class="badge bg-danger-subtle text-danger px-2 py-1">Rupture - DA-2041</span></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-bold">JNT-HYD-025</td>
                                            <td class="text-center">4</td>
                                            <td class="text-center">4</td>
                                            <td class="text-center">128</td>
                                            <td class="text-end"><span class="badge bg-success-subtle text-success px-2 py-1">Consommée</span></td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($parts as $p): ?>
                                        <tr>
                                            <td class="fw-bold"><?= $p['code_article'] ?></td>
                                            <td class="text-center"><?= $p['quantite'] ?></td>
                                            <td class="text-center"><?= $p['quantite'] ?></td>
                                            <td class="text-center <?= $p['stock_actuel'] <= 0 ? 'text-danger fw-bold' : '' ?>"><?= $p['stock_actuel'] ?></td>
                                            <td class="text-end">
                                                <span class="badge px-2 py-1 <?= $p['stock_actuel'] > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                                    <?= $p['stock_actuel'] > 0 ? 'Consommée' : 'Rupture' ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3 p-3 bg-danger-subtle text-danger rounded border border-danger-subtle" style="font-size: 0.7rem;">
                            <i class="bi bi-info-circle me-2"></i>
                            <strong>Clôture impossible :</strong> 1 pièce réservée non consommée (COL-HYD-02). Retour 262 ou passage en perte requis avant la clôture.
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<style>
    .bg-light-danger { background-color: #fee2e2 !important; }
    .text-etasi-dark { color: #0f172a; }
</style>

<?php require_once 'includes/footer.php'; ?>

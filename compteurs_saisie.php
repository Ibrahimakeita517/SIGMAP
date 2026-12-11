<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$is_superadmin = (isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPERADMIN);

// Traitement de la validation des relevés
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['valider_releves'])) {
    $releves = $_POST['releves'] ?? [];
    try {
        $pdo->beginTransaction();
        foreach ($releves as $machine_id => $nouvel_index) {
            if ($nouvel_index === "" || $nouvel_index === null) continue;

            $nouvel_index = intval($nouvel_index);

            // Récupérer l'ancien index pour vérifier
            $stmt = $pdo->prepare("SELECT heures_service, code_engin, numero_parc, admin_id FROM machines WHERE id = ?");
            $stmt->execute([$machine_id]);
            $machine = $stmt->fetch();

            if ($machine) {
                if ($nouvel_index <= $machine['heures_service']) {
                    throw new Exception("L'index saisi pour la machine " . ($machine['numero_parc'] ?: $machine['code_engin']) . " (" . $nouvel_index . ") doit être strictement supérieur à l'ancien index (" . $machine['heures_service'] . ").");
                }

                $ancien_index = $machine['heures_service'];
                $nom_machine = $machine['numero_parc'] ?: $machine['code_engin'];
                // Mise à jour de la machine
                $upd = $pdo->prepare("UPDATE machines SET heures_service = ? WHERE id = ?");
                $upd->execute([$nouvel_index, $machine_id]);

                // Insertion dans l'historique
                $hist = $pdo->prepare("INSERT INTO historique_compteurs (machine_id, user_id, ancien_index, nouveau_index) VALUES (?, ?, ?, ?)");
                $hist->execute([$machine_id, $user_id, $ancien_index, $nouvel_index]);

                // Logique de maintenance préventive supprimée (module décommissionné)
            }
        }
        $pdo->commit();
        header("Location: compteurs_saisie.php?success=1");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Récupération des machines
$isolation_m = get_isolation_sql('m');
$query = "SELECT m.*, l.nom_location
          FROM machines m
          LEFT JOIN locations l ON m.location_id = l.id
          WHERE $isolation_m
          ORDER BY m.numero_parc ASC";
$stmt = $pdo->query($query);
$machines = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="mb-3">
    <small class="text-uppercase fw-bold text-muted" style="letter-spacing: 2px; font-size: 0.65rem;">DOMAINE 2 · ÉQUIPEMENT</small>
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="fw-800 text-etasi-dark mb-0">Compteurs — saisie des relevés</h2>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success border-0 shadow-sm d-flex align-items-center py-2" role="alert" style="border-radius: 8px;">
        <i class="bi bi-check-circle-fill me-2"></i>
        <div class="small fw-bold">Les relevés ont été enregistrés avec succès.</div>
    </div>
<?php endif; ?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center py-2" role="alert" style="border-radius: 8px;">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <div class="small fw-bold"><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0 mb-4" style="border-radius: 8px;">
    <div class="card-header bg-white py-2 px-3 border-bottom-0">
        <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <span class="badge bg-warning text-dark me-2 fw-bold" style="font-size: 0.7rem; border-radius: 4px;">ENTITÉ 2-2</span>
                <h6 class="mb-0 fw-bold text-etasi-dark small">Saisie des compteurs — relevé de ronde</h6>
            </div>
            <div class="d-flex align-items-center gap-2">
                <small class="text-muted fw-semibold" style="font-size: 0.65rem;">Écran secondaire - saisie rapide <strong>COMPTEURS</strong> | Usage tablette</small>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="bg-light p-2 border-top border-bottom d-flex justify-content-between align-items-center">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.7rem;">
                    <li class="breadcrumb-item"><a href="site_dashboard.php" class="text-decoration-none text-muted">Accueil</a></li>
                    <li class="breadcrumb-item"><a href="machines.php" class="text-decoration-none text-muted">Compteurs</a></li>
                    <li class="breadcrumb-item active fw-bold" aria-current="page">Saisie de ronde</li>
                </ol>
            </nav>

            <div class="d-flex gap-2">
                <input type="text" class="form-control form-control-sm" placeholder="Rechercher..." style="font-size: 0.7rem; width: 180px;">
                <button class="btn btn-sm btn-light border px-3 fw-bold" style="font-size: 0.7rem;">Filtre</button>
                <button type="submit" form="formReleves" class="btn btn-sm text-white px-3 fw-bold" style="font-size: 0.7rem; background-color: var(--etasi-emerald);">Valider les relevés</button>
                <div class="bg-etasi-royal text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 24px; height: 24px; font-size: 0.6rem;">AD</div>
            </div>
        </div>

        <form method="POST" id="formReleves">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.75rem;">
                    <thead class="bg-light">
                        <tr class="text-muted">
                            <th class="ps-3 py-2 border-0" style="font-size: 0.65rem;">MACHINE</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">COMPTEUR</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">UNITÉ</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">INDEX PRÉCÉDENT</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem; width: 150px;">NOUVEL INDEX *</th>
                            <th class="py-2 border-0" style="font-size: 0.65rem;">ÉCART</th>
                            <th class="pe-3 py-2 border-0" style="font-size: 0.65rem;">STATUT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($machines as $m):
                            $prev_index = $m['heures_service'];
                        ?>
                        <tr>
                            <td class="ps-3 py-2 fw-bold text-etasi-dark"><?= htmlspecialchars($m['numero_parc'] ?: $m['code_engin']) ?></td>
                            <td class="py-2 text-muted">Heures moteur</td>
                            <td class="py-2 text-muted">h</td>
                            <td class="py-2 text-end pe-4 fw-semibold text-muted"><?= number_format($prev_index, 0, '.', ' ') ?></td>
                            <td class="py-1">
                                <input type="number" name="releves[<?= $m['id'] ?>]"
                                       class="form-control form-control-sm border-etasi-rose-light text-end fw-bold input-index"
                                       data-prev="<?= $prev_index ?>"
                                       placeholder="<?= $prev_index + rand(5, 15) ?>"
                                       style="font-size: 0.75rem; background-color: #fffafb;">
                            </td>
                            <td class="py-2 text-muted fw-bold ecart-val">--</td>
                            <td class="pe-3 py-2">
                                <span class="badge bg-light text-muted border px-2 py-1 effet-badge" style="font-size: 0.6rem;">RAS</span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <input type="hidden" name="valider_releves" value="1">
        </form>
        <div class="p-2 border-top bg-light">
            <small class="text-muted" style="font-size: 0.65rem;"><?= count($machines) ?> compteurs à saisir — <span id="count-saisi">0</span> saisis &nbsp; | &nbsp; Un relevé crée une ligne non modifiable &nbsp; | &nbsp; <a href="#" class="text-etasi-royal text-decoration-none fw-bold">Historique du comparateur →</a></small>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-7">
        <h6 class="section-title border-start border-3 border-etasi-royal ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">DISPONIBILITÉ PARC</h6>
        <div class="card border-0 shadow-sm p-3">
             <div class="d-flex align-items-center justify-content-between mb-2">
                 <small class="text-muted fw-bold" style="font-size: 0.65rem;">TAUX DE DISPONIBILITÉ GLOBAL</small>
                 <small class="fw-bold text-etasi-emerald" style="font-size: 0.65rem;">88.5%</small>
             </div>
             <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                 <div class="progress-bar" role="progressbar" style="width: 88.5%; background-color: var(--etasi-emerald);" aria-valuenow="88.5" aria-valuemin="0" aria-valuemax="100"></div>
             </div>
             <div class="mt-3">
                 <small class="text-muted" style="font-size: 0.6rem;">Mise à jour automatique basée sur l'état opérationnel des machines.</small>
             </div>
        </div>
    </div>
    <div class="col-md-5">
        <h6 class="section-title border-start border-3 border-etasi-rose ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">TENDANCE — EQ-100042</h6>
        <div class="card border-0 shadow-sm p-3">
            <canvas id="tendanceChart" style="max-height: 120px;"></canvas>
            <div class="mt-2 text-center">
                <small class="text-muted" style="font-size: 0.55rem;">Heures cumulées par semaine - Tendance de production.</small>
            </div>
        </div>
    </div>
</div>

<!-- SECTION HISTORIQUE -->
<div class="mt-5">
    <h6 class="section-title border-start border-3 border-etasi-royal ps-2 fw-bold text-etasi-dark mb-3" style="font-size: 0.8rem;">HISTORIQUE DES DERNIERS RELEVÉS</h6>
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size: 0.7rem;">
                <thead class="bg-light">
                    <tr class="text-muted">
                        <th class="ps-3 py-2 border-0">DATE / HEURE</th>
                        <th class="py-2 border-0">UTILISATEUR</th>
                        <th class="py-2 border-0">MACHINE (N° PARC)</th>
                        <th class="py-2 border-0 text-end">ANCIEN INDEX</th>
                        <th class="py-2 border-0 text-end">NOUVEL INDEX</th>
                        <th class="pe-3 py-2 border-0 text-end">ÉCART</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $hist_query = "SELECT h.*, m.numero_parc, m.code_engin, u.nom_complet
                                   FROM historique_compteurs h
                                   JOIN machines m ON h.machine_id = m.id
                                   JOIN utilisateurs u ON h.user_id = u.id
                                   WHERE $isolation_m
                                   ORDER BY h.date_saisie DESC LIMIT 15";
                    $stmt_hist = $pdo->query($hist_query);
                    $historique = $stmt_hist->fetchAll();

                    if (empty($historique)): ?>
                        <tr><td colspan="6" class="text-center py-3 text-muted">Aucun historique disponible</td></tr>
                    <?php else: foreach($historique as $h):
                        $ecart = $h['nouveau_index'] - $h['ancien_index'];
                    ?>
                        <tr>
                            <td class="ps-3 py-2 text-muted"><?= date('d/m/Y H:i', strtotime($h['date_saisie'])) ?></td>
                            <td class="py-2 fw-bold"><?= htmlspecialchars($h['nom_complet']) ?></td>
                            <td class="py-2 text-etasi-royal fw-bold"><?= htmlspecialchars($h['numero_parc'] ?: $h['code_engin']) ?></td>
                            <td class="py-2 text-end text-muted"><?= number_format($h['ancien_index'], 0, '.', ' ') ?> h</td>
                            <td class="py-2 text-end fw-bold"><?= number_format($h['nouveau_index'], 0, '.', ' ') ?> h</td>
                            <td class="pe-3 py-2 text-end text-etasi-emerald fw-bold">+ <?= number_format($ecart, 0, '.', ' ') ?> h</td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .fw-800 { font-weight: 800; }
    .text-etasi-dark { color: #0f172a; }
    .text-etasi-royal { color: #183A9A; }
    .text-etasi-emerald { color: var(--etasi-sand); }
    .text-etasi-rose { color: #f43f5e; }
    .btn-etasi-dark { background-color: #0f172a; }
    .border-etasi-rose-light { border-color: #fecdd3 !important; }

    .input-index:focus {
        box-shadow: 0 0 0 0.2rem rgba(244, 63, 94, 0.25);
        border-color: #f43f5e;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const inputs = document.querySelectorAll('.input-index');
    const countSaisi = document.getElementById('count-saisi');

    inputs.forEach(input => {
        input.addEventListener('input', function() {
            const row = this.closest('tr');
            const prev = parseInt(this.dataset.prev);
            const val = parseInt(this.value);
            const ecartCell = row.querySelector('.ecart-val');
            const badge = row.querySelector('.effet-badge');

            if (!isNaN(val)) {
                const ecart = val - prev;
                ecartCell.textContent = (ecart > 0 ? '+' : '') + ecart;

                // On reste neutre pendant la saisie (pas de rouge/orange)
                ecartCell.className = 'py-2 fw-bold ecart-val text-muted';
                if (ecart > 0) {
                    ecartCell.classList.add('text-success');
                    ecartCell.classList.remove('text-muted');
                }

                badge.textContent = 'SAISI';
                badge.className = 'badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 px-2 py-1';
            } else {
                ecartCell.textContent = '--';
                ecartCell.className = 'py-2 text-muted fw-bold ecart-val';
                badge.textContent = 'RAS';
                badge.className = 'badge bg-light text-muted border px-2 py-1';
            }

            const saisis = Array.from(inputs).filter(i => i.value !== '').length;
            countSaisi.textContent = saisis;
        });
    });

    // Empêcher la soumission si erreur
    document.getElementById('formReleves').addEventListener('submit', function(e) {
        let hasError = false;
        let errorMessage = "Impossible de valider les relevés :\n\n";

        inputs.forEach(input => {
            const val = parseInt(input.value);
            const prev = parseInt(input.dataset.prev);

            if (!isNaN(val)) {
                if (val < prev) {
                    hasError = true;
                    input.classList.add('is-invalid');
                    const machineName = input.closest('tr').querySelector('td:first-child').textContent.trim();
                    errorMessage += "❌ " + machineName + " : " + val + " est inférieur à l'ancien (" + prev + ")\n";
                } else if (val === prev) {
                    hasError = true;
                    input.classList.add('is-invalid');
                    const machineName = input.closest('tr').querySelector('td:first-child').textContent.trim();
                    errorMessage += "❌ " + machineName + " : l'index est identique à l'ancien (" + prev + "). Il doit être strictement supérieur.\n";
                } else {
                    input.classList.remove('is-invalid');
                }
            }
        });

        if (hasError) {
            e.preventDefault();
            alert(errorMessage + "\nVeuillez corriger les valeurs avant de valider.");
        }
    });

    // Chart Tendance
    const ctx = document.getElementById('tendanceChart').getContext('2d');
    const sandColor = getComputedStyle(document.documentElement).getPropertyValue('--etasi-sand').trim();
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['S1', 'S2', 'S3', 'S4', 'S5'],
            datasets: [{
                data: [420, 445, 468, 485, 512],
                backgroundColor: (context) => {
                    const index = context.dataIndex;
                    return index === 4 ? '#f43f5e' : sandColor;
                },
                borderRadius: 4,
                barThickness: 20
            }]
        },
        options: {
            plugins: { legend: { display: false } },
            scales: {
                y: { display: false },
                x: { grid: { display: false }, ticks: { font: { size: 9 } } }
            }
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>

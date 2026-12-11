<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$po_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$stmt = $pdo->prepare("
    SELECT po.*,
           l.nom_location, l.adresse as loc_adresse, l.responsable_site,
           u.nom_complet as demandeur,
           m.code_engin, m.designation as machine_nom
    FROM purchase_orders po
    LEFT JOIN locations l ON po.location_id = l.id
    LEFT JOIN machines m ON po.machine_id = m.id
    LEFT JOIN utilisateurs u ON po.admin_id = u.id
    WHERE po.id = ?
");
$stmt->execute([$po_id]);
$po = $stmt->fetch();

if (!$po) die("Commande introuvable.");

// Articles
$articles = [];
if ($po['ids_articles_lies']) {
    $ids = explode(',', $po['ids_articles_lies']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt_art = $pdo->prepare("SELECT * FROM articles WHERE id IN ($placeholders)");
    $stmt_art->execute($ids);
    $articles = $stmt_art->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>BC_<?= $po['numero_bc'] ?: $po['numero_da'] ?></title>
    <style>
        body { font-family: 'Inter', sans-serif; color: #334155; margin: 0; padding: 40px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 20px; margin-bottom: 30px; }
        .logo-box { font-weight: 900; font-size: 24px; color: #0f172a; }
        .logo-box span { color: #f59e0b; }
        .doc-type { text-align: right; }
        .doc-type h1 { margin: 0; font-size: 20px; color: #1e293b; text-transform: uppercase; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 40px; }
        .section-title { font-weight: 800; text-transform: uppercase; font-size: 10px; color: #64748b; margin-bottom: 10px; border-bottom: 1px solid #e2e8f0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        th { background: #f8fafc; text-align: left; padding: 10px; border-bottom: 1px solid #e2e8f0; color: #64748b; text-transform: uppercase; font-size: 10px; }
        td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
        .totals { margin-left: auto; width: 250px; }
        .total-row { display: flex; justify-content: space-between; padding: 5px 0; }
        .total-row.grand-total { border-top: 2px solid #0f172a; margin-top: 10px; padding-top: 10px; font-weight: 800; font-size: 14px; }
        .footer-sign { margin-top: 60px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; text-align: center; }
        .sign-box { border: 1px dashed #cbd5e1; height: 100px; border-radius: 8px; padding-top: 10px; color: #94a3b8; }
        @media print {
            .no-print { display: none; }
            body { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="background: #f1f5f9; padding: 15px; margin-bottom: 20px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
        <div><strong>Aperçu du document</strong> - Utilisez Ctrl+P pour sauvegarder en PDF.</div>
        <button onclick="window.print()" style="background: #0f172a; color: white; border: none; padding: 8px 20px; border-radius: 5px; cursor: pointer; font-weight: bold;">
            IMPRIMER / PDF
        </button>
    </div>

    <div class="header">
        <div class="logo-box">ETASI<span>.</span></div>
        <div class="doc-type">
            <h1><?= $po['numero_bc'] ? 'Bon de Commande' : 'Demande d\'Achat' ?></h1>
            <div style="font-weight: bold; margin-top: 5px;">N° <?= htmlspecialchars($po['numero_bc'] ?: $po['numero_da']) ?></div>
            <div class="text-muted">Date: <?= date('d/m/Y', strtotime($po['date_creation'])) ?></div>
        </div>
    </div>

    <div class="info-grid">
        <div>
            <div class="section-title">Émetteur / Chantier</div>
            <div style="font-weight: 800; font-size: 14px;"><?= htmlspecialchars($po['nom_location'] ?: 'Siège ETASI') ?></div>
            <div><?= htmlspecialchars($po['loc_adresse'] ?: 'Kankan, Guinée') ?></div>
            <div>Responsable: <?= htmlspecialchars($po['responsable_site'] ?: 'Direction Logistique') ?></div>
            <div style="margin-top: 10px;">Demandeur: <strong><?= htmlspecialchars($po['demandeur']) ?></strong></div>
        </div>
        <div>
            <div class="section-title">Fournisseur</div>
            <div style="font-weight: 800; font-size: 14px;"><?= htmlspecialchars($po['fournisseur'] ?: 'A DÉTERMINER') ?></div>
            <div style="margin-top: 15px;">
                <div class="section-title">Objet / Projet</div>
                <div><?= htmlspecialchars($po['objet']) ?></div>
                <?php if($po['code_engin']): ?>
                    <div>Machine: <strong><?= $po['code_engin'] ?></strong> (<?= $po['machine_nom'] ?>)</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 150px;">Code Article</th>
                <th>Désignation & Spécifications</th>
                <th style="width: 80px; text-align: center;">Qté</th>
                <th style="width: 120px; text-align: right;">Prix Unitaire</th>
                <th style="width: 120px; text-align: right;">Total HT</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($articles)): foreach($articles as $art): ?>
            <tr>
                <td style="font-weight: bold;"><?= htmlspecialchars($art['code_article']) ?></td>
                <td>
                    <?= htmlspecialchars($art['designation']) ?><br>
                    <small style="color: #64748b;"><?= htmlspecialchars($art['marque']) ?></small>
                </td>
                <td style="text-align: center;">1</td>
                <td style="text-align: right;"><?= number_format($art['prix_unitaire'], 2) ?> $</td>
                <td style="text-align: right; font-weight: bold;"><?= number_format($art['prix_unitaire'], 2) ?> $</td>
            </tr>
            <?php endforeach; else: ?>
            <tr>
                <td>-</td>
                <td><?= htmlspecialchars($po['objet']) ?></td>
                <td style="text-align: center;">1</td>
                <td style="text-align: right;"><?= number_format($po['montant_total_ht'], 2) ?> $</td>
                <td style="text-align: right; font-weight: bold;"><?= number_format($po['montant_total_ht'], 2) ?> $</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="totals">
        <div class="total-row">
            <span>Total HT</span>
            <span><?= number_format($po['montant_total_ht'], 2) ?> $</span>
        </div>
        <div class="total-row">
            <span>TVA (0%)</span>
            <span>0.00 $</span>
        </div>
        <div class="total-row grand-total">
            <span>MONTANT TOTAL</span>
            <span><?= number_format($po['montant_total_ht'], 2) ?> $</span>
        </div>
    </div>

    <div style="margin-top: 40px; padding: 15px; background: #f8fafc; border-radius: 8px;">
        <div class="section-title">Commentaires & Instructions</div>
        <div style="font-size: 11px;"><?= nl2br(htmlspecialchars($po['commentaire_approbation'] ?: 'Aucune instruction particulière.')) ?></div>
    </div>

    <div class="footer-sign">
        <div>
            <div class="section-title">Émetteur</div>
            <div class="sign-box">Signature & Cachet</div>
        </div>
        <div>
            <div class="section-title">Approbation Finance</div>
            <div class="sign-box">
                <?php if (in_array($po['statut'], ['APPROUVÉ', 'COMMANDÉ', 'LIVRÉ'])): ?>
                    <span style="color: #8a6d1d; font-weight: bold; font-size: 18px;">VALIDÉ</span>
                <?php else: ?>
                    En attente
                <?php endif; ?>
            </div>
        </div>
        <div>
            <div class="section-title">Direction Générale</div>
            <div class="sign-box">Signature & Cachet</div>
        </div>
    </div>

    <div style="position: fixed; bottom: 20px; left: 0; width: 100%; text-align: center; color: #94a3b8; font-size: 9px;">
        ETASI Mining - Document généré via SIGMAP-STOCK le <?= date('d/m/Y H:i') ?>
    </div>
</body>
</html>

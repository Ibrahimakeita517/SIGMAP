<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

$ot_id_raw = $_GET['id'] ?? '';

// Récupération de l'OT
$stmt = $pdo->prepare("
    SELECT ot.*,
           m.code_engin, m.designation as machine_nom, m.marque as machine_marque,
           l.nom_location
    FROM work_orders ot
    LEFT JOIN machines m ON ot.machine_id = m.id
    LEFT JOIN locations l ON ot.location_id = l.id
    WHERE ot.numero_ot = ? OR ot.id = ?
");
$stmt->execute([$ot_id_raw, intval($ot_id_raw)]);
$ot = $stmt->fetch();

if (!$ot) die("Ordre de travail introuvable.");

// Opérations
$stmt_ops = $pdo->prepare("SELECT * FROM work_order_operations WHERE ot_id = ? ORDER BY numero_op ASC");
$stmt_ops->execute([$ot['id']]);
$operations = $stmt_ops->fetchAll();

// Pièces
$stmt_parts = $pdo->prepare("
    SELECT p.*, a.code_article, a.designation, a.marque
    FROM work_order_parts p
    JOIN articles a ON p.article_id = a.id
    WHERE p.ot_id = ?
");
$stmt_parts->execute([$ot['id']]);
$pieces = $stmt_parts->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>OT_<?= $ot['numero_ot'] ?></title>
    <style>
        body { font-family: 'Inter', sans-serif; color: #0f172a; margin: 0; padding: 30px; font-size: 11px; }
        .header { display: flex; justify-content: space-between; border-bottom: 3px solid #f59e0b; padding-bottom: 15px; margin-bottom: 20px; }
        .logo-box { font-weight: 900; font-size: 22px; }
        .logo-box span { color: #f59e0b; }
        .ot-meta { text-align: right; }
        .ot-meta h1 { margin: 0; font-size: 18px; text-transform: uppercase; }

        .grid-info { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-bottom: 25px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; }
        .label { color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 9px; margin-bottom: 3px; }
        .val { font-weight: 800; font-size: 12px; }

        .section-header { background: #0f172a; color: white; padding: 6px 12px; font-weight: 800; text-transform: uppercase; font-size: 10px; margin-top: 20px; margin-bottom: 10px; border-radius: 4px; }

        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { background: #f1f5f9; text-align: left; padding: 8px; border-bottom: 2px solid #e2e8f0; color: #475569; font-weight: 800; text-transform: uppercase; font-size: 9px; }
        td { padding: 8px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }

        .footer-signs { margin-top: 50px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 30px; }
        .sign-area { border: 1px solid #e2e8f0; height: 80px; border-radius: 6px; position: relative; }
        .sign-label { position: absolute; top: -8px; left: 10px; background: white; padding: 0 5px; font-weight: 700; font-size: 9px; color: #64748b; }

        @media print {
            .no-print { display: none; }
            body { padding: 10px; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 20px; padding: 10px; background: #fffbeb; border: 1px solid #fef3c7; border-radius: 6px; display: flex; justify-content: space-between; align-items: center;">
        <span><strong>FICHE ORDRE DE TRAVAIL</strong> - Version Impression</span>
        <button onclick="window.print()" style="background: #f59e0b; color: white; border: none; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-weight: 800;">IMPRIMER</button>
    </div>

    <div class="header">
        <div class="logo-box">ETASI<span>.</span> <small style="font-size: 10px; font-weight: 400; color: #64748b;">MAINTENANCE DIVISION</small></div>
        <div class="ot-meta">
            <h1>Ordre de Travail</h1>
            <div class="val" style="color: #f59e0b; font-size: 16px;">N° <?= htmlspecialchars($ot['numero_ot']) ?></div>
            <div class="label">Date Création: <?= date('d/m/Y H:i', strtotime($ot['date_creation'])) ?></div>
        </div>
    </div>

    <div class="grid-info">
        <div>
            <div class="label">Équipement / Machine</div>
            <div class="val"><?= htmlspecialchars($ot['code_engin']) ?></div>
            <div style="font-size: 10px;"><?= htmlspecialchars($ot['machine_nom']) ?></div>
            <div style="font-size: 10px; color: #64748b;"><?= htmlspecialchars($ot['machine_marque']) ?></div>
        </div>
        <div>
            <div class="label">Type d'Intervention</div>
            <div class="val"><?= htmlspecialchars($ot['type_ordre']) ?></div>
            <div class="label" style="margin-top: 8px;">Priorité</div>
            <div class="val" style="color: <?= $ot['priorite'] == 'TRÈS HAUTE' ? '#e11d48' : '#0f172a' ?>"><?= htmlspecialchars($ot['priorite']) ?></div>
        </div>
        <div>
            <div class="label">Localisation</div>
            <div class="val"><?= htmlspecialchars($ot['nom_location'] ?: 'Atelier Central') ?></div>
            <div class="label" style="margin-top: 8px;">Responsable</div>
            <div class="val"><?= htmlspecialchars($ot['responsable_maintenance'] ?: 'A définir') ?></div>
        </div>
    </div>

    <div class="section-header">Description de l'objet</div>
    <div style="padding: 10px; border: 1px solid #e2e8f0; border-radius: 4px; font-size: 12px; font-weight: 700;">
        <?= htmlspecialchars($ot['objet']) ?>
    </div>

    <div class="section-header">Opérations de maintenance</div>
    <table>
        <thead>
            <tr>
                <th style="width: 40px;">OP</th>
                <th>Désignation de l'opération</th>
                <th>Technicien</th>
                <th style="width: 80px; text-align: center;">H. Prévues</th>
                <th style="width: 80px; text-align: center;">H. Réelles</th>
                <th style="width: 100px;">Statut</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($operations as $op): ?>
            <tr>
                <td style="font-weight: 800;"><?= $op['numero_op'] ?></td>
                <td><?= htmlspecialchars($op['designation']) ?></td>
                <td><?= htmlspecialchars($op['technicien'] ?: '-') ?></td>
                <td style="text-align: center;"><?= number_format($op['heures_prevues'], 1) ?>h</td>
                <td style="text-align: center; font-weight: 700;"><?= number_format($op['heures_reelles'], 1) ?>h</td>
                <td><small><?= str_replace('_', ' ', $op['statut']) ?></small></td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($operations)): ?>
            <tr><td colspan="6" style="text-align: center; color: #94a3b8;">Aucune opération saisie.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="section-header">Pièces & Consommables</div>
    <table>
        <thead>
            <tr>
                <th style="width: 100px;">Code</th>
                <th>Désignation Article</th>
                <th style="width: 100px;">Marque</th>
                <th style="width: 60px; text-align: center;">Reserv.</th>
                <th style="width: 60px; text-align: center;">Sortie</th>
                <th style="width: 100px;">Statut</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($pieces as $p): ?>
            <tr>
                <td style="font-weight: 700;"><?= htmlspecialchars($p['code_article']) ?></td>
                <td><?= htmlspecialchars($p['designation']) ?></td>
                <td><?= htmlspecialchars($p['marque']) ?></td>
                <td style="text-align: center;"><?= number_format($p['quantite_reservee'], 0) ?></td>
                <td style="text-align: center; font-weight: 800;"><?= number_format($p['quantite_sortie'], 0) ?></td>
                <td><small><?= $p['statut'] ?></small></td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($pieces)): ?>
            <tr><td colspan="6" style="text-align: center; color: #94a3b8;">Aucune pièce consommée ou réservée.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div style="display: flex; justify-content: flex-end; gap: 20px; margin-top: 20px;">
        <div style="text-align: right;">
            <div class="label">Total Heures MO</div>
            <div class="val" style="font-size: 16px;">
                <?php
                    $total_h = array_sum(array_column($operations, 'heures_reelles'));
                    echo number_format($total_h, 1);
                ?> h
            </div>
        </div>
    </div>

    <div class="footer-signs">
        <div class="sign-area"><div class="sign-label">Émetteur / Planning</div></div>
        <div class="sign-area"><div class="sign-label">Chef d'Atelier</div></div>
        <div class="sign-area"><div class="sign-label">Réceptionnaire (Opérations)</div></div>
    </div>

    <div style="position: fixed; bottom: 10px; width: 100%; text-align: center; font-size: 8px; color: #94a3b8;">
        Document Officiel ETASI - SIGMAP Maintenance v2.0 - Imprimé le <?= date('d/m/Y H:i') ?>
    </div>
</body>
</html>

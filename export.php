<?php
require_once 'includes/auth.php';
require_once 'config/db.php';

require_permission('view_stock');

// Nom du fichier avec la date du jour
$filename = "inventaire_etasi_" . date('Y-m-d_H-i') . ".csv";

// Entêtes pour forcer le téléchargement
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);

// Création du flux de sortie
$output = fopen('php://output', 'w');

// BOM UTF-8 pour Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Entête des colonnes
fputcsv($output, ['ID', 'Code Article', 'Désignation', 'Marque', 'Fournisseur', 'Catégorie', 'Stock Actuel', 'Seuil Alerte', 'Prix Unitaire (FCFA)', 'Valeur Totale']);

// Récupération des données avec isolation
$query = "SELECT *, (stock_actuel * prix_unitaire) as valeur_ligne FROM articles WHERE " . get_isolation_sql() . " ORDER BY designation ASC";
$stmt = $pdo->query($query);

while ($row = $stmt->fetch()) {
    fputcsv($output, [
        $row['id'],
        $row['code_article'],
        $row['designation'],
        $row['marque'],
        $row['nom_fournisseur'],
        $row['categorie'],
        $row['stock_actuel'],
        $row['seuil_alerte'],
        number_format($row['prix_unitaire'], 2, '.', ''),
        number_format($row['valeur_ligne'], 2, '.', '')
    ]);
}

fclose($output);
exit;
?>

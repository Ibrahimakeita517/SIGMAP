<?php
// Configuration de la base de données
$host = 'localhost';
$port = '3306';
$db   = 'sigmap_stock';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("<div style='font-family:sans-serif; text-align:center; margin-top:50px;'>
            <h2 style='color:#183A9A;'>SIGMAP - Erreur de Connexion</h2>
            <p>Impossible de se connecter à la base de données.</p>
            <p style='color:red;'><b>Erreur :</b> " . $e->getMessage() . "</p>
            <hr style='width:200px;'>
            <p><small>Vérifiez que <b>Laragon (MySQL)</b> est bien lancé.</small></p>
         </div>");
}

try {
    // Migration sécurisée pour les installations existantes
    $pdo->exec("CREATE TABLE IF NOT EXISTS machines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        code_engin VARCHAR(50) NOT NULL,
        marque VARCHAR(100),
        nom_fournisseur VARCHAR(150),
        designation VARCHAR(255) NOT NULL,
        type_engin ENUM('HAULAGE', 'DRILLING', 'SUPPORT', 'AUTRE') DEFAULT 'HAULAGE',
        heures_service INT DEFAULT 0,
        prochaine_maintenance INT DEFAULT 250,
        etat ENUM('OPÉRATIONNEL', 'MAINTENANCE', 'EN PANNE') DEFAULT 'OPÉRATIONNEL',
        consommation_moyenne DECIMAL(10, 2) DEFAULT 0.00,
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS work_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NOT NULL,
        admin_id INT NOT NULL,
        type_maintenance ENUM('PRÉVENTIF', 'CORRECTIF', 'MINEUR') DEFAULT 'CORRECTIF',
        description TEXT NOT NULL,
        statut ENUM('OUVERT', 'EN_COURS', 'ATTENTE_PIECES', 'TECO', 'CLÔTURÉ') DEFAULT 'OUVERT',
        priorite ENUM('BASSE', 'MOYENNE', 'HAUTE', 'CRITIQUE') DEFAULT 'MOYENNE',
        date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        date_cloture DATETIME NULL,
        heures_machine_au_moment INT DEFAULT 0,
        FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS releves_compteur (
        id INT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NOT NULL,
        admin_id INT NOT NULL,
        valeur_heures INT NOT NULL,
        date_releve TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS budgets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        location_id INT NULL,
        exercice_fiscal VARCHAR(10) NOT NULL,
        montant_alloue DECIMAL(15, 2) DEFAULT 0.00,
        montant_engage DECIMAL(15, 2) DEFAULT 0.00,
        montant_consomme DECIMAL(15, 2) DEFAULT 0.00,
        statut ENUM('ACTIF', 'CLÔTURÉ') DEFAULT 'ACTIF',
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
        FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        location_id INT NULL,
        numero_da VARCHAR(50),
        numero_bc VARCHAR(50),
        objet TEXT,
        fournisseur VARCHAR(255),
        montant_total_ht DECIMAL(15, 2) DEFAULT 0.00,
        devise VARCHAR(10) DEFAULT 'USD',
        statut ENUM('BROUILLON', 'EN_ATTENTE', 'APPROUVÉ', 'COMMANDÉ', 'LIVRÉ', 'ANNULÉ') DEFAULT 'BROUILLON',
        date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
        FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        code_location VARCHAR(50),
        nom_location VARCHAR(255) NOT NULL,
        type_location ENUM('FOSSE', 'ATELIER', 'LOGISTIQUE', 'AUTRE') DEFAULT 'FOSSE',
        pays_region VARCHAR(255) DEFAULT 'Guinée - Kankan',
        devise VARCHAR(10) DEFAULT 'USD',
        statut ENUM('Actif', 'En ouverture', 'Inactif') DEFAULT 'Actif',
        FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    // Insertion des localisations pour Mandiana (admin_id = 4)
    $checkLoc = $pdo->query("SELECT COUNT(*) FROM locations WHERE admin_id = 4")->fetchColumn();
    if ($checkLoc == 0) {
        $pdo->exec("INSERT INTO locations (admin_id, code_location, nom_location, type_location, statut) VALUES
            (4, '1000', 'Mandiana — fosse principale', 'FOSSE', 'Actif'),
            (4, '2000', 'Fausse Profondeur — puits', 'FOSSE', 'Actif'),
            (4, '3000', 'ETASI — base logistique', 'LOGISTIQUE', 'Actif'),
            (4, '4000', 'Mandiana — atelier central', 'ATELIER', 'En ouverture')");
    }

    $migrations = [
        "ALTER TABLE machines ADD COLUMN location_id INT AFTER admin_id",
        "ALTER TABLE articles ADD COLUMN location_id INT AFTER admin_id",
        "ALTER TABLE mouvements ADD COLUMN location_id INT AFTER article_id",
        "ALTER TABLE machines ADD COLUMN marque VARCHAR(100) AFTER code_engin",
        "ALTER TABLE machines ADD COLUMN nom_fournisseur VARCHAR(150) AFTER marque",
        "ALTER TABLE articles ADD COLUMN marque VARCHAR(100) AFTER designation",
        "ALTER TABLE articles ADD COLUMN nom_fournisseur VARCHAR(150) AFTER marque",
        "ALTER TABLE locations ADD COLUMN adresse TEXT AFTER pays_region",
        "ALTER TABLE locations ADD COLUMN latitude DECIMAL(10, 8) AFTER adresse",
        "ALTER TABLE locations ADD COLUMN longitude DECIMAL(11, 8) AFTER latitude",
        "ALTER TABLE locations ADD COLUMN responsable_site VARCHAR(255) AFTER longitude",
        "ALTER TABLE locations ADD COLUMN responsable_maintenance VARCHAR(255) AFTER responsable_site",
        "ALTER TABLE locations ADD COLUMN societe_comptable VARCHAR(255) AFTER responsable_maintenance",
        "ALTER TABLE locations ADD COLUMN perimetre_analytique VARCHAR(100) AFTER societe_comptable",
        "ALTER TABLE locations ADD COLUMN fuseau_horaire VARCHAR(50) DEFAULT 'GMT (UTC+0)' AFTER perimetre_analytique",
        "ALTER TABLE utilisateurs ADD COLUMN atelier VARCHAR(100) AFTER role",
        "ALTER TABLE utilisateurs ADD COLUMN plafond DECIMAL(15, 2) DEFAULT 0.00 AFTER atelier",
        "ALTER TABLE utilisateurs ADD COLUMN statut ENUM('Actif', 'Verrouillé') DEFAULT 'Actif' AFTER plafond",
        "ALTER TABLE utilisateurs ADD COLUMN derniere_connexion DATETIME AFTER statut",
        "ALTER TABLE utilisateurs ADD COLUMN location_id INT AFTER id",
        "ALTER TABLE utilisateurs MODIFY COLUMN role VARCHAR(100) DEFAULT 'ADMIN'",
        "ALTER TABLE utilisateurs ADD COLUMN prenom VARCHAR(100) AFTER nom_complet",
        "ALTER TABLE utilisateurs ADD COLUMN nom VARCHAR(100) AFTER prenom",
        "ALTER TABLE utilisateurs ADD COLUMN email VARCHAR(150) AFTER nom",
        "ALTER TABLE utilisateurs ADD COLUMN telephone VARCHAR(50) AFTER email",
        "ALTER TABLE utilisateurs ADD COLUMN matricule VARCHAR(50) AFTER telephone",
        "ALTER TABLE utilisateurs ADD COLUMN date_validite DATE AFTER matricule",
        "ALTER TABLE machines ADD COLUMN date_acquisition DATE AFTER type_engin",
        "ALTER TABLE machines ADD COLUMN date_reception DATE AFTER date_acquisition",
        "ALTER TABLE machines ADD COLUMN numero_parc VARCHAR(50) AFTER date_reception",
        "ALTER TABLE machines ADD COLUMN capex DECIMAL(15, 2) AFTER numero_parc",
        "ALTER TABLE machines ADD COLUMN modele_equipement VARCHAR(150) AFTER designation",
        "ALTER TABLE machines ADD COLUMN numero_serie VARCHAR(100) AFTER modele_equipement",
        "ALTER TABLE machines ADD COLUMN moteur_serie VARCHAR(100) AFTER numero_serie",
        "ALTER TABLE machines ADD COLUMN chevaux INT AFTER moteur_serie",
        "ALTER TABLE machines ADD COLUMN type_energie VARCHAR(50) AFTER chevaux",
        "ALTER TABLE machines ADD COLUMN capacite_reservoir DECIMAL(10, 2) AFTER type_energie",
        "ALTER TABLE machines ADD COLUMN ratio_consommation DECIMAL(10, 2) AFTER capacite_reservoir",
        "ALTER TABLE machines ADD COLUMN capacite_charge VARCHAR(100) AFTER ratio_consommation",
        "ALTER TABLE machines MODIFY COLUMN type_engin VARCHAR(100) DEFAULT 'HAULAGE'",
        "ALTER TABLE machines ADD COLUMN cpt_analy VARCHAR(50) AFTER code_engin",
        "ALTER TABLE machines ADD COLUMN cpt_general VARCHAR(50) AFTER cpt_analy",
        "ALTER TABLE machines ADD COLUMN unite_mesure VARCHAR(20) AFTER capacite_charge",
        "ALTER TABLE machines ADD COLUMN compteur_aterisage INT DEFAULT 0 AFTER unite_mesure",
        "ALTER TABLE machines ADD COLUMN etat_achat ENUM('NOUVEAU', 'OCCASION') DEFAULT 'NOUVEAU' AFTER compteur_aterisage",
        "CREATE TABLE IF NOT EXISTS consommation_carburant (
            id INT AUTO_INCREMENT PRIMARY KEY,
            machine_id INT NOT NULL,
            admin_id INT NOT NULL,
            date_plein TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            quantite DECIMAL(10, 2) NOT NULL,
            compteur_heures INT NOT NULL,
            pistolet VARCHAR(50),
            chauffeur VARCHAR(100),
            FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
            FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS historique_compteurs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            machine_id INT NOT NULL,
            user_id INT NOT NULL,
            ancien_index INT NOT NULL,
            nouveau_index INT NOT NULL,
            date_saisie TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS maintenance_plans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            machine_id INT NOT NULL,
            nom_plan VARCHAR(100) NOT NULL,
            recurrence INT NOT NULL,
            unite_recurrence ENUM('HEURES', 'JOURS', 'MOIS') DEFAULT 'HEURES',
            type_declencheur ENUM('COMPTEUR', 'CALENDRIER') DEFAULT 'COMPTEUR',
            derniere_execution_index INT DEFAULT 0,
            derniere_execution_date DATE NULL,
            statut ENUM('ACTIF', 'PLANIFIÉ', 'ÉCHU', 'INACTIF') DEFAULT 'ACTIF',
            composants_checklist TEXT NULL,
            FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
            FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "ALTER TABLE work_orders ADD COLUMN plan_id INT NULL AFTER machine_id",
        "ALTER TABLE work_orders ADD CONSTRAINT fk_wo_plan FOREIGN KEY (plan_id) REFERENCES maintenance_plans(id) ON DELETE SET NULL",
        "CREATE TABLE IF NOT EXISTS work_order_operations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            numero_op VARCHAR(10),
            description VARCHAR(255),
            heures_prevues DECIMAL(10, 2) DEFAULT 0.00,
            heures_reelles DECIMAL(10, 2) DEFAULT 0.00,
            statut ENUM('PLANIFIÉ', 'EN_COURS', 'TERMINÉE', 'BLOQUÉE') DEFAULT 'PLANIFIÉ',
            FOREIGN KEY (work_order_id) REFERENCES work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS work_order_parts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            article_id INT NOT NULL,
            quantite DECIMAL(10, 2) NOT NULL,
            quantite_sortie DECIMAL(10, 2) DEFAULT 0.00,
            prix_unitaire DECIMAL(15, 2) DEFAULT 0.00,
            statut ENUM('RÉSERVÉ', 'CONSOMMÉE', 'RETOURNÉ', 'PERDU') DEFAULT 'RÉSERVÉ',
            FOREIGN KEY (work_order_id) REFERENCES work_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS work_order_status_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            statut VARCHAR(50),
            commentaire TEXT,
            date_changement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            user_id INT,
            FOREIGN KEY (work_order_id) REFERENCES work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    ];

    foreach ($migrations as $sql) {
        try { $pdo->exec($sql); } catch (Exception $e) { /* Colonne déjà existante */ }
    }

     // Mise à jour Mandiana (admin_id = 4)
     $pdo->exec("UPDATE utilisateurs SET username='mandiana', nom_complet='MANDIANA' WHERE id=4");

} catch (\PDOException $e) {
     // On ignore les erreurs mineures de migration mais on logue si besoin
}
?>

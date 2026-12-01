-- 1. Initialisation de la base
CREATE DATABASE IF NOT EXISTS sigmap_stock;
USE sigmap_stock;

-- 2. Suppression forcée des anciennes tables pour appliquer la nouvelle structure (Admin = Site)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS mouvements;
DROP TABLE IF EXISTS articles;
DROP TABLE IF EXISTS utilisateurs;
SET FOREIGN_KEY_CHECKS = 1;

-- 3. Table des Utilisateurs (Chaque compte ADMIN représente un SITE)
CREATE TABLE utilisateurs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nom_complet VARCHAR(100), -- Exemple: "SITE MINE 1"
    role ENUM('SUPERADMIN', 'ADMIN') DEFAULT 'ADMIN',
    prenom VARCHAR(100),
    nom VARCHAR(100),
    email VARCHAR(150),
    telephone VARCHAR(50),
    matricule VARCHAR(50),
    date_validite DATE,
    atelier VARCHAR(100),
    plafond DECIMAL(15, 2) DEFAULT 0.00,
    statut ENUM('Actif', 'Verrouillé') DEFAULT 'Actif',
    derniere_connexion DATETIME,
    location_id INT
) ENGINE=InnoDB;

-- 4. Table des Articles (Liés directement à l'admin qui est le site)
CREATE TABLE articles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    location_id INT NULL,
    code_article VARCHAR(50) NOT NULL,
    designation VARCHAR(255) NOT NULL,
    marque VARCHAR(100),
    nom_fournisseur VARCHAR(150),
    categorie VARCHAR(100),
    prix_unitaire DECIMAL(15, 2) DEFAULT 0.00,
    stock_actuel INT DEFAULT 0,
    seuil_alerte INT DEFAULT 5,
    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Table des Mouvements
CREATE TABLE mouvements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id INT NOT NULL,
    location_id INT NULL,
    type_mouvement ENUM('ENTREE', 'SORTIE') NOT NULL,
    quantite INT NOT NULL,
    date_mouvement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    commentaire TEXT,
    FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Table des Localisations
CREATE TABLE locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    code_location VARCHAR(50),
    nom_location VARCHAR(255) NOT NULL,
    type_location ENUM('FOSSE', 'ATELIER', 'LOGISTIQUE', 'AUTRE') DEFAULT 'FOSSE',
    pays_region VARCHAR(255) DEFAULT 'Guinée - Kankan',
    adresse TEXT,
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    responsable_site VARCHAR(255),
    responsable_logistique VARCHAR(255),
    societe_comptable VARCHAR(255),
    perimetre_analytique VARCHAR(100),
    fuseau_horaire VARCHAR(50) DEFAULT 'GMT (UTC+0)',
    devise VARCHAR(10) DEFAULT 'USD',
    statut ENUM('Actif', 'En ouverture', 'Inactif') DEFAULT 'Actif',
    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Insertion du compte Mandiana (site exclusif)
INSERT INTO utilisateurs (id, username, password, nom_complet, role) VALUES
(1, 'direction', '$2y$10$t.G6v1n5bZ1/6Kq6M5KzX.1lV7f1q1g1r1s1t1u1v1w1x1y1z1234', 'DIRECTION GÉNÉRALE', 'SUPERADMIN'), -- Pass: 9999
(4, 'mandiana', '$2y$10$k1l2m3n4o5p6q7r8s9t0u1v2w3x4y5z6a7b8c9d0e1f2g3h4i5j6k', 'MANDIANA', 'ADMIN'); -- Pass: 8322

-- 8. Table des Machines (Parc Engins Premium)
CREATE TABLE IF NOT EXISTS machines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    location_id INT NULL,
    code_engin VARCHAR(50) NOT NULL,
    cpt_analy VARCHAR(50),
    cpt_general VARCHAR(50),
    marque VARCHAR(100),
    nom_fournisseur VARCHAR(150),
    designation VARCHAR(255) NOT NULL,
    type_engin VARCHAR(100) DEFAULT 'HAULAGE',
    modele_equipement VARCHAR(150),
    numero_serie VARCHAR(100),
    moteur_serie VARCHAR(100),
    chevaux INT DEFAULT 0,
    type_energie VARCHAR(50),
    capacite_reservoir DECIMAL(10, 2) DEFAULT 0.00,
    ratio_consommation DECIMAL(10, 2) DEFAULT 0.00,
    capacite_charge VARCHAR(100),
    unite_mesure VARCHAR(20) DEFAULT 'HEURES',
    date_acquisition DATE NULL,
    date_reception DATE NULL,
    numero_parc VARCHAR(50),
    capex DECIMAL(15, 2) DEFAULT 0.00,
    heures_service INT DEFAULT 0,
    compteur_aterisage INT DEFAULT 0,
    etat_achat ENUM('NOUVEAU', 'OCCASION') DEFAULT 'NOUVEAU',
    etat ENUM('OPÉRATIONNEL', 'MAINTENANCE', 'EN PANNE') DEFAULT 'OPÉRATIONNEL',
    consommation_moyenne DECIMAL(10, 2) DEFAULT 0.00,
    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. Table Historique des Compteurs
CREATE TABLE IF NOT EXISTS historique_compteurs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    machine_id INT NOT NULL,
    user_id INT NOT NULL,
    ancien_index INT NOT NULL,
    nouveau_index INT NOT NULL,
    date_saisie TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. Table Consommation Carburant
CREATE TABLE IF NOT EXISTS consommation_carburant (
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
) ENGINE=InnoDB;

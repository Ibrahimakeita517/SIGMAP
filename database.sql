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
    role ENUM('SUPERADMIN', 'ADMIN') DEFAULT 'ADMIN'
) ENGINE=InnoDB;

-- 4. Table des Articles (Liés directement à l'admin qui est le site)
CREATE TABLE articles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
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
    type_mouvement ENUM('ENTREE', 'SORTIE') NOT NULL,
    quantite INT NOT NULL,
    date_mouvement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    commentaire TEXT,
    FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Insertion du compte Mandiana (site exclusif)
INSERT INTO utilisateurs (id, username, password, nom_complet, role) VALUES
(1, 'direction', '$2y$10$t.G6v1n5bZ1/6Kq6M5KzX.1lV7f1q1g1r1s1t1u1v1w1x1y1z1234', 'DIRECTION GÉNÉRALE', 'SUPERADMIN'), -- Pass: 9999
(4, 'mandiana', '$2y$10$k1l2m3n4o5p6q7r8s9t0u1v2w3x4y5z6a7b8c9d0e1f2g3h4i5j6k', 'MANDIANA', 'ADMIN'); -- Pass: 8322

-- 8. Table des Machines (Parc Engins Premium)
CREATE TABLE IF NOT EXISTS machines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    location_id INT NULL,
    code_engin VARCHAR(50) NOT NULL,
    marque VARCHAR(100),
    designation VARCHAR(255) NOT NULL,
    type_engin VARCHAR(100) DEFAULT 'AUTRE',

    -- Identification & Technique
    modele_equipement VARCHAR(100),
    numero_serie VARCHAR(100),
    moteur_serie VARCHAR(100),
    chevaux INT DEFAULT 0,
    capacite_reservoir DECIMAL(10, 2) DEFAULT 0.00,
    ratio_consommation DECIMAL(10, 2) DEFAULT 0.00,
    capacite_charge VARCHAR(50),
    unite_mesure VARCHAR(20) DEFAULT 'HEURES',

    -- Finance & Compta
    cpt_analy VARCHAR(50),
    cpt_general VARCHAR(50),
    capex DECIMAL(15, 2) DEFAULT 0.00,
    date_acquisition DATE NULL,
    date_reception DATE NULL,
    numero_parc VARCHAR(50),
    etat_achat ENUM('NOUVEAU', 'OCCASION', 'LOCATION') DEFAULT 'NOUVEAU',

    -- Status & Compteurs
    heures_service INT DEFAULT 0,
    potentiel_heure INT DEFAULT 0,
    compteur_aterisage INT DEFAULT 0,
    prochaine_maintenance INT DEFAULT 250,
    etat ENUM('OPÉRATIONNEL', 'MAINTENANCE', 'EN PANNE') DEFAULT 'OPÉRATIONNEL',
    consommation_moyenne DECIMAL(10, 2) DEFAULT 0.00,

    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. Données de test pour les machines (Mandiana)
INSERT INTO machines (admin_id, code_engin, marque, designation, type_engin, heures_service, prochaine_maintenance, etat) VALUES
(4, 'CAT-777-MAND-01', 'CATERPILLAR', 'Dumper Caterpillar 777D', 'HAULAGE', 1250, 1500, 'OPÉRATIONNEL');

-- 11. Table des Ordres de Travail (Work Orders)
CREATE TABLE IF NOT EXISTS work_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    machine_id INT NOT NULL,
    admin_id INT NOT NULL,
    type_maintenance ENUM('PRÉVENTIF', 'CORRECTIF', 'MINEUR') DEFAULT 'CORRECTIF',
    description TEXT NOT NULL,
    statut ENUM('OUVERT', 'EN_COURS', 'ATTENTE_PIECES', 'CLÔTURÉ') DEFAULT 'OUVERT',
    priorite ENUM('BASSE', 'MOYENNE', 'HAUTE', 'CRITIQUE') DEFAULT 'MOYENNE',
    date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    date_cloture DATETIME NULL,
    heures_machine_au_moment INT DEFAULT 0,
    FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. Insertion de tests pour la maintenance (Mandiana)
INSERT INTO work_orders (machine_id, admin_id, type_maintenance, description, statut, priorite, heures_machine_au_moment) VALUES
(1, 4, 'PRÉVENTIF', 'Révision standard PM250 - Filtres et Vidange', 'EN_COURS', 'HAUTE', 1250);

-- 13. Table Historique des Compteurs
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

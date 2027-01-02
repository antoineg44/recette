CREATE DATABASE recette;

CREATE TABLE commentaires (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    recette_id VARCHAR(32)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    utilisateur_id INT UNSIGNED NOT NULL,

    utilisateur_identifiant VARCHAR(255) NOT NULL,

    commentaire TEXT NOT NULL,

    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_recette_date (recette_id, date_creation),
    INDEX idx_utilisateur (utilisateur_id)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notes_recettes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    recette_id VARCHAR(64) NOT NULL,

    utilisateur_id BIGINT UNSIGNED NOT NULL,

    note TINYINT UNSIGNED NOT NULL,

    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    date_modification DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_note_utilisateur (
        recette_id,
        utilisateur_id
    ),

    INDEX idx_notes_recette (recette_id),

    CONSTRAINT chk_note_valide
        CHECK (note BETWEEN 1 AND 5)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


GRANT SELECT, INSERT, UPDATE, DELETE
ON recette.*
TO 'recette'@'localhost';


-- pour les fruits et légumes de saison

CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE recette;

-- =====================================
-- TABLE DES CATÉGORIES
-- =====================================

CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(50) NOT NULL UNIQUE
);

INSERT INTO categories (nom) VALUES
('Fruit'),
('Légume');

-- =====================================
-- TABLE DES PRODUITS
-- =====================================

CREATE TABLE produits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categorie_id INT NOT NULL,
    nom VARCHAR(150) NOT NULL,
    description TEXT NULL,
    origine VARCHAR(100) DEFAULT 'France métropolitaine',
    actif BOOLEAN DEFAULT TRUE,

    FOREIGN KEY (categorie_id)
        REFERENCES categories(id),

    UNIQUE (categorie_id, nom)
);

-- =====================================
-- TABLE DES VARIÉTÉS
-- =====================================

CREATE TABLE varietes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produit_id INT NOT NULL,
    nom VARCHAR(150) NOT NULL,
    description TEXT NULL,

    FOREIGN KEY (produit_id)
        REFERENCES produits(id)
        ON DELETE CASCADE,

    UNIQUE (produit_id, nom)
);

-- =====================================
-- TABLE DE SAISONNALITÉ
-- =====================================

CREATE TABLE saisonnalite (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produit_id INT NOT NULL,

    mois TINYINT NOT NULL,

    type_saison ENUM(
        'recolte',
        'disponibilite'
    ) NOT NULL,

    mode_culture ENUM(
        'pleine_terre',
        'serre',
        'stockage',
        'autre'
    ) DEFAULT 'autre',

    FOREIGN KEY (produit_id)
        REFERENCES produits(id)
        ON DELETE CASCADE,

    UNIQUE (
        produit_id,
        mois,
        type_saison,
        mode_culture
    ),

    CHECK (mois BETWEEN 1 AND 12)
);


-- catalogue
SET NAMES utf8mb4;

-- =====================================================
-- CATALOGUE DES FRUITS ET LEGUMES
-- France métropolitaine
-- =====================================================

SET @catalogue = '[
  {"nom":"Ail","cat":"Légume","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Artichaut","cat":"Légume","mois":[4,5,6,7,8,9]},
  {"nom":"Asperge","cat":"Légume","mois":[3,4,5,6,7]},
  {"nom":"Aubergine","cat":"Légume","mois":[5,6,7,8,9,10]},
  {"nom":"Betterave","cat":"Légume","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Blette","cat":"Légume","mois":[3,4,5,6,7,8,9,10,11]},
  {"nom":"Brocoli","cat":"Légume","mois":[6,7,8,9,10,11]},
  {"nom":"Carotte","cat":"Légume","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Cardon","cat":"Légume","mois":[11]},
  {"nom":"Céleri-branche","cat":"Légume","mois":[1,7,8,9,10,11,12]},
  {"nom":"Céleri-rave","cat":"Légume","mois":[1,2,3,10,11,12]},
  {"nom":"Chou","cat":"Légume","mois":[1,3,9,10,11,12]},
  {"nom":"Chou blanc","cat":"Légume","mois":[1,2,8,9,10,11,12]},
  {"nom":"Chou de Bruxelles","cat":"Légume","mois":[1,2,9,10,11,12]},
  {"nom":"Chou-fleur","cat":"Légume","mois":[3,4,5,9,10,11]},
  {"nom":"Chou frisé","cat":"Légume","mois":[1,2,9,10,11,12]},
  {"nom":"Chou romanesco","cat":"Légume","mois":[6,7,8,9]},
  {"nom":"Chou rouge","cat":"Légume","mois":[1,2,8,9,10,11,12]},
  {"nom":"Citrouille","cat":"Légume","mois":[11]},
  {"nom":"Concombre","cat":"Légume","mois":[4,5,6,7,8,9,10]},
  {"nom":"Courge","cat":"Légume","mois":[1,8,9,10,11,12]},
  {"nom":"Courgette","cat":"Légume","mois":[5,6,7,8,9,10]},
  {"nom":"Crosne","cat":"Légume","mois":[1,2,3,11,12]},
  {"nom":"Echalote","cat":"Légume","mois":[10,11,12]},
  {"nom":"Endive","cat":"Légume","mois":[1,2,3,4,10,11,12]},
  {"nom":"Epinard","cat":"Légume","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Fenouil","cat":"Légume","mois":[6,7,8,9,10,11]},
  {"nom":"Frisée","cat":"Légume","mois":[1,2,3,4,8,9,10,11,12]},
  {"nom":"Haricot vert","cat":"Légume","mois":[6,7,8,9,10]},
  {"nom":"Laitue","cat":"Légume","mois":[4,5,6,7,8,9,10]},
  {"nom":"Mâche","cat":"Légume","mois":[1,2,11,12]},
  {"nom":"Navet","cat":"Légume","mois":[1,2,3,4,5,6,10,11,12]},
  {"nom":"Oignon","cat":"Légume","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Panais","cat":"Légume","mois":[1,2,3,9,10,11,12]},
  {"nom":"Patate douce","cat":"Légume","mois":[9,10]},
  {"nom":"Petit pois","cat":"Légume","mois":[4,5,6,7]},
  {"nom":"Poireau","cat":"Légume","mois":[1,2,3,4,9,10,11,12]},
  {"nom":"Poivron","cat":"Légume","mois":[6,7,8,9]},
  {"nom":"Pomme de terre de conservation","cat":"Légume","mois":[1,2,3,9,10,11,12]},
  {"nom":"Pomme de terre primeur","cat":"Légume","mois":[4,5,6,7,8]},
  {"nom":"Potiron","cat":"Légume","mois":[9,10,11,12]},
  {"nom":"Radis","cat":"Légume","mois":[2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Rutabaga","cat":"Légume","mois":[10,11,12]},
  {"nom":"Salsifi","cat":"Légume","mois":[1,2,3,10,11,12]},
  {"nom":"Topinambour","cat":"Légume","mois":[1,2,3,10,11,12]},

  {"nom":"Abricot","cat":"Fruit","mois":[6,7,8]},
  {"nom":"Amande fraîche","cat":"Fruit","mois":[7,8]},
  {"nom":"Amande sèche","cat":"Fruit","mois":[1,2,3,4,5,6,7,8,9,10,11,12]},
  {"nom":"Baie de goji","cat":"Fruit","mois":[8,9,10]},
  {"nom":"Brugnon","cat":"Fruit","mois":[6,7,8]},
  {"nom":"Cassis","cat":"Fruit","mois":[6,7,8]},
  {"nom":"Cerise","cat":"Fruit","mois":[5,6,7]},
  {"nom":"Châtaigne","cat":"Fruit","mois":[10,11,12]},
  {"nom":"Citron","cat":"Fruit","mois":[1,2,3,4,6,10,11,12]},
  {"nom":"Clémentine","cat":"Fruit","mois":[1,2,11,12]},
  {"nom":"Coing","cat":"Fruit","mois":[9,10,11]},
  {"nom":"Figue","cat":"Fruit","mois":[7,8,9,10]},
  {"nom":"Fraise","cat":"Fruit","mois":[5,6,7,8]},
  {"nom":"Framboise","cat":"Fruit","mois":[6,7,8,10]},
  {"nom":"Groseille","cat":"Fruit","mois":[6,7,8]},
  {"nom":"Kaki","cat":"Fruit","mois":[1,10,11,12]},
  {"nom":"Kiwi","cat":"Fruit","mois":[1,2,3,11,12]},
  {"nom":"Mandarine","cat":"Fruit","mois":[1,2,11,12]},
  {"nom":"Melon","cat":"Fruit","mois":[6,7,8,9]},
  {"nom":"Mirabelle","cat":"Fruit","mois":[8,9]},
  {"nom":"Mûre","cat":"Fruit","mois":[8,9]},
  {"nom":"Myrtille","cat":"Fruit","mois":[7,8,9,10]},
  {"nom":"Nectarine","cat":"Fruit","mois":[7,8]},
  {"nom":"Noisette","cat":"Fruit","mois":[8,9,10]},
  {"nom":"Noix","cat":"Fruit","mois":[9,10]},
  {"nom":"Orange","cat":"Fruit","mois":[1,2,3,11,12]},
  {"nom":"Pamplemousse","cat":"Fruit","mois":[1,2,3,4,5,6]},
  {"nom":"Pastèque","cat":"Fruit","mois":[6,7,8,9]},
  {"nom":"Pêche","cat":"Fruit","mois":[6,7,8,9]},
  {"nom":"Physalis","cat":"Fruit","mois":[1,2,10,11,12]},
  {"nom":"Poire","cat":"Fruit","mois":[1,2,3,4,7,8,9,10,11,12]},
  {"nom":"Pomme","cat":"Fruit","mois":[1,2,3,4,6,8,9,10,11,12]},
  {"nom":"Prune","cat":"Fruit","mois":[6,7,8,9]},
  {"nom":"Pruneau","cat":"Fruit","mois":[8,9]},
  {"nom":"Raisin","cat":"Fruit","mois":[8,9,10]},
  {"nom":"Rhubarbe","cat":"Fruit","mois":[5,6,7]},
  {"nom":"Tomate","cat":"Fruit","mois":[5,6,7,8,9,10]}
]';


-- =====================================================
-- 1. INSERTION DES PRODUITS
-- =====================================================

INSERT IGNORE INTO produits (
    categorie_id,
    nom,
    origine,
    actif
)
SELECT
    c.id,
    j.nom,
    'France métropolitaine',
    TRUE
FROM JSON_TABLE(
    @catalogue,
    '$[*]'
    COLUMNS (
        nom VARCHAR(150) PATH '$.nom',
        categorie VARCHAR(50) PATH '$.cat'
    )
) AS j
INNER JOIN categories c
    ON c.nom = j.categorie;


-- =====================================================
-- 2. INSERTION DE LA SAISONNALITE
-- =====================================================

INSERT IGNORE INTO saisonnalite (
    produit_id,
    mois,
    type_saison,
    mode_culture
)
SELECT
    p.id,
    j.mois,
    'disponibilite',
    'autre'
FROM JSON_TABLE(
    @catalogue,
    '$[*]'
    COLUMNS (
        nom VARCHAR(150) PATH '$.nom',
        categorie VARCHAR(50) PATH '$.cat',
        NESTED PATH '$.mois[*]'
        COLUMNS (
            mois TINYINT PATH '$'
        )
    )
) AS j
INNER JOIN produits p
    ON p.nom = j.nom
INNER JOIN categories c
    ON c.id = p.categorie_id
    AND c.nom = j.categorie
WHERE j.mois BETWEEN 1 AND 12;


-- =====================================================
-- 3. VERIFICATION DU CATALOGUE
-- =====================================================

SELECT
    c.nom AS categorie,
    COUNT(p.id) AS nombre_produits
FROM categories c
LEFT JOIN produits p
    ON p.categorie_id = c.id
GROUP BY c.id, c.nom;


-- =====================================================
-- 4. VERIFICATION DE LA SAISONNALITE
-- =====================================================

SELECT
    p.nom,
    c.nom AS categorie,
    GROUP_CONCAT(
        s.mois
        ORDER BY s.mois
        SEPARATOR ', '
    ) AS mois_disponibilite
FROM produits p
INNER JOIN categories c
    ON c.id = p.categorie_id
LEFT JOIN saisonnalite s
    ON s.produit_id = p.id
    AND s.type_saison = 'disponibilite'
GROUP BY p.id, p.nom, c.nom
ORDER BY c.nom, p.nom;

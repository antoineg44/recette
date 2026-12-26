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

GRANT SELECT, INSERT, UPDATE, DELETE
ON recette.*
TO 'recette'@'localhost';
<?php
declare(strict_types=1);

function databaseConnexion(): PDO
{
    $cheminConfiguration = '/etc/recette/database.php';

    if (!is_readable($cheminConfiguration)) {
        throw new RuntimeException(
            'Configuration de la base recette inaccessible.'
        );
    }

    $configuration = require $cheminConfiguration;

    return new PDO(
        $configuration['dsn'],
        $configuration['utilisateur'],
        $configuration['mot_de_passe'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
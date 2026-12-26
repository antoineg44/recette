<?php

declare(strict_types=1);

/* |-------------------------------------------------------------------------- | CONFIGURATION |-------------------------------------------------------------------------- */
$source = '/var/www/recette/data';
$destination = '/mnt/sauv/recette/data';
/* |-------------------------------------------------------------------------- | VÉRIFICATION DES DOSSIERS |-------------------------------------------------------------------------- */
if (!is_dir($source) || !is_readable($source)) {
    die("ERREUR : Source inaccessible : $source\n");
}
if (!is_dir($destination)) {
    if (!mkdir($destination, 0750, true)) {
        die("ERREUR : Impossible de créer : $destination\n");
    }
}
if (!is_writable($destination)) {
    die("ERREUR : Destination non accessible en écriture : $destination\n");
}
/* |-------------------------------------------------------------------------- | COMPTEURS |-------------------------------------------------------------------------- */
$ajoutes = 0;
$modifies = 0;
$identiques = 0;
$erreurs = 0;
/* |-------------------------------------------------------------------------- | PARCOURS RÉCURSIF |-------------------------------------------------------------------------- */
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
foreach ($iterator as $fichierSource) {
    if (!$fichierSource->isFile()) {
        continue;
    }
    $cheminSource = $fichierSource->getPathname();
    $cheminRelatif = substr($cheminSource, strlen($source) + 1);
    $cheminDestination = $destination . DIRECTORY_SEPARATOR . $cheminRelatif;
    /* |-------------------------------------------------------------------------- | CRÉATION DU DOSSIER DESTINATION |-------------------------------------------------------------------------- */
    $dossierDestination = dirname($cheminDestination);
    if (!is_dir($dossierDestination)) {
        if (!mkdir($dossierDestination, 0750, true)) {
            echo "ERREUR : Création impossible : $dossierDestination\n";
            $erreurs++;
            continue;
        }
    }
    /* |-------------------------------------------------------------------------- | FICHIER DÉJÀ PRÉSENT |-------------------------------------------------------------------------- */
    if (is_file($cheminDestination)) { // Comparaison du contenu des deux fichiers 
        $hashSource = hash_file('sha256', $cheminSource);
        $hashDestination = hash_file('sha256', $cheminDestination);
        if ($hashSource === false || $hashDestination === false) {
            echo "ERREUR : Comparaison impossible : $cheminRelatif\n";
            $erreurs++;
            continue;
        } // Les fichiers sont identiques 
        if ($hashSource === $hashDestination) {
            $identiques++;
            continue;
        } /* |-------------------------------------------------------------------------- | FICHIER MODIFIÉ : CRÉATION D'UNE NOUVELLE VERSION |-------------------------------------------------------------------------- */
        $extension = pathinfo($cheminDestination, PATHINFO_EXTENSION);
        $nomSansExtension = pathinfo($cheminDestination, PATHINFO_FILENAME);
        $horodatage = date('Ymd_His');
        $nouveauNom = $nomSansExtension . '_' . $horodatage;
        if ($extension !== '') {
            $nouveauNom .= '.' . $extension;
        }
        $nouveauChemin = $dossierDestination . DIRECTORY_SEPARATOR . $nouveauNom; // Éviter les collisions de noms 
        $compteur = 1;
        while (file_exists($nouveauChemin)) {
            $suffixe = '_' . $compteur;
            $nouveauNom = $nomSansExtension . '_' . $horodatage . $suffixe;
            if ($extension !== '') {
                $nouveauNom .= '.' . $extension;
            }
            $nouveauChemin = $dossierDestination . DIRECTORY_SEPARATOR . $nouveauNom;
            $compteur++;
        }
        if (copy($cheminSource, $nouveauChemin)) {
            touch($nouveauChemin, $fichierSource->getMTime());
            echo "MODIFICATION : $cheminRelatif" . " => $nouveauNom" . PHP_EOL;
            $modifies++;
        } else {
            echo "ERREUR : Impossible de sauvegarder : $cheminRelatif\n";
            $erreurs++;
        }
        continue;
    } /* |-------------------------------------------------------------------------- | NOUVEAU FICHIER |-------------------------------------------------------------------------- */
    if (copy($cheminSource, $cheminDestination)) {
        touch($cheminDestination, $fichierSource->getMTime());
        echo "AJOUT : $cheminRelatif\n";
        $ajoutes++;
    } else {
        echo "ERREUR : Impossible de copier : $cheminRelatif\n";
        $erreurs++;
    }
} /* |-------------------------------------------------------------------------- | RÉSUMÉ |-------------------------------------------------------------------------- */
echo PHP_EOL;
echo "========================================" . PHP_EOL;
echo "Sauvegarde terminée" . PHP_EOL;
echo "========================================" . PHP_EOL;
echo "Fichiers ajoutés : $ajoutes" . PHP_EOL;
echo "Fichiers modifiés : $modifies" . PHP_EOL;
echo "Fichiers identiques : $identiques" . PHP_EOL;
echo "Erreurs : $erreurs" . PHP_EOL;
echo "========================================" . PHP_EOL;

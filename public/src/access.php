<?php
declare(strict_types=1);

function requireRecipeAccess(): void {
	if (!isset($_SESSION['utilisateur_id'])) {
		http_response_code(401);
		exit('Veuillez vous connecter pour accéder aux recettes.');
	}

	try {
		require '/var/www/compte/config/database.php';
		require '/var/www/compte/config/services.php';
		$allowed = utilisateurAAccesService($pdo, (int)$_SESSION['utilisateur_id'], 'recette');
	} catch (Throwable $exception) {
		error_log('Erreur de vérification des droits recette : ' . $exception->getMessage());
		http_response_code(500);
		exit('Impossible de vérifier vos autorisations.');
	}
	if (!$allowed) {
		http_response_code(403);
		exit('Accès non autorisé.');
	}
}

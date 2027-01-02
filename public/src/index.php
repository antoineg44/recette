<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require_once '/var/www/compte/config/session.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/access.php';
require __DIR__ . '/import.php';
require_once '/var/www/compte/config/database.php';
require_once __DIR__ . '/../../lib/database.php';

$_SESSION['recipe_csrf'] ??= bin2hex(random_bytes(32));

function h(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function field(array $source, string $key): string
{
	return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}
function findRecipe(array $recipes, string $id): ?array
{
	foreach ($recipes as $item) {
		if ($item['id'] === $id) {
			return $item;
		}
	}
	return null;
}
function go(string $location): never
{
	header('Location: ' . $location, true, 303);
	exit;
}
function value(array $recipe, string $key): string
{
	return isset($recipe[$key]) && is_string($recipe[$key]) ? $recipe[$key] : '';
}
function lines(string $text): array
{
	return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn(string $line): bool => $line !== ''));
}
function recipeItems(array $recipe, string $key): array
{
	return $recipe[$key . '_items'] ?? lines(value($recipe, $key));
}
function editorEntries(array $recipe, string $key): array
{
	$entries = [];
	foreach (recipeItems($recipe, $key) as $index => $item) {
		$origin = $recipe[$key . '_origins'][$index] ?? (value($recipe, 'id') === '' ? '' : (string)$index);
		$entries[] = ['value' => $item, 'origin' => $origin];
	}
	return $entries;
}
function formItems(array $source, string $key): array
{
	$items = $source[$key . '_items'] ?? [];
	$origins = $source[$key . '_origins'] ?? [];
	if (!is_array($items) || !is_array($origins) || !array_is_list($items) || !array_is_list($origins) || count($items) !== count($origins)) {
		http_response_code(400);
		throw new RuntimeException('Liste de recette incomplète. Revenez au formulaire et réessayez.');
	}
	$result = [];
	$references = [];
	foreach ($items as $index => $item) {
		if (!is_string($item) || !is_string($origins[$index]) || preg_match('//u', $item) !== 1) {
			http_response_code(400);
			throw new RuntimeException('Entrée de recette invalide.');
		}
		$item = trim(str_replace(["\r\n", "\r"], "\n", $item));
		if ($item !== '') {
			$result[] = $item;
			$references[] = $origins[$index];
		}
	}
	return [$result, $references];
}
function recipeUrl(string $id): string
{
	return '?view=show&id=' . rawurlencode($id);
}
function imageSource(array $recipe): string
{
	$image = value($recipe, 'image');
	return preg_match('/\Adata:image\/(?:jpeg|png|webp);base64,[A-Za-z0-9+\/=]+\z/', $image) === 1 ? $image : '';
}

/**
 * Normalise un texte pour faciliter la comparaison des ingrédients.
 */
function normalizeSeasonText(string $text): string
{
	$text = mb_strtolower($text, 'UTF-8');

	$converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

	if ($converted !== false) {
		$text = $converted;
	}

	$text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? $text;

	return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
}

/**
 * Récupère le catalogue de saisonnalité depuis MySQL.
 */
function loadSeasonCatalogue(PDO $pdo): array
{
	$sql = "
        SELECT
            p.nom,
            s.mois
        FROM produits p
        INNER JOIN saisonnalite s
            ON s.produit_id = p.id
        WHERE p.actif = 1
          AND s.type_saison = 'disponibilite'
        ORDER BY p.nom
    ";

	$statement = $pdo->query($sql);

	$catalogue = [];

	foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$name = normalizeSeasonText($row['nom']);

		$catalogue[$name] = [
			'nom' => $row['nom'],
			'mois' => array_values(array_unique(array_merge(
				$catalogue[$name]['mois'] ?? [],
				[(int) $row['mois']]
			)))
		];
	}

	return $catalogue;
}

/**
 * Détermine si un ingrédient correspond à un produit du catalogue.
 * Privilégie les correspondances les plus précises.
 */
function findSeasonProducts(string $ingredient, array $catalogue): array
{
	$normalized = normalizeSeasonText($ingredient);

	if ($normalized === '') {
		return [];
	}

	$matches = [];

	// Examiner les noms les plus longs en premier.
	$products = $catalogue;

	uasort(
		$products,
		fn(array $a, array $b): int =>
		mb_strlen(normalizeSeasonText($b['nom']), 'UTF-8')
			<=> mb_strlen(normalizeSeasonText($a['nom']), 'UTF-8')
	);

	foreach ($products as $key => $product) {

		$normalizedKey = normalizeSeasonText($product['nom']);

		if ($normalizedKey === '') {
			continue;
		}

		$pattern = '/(?<![a-z0-9])'
			. preg_quote($normalizedKey, '/')
			. 's?(?![a-z0-9])/';

		if (preg_match($pattern, $normalized) === 1) {

			$matches[] = $product;

			// Une correspondance plus précise a été trouvée.
			// On évite les correspondances plus courtes.
			break;
		}
	}

	return $matches;
}

/**
 * Analyse la saisonnalité d'une recette.
 */
function recipeSeasonality(
	array $recipe,
	array $catalogue,
	int $month
): array {
	$result = [
		'seasonal' => [],
		'out_of_season' => [],
		'unknown' => [],
		'status' => 'unknown',
		'total' => 0
	];

	$ingredients = recipeItems($recipe, 'ingredients');

	foreach ($ingredients as $ingredient) {
		$matches = findSeasonProducts($ingredient, $catalogue);

		if ($matches === []) {
			$result['unknown'][] = $ingredient;
			continue;
		}

		foreach ($matches as $product) {
			$result['total']++;

			$entry = [
				'ingredient' => $ingredient,
				'product' => $product['nom']
			];

			if (in_array($month, $product['mois'], true)) {
				$result['seasonal'][] = $entry;
			} else {
				$result['out_of_season'][] = $entry;
			}
		}
	}

	$seasonalCount = count($result['seasonal']);
	$outCount = count($result['out_of_season']);

	if ($result['total'] === 0) {
		$result['status'] = 'unknown';
	} elseif ($outCount === 0) {
		$result['status'] = 'seasonal';
	} elseif ($seasonalCount === 0) {
		$result['status'] = 'out';
	} else {
		$result['status'] = 'partial';
	}

	return $result;
}

/**
 * Détermine la saisonnalité d'un ingrédient.
 */
function ingredientSeasonStatus(
    string $ingredient,
    array $catalogue,
    int $month
): string {

    $matches = findSeasonProducts($ingredient, $catalogue);

    if ($matches === []) {
        return 'unknown';
    }

    foreach ($matches as $product) {
        if (in_array($month, $product['mois'], true)) {
            return 'seasonal';
        }
    }

    return 'out';
}


$error = '';
$notice = $_SESSION['recipe_notice'] ?? '';
unset($_SESSION['recipe_notice']);
// =====================================================
// SAISONNALITÉ DES RECETTES
// =====================================================

$currentMonth = (int) (
    new DateTimeImmutable(
        'now',
        new DateTimeZone('Europe/Paris')
    )
)->format('n');

$seasonCatalogue = [];

try {
    $pdo = databaseConnexion();
    $seasonCatalogue = loadSeasonCatalogue($pdo);
} catch (Throwable $exception) {
    error_log(
        'Erreur catalogue saisonnalité : '
        . $exception->getMessage()
    );

    // Garantir que le catalogue reste un tableau.
    $seasonCatalogue = [];
}

$view = field($_GET, 'view') ?: 'list';
$id = field($_GET, 'id');
$share = field($_GET, 'share');
$public = $share !== '' && $_SERVER['REQUEST_METHOD'] === 'GET';
$recipes = [];
$recipe = [];
$category = field($_GET, 'category');
$uncategorized = field($_GET, 'uncategorized') === '1';
$keyword = field($_GET, 'keyword');
$search = field($_GET, 'q');
$sort = field($_GET, 'sort') ?: 'name';
$seasonFilter = field($_GET, 'season');
$categories = [];
$keywords = [];
$ratingStats = [];
$userRating = 0;

try {
	if (!$public) {
		requireRecipeAccess();
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (!hash_equals($_SESSION['recipe_csrf'], field($_POST, 'csrf'))) {
			http_response_code(403);
			throw new RuntimeException('La session a expiré. Rechargez la page.');
		}
		$action = field($_POST, 'action');
		$id = field($_POST, 'id');
		if ($action === 'add_comment') {

			if (in_array($action, ['add_comment', 'edit_comment', 'delete_comment'], true)) {

				$recetteId = field($_POST, 'id');
				$utilisateurId = (int) ($_SESSION['utilisateur_id'] ?? 0);

				if ($utilisateurId <= 0) {
					http_response_code(403);
					throw new RuntimeException('Vous devez être connecté.');
				}

				// Vérifier que la recette existe.
				$recetteExiste = withRecipes(
					false,
					fn(array $items): bool => findRecipe($items, $recetteId) !== null
				);

				if (!$recetteExiste) {
					http_response_code(404);
					throw new RuntimeException('Cette recette n’existe plus.');
				}

				$pdo = databaseConnexion();

				// Ajouter un commentaire.
				if ($action === 'add_comment') {

					$commentaire = trim(field($_POST, 'commentaire'));

					if ($commentaire === '') {
						throw new RuntimeException('Le commentaire ne peut pas être vide.');
					}

					if (mb_strlen($commentaire, 'UTF-8') > 5000) {
						throw new RuntimeException('Le commentaire est trop long (5000 caractères maximum).');
					}

					$utilisateurIdentifiant = (string) (
						$_SESSION['utilisateur_identifiant'] ?? ''
					);

					$statement = $pdo->prepare("
            INSERT INTO commentaires (
                recette_id,
                utilisateur_id,
                utilisateur_identifiant,
                commentaire
            ) VALUES (
                :recette_id,
                :utilisateur_id,
                :utilisateur_identifiant,
                :commentaire
            )
        ");

					$statement->execute([
						':recette_id' => $recetteId,
						':utilisateur_id' => $utilisateurId,
						':utilisateur_identifiant' => $utilisateurIdentifiant,
						':commentaire' => $commentaire
					]);

					$_SESSION['recipe_notice'] = 'Commentaire ajouté.';
				}

				// Modifier un commentaire.
				elseif ($action === 'edit_comment') {

					$commentId = filter_var(
						$_POST['comment_id'] ?? null,
						FILTER_VALIDATE_INT
					);

					$commentaire = trim(field($_POST, 'commentaire'));

					if ($commentId === false || $commentId === null || $commentId <= 0) {
						throw new RuntimeException('Commentaire invalide.');
					}

					if ($commentaire === '') {
						throw new RuntimeException('Le commentaire ne peut pas être vide.');
					}

					if (mb_strlen($commentaire, 'UTF-8') > 5000) {
						throw new RuntimeException('Le commentaire est trop long (5000 caractères maximum).');
					}

					$statement = $pdo->prepare("
            UPDATE commentaires
            SET commentaire = :commentaire
            WHERE id = :id
              AND recette_id = :recette_id
              AND utilisateur_id = :utilisateur_id
        ");

					$statement->execute([
						':commentaire' => $commentaire,
						':id' => $commentId,
						':recette_id' => $recetteId,
						':utilisateur_id' => $utilisateurId
					]);

					if ($statement->rowCount() !== 1) {
						http_response_code(403);
						throw new RuntimeException(
							'Impossible de modifier ce commentaire : vous n’en êtes pas l’auteur ou il n’existe plus.'
						);
					}

					$_SESSION['recipe_notice'] = 'Commentaire modifié.';
				}

				// Supprimer un commentaire.
				elseif ($action === 'delete_comment') {

					$commentId = filter_var(
						$_POST['comment_id'] ?? null,
						FILTER_VALIDATE_INT
					);

					if ($commentId === false || $commentId === null || $commentId <= 0) {
						throw new RuntimeException('Commentaire invalide.');
					}

					$statement = $pdo->prepare("
            DELETE FROM commentaires
            WHERE id = :id
              AND recette_id = :recette_id
              AND utilisateur_id = :utilisateur_id
        ");

					$statement->execute([
						':id' => $commentId,
						':recette_id' => $recetteId,
						':utilisateur_id' => $utilisateurId
					]);

					if ($statement->rowCount() !== 1) {
						http_response_code(403);
						throw new RuntimeException(
							'Impossible de supprimer ce commentaire : vous n’en êtes pas l’auteur ou il n’existe plus.'
						);
					}

					$_SESSION['recipe_notice'] = 'Commentaire supprimé.';
				}

				go(recipeUrl($recetteId));
			}

		} elseif ($action === 'rate_recipe') {

    $recetteId = field($_POST, 'id');

    $utilisateurId = (int) (
        $_SESSION['utilisateur_id'] ?? 0
    );

    $note = filter_var(
        $_POST['note'] ?? null,
        FILTER_VALIDATE_INT
    );

    // Vérification de l'utilisateur.
    if ($utilisateurId <= 0) {
        http_response_code(403);
        throw new RuntimeException(
            'Vous devez être connecté pour noter une recette.'
        );
    }

    // Vérification de la note.
    if (
        $note === false
        || $note === null
        || $note < 1
        || $note > 5
    ) {
        http_response_code(400);
        throw new RuntimeException(
            'La note doit être comprise entre 1 et 5 étoiles.'
        );
    }

    // Vérification de l'existence de la recette.
    $recetteExiste = withRecipes(
        false,
        fn(array $items): bool =>
            findRecipe($items, $recetteId) !== null
    );

    if (!$recetteExiste) {
        http_response_code(404);
        throw new RuntimeException(
            'Cette recette n’existe plus.'
        );
    }

    $pdo = databaseConnexion();

    // Enregistrer ou modifier la note.
    $statement = $pdo->prepare("
        INSERT INTO notes_recettes (
            recette_id,
            utilisateur_id,
            note
        )
        VALUES (
            :recette_id,
            :utilisateur_id,
            :note
        )
        ON DUPLICATE KEY UPDATE
            note = VALUES(note),
            date_modification = CURRENT_TIMESTAMP
    ");

    $statement->execute([
        ':recette_id' => $recetteId,
        ':utilisateur_id' => $utilisateurId,
        ':note' => $note
    ]);

    $_SESSION['recipe_notice'] = 'Votre note a été enregistrée.';

    go(recipeUrl($recetteId));

		} elseif ($action === 'import') {
			$view = 'edit';
			try {
				$url = field($_POST, 'url');
				$recipe = parseImportedRecipe(importPage($url), $url);
				$notice = 'Recette importée : vérifiez les champs avant de l’enregistrer.';
			} catch (RuntimeException $exception) {
				$view = 'list';
				$error = $exception->getMessage();
				$recipes = withRecipes(false, fn(array $items): array => $items);
				foreach ($recipes as $item) {
					$categories[$item['category']] = ($categories[$item['category']] ?? 0) + 1;
				}
			}
		} elseif ($action === 'save') {
			$view = 'edit';
			foreach (['name', 'category', 'ingredients', 'instructions', 'description', 'url', 'keywords', 'prepTime', 'cookTime', 'totalTime', 'servings', 'tools', 'nutrition'] as $name) {
				$recipe[$name] = field($_POST, $name);
			}
			$recipe['id'] = $id;
			foreach (['tools', 'ingredients', 'instructions'] as $name) {
				$recipe[$name . '_complex'] = field($_POST, $name . '_complex') === '1';
				$recipe[$name . '_allow_flatten'] = field($_POST, $name . '_allow_flatten') === '1';
			}
			if (field($_POST, 'list_fields_present') === '1') {
				if (field($_POST, 'editor_complete') !== '1') {
					http_response_code(400);
					throw new RuntimeException('Le formulaire est incomplet. Revenez en arrière et augmentez la limite PHP max_input_vars.');
				}
				foreach (['tools', 'ingredients', 'instructions'] as $name) {
					[$recipe[$name . '_items'], $recipe[$name . '_origins']] = formItems($_POST, $name);
					$recipe[$name] = implode("\n", $recipe[$name . '_items']);
				}
			}
			if ($recipe['name'] === '') {
				$error = 'Le nom de la recette est obligatoire.';
			} elseif (
				strlen($recipe['name']) > 400 || strlen($recipe['category']) > 400 || strlen($recipe['keywords']) > 4000
				|| strlen($recipe['ingredients']) > 50000 || strlen($recipe['instructions']) > 50000 || strlen($recipe['description']) > 50000
				|| strlen($recipe['tools']) > 50000 || strlen($recipe['nutrition']) > 50000 || strlen($recipe['url']) > 2048
			) {
				$error = 'Un ou plusieurs champs sont trop longs.';
			} elseif ($recipe['url'] !== '' && (!filter_var($recipe['url'], FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($recipe['url'], PHP_URL_SCHEME)), ['http', 'https'], true))) {
				$error = 'L’adresse de la source doit être une URL HTTP ou HTTPS.';
			} elseif ($recipe['servings'] !== '' && (!ctype_digit($recipe['servings']) || (int)$recipe['servings'] < 1 || (int)$recipe['servings'] > 10000)) {
				$error = 'Le nombre de portions doit être compris entre 1 et 10 000.';
			} else {
				foreach (['prepTime', 'cookTime', 'totalTime'] as $timeField) {
					if ($recipe[$timeField] !== '' && preg_match('/\A\d{1,4}:[0-5]\d(?::[0-5]\d)?\z/', $recipe[$timeField]) !== 1) {
						$error = 'Les durées doivent respecter le format heures:minutes ou heures:minutes:secondes.';
					}
				}
			}
			$image = null;
			if (isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
				$file = $_FILES['image'];
				if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !isset($file['size'], $file['tmp_name']) || $file['size'] > 3 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
					$error = 'L’image ne peut pas être téléchargée (maximum : 3 Mo).';
				} else {
					$bytes = file_get_contents($file['tmp_name']);
					$info = $bytes === false ? false : storageImageInfo($bytes);
					if (
						$info === false || !isset($info['mime']) || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
						|| $info[0] > 12000 || $info[1] > 12000 || $info[0] * $info[1] > 40000000
					) {
						$error = 'Choisissez une image JPEG, PNG ou WebP valide.';
					} else {
						$image = 'data:' . $info['mime'] . ';base64,' . base64_encode($bytes);
					}
				}
			}
			if ($error === '') {
				try {
					$savedId = withRecipes(true, function (array &$recipes) use ($recipe, $id, $image): string {
						$now = gmdate('c');
						if ($id === '') {
							$recipe['id'] = bin2hex(random_bytes(16));
							$recipe['created'] = $now;
							$recipe['image'] = $image ?? '';
							$recipe['share'] = '';
							$recipe['modified'] = $now;
							$recipes[] = $recipe;
						} else {
							$index = array_search($id, array_column($recipes, 'id'), true);
							if ($index === false) {
								http_response_code(404);
								throw new RuntimeException('Cette recette n’existe plus.');
							}
							$previous = $recipes[$index];
							$recipe['created'] = value($previous, 'created') ?: $now;
							$recipe['modified'] = $now;
							$recipe['image'] = isset($_POST['remove_image']) ? '' : ($image ?? value($previous, 'image'));
							$recipe['share'] = value($previous, 'share');
							$recipes[$index] = $recipe;
						}
						return $recipe['id'];
					});
					$_SESSION['recipe_notice'] = 'Recette enregistrée.';
					go(recipeUrl($savedId));
				} catch (StorageStructureException $exception) {
					$error = $exception->getMessage();
				}
			}
		} elseif ($action === 'rename_category') {
			$old = field($_POST, 'old_category');
			$new = field($_POST, 'new_category');
			if ($old === '' || $new === '' || strlen($new) > 400) {
				http_response_code(400);
				throw new RuntimeException('Le nom de catégorie est invalide.');
			}
			withRecipes(true, function (array &$recipes) use ($old, $new): void {
				$found = false;
				foreach ($recipes as &$item) {
					if ($item['category'] === $old) {
						$item['category'] = $new;
						$item['modified'] = gmdate('c');
						$found = true;
					}
				}
				unset($item);
				if (!$found) {
					http_response_code(404);
					throw new RuntimeException('Cette catégorie n’existe plus.');
				}
			});
			$_SESSION['recipe_notice'] = 'Catégorie renommée.';
			go('?category=' . rawurlencode($new));
		} elseif (in_array($action, ['delete', 'share', 'unshare'], true) && $id !== '') {
			$token = withRecipes(true, function (array &$recipes) use ($action, $id): string {
				$index = array_search($id, array_column($recipes, 'id'), true);
				if ($index === false) {
					http_response_code(404);
					throw new RuntimeException('Cette recette n’existe plus.');
				}
				if ($action === 'delete') {
					array_splice($recipes, $index, 1);
					return '';
				}
				$recipes[$index]['share'] = $action === 'share' ? (value($recipes[$index], 'share') ?: bin2hex(random_bytes(32))) : '';
				return $recipes[$index]['share'];
			});
			$_SESSION['recipe_notice'] = $action === 'delete' ? 'Recette supprimée.' : ($token === '' ? 'Lien de partage révoqué.' : 'Lien de partage créé.');
			go($action === 'delete' ? 'index.php' : recipeUrl($id));
		} else {
			http_response_code(400);
			throw new RuntimeException('Action invalide.');
		}
	} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
		http_response_code(405);
		throw new RuntimeException('Méthode non autorisée.');
	} else {
		$recipes = withRecipes(false, fn(array $items): array => $items);
		if ($public) {
			$recipe = null;
			if (preg_match('/\A[a-f0-9]{64}\z/', $share) === 1) {
				foreach ($recipes as $item) {
					if (value($item, 'share') !== '' && hash_equals(value($item, 'share'), $share)) {
						$recipe = $item;
						break;
					}
				}
			}
			if ($recipe === null) {
				http_response_code(404);
				throw new RuntimeException('Ce lien de partage est invalide ou a été révoqué.');
			}
			header('Referrer-Policy: no-referrer');
			header('Cache-Control: no-store');
			$view = 'show';
		} elseif (in_array($view, ['show', 'delete'], true) || ($view === 'edit' && $id !== '')) {
			$recipe = findRecipe($recipes, $id);
			if ($recipe === null) {
				http_response_code(404);
				throw new RuntimeException('Recette introuvable.');
			}
			$comments = [];

			if (!$public) {
				$pdo = databaseConnexion();
				$statement = $pdo->prepare("
        SELECT
            id,
            utilisateur_id,
            utilisateur_identifiant,
            commentaire,
            date_creation
        FROM commentaires
        WHERE recette_id = :recette_id
        ORDER BY date_creation DESC, id DESC
    ");

				$statement->execute([
					':recette_id' => $id
				]);

				$comments = $statement->fetchAll(PDO::FETCH_ASSOC);
			}

			// Récupération de la notation personnelle.
$userRating = 0;

$ratingStats = [
    'average' => 0,
    'count' => 0
];

$pdo = databaseConnexion();

// Moyenne générale.
$statement = $pdo->prepare("
    SELECT
        ROUND(AVG(note), 1) AS moyenne,
        COUNT(*) AS nombre
    FROM notes_recettes
    WHERE recette_id = :recette_id
");

$statement->execute([
    ':recette_id' => $id
]);

$row = $statement->fetch(PDO::FETCH_ASSOC);

if ($row) {
    $ratingStats = [
        'average' => (float) ($row['moyenne'] ?? 0),
        'count' => (int) ($row['nombre'] ?? 0)
    ];
}

// Note personnelle de l'utilisateur.
if (!$public) {

    $statement = $pdo->prepare("
        SELECT note
        FROM notes_recettes
        WHERE recette_id = :recette_id
          AND utilisateur_id = :utilisateur_id
        LIMIT 1
    ");

    $statement->execute([
        ':recette_id' => $id,
        ':utilisateur_id' => (int) (
            $_SESSION['utilisateur_id'] ?? 0
        )
    ]);

    $userRating = (int) (
        $statement->fetchColumn() ?: 0
    );
}

			
		} elseif (!in_array($view, ['list', 'edit'], true)) {
			http_response_code(404);
			throw new RuntimeException('Page introuvable.');
		}
		if (!$public) {
			foreach ($recipes as $item) {
				$cat = $item['category'];
				$categories[$cat] = ($categories[$cat] ?? 0) + 1;
				foreach (array_unique(array_filter(array_map('trim', explode(',', value($item, 'keywords'))))) as $tag) {
					$keywords[$tag] = ($keywords[$tag] ?? 0) + 1;
				}
			}
			ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);
			ksort($keywords, SORT_NATURAL | SORT_FLAG_CASE);
			if ($view === 'list') {
				$recipes = array_values(array_filter(
    $recipes,
    function (array $item) use (
        $search,
        $category,
        $keyword,
        $uncategorized,
        $seasonFilter,
        $seasonCatalogue,
        $currentMonth
    ): bool {

        $text = implode("\n", [
            $item['name'],
            $item['category'],
            $item['ingredients'],
            $item['instructions'],
            value($item, 'keywords'),
            value($item, 'description')
        ]);

        // Recherche textuelle
        $matchesSearch = $search === ''
            || preg_match('/' . preg_quote($search, '/') . '/iu', $text) === 1;

        // Catégorie
        $matchesCategory = $uncategorized
            ? $item['category'] === ''
            : ($category === '' || $item['category'] === $category);

        // Mot-clé
        $matchesKeyword = $keyword === ''
            || in_array(
                $keyword,
                array_map('trim', explode(',', value($item, 'keywords'))),
                true
            );

        // Saisonnalité
        $matchesSeason = true;

if (in_array($seasonFilter, ['seasonal', 'partial', 'unknown'], true)) {
            $season = recipeSeasonality(
                $item,
                $seasonCatalogue,
                $currentMonth
            );

            $matchesSeason = $season['status'] === $seasonFilter;
        }

        return $matchesSearch
            && $matchesCategory
            && $matchesKeyword
            && $matchesSeason;
    }
));

				usort($recipes, function (array $a, array $b) use ($sort): int {
					$key = explode('_', $sort)[0];
					if (!in_array($key, ['name', 'created', 'modified'], true)) $key = 'name';
					$result = strnatcasecmp(value($a, $key), value($b, $key));
					return str_ends_with($sort, '_desc') ? -$result : $result;
				});

				// Récupération des moyennes des notes.
$ratingStats = [];

$pdo = databaseConnexion();

$statement = $pdo->query("
    SELECT
        recette_id,
        ROUND(AVG(note), 1) AS moyenne,
        COUNT(*) AS nombre
    FROM notes_recettes
    GROUP BY recette_id
");

foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {

    $ratingStats[$row['recette_id']] = [
        'average' => (float) $row['moyenne'],
        'count' => (int) $row['nombre']
    ];
}

			}
		}
	}
} catch (Throwable $exception) {
	if (http_response_code() < 400) {
		http_response_code(500);
		error_log((string)$exception);
		$error = $exception->getMessage();
	} else {
		$error = $exception->getMessage();
	}
	$view = 'error';
}

?>
<!doctype html>
<html lang="fr">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Carnet de recettes</title>
	<link rel="stylesheet" href="style.css">
	<script src="app.js" defer></script>
</head>

<body>
	<div class="layout <?= $public ? 'public' : '' ?>">
		<?php if (!$public): ?>
			<aside class="sidebar">
				<a class="button create" href="?view=edit">＋ Créer une recette</a>
				<a class="button catalogue" href="/src/catalogue/">
					📚 Catalogue des produits
				</a>
				<form method="post" class="import-form">
					<input type="hidden" name="csrf" value="<?= h($_SESSION['recipe_csrf']) ?>">
					<input type="hidden" name="action" value="import">
					<label class="sr-only" for="import-url">Importer une recette depuis une URL</label>
					<input id="import-url" type="url" name="url" required placeholder="Importer depuis une URL">
					<button type="submit" aria-label="Importer">➜</button>
				</form>
				<nav aria-label="Navigation des recettes">
					<a class="<?= $view === 'list' && $category === '' && !$uncategorized ? 'active' : '' ?>" href="index.php">☷ &nbsp; Toutes les recettes <span><?= array_sum($categories) ?></span></a>
					<a class="<?= $uncategorized ? 'active' : '' ?>" href="?uncategorized=1">☷ &nbsp; Sans catégorie <span><?= $categories[''] ?? 0 ?></span></a>
					<h2>Catégories</h2>
					<?php foreach ($categories as $name => $count): $name = (string)$name;
						if ($name === '') continue; ?>
						<a class="<?= $category === $name ? 'active' : '' ?>" href="?category=<?= rawurlencode($name) ?>">
							▰ &nbsp; <?= h((string)$name) ?> <span><?= $count ?></span>
						</a>

						<?php if ($category === $name): ?>
							<details class="rename-category">
								<summary>Renommer cette catégorie</summary>
								<form method="post">
									<input type="hidden" name="csrf" value="<?= h($_SESSION['recipe_csrf']) ?>">
									<input type="hidden" name="action" value="rename_category">
									<input type="hidden" name="old_category" value="<?= h((string)$name) ?>">
									<label>
										Nouveau nom
										<input name="new_category" value="<?= h((string)$name) ?>" maxlength="100" required>
									</label>
									<button type="submit">Renommer</button>
								</form>
							</details>
						<?php endif; ?>

					<?php endforeach; ?>
				</nav>
			</aside>
		<?php endif; ?>
		<main>
			<?php if ($notice !== '' && !$public): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
			<?php if ($error !== ''): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
			<?php if ($view === 'list'): ?>
				<header class="page-header">
					<h1><?= $uncategorized ? 'Sans catégorie' : ($category === '' ? 'Toutes les recettes' : h($category)) ?></h1>
				</header>
				<?php if ($keywords !== []): ?>
					<?php
					$visibleTags = 5;
					$hiddenTags = array_slice($keywords, $visibleTags, null, true);
					?>
					<div class="tags">
						<?php foreach (array_slice($keywords, 0, $visibleTags, true) as $tag => $count): ?>
							<a href="?keyword=<?= rawurlencode((string)$tag) ?>">
								<?= h((string)$tag) ?> <small>(<?= $count ?>)</small>
							</a>
						<?php endforeach; ?>

						<?php if ($hiddenTags !== []): ?>
							<span class="hidden-tags" hidden>
								<?php foreach ($hiddenTags as $tag => $count): ?>
									<a href="?keyword=<?= rawurlencode((string)$tag) ?>">
										<?= h((string)$tag) ?> <small>(<?= $count ?>)</small>
									</a>
								<?php endforeach; ?>
							</span>

							<button type="button" class="show-tags" aria-expanded="false">
								Afficher la suite (<?= count($hiddenTags) ?>)
							</button>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<form class="filters" method="get">
					<?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= h($category) ?>"><?php endif; ?>
					<?php if ($uncategorized): ?><input type="hidden" name="uncategorized" value="1"><?php endif; ?>
					<?php if ($keyword !== ''): ?><input type="hidden" name="keyword" value="<?= h($keyword) ?>"><?php endif; ?>
					<label><span class="sr-only">Rechercher</span><input type="search" name="q" value="<?= h($search) ?>" placeholder="Rechercher une recette"></label>
					<label>
    <span class="sr-only">Saisonnalité</span>

    <select name="season">

        <option value="">Toutes les saisons</option>

        <option
            value="seasonal"
            <?= $seasonFilter === 'seasonal' ? 'selected' : '' ?>
        >
            🌱 Recettes de saison
        </option>

        <option
            value="partial"
            <?= $seasonFilter === 'partial' ? 'selected' : '' ?>
        >
            🌓 Recettes partiellement de saison
        </option>

		<option
    value="unknown"
    <?= $seasonFilter === 'unknown' ? 'selected' : '' ?>
>
    ⚪ Saisonnalité inconnue
</option>


    </select>
</label>

					<label><span class="sr-only">Trier par</span><select name="sort">
							<option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Nom</option>
							<option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>Nom (ordre inverse)</option>
							<option value="created" <?= $sort === 'created' ? 'selected' : '' ?>>Création (ancienne d’abord)</option>
							<option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>Création (récente d’abord)</option>
							<option value="modified" <?= $sort === 'modified' ? 'selected' : '' ?>>Modification (ancienne d’abord)</option>
							<option value="modified_desc" <?= $sort === 'modified_desc' ? 'selected' : '' ?>>Modification (récente d’abord)</option>
						</select></label>
					<button type="submit">Rechercher</button>
<?php if (
    $search !== ''
    || $keyword !== ''
    || $category !== ''
    || $uncategorized
    || $seasonFilter !== ''
): ?>
    <a href="index.php">Effacer les filtres</a>
<?php endif; ?>
				</form>
				<?php if ($recipes === []): ?><p>Aucune recette trouvée.</p><?php else: ?>
					<div class="recipe-list">

						<?php foreach ($recipes as $item): ?>

							<?php
																				$season = recipeSeasonality(
																					$item,
																					$seasonCatalogue,
																					$currentMonth
																				);

																				$seasonLabels = [
																					'seasonal' => 'Recette de saison',
																					'partial' => 'Partiellement de saison',
																					'out' => 'Hors saison',
																					'unknown' => 'Saisonnalité inconnue'
																				];

																				$seasonLabel = $seasonLabels[$season['status']];
							?>

							<a class="recipe-card" href="<?= h(recipeUrl($item['id'])) ?>">

								<span
									class="season-indicator season-<?= h($season['status']) ?>"
									title="<?= h($seasonLabel) ?>"
									aria-label="<?= h($seasonLabel) ?>">
									<span aria-hidden="true">ⓘ</span>
								</span>

								<?php
$rating = $ratingStats[$item['id']] ?? [
    'average' => 0,
    'count' => 0
];

$average = $rating['average'];
?>

<div class="recipe-rating">

    <?php if ($rating['count'] > 0): ?>

        <span class="rating-stars" aria-label="<?= h((string)$average) ?> sur 5">
            <?php for ($i = 1; $i <= 5; $i++): ?>
                <?= $i <= round($average) ? '★' : '☆' ?>
            <?php endfor; ?>
        </span>

        <small>
            <?= h(number_format($average, 1, ',', ' ')) ?>/5
            (<?= $rating['count'] ?>)
        </small>

    <?php else: ?>

        <span class="rating-stars">☆☆☆☆☆</span>
        <small>Non notée</small>

    <?php endif; ?>

</div>


								<?php if (imageSource($item) !== ''): ?>

									<img
										src="<?= h(imageSource($item)) ?>"
										alt="">

								<?php else: ?>

									<span class="placeholder">♨</span>

								<?php endif; ?>

								<span class="card-content">

									<strong><?= h($item['name']) ?></strong>

									<small><?= h($item['category']) ?></small>

								</span>

							</a>

						<?php endforeach; ?>

					</div>


				<?php endif; ?>
			<?php elseif ($view === 'edit'): ?>
				<header class="page-header">
					<h1><?= value($recipe, 'id') === '' ? 'Créer une recette' : 'Modifier la recette' ?></h1>
				</header>
				<form method="post" enctype="multipart/form-data" class="editor">
					<input type="hidden" name="csrf" value="<?= h($_SESSION['recipe_csrf']) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= h(value($recipe, 'id')) ?>">
					<label>Nom <input name="name" required maxlength="100" value="<?= h(value($recipe, 'name')) ?>"></label>
					<label>Description <textarea name="description" rows="3"><?= h(value($recipe, 'description')) ?></textarea></label>
					<label>URL de la source <input type="url" name="url" value="<?= h(value($recipe, 'url')) ?>"></label>
					<label>Image (JPEG, PNG ou WebP, 3 Mo maximum) <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
					<?php if (imageSource($recipe) !== ''): ?><label class="inline"><input type="checkbox" name="remove_image" value="1"> Supprimer l’image actuelle</label><?php endif; ?>
					<div class="columns">
						<label>Temps de préparation <input name="prepTime" placeholder="heures:minutes" value="<?= h(value($recipe, 'prepTime')) ?>"></label>
						<label>Temps de cuisson <input name="cookTime" placeholder="heures:minutes" value="<?= h(value($recipe, 'cookTime')) ?>"></label>
						<label>Temps total <input name="totalTime" placeholder="heures:minutes" value="<?= h(value($recipe, 'totalTime')) ?>"></label>
					</div>
					<div class="columns">
						<label>Catégorie <input name="category" maxlength="100" list="category-options" value="<?= h(value($recipe, 'category')) ?>"></label>
						<label>Mots-clés (séparés par des virgules) <input name="keywords" value="<?= h(value($recipe, 'keywords')) ?>"></label>
						<label>Portions <input type="number" name="servings" min="1" max="10000" value="<?= h(value($recipe, 'servings')) ?>"></label>
					</div>
					<datalist id="category-options"><?php foreach ($categories as $name => $count): if ($name !== ''): ?><option value="<?= h((string)$name) ?>"><?php endif;
																																							endforeach; ?></datalist>
					<div class="nutrition-editor">
						<label for="nutrition">Informations nutritionnelles</label>

						<div class="nutrition-help">
							<strong>Format obligatoire :</strong>
							<ul>
								<li>Une information par ligne.</li>
								<li>Chaque ligne doit respecter le format : <code>nom : valeur</code>.</li>
								<li>Le nom et la valeur sont obligatoires.</li>
							</ul>
							<p>Exemples corrects :</p>
							<ul>
								<li>Calories : 250 kcal</li>
								<li>Protéines : 12 g</li>
								<li>Lipides : 8 g</li>
								<li>Glucides : 35 g</li>
							</ul>
							<p class="nutrition-error" data-nutrition-error role="alert"></p>
						</div>

						<textarea
							id="nutrition"
							name="nutrition"
							rows="5"
							placeholder="Calories : 250 kcal&#10;Protéines : 12 g"
							data-nutrition><?= h(value($recipe, 'nutrition')) ?></textarea>
					</div>
					<?php foreach (['tools' => ['Ustensiles', 'Un ustensile par ligne'], 'ingredients' => ['Ingrédients', 'Un ingrédient par ligne'], 'instructions' => ['Instructions', 'Une étape par ligne']] as $key => [$label, $placeholder]): ?>
						<div data-list-editor>
							<label for="list-<?= $key ?>"><?= $label ?></label>
							<textarea id="list-<?= $key ?>" name="<?= $key ?>" rows="3" placeholder="<?= h($placeholder) ?>" data-list-source data-entries="<?= h(json_encode(editorEntries($recipe, $key), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"><?= h(value($recipe, $key)) ?></textarea>
							<?php if (!empty($recipe[$key . '_complex'])): ?>
								<input type="hidden" name="<?= $key ?>_complex" value="1">
								<label class="inline"><input type="checkbox" name="<?= $key ?>_allow_flatten" value="1" <?= !empty($recipe[$key . '_allow_flatten']) ? 'checked' : '' ?>> Autoriser la conversion de cette liste structurée en lignes simples si elle est modifiée (les métadonnées des sections et de leurs entrées seront perdues).</label>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<input type="hidden" name="editor_complete" value="1">
					<div class="actions"><button type="submit">Enregistrer</button><a href="<?= h(value($recipe, 'id') !== '' ? recipeUrl(value($recipe, 'id')) : 'index.php') ?>">Annuler</a></div>
				</form>
			<?php elseif ($view === 'show'): ?>
				<?php if (!$public): ?><p><a href="index.php">← Toutes les recettes</a></p><?php endif; ?>
				<div class="recipe-header">
					<?php if (imageSource($recipe) !== ''): ?>
						<img
							class="hero-image zoomable-image"
							src="<?= h(imageSource($recipe)) ?>"
							alt="<?= h($recipe['name']) ?>"
							tabindex="0"
							role="button"
							aria-label="Afficher l'image en grand">
					<?php endif; ?>
					<div>
						<h1><?= h($recipe['name']) ?></h1>
						<div class="recipe-rating-detail">

    <div class="rating-average">

        <span class="rating-stars">
            <?php
            for ($i = 1; $i <= 5; $i++) {
                echo $i <= round($ratingStats['average'])
                    ? '★'
                    : '☆';
            }
            ?>
        </span>

        <strong>
            <?= number_format(
                $ratingStats['average'],
                1,
                ',',
                ' '
            ) ?>/5
        </strong>

        <small>
            (<?= $ratingStats['count'] ?> avis)
        </small>

    </div>

    <?php if (!$public): ?>

        <form method="post" class="rating-form">

            <input
                type="hidden"
                name="csrf"
                value="<?= h($_SESSION['recipe_csrf']) ?>">

            <input
                type="hidden"
                name="action"
                value="rate_recipe">

            <input
                type="hidden"
                name="id"
                value="<?= h($recipe['id']) ?>">

            <label for="recipe-rating">
                <?= $userRating > 0
                    ? 'Modifier votre note'
                    : 'Donner votre note' ?>
            </label>

            <select
                id="recipe-rating"
                name="note"
                required>

                <option value="">Choisir une note</option>

                <?php for ($i = 5; $i >= 1; $i--): ?>

                    <option
                        value="<?= $i ?>"
                        <?= $userRating === $i ? 'selected' : '' ?>>

                        <?= str_repeat('★', $i) ?>
                        (<?= $i ?>/5)

                    </option>

                <?php endfor; ?>

            </select>

            <button type="submit">
                <?= $userRating > 0
                    ? 'Modifier ma note'
                    : 'Noter cette recette' ?>
            </button>

        </form>

    <?php endif; ?>

</div>

						<?php if ($recipe['category'] !== ''): ?><p><?= h($recipe['category']) ?></p><?php endif; ?>
						<?php if (value($recipe, 'keywords') !== ''): ?><div class="tags"><?php foreach (array_filter(array_map('trim', explode(',', value($recipe, 'keywords')))) as $tag): ?><span><?= h($tag) ?></span><?php endforeach; ?></div><?php endif; ?>
						<?php if (value($recipe, 'description') !== ''): ?><p class="multiline"><?= h(value($recipe, 'description')) ?></p><?php endif; ?>
						<?php

						$monthNames = [
							1 => 'Janvier',
							2 => 'Février',
							3 => 'Mars',
							4 => 'Avril',
							5 => 'Mai',
							6 => 'Juin',
							7 => 'Juillet',
							8 => 'Août',
							9 => 'Septembre',
							10 => 'Octobre',
							11 => 'Novembre',
							12 => 'Décembre'
						];

						$seasonLabels = [
							'seasonal' => 'Recette de saison',
							'partial' => 'Partiellement de saison',
							'out' => 'Recette hors saison',
							'unknown' => 'Saisonnalité inconnue'
						];
						?>

						<?php $source = value($recipe, 'url');
						if ($source !== '' && filter_var($source, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($source, PHP_URL_SCHEME)), ['http', 'https'], true)): ?><p>Source : <a href="<?= h($source) ?>" rel="noopener noreferrer" target="_blank"><?= h($source) ?></a></p><?php endif; ?>
						<?php if (ctype_digit(value($recipe, 'servings')) && (int)value($recipe, 'servings') > 0): ?><p><label>Portions : <input class="servings" type="number" min="1" max="10000" data-servings="<?= h(value($recipe, 'servings')) ?>" value="<?= h(value($recipe, 'servings')) ?>"></label></p><?php endif; ?>
						<div class="times"><?php foreach (['prepTime' => 'Préparation', 'cookTime' => 'Cuisson', 'totalTime' => 'Total'] as $key => $label): if (value($recipe, $key) !== ''): ?><span>◷ <?= $label ?> : <?= h(value($recipe, $key)) ?>
										<?php if ($key === 'cookTime' && preg_match('/\A\d{1,4}:[0-5]\d(?::[0-5]\d)?\z/', value($recipe, $key)) === 1): ?><button type="button" class="secondary timer" data-timer="<?= h(value($recipe, $key)) ?>">Démarrer le minuteur</button> <span data-timer-status role="status"></span><?php endif; ?>
									</span><?php endif;
											endforeach; ?></div>
					</div>
				</div>
				<?php if (!$public): ?><div class="actions">
						<a class="button" href="?view=edit&amp;id=<?= rawurlencode($recipe['id']) ?>">Modifier</a>
						<a href="?view=delete&amp;id=<?= rawurlencode($recipe['id']) ?>">Supprimer</a>
						<button type="button" class="secondary" data-print>Imprimer</button>
					</div>
					<form method="post" class="share">
						<input type="hidden" name="csrf" value="<?= h($_SESSION['recipe_csrf']) ?>"><input type="hidden" name="id" value="<?= h($recipe['id']) ?>">
						<?php if (value($recipe, 'share') === ''): ?><input type="hidden" name="action" value="share"><button class="secondary">Créer un lien de partage</button>
						<?php else: ?><label>Lien public en lecture seule <input readonly data-share-link value="<?= h('?share=' . value($recipe, 'share')) ?>"></label>
							<input type="hidden" name="action" value="unshare"><button class="secondary">Révoquer le lien</button><?php endif; ?>
					</form><?php endif; ?>
				<div class="recipe-body">
<section>
    <h2>Ingrédients</h2>

    <ul class="ingredient-list">

        <?php foreach (recipeItems($recipe, 'ingredients') as $line): ?>

            <?php
            $ingredientStatus = ingredientSeasonStatus(
                $line,
                $seasonCatalogue,
                $currentMonth
            );

            $ingredientLabels = [
                'seasonal' => 'De saison',
                'out' => 'Hors saison',
                'unknown' => 'Saisonnalité inconnue'
            ];

            ?>

            <li
                class="multiline"
                data-ingredient="<?= h($line) ?>"
            >

                <span
                    class="ingredient-season ingredient-season-<?= h($ingredientStatus) ?>"
                    title="<?= h($ingredientLabels[$ingredientStatus]) ?>"
                    aria-label="<?= h($ingredientLabels[$ingredientStatus]) ?>"
                ></span>

                <?= h($line) ?>

            </li>

        <?php endforeach; ?>

    </ul>

    <p class="hint" data-scaling-status role="status"></p>
</section>

					<div>
						<?php if (value($recipe, 'tools') !== ''): ?><section>
								<h2>Ustensiles</h2>
								<ul><?php foreach (recipeItems($recipe, 'tools') as $line): ?><li class="multiline"><?= h($line) ?></li><?php endforeach; ?></ul>
							</section><?php endif; ?>
						<section>
							<h2>Instructions</h2>
							<ol><?php foreach (recipeItems($recipe, 'instructions') as $line): ?><li class="multiline"><?= h($line) ?></li><?php endforeach; ?></ol>
						</section>
						<?php if (value($recipe, 'nutrition') !== ''): ?><section>
								<h2>Informations nutritionnelles</h2>
								<p class="multiline"><?= h(value($recipe, 'nutrition')) ?></p>
							</section><?php endif; ?>
					</div>
				</div>
				<?php if (!$public): ?>

					<section class="comments-section">

						<h2>Commentaires (<?= count($comments) ?>)</h2>

						<div class="comments-list">

							<?php if ($comments === []): ?>

								<p>Aucun commentaire pour le moment.</p>

							<?php else: ?>

								<?php foreach ($comments as $comment): ?>

									<article class="comment">

										<div class="comment-header">

											<strong>
												<?= h($comment['utilisateur_identifiant']) ?>
											</strong>

											<time datetime="<?= h($comment['date_creation']) ?>">
												<?= h(date(
													'd/m/Y à H:i',
													strtotime($comment['date_creation'])
												)) ?>
											</time>

										</div>

										<p class="comment-text">
											<?= nl2br(h($comment['commentaire'])) ?>
										</p>

										<?php if (
											(int) $comment['utilisateur_id'] ===
											(int) ($_SESSION['utilisateur_id'] ?? 0)
										): ?>

											<div class="comment-actions">

												<details>
													<summary>Modifier</summary>

													<form method="post" class="edit-comment-form">

														<input
															type="hidden"
															name="csrf"
															value="<?= h($_SESSION['recipe_csrf']) ?>">

														<input
															type="hidden"
															name="action"
															value="edit_comment">

														<input
															type="hidden"
															name="id"
															value="<?= h($recipe['id']) ?>">

														<input
															type="hidden"
															name="comment_id"
															value="<?= (int) $comment['id'] ?>">

														<textarea
															name="commentaire"
															rows="4"
															maxlength="5000"
															required><?= h($comment['commentaire']) ?></textarea>

														<button type="submit">
															Enregistrer les modifications
														</button>

													</form>

												</details>

												<form method="post"
													onsubmit="return confirm('Voulez-vous vraiment supprimer ce commentaire ?');">

													<input
														type="hidden"
														name="csrf"
														value="<?= h($_SESSION['recipe_csrf']) ?>">

													<input
														type="hidden"
														name="action"
														value="delete_comment">

													<input
														type="hidden"
														name="id"
														value="<?= h($recipe['id']) ?>">

													<input
														type="hidden"
														name="comment_id"
														value="<?= (int) $comment['id'] ?>">

													<button type="submit" class="danger">
														Supprimer
													</button>

												</form>

											</div>

										<?php endif; ?>

									</article>

								<?php endforeach; ?>


							<?php endif; ?>

						</div>

						<form method="post" class="comment-form">

							<input
								type="hidden"
								name="csrf"
								value="<?= h($_SESSION['recipe_csrf']) ?>">

							<input
								type="hidden"
								name="action"
								value="add_comment">

							<input
								type="hidden"
								name="id"
								value="<?= h($recipe['id']) ?>">

							<label for="commentaire">
								Ajouter un commentaire
							</label>

							<textarea
								id="commentaire"
								name="commentaire"
								rows="4"
								maxlength="5000"
								required
								placeholder="Écrire un commentaire..."></textarea>

							<button type="submit">
								Publier le commentaire
							</button>

						</form>

					</section>

				<?php endif; ?>

			<?php elseif ($view === 'delete'): ?>
				<h1>Supprimer la recette</h1>
				<p>Supprimer définitivement « <?= h($recipe['name']) ?> » ?</p>
				<form method="post" class="actions"><input type="hidden" name="csrf" value="<?= h($_SESSION['recipe_csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($recipe['id']) ?>"><button class="danger">Supprimer</button><a href="<?= h(recipeUrl($recipe['id'])) ?>">Annuler</a></form>
			<?php endif; ?>
		</main>
	</div>
</body>

</html>
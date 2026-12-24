<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

require __DIR__ . '/storage.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function escape(string $value): string {
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(array $source, string $key): string {
	return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}

function findRecipe(array $recipes, string $id): ?array {
	foreach ($recipes as $recipe) {
		if ($recipe['id'] === $id) {
			return $recipe;
		}
	}
	return null;
}

function redirect(string $url): never {
	header('Location: ' . $url, true, 303);
	exit;
}

$error = '';
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$view = input($_GET, 'view') ?: 'list';
$id = input($_GET, 'id');
$recipe = ['id' => '', 'name' => '', 'category' => '', 'ingredients' => '', 'instructions' => ''];
$recipes = [];
$query = input($_GET, 'q');
$category = input($_GET, 'category');
$categories = [];

try {
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (!hash_equals($_SESSION['csrf'], input($_POST, 'csrf'))) {
			http_response_code(403);
			throw new RuntimeException('La session a expiré. Rechargez la page et réessayez.');
		}
		$action = input($_POST, 'action');
		$id = input($_POST, 'id');
		if ($action === 'save') {
			$view = 'edit';
			foreach (['name', 'category', 'ingredients', 'instructions'] as $field) {
				$recipe[$field] = input($_POST, $field);
			}
			$recipe['id'] = $id;
			if ($recipe['name'] === '' || $recipe['ingredients'] === '' || $recipe['instructions'] === '') {
				$error = 'Le nom, les ingrédients et les instructions sont obligatoires.';
			} elseif (strlen($recipe['name']) > 400 || strlen($recipe['category']) > 400
				|| strlen($recipe['ingredients']) > 50000 || strlen($recipe['instructions']) > 50000) {
				$error = 'Un ou plusieurs champs sont trop longs.';
			} else {
				$savedId = withRecipes(true, function (array &$recipes) use ($recipe, $id): string {
					if ($id === '') {
						$recipe['id'] = bin2hex(random_bytes(16));
						$recipes[] = $recipe;
					} else {
						$index = array_search($id, array_column($recipes, 'id'), true);
						if ($index === false) {
							http_response_code(404);
							throw new RuntimeException('Cette recette n’existe plus.');
						}
						$recipes[$index] = $recipe;
					}
					return $recipe['id'];
				});
				$_SESSION['notice'] = 'Recette enregistrée.';
				redirect('?view=show&id=' . rawurlencode($savedId));
			}
		} elseif ($action === 'delete' && $id !== '') {
			withRecipes(true, function (array &$recipes) use ($id): void {
				$index = array_search($id, array_column($recipes, 'id'), true);
				if ($index === false) {
					http_response_code(404);
					throw new RuntimeException('Cette recette n’existe plus.');
				}
				array_splice($recipes, $index, 1);
			});
			$_SESSION['notice'] = 'Recette supprimée.';
			redirect('index.php');
		} else {
			http_response_code(400);
			throw new RuntimeException('Action invalide.');
		}
	} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
		http_response_code(405);
		throw new RuntimeException('Méthode non autorisée.');
	} else {
		$recipes = withRecipes(false, fn(array $recipes): array => $recipes);
		if (in_array($view, ['show', 'delete'], true) || ($view === 'edit' && $id !== '')) {
			$recipe = findRecipe($recipes, $id);
			if ($recipe === null) {
				http_response_code(404);
				throw new RuntimeException('Recette introuvable.');
			}
		} elseif (!in_array($view, ['list', 'edit'], true)) {
			http_response_code(404);
			throw new RuntimeException('Page introuvable.');
		}
		if ($view === 'list') {
			$categories = array_values(array_unique(array_filter(array_column($recipes, 'category'), fn(string $value): bool => $value !== '')));
			natcasesort($categories);
			$recipes = array_values(array_filter($recipes, function (array $item) use ($query, $category): bool {
				$matchesQuery = $query === '' || preg_match('/' . preg_quote($query, '/') . '/iu', implode("\n", [$item['name'], $item['category'], $item['ingredients'], $item['instructions']])) === 1;
				return $matchesQuery && ($category === '' || $item['category'] === $category);
			}));
			usort($recipes, fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
		}
	}
} catch (Throwable $exception) {
	if (http_response_code() < 400) {
		http_response_code(500);
		error_log((string)$exception);
		$error = 'Une erreur est survenue. Vérifiez les journaux du serveur.';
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
</head>
<body>
<header><div class="container header">
	<a class="brand" href="index.php">Carnet de recettes</a>
	<a class="button" href="?view=edit">Nouvelle recette</a>
</div></header>
<main class="container">
	<?php if ($notice !== ''): ?><p class="notice" role="status"><?= escape($notice) ?></p><?php endif; ?>
	<?php if ($error !== ''): ?><p class="error" role="alert"><?= escape($error) ?></p><?php endif; ?>

	<?php if ($view === 'list'): ?>
		<h1>Mes recettes</h1>
		<form class="filters" method="get">
			<label>Rechercher <input type="search" name="q" value="<?= escape($query) ?>" placeholder="Nom, ingrédient…"></label>
			<label>Catégorie <select name="category">
				<option value="">Toutes les catégories</option>
				<?php foreach ($categories as $option): ?>
					<option value="<?= escape($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= escape($option) ?></option>
				<?php endforeach; ?>
			</select></label>
			<button type="submit">Filtrer</button>
			<a href="index.php">Effacer les filtres</a>
		</form>
		<?php if ($recipes === []): ?>
			<p>Aucune recette trouvée.</p>
		<?php else: ?>
			<ul class="recipes">
				<?php foreach ($recipes as $item): ?>
					<li><a href="?view=show&amp;id=<?= rawurlencode($item['id']) ?>"><strong><?= escape($item['name']) ?></strong>
						<?php if ($item['category'] !== ''): ?><span><?= escape($item['category']) ?></span><?php endif; ?>
					</a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php elseif ($view === 'edit'): ?>
		<h1><?= $recipe['id'] === '' ? 'Nouvelle recette' : 'Modifier la recette' ?></h1>
		<form method="post" class="editor">
			<input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
			<input type="hidden" name="action" value="save">
			<input type="hidden" name="id" value="<?= escape($recipe['id']) ?>">
			<label>Nom <input name="name" required maxlength="100" value="<?= escape($recipe['name']) ?>"></label>
			<label>Catégorie <input name="category" maxlength="100" value="<?= escape($recipe['category']) ?>"></label>
			<label>Ingrédients <textarea name="ingredients" required rows="8"><?= escape($recipe['ingredients']) ?></textarea></label>
			<label>Instructions <textarea name="instructions" required rows="10"><?= escape($recipe['instructions']) ?></textarea></label>
			<div class="actions"><button type="submit">Enregistrer</button><a href="index.php">Annuler</a></div>
		</form>
	<?php elseif ($view === 'show'): ?>
		<p><a href="index.php">← Toutes les recettes</a></p>
		<h1><?= escape($recipe['name']) ?></h1>
		<?php if ($recipe['category'] !== ''): ?><p class="category"><?= escape($recipe['category']) ?></p><?php endif; ?>
		<div class="actions"><a class="button" href="?view=edit&amp;id=<?= rawurlencode($recipe['id']) ?>">Modifier</a>
			<a class="danger-link" href="?view=delete&amp;id=<?= rawurlencode($recipe['id']) ?>">Supprimer</a></div>
		<section><h2>Ingrédients</h2><p class="multiline"><?= escape($recipe['ingredients']) ?></p></section>
		<section><h2>Instructions</h2><p class="multiline"><?= escape($recipe['instructions']) ?></p></section>
	<?php elseif ($view === 'delete'): ?>
		<h1>Supprimer la recette</h1>
		<p>Supprimer définitivement « <?= escape($recipe['name']) ?> » ?</p>
		<form method="post" class="actions">
			<input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
			<input type="hidden" name="action" value="delete">
			<input type="hidden" name="id" value="<?= escape($recipe['id']) ?>">
			<button class="danger" type="submit">Supprimer</button>
			<a href="?view=show&amp;id=<?= rawurlencode($recipe['id']) ?>">Annuler</a>
		</form>
	<?php endif; ?>
</main>
</body>
</html>

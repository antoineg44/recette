<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

function checkStorage(bool $condition, string $message): void {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function removeTestDirectory(string $directory): void {
	$last = null;
	for ($attempt = 0; $attempt < 10; $attempt++) {
		set_error_handler(function (int $severity, string $message): never {
			throw new ErrorException($message, 0, $severity);
		});
		try {
			if (rmdir($directory)) {
				return;
			}
		} catch (ErrorException $exception) {
			$last = $exception;
		} finally {
			restore_error_handler();
		}
		usleep(100000);
	}
	throw new RuntimeException('Impossible de nettoyer le dossier de test : ' . $directory, 0, $last);
}

$root = __DIR__ . DIRECTORY_SEPARATOR . '.storage-test-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700) || !copy(__DIR__ . '/../public/src/storage.php', $root . DIRECTORY_SEPARATOR . 'storage.php')) {
	throw new RuntimeException('Impossible de préparer le test.');
}
require $root . DIRECTORY_SEPARATOR . 'storage.php';
$data = $root . DIRECTORY_SEPARATOR . 'data';
$folder = $data . DIRECTORY_SEPARATOR . 'Soupe familiale';
mkdir($data, 0700);
mkdir($folder, 0700);
$path = $folder . DIRECTORY_SEPARATOR . 'recipe.json';
$original = <<<'JSON'
{
  "@context": "http://schema.org",
  "@type": "Recipe",
  "id": 123,
  "name": "Soupe familiale",
  "recipeCategory": "Entrée",
  "recipeIngredient": ["2 carottes", "eau"],
  "recipeInstructions": [{"@type": "HowToStep", "text": "Mélanger"}],
  "prepTime": "P0DT1H20M",
  "recipeYield": "4 portions",
  "keywords": ["maison", "chaud"],
  "nutrition": {"@type": "NutritionInformation", "calories": "200 kcal", "extra": {"unit": "kcal"}},
  "author": {"@type": "Person", "name": "Alice"},
  "custom": {"nested": {}, "big": 999999999999999999999999999, "precise": 0.123456789012345678901}
}
JSON;
file_put_contents($path, $original);
$createdPath = '';
$trashPath = '';
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';
$imagePath = $folder . DIRECTORY_SEPARATOR . 'full.jpg';
$sideFile = $folder . DIRECTORY_SEPARATOR . 'extra.txt';

try {
	checkStorage(storageImageInfo('') === false, 'Une image vide doit être rejetée.');
	if (function_exists('imagecreatefromstring')) {
		$jpeg = storageJpeg('data:image/png;base64,' . $png);
		checkStorage(str_starts_with($jpeg, "\xff\xd8\xff"), 'Une image PNG doit être convertie en JPEG.');
		file_put_contents($imagePath, $jpeg);
	} else {
		try {
			storageJpeg('data:image/png;base64,' . $png);
			throw new RuntimeException('GD est nécessaire pour convertir un PNG.');
		} catch (RuntimeException $exception) {
			checkStorage(str_contains($exception->getMessage(), 'GD'), 'Erreur inattendue sans GD.');
		}
	}
	$input = '{"category":"01","nested":{"number":9999999999999999999999999,"escaped":"} [ \\""} }';
	$beforeJson = json_decode($input, false, 512, JSON_THROW_ON_ERROR);
	$afterJson = clone $beforeJson;
	$afterJson->category = '1';
	$afterJson->additional = 'ajout';
	$patched = storagePatchJson($input, $beforeJson, $afterJson);
	$parsed = json_decode($patched, false, 512, JSON_THROW_ON_ERROR);
	checkStorage($parsed->category === '1' && $parsed->additional === 'ajout', 'Les modifications JSON doivent conserver leur type.');
	checkStorage(str_contains($patched, '9999999999999999999999999'), 'Les nombres non modifiés doivent conserver leur précision.');

	$recipes = withRecipes(false, fn(array $recipes): array => $recipes);
	checkStorage(count($recipes) === 1, 'Une recette d’origine doit être reconnue.');
	$recipe = $recipes[0];
	checkStorage($recipe['ingredients'] === "2 carottes\neau", 'Les ingrédients doivent être lisibles.');
	checkStorage($recipe['instructions'] === 'Mélanger', 'Les étapes structurées doivent être lisibles.');
	checkStorage($recipe['ingredients_items'] === ['2 carottes', 'eau'] && $recipe['instructions_items'] === ['Mélanger'], 'Les lignes de l’éditeur doivent conserver leur séparation.');
	checkStorage($recipe['prepTime'] === '1:20:00' && $recipe['servings'] === '4', 'Les durées et portions doivent être lisibles.');
	if (isset($jpeg)) checkStorage($recipe['image'] === 'data:image/jpeg;base64,' . base64_encode($jpeg), 'L’image d’origine doit être lisible.');
	checkStorage(file_get_contents($path) === $original, 'La lecture ne doit pas modifier le fichier d’origine.');

	$id = $recipe['id'];
	$token = str_repeat('a', 64);
	withRecipes(true, function (array &$recipes) use ($id, $token): void {
		$recipes[0]['share'] = $token;
	});
	checkStorage(file_get_contents($path) === $original, 'Le partage ne doit pas modifier le JSON de recette.');
	if (isset($jpeg)) checkStorage(file_get_contents($imagePath) === $jpeg, 'Le partage ne doit pas modifier l’image.');
	checkStorage(withRecipes(false, fn(array $recipes): string => $recipes[0]['share']) === $token, 'Le lien doit persister.');

	withRecipes(true, function (array &$recipes): void {
		$recipes[0]['category'] = 'Plat';
		$recipes[0]['modified'] = '2026-01-01T00:00:00+00:00';
	});
	$saved = json_decode(file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
	checkStorage($saved->recipeCategory === 'Plat', 'La catégorie doit être modifiée.');
	checkStorage($saved->id === 123 && $saved->author->name === 'Alice' && $saved->custom->nested instanceof stdClass, 'Les champs non modifiés doivent être conservés.');
	checkStorage($saved->recipeInstructions[0]->text === 'Mélanger' && $saved->nutrition->extra->unit === 'kcal', 'Les structures non modifiées doivent être conservées.');
	checkStorage($saved->prepTime === 'P0DT1H20M' && $saved->recipeYield === '4 portions', 'Les valeurs originales non modifiées doivent être conservées.');
	$updatedContent = file_get_contents($path);
	checkStorage(str_contains($updatedContent, '999999999999999999999999999') && str_contains($updatedContent, '0.123456789012345678901'), 'Les nombres des champs non modifiés doivent être conservés exactement.');

	$structured = json_decode('{"name":"Test","recipeIngredient":["eau","sel"],"recipeInstructions":[{"@type":"HowToStep","name":"Première","text":"Mélanger\npuis laisser reposer","image":"step.jpg"},{"@type":"HowToStep","text":"Cuire","custom":123}]}', false, 512, JSON_THROW_ON_ERROR);
	$view = storageToView($structured, 'test', $folder, []);
	checkStorage($view['instructions_items'] === ["Mélanger\npuis laisser reposer", 'Cuire'], 'Une étape multiligne doit rester une seule étape.');
	$edited = $view;
	foreach (['tools', 'ingredients', 'instructions'] as $field) {
		$edited[$field . '_origins'] = array_map('strval', array_keys($view[$field . '_items']));
	}
	$unchanged = storageToJson($edited, $structured, $view);
	checkStorage($unchanged->recipeInstructions === $structured->recipeInstructions, 'Enregistrer sans modifier les étapes doit conserver leur structure.');
	$fallback = $view;
	$fallback['instructions'] = str_replace("\n", "\r\n", $view['instructions']);
	checkStorage(storageToJson($fallback, $structured, $view)->recipeInstructions === $structured->recipeInstructions, 'Sans JavaScript, les fins de ligne du formulaire ne doivent pas modifier les étapes.');

	$edited['instructions_items'] = ['Cuire', "Mélanger\npuis servir", "Dresser\nchaud"];
	$edited['instructions_origins'] = ['1', '0', ''];
	$edited['instructions'] = implode("\n", $edited['instructions_items']);
	$edited['ingredients_items'] = ['sel', 'poivre'];
	$edited['ingredients_origins'] = ['1', ''];
	$edited['ingredients'] = implode("\n", $edited['ingredients_items']);
	$changed = storageToJson($edited, $structured, $view);
	checkStorage($changed->recipeIngredient === ['sel', 'poivre'], 'Réordonner, supprimer et ajouter des ingrédients doit conserver leur ordre.');
	checkStorage($changed->recipeInstructions[0]->custom === 123 && $changed->recipeInstructions[0]->text === 'Cuire', 'Une étape déplacée doit conserver ses métadonnées.');
	checkStorage($changed->recipeInstructions[1]->image === 'step.jpg' && $changed->recipeInstructions[1]->text === "Mélanger\npuis servir", 'Une étape modifiée doit conserver ses autres champs et ses retours à la ligne.');
	checkStorage($changed->recipeInstructions[2] === "Dresser\nchaud", 'Une nouvelle étape multiligne doit rester une seule entrée.');
	$edited['instructions_items'] = [];
	$edited['instructions_origins'] = [];
	$edited['instructions'] = '';
	checkStorage(storageToJson($edited, $structured, $view)->recipeInstructions === [], 'Toutes les étapes doivent pouvoir être supprimées.');
	$edited['instructions_items'] = ['Cuire', 'Mélanger'];
	$edited['instructions_origins'] = ['1', '1'];
	try {
		storageToJson($edited, $structured, $view);
		throw new RuntimeException('Une référence dupliquée aurait dû être rejetée.');
	} catch (RuntimeException $exception) {
		checkStorage(str_contains($exception->getMessage(), 'Référence de ligne'), 'Erreur inattendue sur référence dupliquée.');
	}

	$section = json_decode('{"name":"Section","recipeInstructions":[{"@type":"HowToSection","name":"Préparation","itemListElement":[{"@type":"HowToStep","text":"Couper"},{"@type":"HowToStep","text":"Cuire"}]}]}', false, 512, JSON_THROW_ON_ERROR);
	$sectionView = storageToView($section, 'section', $folder, []);
	$sectionEdit = $sectionView;
	$sectionEdit['instructions_origins'] = ['0', '1'];
	checkStorage(storageToJson($sectionEdit, $section, $sectionView)->recipeInstructions === $section->recipeInstructions, 'Une section structurée non modifiée doit être conservée.');
	checkStorage($sectionView['instructions_complex'], 'Une section imbriquée doit nécessiter une confirmation avant conversion.');
	$singleSection = json_decode('{"name":"Section","recipeInstructions":[{"@type":"HowToSection","itemListElement":[{"@type":"HowToStep","text":"Couper"}]}]}', false, 512, JSON_THROW_ON_ERROR);
	checkStorage(storageToView($singleSection, 'single', $folder, [])['instructions_complex'], 'Une section avec une seule étape doit également être protégée.');
	$sectionEdit['instructions_items'][0] = 'Émincer';
	$sectionEdit['instructions'] = "Émincer\nCuire";
	try {
		storageToJson($sectionEdit, $section, $sectionView);
		throw new RuntimeException('La conversion sans confirmation aurait dû être refusée.');
	} catch (StorageStructureException $exception) {
		checkStorage(str_contains($exception->getMessage(), 'sections structurées'), 'Erreur inattendue sur section structurée.');
	}
	$sectionEdit['instructions_allow_flatten'] = true;
	checkStorage(storageToJson($sectionEdit, $section, $sectionView)->recipeInstructions === ['Émincer', 'Cuire'], 'La conversion confirmée doit enregistrer les étapes modifiées.');

	$newId = str_repeat('b', 32);
	withRecipes(true, function (array &$recipes) use ($newId): void {
		$recipes[] = [
			'id' => $newId, 'name' => 'Tarte', 'category' => 'Dessert',
			'ingredients' => "2 pommes\nfarine", 'instructions' => 'Cuire',
			'description' => '', 'url' => '', 'keywords' => 'fruit, maison',
			'prepTime' => '1:30', 'cookTime' => '', 'totalTime' => '', 'servings' => '2',
			'tools' => 'Moule', 'nutrition' => 'calories: 100 kcal',
			'created' => '2026-01-01T00:00:00+00:00', 'modified' => '2026-01-01T00:00:00+00:00',
			'image' => '', 'share' => '',
		];
	});
	$createdPath = $data . DIRECTORY_SEPARATOR . 'Tarte--' . $newId . DIRECTORY_SEPARATOR . 'recipe.json';
	$new = json_decode(file_get_contents($createdPath), false, 512, JSON_THROW_ON_ERROR);
	checkStorage($new->{'@type'} === 'Recipe' && $new->recipeIngredient === ['2 pommes', 'farine'], 'La nouvelle recette doit utiliser le format d’origine.');
	checkStorage($new->recipeInstructions === ['Cuire'] && $new->prepTime === 'PT1H30M0S', 'Les étapes et durées doivent utiliser le format d’origine.');
	checkStorage($new->nutrition->calories === '100 kcal' && $new->tool === ['Moule'], 'Les autres champs doivent utiliser le format d’origine.');

	$before = file_get_contents($path);
	try {
		withRecipes(true, function (array &$recipes) use ($path): void {
			$recipes[0]['name'] = 'À ne pas écrire';
			file_put_contents($path, '{"name":"Modification externe"}');
		});
		throw new RuntimeException('Une modification concurrente aurait dû être détectée.');
	} catch (RuntimeException $exception) {
		checkStorage(str_contains($exception->getMessage(), 'simultanément'), 'Erreur inattendue sur modification concurrente.');
		checkStorage(file_get_contents($path) === '{"name":"Modification externe"}', 'Une modification externe ne doit pas être écrasée.');
	}
	file_put_contents($path, $before);

	file_put_contents($sideFile, 'à conserver');
	set_error_handler(fn(): bool => true);
	try {
		storageCommit([$path => '{"name":"temporaire"}'], [$sideFile], [$folder . DIRECTORY_SEPARATOR . 'absent' => $folder . DIRECTORY_SEPARATOR . 'destination'], []);
		throw new RuntimeException('Le déplacement manquant aurait dû échouer.');
	} catch (RuntimeException $exception) {
		checkStorage(str_contains($exception->getMessage(), 'déplacer'), 'Erreur inattendue pendant l’annulation.');
		checkStorage(file_get_contents($path) === $before && file_get_contents($sideFile) === 'à conserver', 'Un échec doit restaurer les fichiers modifiés.');
	} finally {
		restore_error_handler();
	}

	withRecipes(true, function (array &$recipes) use ($newId): void {
		$recipes = array_values(array_filter($recipes, fn(array $recipe): bool => $recipe['id'] !== $newId));
	});
	checkStorage(!file_exists($createdPath), 'La recette supprimée ne doit plus être active.');
	$trash = $data . DIRECTORY_SEPARATOR . '.corbeille';
	$entries = array_values(array_diff(scandir($trash), ['.', '..']));
	checkStorage(count($entries) === 1, 'La recette supprimée doit être conservée dans la corbeille.');
	$trashPath = $trash . DIRECTORY_SEPARATOR . $entries[0];
	checkStorage(is_file($trashPath . DIRECTORY_SEPARATOR . 'recipe.json'), 'Le fichier supprimé doit rester intact.');

	$legacy = $data . DIRECTORY_SEPARATOR . 'recipes.json';
	file_put_contents($legacy, '[{"name":"Ne pas écraser"}]');
	try {
		withRecipes(false, fn(array $recipes): array => $recipes);
		throw new RuntimeException('Un ancien fichier unique aurait dû bloquer la lecture.');
	} catch (RuntimeException $exception) {
		checkStorage(str_contains($exception->getMessage(), 'ancien fichier recipes.json'), 'Erreur inattendue sur fichier unique.');
		checkStorage(file_get_contents($legacy) === '[{"name":"Ne pas écraser"}]', 'Le fichier unique ne doit pas être modifié.');
	}
	unlink($legacy);
	echo "Tests de stockage réussis.\n";
} finally {
	foreach ([$path, $imagePath, $sideFile, $data . DIRECTORY_SEPARATOR . '.recette-shares', $data . DIRECTORY_SEPARATOR . 'recipes.lock', $data . DIRECTORY_SEPARATOR . 'recipes.json', $root . DIRECTORY_SEPARATOR . 'storage.php'] as $file) {
		if (is_file($file) && !unlink($file)) {
			throw new RuntimeException('Impossible de nettoyer le fichier de test : ' . $file);
		}
	}
	if ($createdPath !== '' && is_file($createdPath)) unlink($createdPath);
	if ($createdPath !== '' && is_dir(dirname($createdPath))) rmdir(dirname($createdPath));
	if ($trashPath !== '' && is_file($trashPath . DIRECTORY_SEPARATOR . 'recipe.json')) unlink($trashPath . DIRECTORY_SEPARATOR . 'recipe.json');
	if ($trashPath !== '' && is_dir($trashPath)) rmdir($trashPath);
	foreach ([$folder, $data . DIRECTORY_SEPARATOR . '.corbeille', $data, $root] as $directory) {
		if (is_dir($directory)) removeTestDirectory($directory);
	}
}

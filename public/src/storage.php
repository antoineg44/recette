<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

class StorageStructureException extends RuntimeException {}

function storageText(mixed $value): string {
	return is_string($value) ? $value : '';
}

function storageList(mixed $value): array {
	if (is_string($value)) {
		return [$value];
	}
	if ($value instanceof stdClass) {
		if (isset($value->text) && is_string($value->text)) {
			return [$value->text];
		}
		return storageList($value->itemListElement ?? $value->item ?? []);
	}
	if (!is_array($value)) {
		return [];
	}
	$result = [];
	foreach ($value as $item) {
		array_push($result, ...storageList($item));
	}
	return $result;
}

function storageListItems(mixed $value): array {
	if (is_string($value)) {
		return storageSplitLines($value);
	}
	$result = [];
	foreach (storageList($value) as $item) {
		$item = trim(str_replace(["\r\n", "\r"], "\n", $item));
		if ($item !== '') {
			$result[] = $item;
		}
	}
	return $result;
}

function storageDuration(mixed $value): string {
	if (!is_string($value)) {
		return '';
	}
	if (preg_match('/\A\d{1,4}:[0-5]\d(?::[0-5]\d)?\z/', $value)) {
		return $value;
	}
	if (!preg_match('/\AP(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?\z/', $value, $parts)) {
		return '';
	}
	$hours = (int)($parts[1] ?? 0) * 24 + (int)($parts[2] ?? 0);
	$minutes = (int)($parts[3] ?? 0);
	$seconds = (int)($parts[4] ?? 0);
	$hours += intdiv($minutes, 60) + intdiv($seconds, 3600);
	$minutes = ($minutes + intdiv($seconds, 60)) % 60;
	return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60);
}

function storageIsoDuration(string $value): string {
	if ($value === '') {
		return '';
	}
	$parts = array_map('intval', explode(':', $value));
	return sprintf('PT%dH%dM%dS', $parts[0], $parts[1], $parts[2] ?? 0);
}

function storageImageInfo(string $data): array|false {
	set_error_handler(function (int $severity, string $message): never {
		throw new ErrorException($message, 0, $severity);
	});
	try {
		return getimagesizefromstring($data);
	} catch (ErrorException $exception) {
		return false;
	} finally {
		restore_error_handler();
	}
}

function storageImage(string $folder): string {
	$path = $folder . DIRECTORY_SEPARATOR . 'full.jpg';
	if (!file_exists($path)) {
		return '';
	}
	if (is_link($path) || !is_file($path)) {
		throw new RuntimeException('Fichier image de recette invalide : ' . $path);
	}
	$data = file_get_contents($path);
	$info = $data === false ? false : storageImageInfo($data);
	if ($info === false || !isset($info['mime']) || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
		throw new RuntimeException('Impossible de lire l’image de recette : ' . $path);
	}
	return 'data:' . $info['mime'] . ';base64,' . base64_encode($data);
}

function storageRecipeId(string $folderName): string {
	if (preg_match('/--([a-f0-9]{32})\z/', $folderName, $match)) {
		return $match[1];
	}
	return hash('sha256', $folderName);
}

function storageFolderName(string $name, string $id): string {
	$safe = preg_replace('/[\/\\\\:*?"<>|\x00-\x1f]/u', '_', $name);
	if ($safe === null) {
		throw new RuntimeException('Le nom de la recette n’est pas valide.');
	}
	$safe = rtrim(trim($safe), '. ');
	$safe = $safe === '' ? 'recette' : $safe;
	$characters = preg_split('//u', $safe, -1, PREG_SPLIT_NO_EMPTY);
	if ($characters === false) {
		throw new RuntimeException('Le nom de la recette n’est pas valide.');
	}
	$safe = '';
	foreach ($characters as $character) {
		if (strlen($safe . $character) > 100) {
			break;
		}
		$safe .= $character;
	}
	$safe = rtrim($safe, '. ');
	if ($safe === '' || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $safe)) {
		$safe = 'recette-' . $safe;
	}
	return $safe . '--' . $id;
}

function storageToView(stdClass $json, string $id, string $folder, array $shares): array {
	$category = $json->recipeCategory ?? '';
	if (is_array($category)) {
		$category = $category[0] ?? '';
	}
	$keywords = $json->keywords ?? '';
	if (is_array($keywords)) {
		$keywords = implode(', ', array_filter($keywords, 'is_string'));
	}
	$nutrition = [];
	if (($json->nutrition ?? null) instanceof stdClass) {
		foreach ($json->nutrition as $key => $value) {
			if ($key !== '@type' && is_string($value)) {
				$nutrition[] = $key . ': ' . $value;
			}
		}
	}
	$yield = $json->recipeYield ?? '';
	if (is_array($yield)) {
		$yield = $yield[0] ?? '';
	}
	$yield = is_string($yield) || is_int($yield) ? (string)$yield : '';
	$servings = preg_match('/\A(\d+)(?:\s+\D.*)?\z/u', trim($yield), $match) ? $match[1] : '';
	return [
		'id' => $id,
		'name' => storageText($json->name ?? ''),
		'category' => storageText($category),
		'ingredients' => implode("\n", storageList($json->recipeIngredient ?? [])),
		'instructions' => implode("\n", storageList($json->recipeInstructions ?? [])),
		'ingredients_items' => storageListItems($json->recipeIngredient ?? []),
		'instructions_items' => storageListItems($json->recipeInstructions ?? []),
		'ingredients_complex' => storageNeedsFlatten($json->recipeIngredient ?? [], storageListItems($json->recipeIngredient ?? [])),
		'instructions_complex' => storageNeedsFlatten($json->recipeInstructions ?? [], storageListItems($json->recipeInstructions ?? [])),
		'description' => storageText($json->description ?? ''),
		'url' => storageText($json->url ?? ''),
		'keywords' => storageText($keywords),
		'prepTime' => storageDuration($json->prepTime ?? ''),
		'cookTime' => storageDuration($json->cookTime ?? ''),
		'totalTime' => storageDuration($json->totalTime ?? ''),
		'servings' => $servings,
		'tools' => implode("\n", storageList($json->tool ?? [])),
		'tools_items' => storageListItems($json->tool ?? []),
		'tools_complex' => storageNeedsFlatten($json->tool ?? [], storageListItems($json->tool ?? [])),
		'nutrition' => implode("\n", $nutrition),
		'created' => storageText($json->dateCreated ?? ''),
		'modified' => storageText($json->dateModified ?? ''),
		'image' => storageImage($folder),
		'share' => $shares[$id] ?? '',
	];
}

function storageSplitLines(string $text): array {
	$lines = preg_split('/\R/u', $text);
	if ($lines === false) {
		throw new RuntimeException('Le texte de la recette est invalide.');
	}
	return array_values(array_filter(array_map('trim', $lines), fn(string $line): bool => $line !== ''));
}

function storageDirectItems(mixed $original, array $before): bool {
	$direct = is_array($original) && array_is_list($original) && count($original) === count($before);
	if ($direct) {
		foreach ($original as $index => $entry) {
			if ((!is_string($entry) && !($entry instanceof stdClass && isset($entry->text) && is_string($entry->text)))
				|| storageListItems([$entry]) !== [$before[$index]]) {
				return false;
			}
		}
	}
	return $direct;
}

function storageNeedsFlatten(mixed $original, array $before): bool {
	if (storageDirectItems($original, $before)) {
		return false;
	}
	if ($original instanceof stdClass) {
		return true;
	}
	if (is_array($original)) {
		foreach ($original as $entry) {
			if (is_array($entry) || $entry instanceof stdClass) {
				return true;
			}
		}
	}
	return false;
}

function storageEditedItems(array $items, array $origins, mixed $original, array $before): array {
	if (!array_is_list($items) || !array_is_list($origins) || count($items) !== count($origins)) {
		throw new RuntimeException('Liste de recette invalide.');
	}
	$direct = storageDirectItems($original, $before);
	$result = [];
	$used = [];
	foreach ($items as $index => $item) {
		$origin = $origins[$index];
		if (!is_string($item) || trim($item) === '' || !is_string($origin)) {
			throw new RuntimeException('Entrée de recette invalide.');
		}
		if ($origin === '') {
			$result[] = $item;
			continue;
		}
		if (!ctype_digit($origin) || (string)(int)$origin !== $origin || !array_key_exists((int)$origin, $before) || isset($used[$origin])) {
			throw new RuntimeException('Référence de ligne de recette invalide. Rechargez la page.');
		}
		$used[$origin] = true;
		$previous = $direct ? $original[(int)$origin] : null;
		if ($previous instanceof stdClass && isset($previous->text) && is_string($previous->text)) {
			$previous = clone $previous;
			if ($item !== $before[(int)$origin]) {
				$previous->text = $item;
			}
			$result[] = $previous;
		} elseif ($direct && $item === $before[(int)$origin]) {
			$result[] = $previous;
		} else {
			$result[] = $item;
		}
	}
	return $result;
}

function storageToJson(array $recipe, ?stdClass $original, ?array $before): stdClass {
	$json = $original === null ? new stdClass() : clone $original;
	if ($original === null) {
		$json->{'@context'} = 'http://schema.org';
		$json->{'@type'} = 'Recipe';
	}
	$mapping = [
		'name' => 'name', 'category' => 'recipeCategory', 'ingredients' => 'recipeIngredient',
		'instructions' => 'recipeInstructions', 'description' => 'description', 'url' => 'url',
		'keywords' => 'keywords', 'prepTime' => 'prepTime', 'cookTime' => 'cookTime',
		'totalTime' => 'totalTime', 'servings' => 'recipeYield', 'tools' => 'tool',
		'nutrition' => 'nutrition', 'created' => 'dateCreated', 'modified' => 'dateModified',
	];
	foreach ($mapping as $field => $property) {
		if (!isset($recipe[$field]) || !is_string($recipe[$field])) {
			if ($before === null) {
				$recipe[$field] = '';
			} else {
				throw new RuntimeException('Champ de recette invalide : ' . $field);
			}
		}
		$value = $recipe[$field];
		if (in_array($field, ['ingredients', 'instructions', 'tools'], true) && array_key_exists($field . '_origins', $recipe)) {
			$items = $recipe[$field . '_items'] ?? null;
			$origins = $recipe[$field . '_origins'];
			if (!is_array($items) || !is_array($origins)) {
				throw new RuntimeException('Liste de recette invalide : ' . $field);
			}
			$previousItems = $before[$field . '_items'] ?? [];
			$value = storageEditedItems($items, $origins, $original->{$property} ?? null, $previousItems);
			$expectedOrigins = array_map('strval', array_keys($previousItems));
			if ($before !== null && $items === $previousItems && $origins === $expectedOrigins) {
				continue;
			}
			if ($before !== null && storageNeedsFlatten($original->{$property} ?? null, $previousItems) && empty($recipe[$field . '_allow_flatten'])) {
				throw new StorageStructureException('Cette liste contient des sections structurées. Autorisez leur conversion avant de modifier cette liste.');
			}
		} elseif ($before !== null && ($recipe[$field] === $before[$field]
			|| (in_array($field, ['ingredients', 'instructions', 'tools'], true)
				&& trim(str_replace(["\r\n", "\r"], "\n", $recipe[$field])) === trim(str_replace(["\r\n", "\r"], "\n", $before[$field]))))) {
			continue;
		} elseif (in_array($field, ['ingredients', 'instructions', 'tools'], true)) {
			if ($before !== null && storageNeedsFlatten($original->{$property} ?? null, $before[$field . '_items']) && empty($recipe[$field . '_allow_flatten'])) {
				throw new StorageStructureException('Cette liste contient des sections structurées. Autorisez leur conversion avant de modifier cette liste.');
			}
			$value = storageSplitLines($value);
		} elseif ($field === 'keywords') {
			$value = array_values(array_filter(array_map('trim', explode(',', $value)), fn(string $item): bool => $item !== ''));
		} elseif (in_array($field, ['prepTime', 'cookTime', 'totalTime'], true)) {
			$value = storageIsoDuration($value);
		} elseif ($field === 'nutrition') {
			$nutrients = new stdClass();
			if ($original !== null && ($original->nutrition ?? null) instanceof stdClass) {
				foreach ($original->nutrition as $key => $entry) {
					if (!is_string($entry) || $key === '@type') {
						$nutrients->{$key} = $entry;
					}
				}
			}
			foreach (storageSplitLines($value) as $line) {
				$parts = explode(':', $line, 2);
				if (count($parts) !== 2 || trim($parts[0]) === '') {
					throw new RuntimeException('Chaque information nutritionnelle doit respecter le format « nom : valeur ».');
				}
				$nutrients->{trim($parts[0])} = trim($parts[1]);
			}
			$value = $nutrients;
		}
		$json->{$property} = $value;
	}
	return $json;
}

function storageJsonStringEnd(string $content, int $position): int {
	$length = strlen($content);
	for ($i = $position + 1; $i < $length; $i++) {
		if ($content[$i] === '\\') {
			$i++;
		} elseif ($content[$i] === '"') {
			return $i + 1;
		}
	}
	throw new RuntimeException('Chaîne JSON invalide.');
}

function storageJsonValueEnd(string $content, int $position): int {
	$length = strlen($content);
	if ($content[$position] === '"') {
		return storageJsonStringEnd($content, $position);
	}
	if ($content[$position] === '{' || $content[$position] === '[') {
		$depth = 0;
		for ($i = $position; $i < $length; $i++) {
			if ($content[$i] === '"') {
				$i = storageJsonStringEnd($content, $i) - 1;
			} elseif ($content[$i] === '{' || $content[$i] === '[') {
				$depth++;
			} elseif ($content[$i] === '}' || $content[$i] === ']') {
				$depth--;
				if ($depth === 0) {
					return $i + 1;
				}
			}
		}
		throw new RuntimeException('Valeur JSON invalide.');
	}
	$i = $position;
	while ($i < $length && !str_contains(",}] \t\r\n", $content[$i])) {
		$i++;
	}
	return $i;
}

function storagePatchJson(string $content, stdClass $before, stdClass $after): string {
	$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
	$changes = [];
	foreach ($after as $key => $value) {
		$encoded = json_encode($value, $flags);
		if (!property_exists($before, $key) || $encoded !== json_encode($before->{$key}, $flags)) {
			$changes[$key] = $encoded;
		}
	}
	if ($changes === []) {
		return $content;
	}
	$length = strlen($content);
	$position = 0;
	while ($position < $length && str_contains(" \t\r\n", $content[$position])) $position++;
	if ($position >= $length || $content[$position] !== '{') {
		throw new RuntimeException('Objet JSON de recette invalide.');
	}
	$position++;
	$locations = [];
	while (true) {
		while ($position < $length && str_contains(" \t\r\n", $content[$position])) $position++;
		if ($position >= $length) throw new RuntimeException('Objet JSON de recette incomplet.');
		if ($content[$position] === '}') break;
		if ($content[$position] !== '"') throw new RuntimeException('Clé JSON de recette invalide.');
		$end = storageJsonStringEnd($content, $position);
		$key = json_decode(substr($content, $position, $end - $position), false, 512, JSON_THROW_ON_ERROR);
		if (!is_string($key) || array_key_exists($key, $locations)) {
			throw new RuntimeException('Clé JSON de recette en double ou invalide.');
		}
		$position = $end;
		while ($position < $length && str_contains(" \t\r\n", $content[$position])) $position++;
		if ($position >= $length || $content[$position] !== ':') throw new RuntimeException('Clé JSON de recette invalide.');
		$position++;
		while ($position < $length && str_contains(" \t\r\n", $content[$position])) $position++;
		if ($position >= $length) throw new RuntimeException('Valeur JSON de recette manquante.');
		$end = storageJsonValueEnd($content, $position);
		$locations[$key] = [$position, $end];
		$position = $end;
		while ($position < $length && str_contains(" \t\r\n", $content[$position])) $position++;
		if ($position >= $length) throw new RuntimeException('Objet JSON de recette incomplet.');
		if ($content[$position] === '}') break;
		if ($content[$position] !== ',') throw new RuntimeException('Objet JSON de recette invalide.');
		$position++;
	}
	$replacements = [];
	$additions = [];
	foreach ($changes as $key => $encoded) {
		if (array_key_exists($key, $locations)) {
			$replacements[] = [$locations[$key][0], $locations[$key][1], $encoded];
		} else {
			$additions[] = json_encode((string)$key, $flags) . ': ' . $encoded;
		}
	}
	usort($replacements, fn(array $a, array $b): int => $b[0] <=> $a[0]);
	foreach ($replacements as [$start, $end, $encoded]) {
		$content = substr($content, 0, $start) . $encoded . substr($content, $end);
	}
	if ($additions !== []) {
		$end = strlen(rtrim($content, " \t\r\n")) - 1;
		$prefix = rtrim(substr($content, 0, $end), " \t\r\n");
		$content = $prefix . ($locations === [] ? '' : ',') . "\n  " . implode(",\n  ", $additions) . "\n" . substr($content, $end);
	}
	return $content;
}

function storageJpeg(string $image): string {
	if (!preg_match('/\Adata:image\/(?:jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)\z/', $image, $match)) {
		throw new RuntimeException('Le format de l’image est invalide.');
	}
	$bytes = base64_decode($match[1], true);
	$info = $bytes === false ? false : storageImageInfo($bytes);
	if ($info === false || !isset($info['mime']) || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
		throw new RuntimeException('Le contenu de l’image est invalide.');
	}
	if ($info['mime'] === 'image/jpeg') {
		return $bytes;
	}
	if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
		throw new RuntimeException('Les images PNG et WebP nécessitent l’extension PHP GD. Utilisez une image JPEG ou activez GD.');
	}
	set_error_handler(function (int $severity, string $message): never {
		throw new ErrorException($message, 0, $severity);
	});
	try {
		$source = imagecreatefromstring($bytes);
		if ($source === false) {
			throw new RuntimeException('Impossible de décoder l’image.');
		}
		ob_start();
		try {
			if (!imagejpeg($source, null, 90)) {
				throw new RuntimeException('Impossible de convertir l’image en JPEG.');
			}
			$converted = ob_get_contents();
			if ($converted === false) {
				throw new RuntimeException('Impossible de récupérer l’image convertie.');
			}
			return $converted;
		} finally {
			ob_end_clean();
		}
	} catch (ErrorException $exception) {
		throw new RuntimeException('Impossible de décoder ou convertir l’image.', 0, $exception);
	} finally {
		restore_error_handler();
	}
}

function storageCleanupEmptyFolders(array $folders): void {
	foreach (array_reverse($folders) as $folder) {
		if (!is_dir($folder)) {
			continue;
		}
		$contents = scandir($folder);
		if ($contents === false) {
			error_log('Impossible de vérifier le dossier temporaire : ' . $folder);
		} elseif (count($contents) === 2 && !rmdir($folder)) {
			error_log('Impossible de supprimer le dossier vide : ' . $folder);
		}
	}
}

function storageCommit(array $writes, array $deletes, array $moves, array $createdFolders): void {
	$staged = [];
	$originals = [];
	$applied = [];
	$moved = [];
	try {
		foreach ($writes as $path => $content) {
			if (is_link($path)) {
				throw new RuntimeException('Les liens symboliques ne sont pas autorisés : ' . $path);
			}
			$originals[$path] = file_exists($path) ? file_get_contents($path) : null;
			if ($originals[$path] === false) {
				throw new RuntimeException('Impossible de lire le fichier avant modification : ' . $path);
			}
			$temp = tempnam(dirname($path), '.recette-');
			if ($temp === false) {
				throw new RuntimeException('Impossible de préparer le fichier : ' . $path);
			}
			$staged[$path] = $temp;
			if (realpath(dirname($temp)) !== realpath(dirname($path))) {
				throw new RuntimeException('Impossible de préparer le fichier dans son dossier : ' . $path);
			}
			if (file_put_contents($temp, $content) !== strlen($content)) {
				throw new RuntimeException('Impossible de préparer le fichier : ' . $path);
			}
		}
		foreach ($deletes as $path) {
			if (is_link($path)) {
				throw new RuntimeException('Les liens symboliques ne sont pas autorisés : ' . $path);
			}
			if (file_exists($path)) {
				$originals[$path] = file_get_contents($path);
				if ($originals[$path] === false) {
					throw new RuntimeException('Impossible de lire le fichier avant suppression : ' . $path);
				}
			}
		}
		foreach ($staged as $path => $temp) {
			if (!rename($temp, $path)) {
				throw new RuntimeException('Impossible d’enregistrer le fichier : ' . $path);
			}
			unset($staged[$path]);
			$applied[] = $path;
		}
		foreach ($deletes as $path) {
			if (array_key_exists($path, $originals)) {
				if (!unlink($path)) {
					throw new RuntimeException('Impossible de supprimer le fichier : ' . $path);
				}
				$applied[] = $path;
			}
		}
		foreach ($moves as $source => $destination) {
			if (file_exists($destination) || is_link($destination)) {
				throw new RuntimeException('La destination de la recette supprimée existe déjà : ' . $destination);
			}
			if (!rename($source, $destination)) {
				throw new RuntimeException('Impossible de déplacer la recette supprimée : ' . $source);
			}
			$moved[$source] = $destination;
		}
	} catch (Throwable $exception) {
		$rollbackFailed = false;
		foreach (array_reverse($moved, true) as $source => $destination) {
			if (!rename($destination, $source)) {
				$rollbackFailed = true;
			}
		}
		foreach (array_reverse($applied) as $path) {
			$old = $originals[$path];
			if ($old === null) {
				if (file_exists($path) && !unlink($path)) {
					$rollbackFailed = true;
				}
			} else {
				$temp = tempnam(dirname($path), '.recette-');
				if ($temp === false || realpath(dirname($temp)) !== realpath(dirname($path)) || file_put_contents($temp, $old) !== strlen($old) || !rename($temp, $path)) {
					$rollbackFailed = true;
				}
				if ($temp !== false && file_exists($temp) && !unlink($temp)) {
					$rollbackFailed = true;
				}
			}
		}
		if ($rollbackFailed) {
			error_log((string)$exception);
			throw new RuntimeException('L’enregistrement et son annulation ont échoué. Vérifiez les fichiers de recettes et les journaux.', 0, $exception);
		}
		throw $exception;
	} finally {
		foreach ($staged as $temp) {
			if (file_exists($temp) && !unlink($temp)) {
				error_log('Impossible de supprimer le fichier temporaire : ' . $temp);
			}
		}
		storageCleanupEmptyFolders($createdFolders);
	}
}

function withRecipes(bool $write, callable $operation): mixed {
	$directory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
	if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
		throw new RuntimeException('Impossible de créer le dossier de données.');
	}
	$lockPath = $directory . DIRECTORY_SEPARATOR . 'recipes.lock';
	if (is_link($lockPath)) {
		throw new RuntimeException('Le verrou des recettes ne peut pas être un lien symbolique.');
	}
	$lock = fopen($lockPath, 'c');
	if ($lock === false) {
		throw new RuntimeException('Impossible d’ouvrir le verrou des recettes.');
	}
	try {
		if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) {
			throw new RuntimeException('Impossible de verrouiller les recettes.');
		}
		if (file_exists($directory . DIRECTORY_SEPARATOR . 'recipes.json') || is_link($directory . DIRECTORY_SEPARATOR . 'recipes.json')) {
			throw new RuntimeException('Un ancien fichier recipes.json est présent. Il n’a pas été modifié ; déplacez-le après sauvegarde avant d’utiliser les dossiers de recettes.');
		}
		$sharesPath = $directory . DIRECTORY_SEPARATOR . '.recette-shares';
		$shares = [];
		if (is_link($sharesPath)) {
			throw new RuntimeException('Le fichier des liens de partage ne peut pas être un lien symbolique.');
		}
		if (file_exists($sharesPath)) {
			$contents = file_get_contents($sharesPath);
			if ($contents === false) {
				throw new RuntimeException('Impossible de lire les liens de partage.');
			}
			$decoded = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
			if (!$decoded instanceof stdClass) {
				throw new RuntimeException('Le fichier des liens de partage est invalide.');
			}
			foreach ($decoded as $id => $token) {
				if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
					throw new RuntimeException('Le fichier des liens de partage est invalide.');
				}
				$shares[$id] = $token;
			}
		}
		$originalShares = $shares;
		$recipes = [];
		$originals = [];
		foreach (new DirectoryIterator($directory) as $entry) {
			if ($entry->isLink() && $entry->isDir()) {
				throw new RuntimeException('Les dossiers de recettes ne peuvent pas être des liens symboliques : ' . $entry->getPathname());
			}
			if ($entry->isDot() || $entry->isLink() || !$entry->isDir() || $entry->getFilename() === '.corbeille') {
				continue;
			}
			$folder = $entry->getPathname();
			$jsonFiles = [];
			foreach (new DirectoryIterator($folder) as $file) {
				if ($file->isLink() && strtolower($file->getExtension()) === 'json') {
					throw new RuntimeException('Un fichier de recette ne peut pas être un lien symbolique : ' . $file->getPathname());
				}
				if (!$file->isLink() && $file->isFile() && strtolower($file->getExtension()) === 'json') {
					$jsonFiles[] = $file->getPathname();
				}
			}
			if ($jsonFiles === []) {
				continue;
			}
			if (count($jsonFiles) !== 1) {
				throw new RuntimeException('Plusieurs fichiers JSON sont présents dans le dossier : ' . $folder);
			}
			$content = file_get_contents($jsonFiles[0]);
			if ($content === false) {
				throw new RuntimeException('Impossible de lire la recette : ' . $jsonFiles[0]);
			}
			$json = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
			if (!$json instanceof stdClass || !isset($json->name) || !is_string($json->name) || trim($json->name) === '') {
				throw new RuntimeException('Le fichier de recette est invalide : ' . $jsonFiles[0]);
			}
			$id = storageRecipeId($entry->getFilename());
			if (isset($originals[$id])) {
				throw new RuntimeException('Identifiants de recettes en conflit : ' . $folder);
			}
			$view = storageToView($json, $id, $folder, $shares);
			$recipes[] = $view;
			$originals[$id] = ['folder' => $folder, 'path' => $jsonFiles[0], 'content' => $content, 'json' => $json, 'view' => $view];
		}

		$result = $operation($recipes);
		if (!$write) {
			return $result;
		}
		$writes = [];
		$deletes = [];
		$moves = [];
		$createdFolders = [];
		$seen = [];
		try {
			foreach ($recipes as $recipe) {
				if (!is_array($recipe) || !isset($recipe['id'], $recipe['name']) || !is_string($recipe['id']) || !is_string($recipe['name']) || trim($recipe['name']) === '' || isset($seen[$recipe['id']])) {
					throw new RuntimeException('La liste de recettes à enregistrer est invalide.');
				}
				$id = $recipe['id'];
				$seen[$id] = true;
				$old = $originals[$id] ?? null;
				if ($old === null) {
					if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
						throw new RuntimeException('Identifiant de nouvelle recette invalide.');
					}
					$folder = $directory . DIRECTORY_SEPARATOR . storageFolderName($recipe['name'], $id);
					if (file_exists($folder) || !mkdir($folder, 0700)) {
						throw new RuntimeException('Impossible de créer le dossier de recette : ' . $folder);
					}
					$createdFolders[] = $folder;
					$path = $folder . DIRECTORY_SEPARATOR . 'recipe.json';
					if (file_exists($path) || is_link($path)) {
						throw new RuntimeException('Un fichier existe déjà dans le nouveau dossier de recette : ' . $path);
					}
				} else {
					$folder = $old['folder'];
					$path = $old['path'];
					if (file_get_contents($path) !== $old['content']) {
						throw new RuntimeException('Une recette a été modifiée simultanément : ' . $path);
					}
				}
				$before = $old['view'] ?? null;
				$json = storageToJson($recipe, $old['json'] ?? null, $before);
				if ($before === null || ($recipe['image'] ?? '') !== $before['image']) {
					$image = $recipe['image'] ?? '';
					if (!is_string($image)) {
						throw new RuntimeException('Image de recette invalide.');
					}
					if ($image === '') {
						$json->image = '';
						$deletes[] = $folder . DIRECTORY_SEPARATOR . 'full.jpg';
					} else {
						$writes[$folder . DIRECTORY_SEPARATOR . 'full.jpg'] = storageJpeg($image);
						$json->image = 'full.jpg';
					}
					$deletes[] = $folder . DIRECTORY_SEPARATOR . 'thumb.jpg';
					$deletes[] = $folder . DIRECTORY_SEPARATOR . 'thumb16.jpg';
				}
				if ($before === null) {
					$writes[$path] = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
				} else {
					$updated = storagePatchJson($old['content'], $old['json'], $json);
					if ($updated !== $old['content']) {
						$writes[$path] = $updated;
					}
				}
				$share = $recipe['share'] ?? '';
				if (!is_string($share) || ($share !== '' && !preg_match('/\A[a-f0-9]{64}\z/', $share))) {
					throw new RuntimeException('Lien de partage invalide.');
				}
				if ($share === '') {
					unset($shares[$id]);
				} else {
					$shares[$id] = $share;
				}
			}
			foreach ($originals as $id => $old) {
				if (!isset($seen[$id])) {
					if (file_get_contents($old['path']) !== $old['content']) {
						throw new RuntimeException('Une recette a été modifiée simultanément : ' . $old['path']);
					}
					$trash = $directory . DIRECTORY_SEPARATOR . '.corbeille';
					if (is_link($trash)) {
						throw new RuntimeException('La corbeille des recettes ne peut pas être un lien symbolique.');
					}
					if (!is_dir($trash) && !mkdir($trash, 0700) && !is_dir($trash)) {
						throw new RuntimeException('Impossible de créer la corbeille des recettes.');
					}
					$moves[$old['folder']] = $trash . DIRECTORY_SEPARATOR . $id . '-' . bin2hex(random_bytes(8));
					unset($shares[$id]);
				}
			}
			if ($shares !== $originalShares) {
				$writes[$sharesPath] = json_encode((object)$shares, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
			}
			storageCommit($writes, array_unique($deletes), $moves, $createdFolders);
		} catch (Throwable $exception) {
			storageCleanupEmptyFolders($createdFolders);
			throw $exception;
		}
		return $result;
	} finally {
		fclose($lock);
	}
}

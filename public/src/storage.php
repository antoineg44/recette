<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

function withRecipes(bool $write, callable $operation): mixed {
	$directory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
	if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
		throw new RuntimeException('Impossible de créer le dossier de données.');
	}

	$lock = fopen($directory . DIRECTORY_SEPARATOR . 'recipes.lock', 'c');
	if ($lock === false) {
		throw new RuntimeException('Impossible d’ouvrir le verrou des recettes.');
	}

	try {
		if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) {
			throw new RuntimeException('Impossible de verrouiller les recettes.');
		}

		$path = $directory . DIRECTORY_SEPARATOR . 'recipes.json';
		$recipes = [];
		if (file_exists($path)) {
			$content = file_get_contents($path);
			if ($content === false) {
				throw new RuntimeException('Impossible de lire les recettes.');
			}
			$recipes = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($recipes) || !array_is_list($recipes)) {
				throw new RuntimeException('Le fichier de recettes est invalide.');
			}
			foreach ($recipes as $recipe) {
				foreach (['id', 'name', 'category', 'ingredients', 'instructions'] as $field) {
					if (!is_array($recipe) || !isset($recipe[$field]) || !is_string($recipe[$field])) {
						throw new RuntimeException('Le fichier de recettes est invalide.');
					}
				}
			}
		}

		$result = $operation($recipes);
		if ($write) {
			$json = json_encode($recipes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
			$temp = tempnam($directory, 'recipes-');
			if ($temp === false) {
				throw new RuntimeException('Impossible de préparer l’enregistrement des recettes.');
			}
			try {
				if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $path)) {
					throw new RuntimeException('Impossible d’enregistrer les recettes.');
				}
			} finally {
				if (file_exists($temp) && !unlink($temp)) {
					error_log('Impossible de supprimer le fichier temporaire : ' . $temp);
				}
			}
		}
		return $result;
	} finally {
		fclose($lock);
	}
}

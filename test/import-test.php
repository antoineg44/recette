<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/../public/src/import.php';

function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', '100.64.0.1', '198.18.0.1'] as $address) {
	check(!isPublicImportAddress($address), 'Adresse privée acceptée : ' . $address);
}
check(isPublicImportAddress('8.8.8.8'), 'Adresse publique rejetée.');
if (function_exists('curl_init')) {
	try {
		importPage('http://127.0.0.1/');
		throw new RuntimeException('Une URL locale a été acceptée.');
	} catch (RuntimeException $exception) {
		check(str_contains($exception->getMessage(), 'serveur public'), 'Erreur inattendue pour une URL locale.');
	}
}

$html = '<html><script type="application/ld+json">{"@graph":[{"@type":"Recipe","name":"Soupe","recipeCategory":["Entrée"],"keywords":["chaud","rapide"],"recipeIngredient":["eau","sel"],"recipeInstructions":[{"@type":"HowToSection","itemListElement":[{"@type":"HowToStep","text":"Mélanger"}]}],"prepTime":"PT1H30M","cookTime":"PT45S","recipeYield":"4"}]}</script></html>';
$recipe = parseImportedRecipe($html, 'https://example.com/recipe');
check($recipe['name'] === 'Soupe', 'Nom incorrect.');
check($recipe['ingredients'] === "eau\nsel", 'Ingrédients incorrects.');
check($recipe['instructions'] === 'Mélanger', 'Instructions incorrectes.');
check($recipe['ingredients_items'] === ['eau', 'sel'] && $recipe['instructions_items'] === ['Mélanger'], 'Les entrées importées doivent rester séparées.');
check($recipe['keywords'] === 'chaud, rapide', 'Mots-clés incorrects.');
check($recipe['prepTime'] === '1:30:00' && $recipe['cookTime'] === '0:00:45', 'Durée incorrecte.');
check($recipe['servings'] === '4', 'Portions incorrectes.');

$multiline = '<script type="application/ld+json">{"@type":"Recipe","name":"Test","recipeInstructions":[{"@type":"HowToStep","text":"Mélanger\npuis servir"},{"@type":"HowToStep","text":"Dresser"}]}</script>';
$recipe = parseImportedRecipe($multiline, 'https://example.com/recipe');
check($recipe['instructions_items'] === ["Mélanger\npuis servir", 'Dresser'], 'Une étape importée multiligne doit rester une seule entrée.');

try {
	parseImportedRecipe('<html><p>Pas de recette</p></html>', 'https://example.com');
	throw new RuntimeException('Une page sans recette a été acceptée.');
} catch (RuntimeException $exception) {
	check(str_contains($exception->getMessage(), 'Aucune recette'), 'Erreur inattendue.');
}
echo "Tests d’import réussis.\n";

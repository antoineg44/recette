<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

function isPublicImportAddress(string $address): bool {
	if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
		return false;
	}
	$bytes = unpack('N', inet_pton($address));
	$ip = $bytes[1];
	foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15'] as $range) {
		[$network, $bits] = explode('/', $range);
		$base = unpack('N', inet_pton($network))[1];
		$mask = (0xffffffff << (32 - (int)$bits)) & 0xffffffff;
		if (($ip & $mask) === ($base & $mask)) {
			return false;
		}
	}
	return true;
}

function importPage(string $url): string {
	if (!function_exists('curl_init') || !class_exists('DOMDocument')) {
		throw new RuntimeException('L’import par URL nécessite les extensions PHP cURL et DOM.');
	}
	$parts = parse_url($url);
	if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false
		|| preg_match('/[\x00-\x20\x7f\\\\]/', $url)
		|| !is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])
		|| !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
		|| !preg_match('/\A[a-z0-9.-]+\z/i', $parts['host'])) {
		throw new RuntimeException('Saisissez une adresse HTTP ou HTTPS valide.');
	}
	$scheme = strtolower($parts['scheme']);
	$port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
	if (($scheme === 'https' && $port !== 443) || ($scheme === 'http' && $port !== 80)) {
		throw new RuntimeException('Le port de cette adresse n’est pas autorisé.');
	}
	$host = $parts['host'];
	$addresses = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
		? [$host]
		: array_column(dns_get_record($host, DNS_A) ?: [], 'ip');
	$address = null;
	foreach ($addresses as $candidate) {
		if (isPublicImportAddress($candidate)) {
			$address = $candidate;
			break;
		}
	}
	if ($address === null) {
		throw new RuntimeException('Cette adresse ne correspond pas à un serveur public accessible.');
	}

	$handle = curl_init($url);
	if ($handle === false) {
		throw new RuntimeException('Impossible d’initialiser l’import.');
	}
	$body = '';
	$tooLarge = false;
	$configured = curl_setopt_array($handle, [
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_PROXY => '',
		CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $address],
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_USERAGENT => 'RecipeImporter/1.0',
		CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$body, &$tooLarge): int {
			if (strlen($body) + strlen($chunk) > 2 * 1024 * 1024) {
				$tooLarge = true;
				return 0;
			}
			$body .= $chunk;
			return strlen($chunk);
		},
	]);
	if (!$configured) {
		throw new RuntimeException('Impossible de configurer l’import.');
	}
	$success = curl_exec($handle);
	$status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
	if ($tooLarge) {
		throw new RuntimeException('La page est trop volumineuse (2 Mo maximum).');
	}
	if ($success === false) {
		error_log('Import de recette : ' . curl_error($handle));
		throw new RuntimeException('Impossible de télécharger cette page.');
	}
	if ($status >= 300 && $status < 400) {
		throw new RuntimeException('Cette adresse redirige vers une autre page. Utilisez l’adresse finale.');
	}
	if ($status < 200 || $status >= 300) {
		throw new RuntimeException('Le serveur distant a répondu avec le code HTTP ' . $status . '.');
	}
	return $body;
}

function locateRecipe(mixed $node): ?array {
	if (!is_array($node)) {
		return null;
	}
	$type = $node['@type'] ?? null;
	if ($type === 'Recipe' || (is_array($type) && in_array('Recipe', $type, true))) {
		return $node;
	}
	foreach ($node as $child) {
		if (is_array($child)) {
			$found = locateRecipe($child);
			if ($found !== null) {
				return $found;
			}
		}
	}
	return null;
}

function importTextLines(mixed $value): array {
	if (is_string($value)) {
		return [$value];
	}
	if (!is_array($value)) {
		return [];
	}
	if (isset($value['text']) && is_string($value['text'])) {
		return [$value['text']];
	}
	if (!array_is_list($value)) {
		return importTextLines($value['itemListElement'] ?? []);
	}
	$result = [];
	foreach ($value as $item) {
		$result = array_merge($result, importTextLines($item));
	}
	return $result;
}

function importDuration(mixed $value): string {
	if (!is_string($value) || preg_match('/\APT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?\z/', $value, $parts) !== 1) {
		return '';
	}
	$seconds = (int)($parts[1] ?? 0) * 3600 + (int)($parts[2] ?? 0) * 60 + (int)($parts[3] ?? 0);
	return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
}

function parseImportedRecipe(string $html, string $url): array {
	$document = new DOMDocument();
	$old = libxml_use_internal_errors(true);
	try {
		$loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html);
		libxml_clear_errors();
	} finally {
		libxml_use_internal_errors($old);
	}
	if (!$loaded) {
		throw new RuntimeException('La page téléchargée est invalide.');
	}
	foreach ($document->getElementsByTagName('script') as $script) {
		if (strtolower(trim(explode(';', $script->getAttribute('type'))[0])) !== 'application/ld+json') {
			continue;
		}
		try {
			$data = json_decode($script->textContent, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $exception) {
			continue;
		}
		$found = locateRecipe($data);
		if ($found === null) {
			continue;
		}
		$first = fn(mixed $item): string => is_string($item) || is_int($item) ? (string)$item : (is_array($item) && isset($item[0]) && (is_string($item[0]) || is_int($item[0])) ? (string)$item[0] : '');
		$tags = $found['keywords'] ?? '';
		$ingredients = importTextLines($found['recipeIngredient'] ?? []);
		$instructions = importTextLines($found['recipeInstructions'] ?? []);
		if (is_string($found['recipeInstructions'] ?? null)) {
			$instructions = preg_split('/\R/u', $found['recipeInstructions']) ?: [];
		}
		return [
			'name' => $first($found['name'] ?? ''),
			'description' => $first($found['description'] ?? ''),
			'url' => $url,
			'category' => $first($found['recipeCategory'] ?? ''),
			'keywords' => is_array($tags) ? implode(', ', array_filter($tags, 'is_string')) : (is_string($tags) ? $tags : ''),
			'ingredients' => implode("\n", $ingredients),
			'instructions' => implode("\n", $instructions),
			'ingredients_items' => $ingredients,
			'instructions_items' => $instructions,
			'prepTime' => importDuration($found['prepTime'] ?? ''),
			'cookTime' => importDuration($found['cookTime'] ?? ''),
			'totalTime' => importDuration($found['totalTime'] ?? ''),
			'servings' => ctype_digit($first($found['recipeYield'] ?? '')) ? $first($found['recipeYield']) : '',
		];
	}
	throw new RuntimeException('Aucune recette structurée au format schema.org n’a été trouvée sur cette page.');
}

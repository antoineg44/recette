<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/storage.php';
require __DIR__ . '/access.php';
require __DIR__ . '/import.php';
require __DIR__ . '/tags.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);
session_start();

$_SESSION['recipe_csrf'] ??= bin2hex(random_bytes(32));

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key])
        ? trim($source[$key])
        : '';
}

function findRecipe(array $recipes, string $id): ?array {
    foreach ($recipes as $item) {
        if ($item['id'] === $id) {
            return $item;
        }
    }
    return null;
}

function go(string $location): never {
    header('Location: ' . $location, true, 303);
    exit;
}

function value(array $recipe, string $key): string {
    return isset($recipe[$key]) && is_string($recipe[$key])
        ? $recipe[$key]
        : '';
}

function lines(string $text): array {
    return array_values(array_filter(
        array_map('trim', preg_split('/\R/u', $text) ?: []),
        fn(string $line): bool => $line !== ''
    ));
}

function recipeItems(array $recipe, string $key): array {
    return $recipe[$key . '_items'] ?? lines(value($recipe, $key));
}

function editorEntries(array $recipe, string $key): array {
    $entries = [];

    foreach (recipeItems($recipe, $key) as $index => $item) {
        $origin = $recipe[$key . '_origins'][$index]
            ?? (value($recipe, 'id') === '' ? '' : (string)$index);

        $entries[] = [
            'value' => $item,
            'origin' => $origin
        ];
    }

    return $entries;
}

function formItems(array $source, string $key): array {
    $items = $source[$key . '_items'] ?? [];
    $origins = $source[$key . '_origins'] ?? [];

    if (
        !is_array($items) ||
        !is_array($origins) ||
        !array_is_list($items) ||
        !array_is_list($origins) ||
        count($items) !== count($origins)
    ) {
        http_response_code(400);
        throw new RuntimeException(
            'Liste de recette incomplète. Revenez au formulaire et réessayez.'
        );
    }

    $result = [];
    $references = [];

    foreach ($items as $index => $item) {
        if (
            !is_string($item) ||
            !is_string($origins[$index]) ||
            preg_match('//u', $item) !== 1
        ) {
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

function recipeUrl(string $id): string {
    return '?view=show&id=' . rawurlencode($id);
}

function imageSource(array $recipe): string {
    $image = value($recipe, 'image');

    return preg_match(
        '/\Adata:image\/(?:jpeg|png|webp);base64,[A-Za-z0-9+\/=]+\z/',
        $image
    ) === 1 ? $image : '';
}

/* ---------------------------------------------------------
 * Initialisation
 * --------------------------------------------------------- */

$error = '';
$notice = $_SESSION['recipe_notice'] ?? '';
unset($_SESSION['recipe_notice']);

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

$categories = [];
$keywords = [];
$tags = new Tags([]);

/* ---------------------------------------------------------
 * Traitement des requêtes
 * --------------------------------------------------------- */

try {
    if (!$public) {
        requireRecipeAccess();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals(
            $_SESSION['recipe_csrf'],
            field($_POST, 'csrf')
        )) {
            http_response_code(403);
            throw new RuntimeException(
                'La session a expiré. Rechargez la page.'
            );
        }

        $action = field($_POST, 'action');
        $id = field($_POST, 'id');

        /* Import */

        if ($action === 'import') {
            $view = 'edit';

            try {
                $url = field($_POST, 'url');
                $recipe = parseImportedRecipe(importPage($url), $url);

                $notice = 'Recette importée : vérifiez les champs avant de l’enregistrer.';
            } catch (RuntimeException $exception) {
                $view = 'list';
                $error = $exception->getMessage();

                $recipes = withRecipes(
                    false,
                    fn(array $items): array => $items
                );

                foreach ($recipes as $item) {
                    $categories[$item['category']] =
                        ($categories[$item['category']] ?? 0) + 1;
                }
            }

        /* Création et modification */

        } elseif ($action === 'save') {
            $view = 'edit';

            foreach ([
                'name',
                'category',
                'ingredients',
                'instructions',
                'description',
                'url',
                'keywords',
                'prepTime',
                'cookTime',
                'totalTime',
                'servings',
                'tools',
                'nutrition'
            ] as $name) {
                $recipe[$name] = field($_POST, $name);
            }

            $recipe['id'] = $id;

            foreach (['tools', 'ingredients', 'instructions'] as $name) {
                $recipe[$name . '_complex'] =
                    field($_POST, $name . '_complex') === '1';

                $recipe[$name . '_allow_flatten'] =
                    field($_POST, $name . '_allow_flatten') === '1';
            }

            if (field($_POST, 'list_fields_present') === '1') {
                if (field($_POST, 'editor_complete') !== '1') {
                    http_response_code(400);

                    throw new RuntimeException(
                        'Le formulaire est incomplet. Revenez en arrière et augmentez la limite PHP max_input_vars.'
                    );
                }

                foreach (['tools', 'ingredients', 'instructions'] as $name) {
                    [
                        $recipe[$name . '_items'],
                        $recipe[$name . '_origins']
                    ] = formItems($_POST, $name);

                    $recipe[$name] = implode(
                        "\n",
                        $recipe[$name . '_items']
                    );
                }
            }

            if ($recipe['name'] === '') {
                $error = 'Le nom de la recette est obligatoire.';

            } elseif (
                strlen($recipe['name']) > 400 ||
                strlen($recipe['category']) > 400 ||
                strlen($recipe['keywords']) > 4000 ||
                strlen($recipe['ingredients']) > 50000 ||
                strlen($recipe['instructions']) > 50000 ||
                strlen($recipe['description']) > 50000 ||
                strlen($recipe['tools']) > 50000 ||
                strlen($recipe['nutrition']) > 50000 ||
                strlen($recipe['url']) > 2048
            ) {
                $error = 'Un ou plusieurs champs sont trop longs.';

            } elseif (
                $recipe['url'] !== '' &&
                (
                    !filter_var($recipe['url'], FILTER_VALIDATE_URL) ||
                    !in_array(
                        strtolower((string)parse_url(
                            $recipe['url'],
                            PHP_URL_SCHEME
                        )),
                        ['http', 'https'],
                        true
                    )
                )
            ) {
                $error = 'L’adresse de la source doit être une URL HTTP ou HTTPS.';

            } elseif (
                $recipe['servings'] !== '' &&
                (
                    !ctype_digit($recipe['servings']) ||
                    (int)$recipe['servings'] < 1 ||
                    (int)$recipe['servings'] > 10000
                )
            ) {
                $error = 'Le nombre de portions doit être compris entre 1 et 10 000.';

            } else {
                foreach (['prepTime', 'cookTime', 'totalTime'] as $timeField) {
                    if (
                        $recipe[$timeField] !== '' &&
                        preg_match(
                            '/\A\d{1,4}:[0-5]\d(?::[0-5]\d)?\z/',
                            $recipe[$timeField]
                        ) !== 1
                    ) {
                        $error = 'Les durées doivent respecter le format heures:minutes ou heures:minutes:secondes.';
                    }
                }
            }

            /* Gestion de l'image */

            $image = null;

            if (
                isset($_FILES['image']) &&
                is_array($_FILES['image']) &&
                ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            ) {
                $file = $_FILES['image'];

                if (
                    ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
                    !isset($file['size'], $file['tmp_name']) ||
                    $file['size'] > 3 * 1024 * 1024 ||
                    !is_uploaded_file($file['tmp_name'])
                ) {
                    $error = 'L’image ne peut pas être téléchargée (maximum : 3 Mo).';

                } else {
                    $bytes = file_get_contents($file['tmp_name']);
                    $info = $bytes === false ? false : storageImageInfo($bytes);

                    if (
                        $info === false ||
                        !isset($info['mime']) ||
                        !in_array(
                            $info['mime'],
                            ['image/jpeg', 'image/png', 'image/webp'],
                            true
                        ) ||
                        $info[0] > 12000 ||
                        $info[1] > 12000 ||
                        $info[0] * $info[1] > 40000000
                    ) {
                        $error = 'Choisissez une image JPEG, PNG ou WebP valide.';

                    } else {
                        $image = 'data:' . $info['mime'] .
                            ';base64,' . base64_encode($bytes);
                    }
                }
            }

            /* Enregistrement */

            if ($error === '') {
                try {
                    $savedId = withRecipes(
                        true,
                        function (array &$recipes) use (
                            $recipe,
                            $id,
                            $image
                        ): string {
                            $now = gmdate('c');

                            if ($id === '') {
                                $recipe['id'] = bin2hex(random_bytes(16));
                                $recipe['created'] = $now;
                                $recipe['image'] = $image ?? '';
                                $recipe['share'] = '';
                                $recipe['modified'] = $now;

                                $recipes[] = $recipe;

                            } else {
                                $index = array_search(
                                    $id,
                                    array_column($recipes, 'id'),
                                    true
                                );

                                if ($index === false) {
                                    http_response_code(404);
                                    throw new RuntimeException(
                                        'Cette recette n’existe plus.'
                                    );
                                }

                                $previous = $recipes[$index];

                                $recipe['created'] =
                                    value($previous, 'created') ?: $now;

                                $recipe['modified'] = $now;

                                $recipe['image'] = isset($_POST['remove_image'])
                                    ? ''
                                    : ($image ?? value($previous, 'image'));

                                $recipe['share'] = value($previous, 'share');

                                $recipes[$index] = $recipe;
                            }

                            return $recipe['id'];
                        }
                    );

                    $_SESSION['recipe_notice'] = 'Recette enregistrée.';
                    go(recipeUrl($savedId));

                } catch (StorageStructureException $exception) {
                    $error = $exception->getMessage();
                }
            }

        /* Renommage de catégorie */

        } elseif ($action === 'rename_category') {
            $old = field($_POST, 'old_category');
            $new = field($_POST, 'new_category');

            if (
                $old === '' ||
                $new === '' ||
                strlen($new) > 400
            ) {
                http_response_code(400);
                throw new RuntimeException(
                    'Le nom de catégorie est invalide.'
                );
            }

            withRecipes(
                true,
                function (array &$recipes) use ($old, $new): void {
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
                        throw new RuntimeException(
                            'Cette catégorie n’existe plus.'
                        );
                    }
                }
            );

            $_SESSION['recipe_notice'] = 'Catégorie renommée.';
            go('?category=' . rawurlencode($new));

        /* Suppression et partage */

        } elseif (
            in_array($action, ['delete', 'share', 'unshare'], true) &&
            $id !== ''
        ) {
            $token = withRecipes(
                true,
                function (array &$recipes) use ($action, $id): string {
                    $index = array_search(
                        $id,
                        array_column($recipes, 'id'),
                        true
                    );

                    if ($index === false) {
                        http_response_code(404);
                        throw new RuntimeException(
                            'Cette recette n’existe plus.'
                        );
                    }

                    if ($action === 'delete') {
                        array_splice($recipes, $index, 1);
                        return '';
                    }

                    $recipes[$index]['share'] = $action === 'share'
                        ? (
                            value($recipes[$index], 'share') ?:
                            bin2hex(random_bytes(32))
                        )
                        : '';

                    return $recipes[$index]['share'];
                }
            );

            $_SESSION['recipe_notice'] = $action === 'delete'
                ? 'Recette supprimée.'
                : (
                    $token === ''
                        ? 'Lien de partage révoqué.'
                        : 'Lien de partage créé.'
                );

            go($action === 'delete' ? 'index.php' : recipeUrl($id));

        } else {
            http_response_code(400);
            throw new RuntimeException('Action invalide.');
        }

    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        throw new RuntimeException('Méthode non autorisée.');

    } else {

        /* Chargement des recettes */

        $recipes = withRecipes(
            false,
            fn(array $items): array => $items
        );

        /* Partage public */

        if ($public) {
            $recipe = null;

            if (preg_match('/\A[a-f0-9]{64}\z/', $share) === 1) {
                foreach ($recipes as $item) {
                    if (
                        value($item, 'share') !== '' &&
                        hash_equals(value($item, 'share'), $share)
                    ) {
                        $recipe = $item;
                        break;
                    }
                }
            }

            if ($recipe === null) {
                http_response_code(404);
                throw new RuntimeException(
                    'Ce lien de partage est invalide ou a été révoqué.'
                );
            }

            header('Referrer-Policy: no-referrer');
            header('Cache-Control: no-store');

            $view = 'show';

        } elseif (
            in_array($view, ['show', 'delete'], true) ||
            ($view === 'edit' && $id !== '')
        ) {
            $recipe = findRecipe($recipes, $id);

            if ($recipe === null) {
                http_response_code(404);
                throw new RuntimeException('Recette introuvable.');
            }

        } elseif (!in_array($view, ['list', 'edit'], true)) {
            http_response_code(404);
            throw new RuntimeException('Page introuvable.');
        }

        /* Catégories et tags */

        if (!$public) {
            foreach ($recipes as $item) {
                $cat = $item['category'];

                $categories[$cat] =
                    ($categories[$cat] ?? 0) + 1;
            }

            $tags = new Tags($recipes);
            $keywords = $tags->all();

            ksort(
                $categories,
                SORT_NATURAL | SORT_FLAG_CASE
            );

            if ($view === 'list') {
                $recipes = array_values(array_filter(
                    $recipes,
                    function (array $item) use (
                        $search,
                        $category,
                        $keyword,
                        $uncategorized
                    ): bool {
                        $text = implode("\n", [
                            $item['name'],
                            $item['category'],
                            $item['ingredients'],
                            $item['instructions'],
                            value($item, 'keywords'),
                            value($item, 'description')
                        ]);

                        return (
                            $search === '' ||
                            preg_match(
                                '/' . preg_quote($search, '/') . '/iu',
                                $text
                            ) === 1
                        ) && (
                            $uncategorized
                                ? $item['category'] === ''
                                : (
                                    $category === '' ||
                                    $item['category'] === $category
                                )
                        ) && (
                            $keyword === '' ||
                            in_array(
                                $keyword,
                                array_map(
                                    'trim',
                                    explode(',', value($item, 'keywords'))
                                ),
                                true
                            )
                        );
                    }
                ));

                usort(
                    $recipes,
                    function (array $a, array $b) use ($sort): int {
                        $key = explode('_', $sort)[0];

                        if (!in_array(
                            $key,
                            ['name', 'created', 'modified'],
                            true
                        )) {
                            $key = 'name';
                        }

                        $result = strnatcasecmp(
                            value($a, $key),
                            value($b, $key)
                        );

                        return str_ends_with($sort, '_desc')
                            ? -$result
                            : $result;
                    }
                );
            }
        }
    }

} catch (Throwable $exception) {
    if (http_response_code() < 400) {
        http_response_code(500);
        error_log((string)$exception);
    }

    $error = $exception->getMessage();
    $view = 'error';
}

/* ---------------------------------------------------------
 * Routage des vues
 * --------------------------------------------------------- */

$page = match ($view) {
    'show', 'delete' => 'recette',
    'edit' => 'edition',
    'list' => 'liste',
    default => null
};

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

    <?php if (!$public && $view !== 'error'): ?>
        <?php require __DIR__ . '/categories.php'; ?>
    <?php endif; ?>

    <main>

        <?php if ($notice !== '' && !$public): ?>
            <p class="notice" role="status">
                <?= h($notice) ?>
            </p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <p class="error" role="alert">
                <?= h($error) ?>
            </p>
        <?php endif; ?>

        <?php if ($page !== null): ?>
            <?php require __DIR__ . '/' . $page . '.php'; ?>
        <?php endif; ?>

    </main>

</div>

</body>
</html>

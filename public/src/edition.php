<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
?>

<header class="page-header">

    <h1>
        <?= value($recipe, 'id') === ''
            ? 'Créer une recette'
            : 'Modifier la recette' ?>
    </h1>

</header>

<form method="post" enctype="multipart/form-data" class="editor">

    <input
        type="hidden"
        name="csrf"
        value="<?= h($_SESSION['recipe_csrf']) ?>"
    >

    <input type="hidden" name="action" value="save">

    <input
        type="hidden"
        name="id"
        value="<?= h(value($recipe, 'id')) ?>"
    >

    <label>
        Nom

        <input
            name="name"
            required
            maxlength="100"
            value="<?= h(value($recipe, 'name')) ?>"
        >
    </label>

    <label>
        Description

        <textarea name="description" rows="3"><?= h(value($recipe, 'description')) ?></textarea>
    </label>

    <label>
        URL de la source

        <input
            type="url"
            name="url"
            value="<?= h(value($recipe, 'url')) ?>"
        >
    </label>

    <label>
        Image (JPEG, PNG ou WebP, 3 Mo maximum)

        <input
            type="file"
            name="image"
            accept="image/jpeg,image/png,image/webp"
        >
    </label>

    <?php if (imageSource($recipe) !== ''): ?>

        <label class="inline">

            <input
                type="checkbox"
                name="remove_image"
                value="1"
            >

            Supprimer l’image actuelle

        </label>

    <?php endif; ?>

    <div class="columns">

        <label>
            Temps de préparation

            <input
                name="prepTime"
                placeholder="heures:minutes"
                value="<?= h(value($recipe, 'prepTime')) ?>"
            >
        </label>

        <label>
            Temps de cuisson

            <input
                name="cookTime"
                placeholder="heures:minutes"
                value="<?= h(value($recipe, 'cookTime')) ?>"
            >
        </label>

        <label>
            Temps total

            <input
                name="totalTime"
                placeholder="heures:minutes"
                value="<?= h(value($recipe, 'totalTime')) ?>"
            >
        </label>

    </div>

    <div class="columns">

        <label>
            Catégorie

            <input
                name="category"
                maxlength="100"
                list="category-options"
                value="<?= h(value($recipe, 'category')) ?>"
            >
        </label>

        <label>
            Mots-clés (séparés par des virgules)

            <input
                name="keywords"
                value="<?= h(value($recipe, 'keywords')) ?>"
            >
        </label>

        <label>
            Portions

            <input
                type="number"
                name="servings"
                min="1"
                max="10000"
                value="<?= h(value($recipe, 'servings')) ?>"
            >
        </label>

    </div>

    <datalist id="category-options">

        <?php foreach ($categories as $name => $count): ?>

            <?php if ($name !== ''): ?>

                <option value="<?= h((string)$name) ?>">

            <?php endif; ?>

        <?php endforeach; ?>

    </datalist>

    <label>
        Informations nutritionnelles

        <textarea
            name="nutrition"
            rows="3"
            placeholder="Une information par ligne, au format nom : valeur"
        ><?= h(value($recipe, 'nutrition')) ?></textarea>

    </label>

    <?php foreach ([
        'tools' => [
            'Ustensiles',
            'Un ustensile par ligne'
        ],
        'ingredients' => [
            'Ingrédients',
            'Un ingrédient par ligne'
        ],
        'instructions' => [
            'Instructions',
            'Une étape par ligne'
        ]
    ] as $key => [$label, $placeholder]): ?>

        <div data-list-editor>

            <label for="list-<?= $key ?>">
                <?= $label ?>
            </label>

            <textarea
                id="list-<?= $key ?>"
                name="<?= $key ?>"
                rows="3"
                placeholder="<?= h($placeholder) ?>"
                data-list-source
                data-entries="<?= h(json_encode(
                    editorEntries($recipe, $key),
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                )) ?>"
            ><?= h(value($recipe, $key)) ?></textarea>

            <?php if (!empty($recipe[$key . '_complex'])): ?>

                <input
                    type="hidden"
                    name="<?= $key ?>_complex"
                    value="1"
                >

                <label class="inline">

                    <input
                        type="checkbox"
                        name="<?= $key ?>_allow_flatten"
                        value="1"
                        <?= !empty($recipe[$key . '_allow_flatten']) ? 'checked' : '' ?>
                    >

                    Autoriser la conversion de cette liste structurée en lignes simples si elle est modifiée (les métadonnées des sections et de leurs entrées seront perdues).

                </label>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

    <input type="hidden" name="editor_complete" value="1">

    <div class="actions">

        <button type="submit">
            Enregistrer
        </button>

        <a href="<?= h(
            value($recipe, 'id') !== ''
                ? recipeUrl(value($recipe, 'id'))
                : 'index.php'
        ) ?>">
            Annuler
        </a>

    </div>

</form>

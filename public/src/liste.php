<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
?>

<header class="page-header">
    <h1>
        <?= $uncategorized
            ? 'Sans catégorie'
            : ($category === '' ? 'Toutes les recettes' : h($category)) ?>
    </h1>
</header>

<?php if ($keywords !== []): ?>
    <?php $tags->render(); ?>
<?php endif; ?>

<form class="filters" method="get">

    <?php if ($category !== ''): ?>
        <input type="hidden" name="category" value="<?= h($category) ?>">
    <?php endif; ?>

    <?php if ($uncategorized): ?>
        <input type="hidden" name="uncategorized" value="1">
    <?php endif; ?>

    <?php if ($keyword !== ''): ?>
        <input type="hidden" name="keyword" value="<?= h($keyword) ?>">
    <?php endif; ?>

    <label>
        <span class="sr-only">Rechercher</span>

        <input
            type="search"
            name="q"
            value="<?= h($search) ?>"
            placeholder="Rechercher une recette"
        >
    </label>

    <label>
        <span class="sr-only">Trier par</span>

        <select name="sort">
            <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>
                Nom
            </option>

            <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>
                Nom (ordre inverse)
            </option>

            <option value="created" <?= $sort === 'created' ? 'selected' : '' ?>>
                Création (ancienne d’abord)
            </option>

            <option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>
                Création (récente d’abord)
            </option>

            <option value="modified" <?= $sort === 'modified' ? 'selected' : '' ?>>
                Modification (ancienne d’abord)
            </option>

            <option value="modified_desc" <?= $sort === 'modified_desc' ? 'selected' : '' ?>>
                Modification (récente d’abord)
            </option>
        </select>
    </label>

    <button type="submit">Rechercher</button>

    <?php if (
        $search !== '' ||
        $keyword !== '' ||
        $category !== '' ||
        $uncategorized
    ): ?>
        <a href="index.php">Effacer les filtres</a>
    <?php endif; ?>

</form>

<?php if ($recipes === []): ?>

    <p>Aucune recette trouvée.</p>

<?php else: ?>

    <div class="recipe-list">

        <?php foreach ($recipes as $item): ?>

            <a
                class="recipe-card"
                href="<?= h(recipeUrl($item['id'])) ?>"
            >

                <?php if (imageSource($item) !== ''): ?>

                    <img
                        src="<?= h(imageSource($item)) ?>"
                        alt=""
                    >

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

<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
?>

<aside class="sidebar">

    <a class="button create" href="?view=edit">
        ＋ Créer une recette
    </a>

    <form method="post" class="import-form">
        <input
            type="hidden"
            name="csrf"
            value="<?= h($_SESSION['recipe_csrf']) ?>"
        >

        <input type="hidden" name="action" value="import">

        <label class="sr-only" for="import-url">
            Importer une recette depuis une URL
        </label>

        <input
            id="import-url"
            type="url"
            name="url"
            required
            placeholder="Importer depuis une URL"
        >

        <button type="submit" aria-label="Importer">➜</button>
    </form>

    <nav aria-label="Navigation des recettes">

        <a
            class="<?= $view === 'list' && $category === '' && !$uncategorized ? 'active' : '' ?>"
            href="index.php"
        >
            ☷ &nbsp; Toutes les recettes
            <span><?= array_sum($categories) ?></span>
        </a>

        <a
            class="<?= $uncategorized ? 'active' : '' ?>"
            href="?uncategorized=1"
        >
            ☷ &nbsp; Sans catégorie
            <span><?= $categories[''] ?? 0 ?></span>
        </a>

        <h2>Catégories</h2>

        <?php foreach ($categories as $name => $count): ?>
            <?php
            $name = (string)$name;

            if ($name === '') {
                continue;
            }
            ?>

            <a
                class="<?= $category === $name ? 'active' : '' ?>"
                href="?category=<?= rawurlencode($name) ?>"
            >
                ▰ &nbsp; <?= h($name) ?>
                <span><?= $count ?></span>
            </a>

            <details class="rename-category">

                <summary>
                    Renommer <?= h($name) ?>
                </summary>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= h($_SESSION['recipe_csrf']) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="rename_category"
                    >

                    <input
                        type="hidden"
                        name="old_category"
                        value="<?= h($name) ?>"
                    >

                    <label>
                        Nouveau nom

                        <input
                            name="new_category"
                            value="<?= h($name) ?>"
                            maxlength="100"
                            required
                        >
                    </label>

                    <button type="submit">Renommer</button>

                </form>

            </details>

        <?php endforeach; ?>

    </nav>

</aside>

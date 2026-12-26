<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
?>

<?php if ($view === 'delete'): ?>

    <h1>Supprimer la recette</h1>

    <p>
        Supprimer définitivement « <?= h($recipe['name']) ?> » ?
    </p>

    <form method="post" class="actions">

        <input
            type="hidden"
            name="csrf"
            value="<?= h($_SESSION['recipe_csrf']) ?>"
        >

        <input type="hidden" name="action" value="delete">

        <input
            type="hidden"
            name="id"
            value="<?= h($recipe['id']) ?>"
        >

        <button class="danger">Supprimer</button>

        <a href="<?= h(recipeUrl($recipe['id'])) ?>">Annuler</a>

    </form>

<?php else: ?>

    <?php if (!$public): ?>
        <p>
            <a href="index.php">← Toutes les recettes</a>
        </p>
    <?php endif; ?>

    <div class="recipe-header">

        <?php if (imageSource($recipe) !== ''): ?>

            <img
                class="hero-image"
                src="<?= h(imageSource($recipe)) ?>"
                alt=""
            >

        <?php endif; ?>

        <div>

            <h1><?= h($recipe['name']) ?></h1>

            <?php if ($recipe['category'] !== ''): ?>
                <p><?= h($recipe['category']) ?></p>
            <?php endif; ?>

            <?php if (value($recipe, 'keywords') !== ''): ?>

                <div class="tags">

                    <?php foreach (
                        array_filter(
                            array_map(
                                'trim',
                                explode(',', value($recipe, 'keywords'))
                            )
                        ) as $tag
                    ): ?>

                        <span><?= h($tag) ?></span>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <?php if (value($recipe, 'description') !== ''): ?>

                <p class="multiline">
                    <?= h(value($recipe, 'description')) ?>
                </p>

            <?php endif; ?>

            <?php
            $source = value($recipe, 'url');

            if (
                $source !== '' &&
                filter_var($source, FILTER_VALIDATE_URL) &&
                in_array(
                    strtolower((string)parse_url($source, PHP_URL_SCHEME)),
                    ['http', 'https'],
                    true
                )
            ):
            ?>

                <p>
                    Source :

                    <a
                        href="<?= h($source) ?>"
                        rel="noopener noreferrer"
                        target="_blank"
                    >
                        <?= h($source) ?>
                    </a>
                </p>

            <?php endif; ?>

            <?php if (
                ctype_digit(value($recipe, 'servings')) &&
                (int)value($recipe, 'servings') > 0
            ): ?>

                <p>
                    <label>
                        Portions :

                        <input
                            class="servings"
                            type="number"
                            min="1"
                            max="10000"
                            data-servings="<?= h(value($recipe, 'servings')) ?>"
                            value="<?= h(value($recipe, 'servings')) ?>"
                        >
                    </label>
                </p>

            <?php endif; ?>

            <div class="times">

                <?php foreach ([
                    'prepTime' => 'Préparation',
                    'cookTime' => 'Cuisson',
                    'totalTime' => 'Total'
                ] as $key => $label): ?>

                    <?php if (value($recipe, $key) !== ''): ?>

                        <span>
                            ◷ <?= $label ?> :
                            <?= h(value($recipe, $key)) ?>

                            <?php if (
                                $key === 'cookTime' &&
                                preg_match(
                                    '/\A\d{1,4}:[0-5]\d(?::[0-5]\d)?\z/',
                                    value($recipe, $key)
                                ) === 1
                            ): ?>

                                <button
                                    type="button"
                                    class="secondary timer"
                                    data-timer="<?= h(value($recipe, $key)) ?>"
                                >
                                    Démarrer le minuteur
                                </button>

                                <span data-timer-status role="status"></span>

                            <?php endif; ?>

                        </span>

                    <?php endif; ?>

                <?php endforeach; ?>

            </div>

        </div>

    </div>

    <?php if (!$public): ?>

        <div class="actions">

            <a
                class="button"
                href="?view=edit&amp;id=<?= rawurlencode($recipe['id']) ?>"
            >
                Modifier
            </a>

            <a href="?view=delete&amp;id=<?= rawurlencode($recipe['id']) ?>">
                Supprimer
            </a>

            <button type="button" class="secondary" data-print>
                Imprimer
            </button>

        </div>

        <form method="post" class="share">

            <input
                type="hidden"
                name="csrf"
                value="<?= h($_SESSION['recipe_csrf']) ?>"
            >

            <input
                type="hidden"
                name="id"
                value="<?= h($recipe['id']) ?>"
            >

            <?php if (value($recipe, 'share') === ''): ?>

                <input type="hidden" name="action" value="share">

                <button class="secondary">
                    Créer un lien de partage
                </button>

            <?php else: ?>

                <label>
                    Lien public en lecture seule

                    <input
                        readonly
                        data-share-link
                        value="<?= h('?share=' . value($recipe, 'share')) ?>"
                    >
                </label>

                <input type="hidden" name="action" value="unshare">

                <button class="secondary">
                    Révoquer le lien
                </button>

            <?php endif; ?>

        </form>

    <?php endif; ?>

    <div class="recipe-body">

        <section>

            <h2>Ingrédients</h2>

            <ul>

                <?php foreach (recipeItems($recipe, 'ingredients') as $line): ?>

                    <li
                        class="multiline"
                        data-ingredient="<?= h($line) ?>"
                    >
                        <?= h($line) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

            <p
                class="hint"
                data-scaling-status
                role="status"
            ></p>

        </section>

        <div>

            <?php if (value($recipe, 'tools') !== ''): ?>

                <section>

                    <h2>Ustensiles</h2>

                    <ul>

                        <?php foreach (recipeItems($recipe, 'tools') as $line): ?>

                            <li class="multiline">
                                <?= h($line) ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                </section>

            <?php endif; ?>

            <section>

                <h2>Instructions</h2>

                <ol>

                    <?php foreach (recipeItems($recipe, 'instructions') as $line): ?>

                        <li class="multiline">
                            <?= h($line) ?>
                        </li>

                    <?php endforeach; ?>

                </ol>

            </section>

            <?php if (value($recipe, 'nutrition') !== ''): ?>

                <section>

                    <h2>Informations nutritionnelles</h2>

                    <p class="multiline">
                        <?= h(value($recipe, 'nutrition')) ?>
                    </p>

                </section>

            <?php endif; ?>

        </div>

    </div>

<?php endif; ?>

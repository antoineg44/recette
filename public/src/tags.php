<?php
// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

final class Tags
{
    private array $tags = [];

    public function __construct(array $recipes)
    {
        foreach ($recipes as $recipe) {
            $keywords = array_unique(
                array_filter(
                    array_map(
                        'trim',
                        explode(',', value($recipe, 'keywords'))
                    ),
                    fn(string $tag): bool => $tag !== ''
                )
            );

            foreach ($keywords as $tag) {
                $this->tags[$tag] = ($this->tags[$tag] ?? 0) + 1;
            }
        }

        ksort($this->tags, SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Retourne tous les tags avec leur nombre de recettes.
     */
    public function all(): array
    {
        return $this->tags;
    }

    /**
     * Retourne le nombre de tags différents.
     */
    public function count(): int
    {
        return count($this->tags);
    }

    /**
     * Retourne le nombre de recettes associées à un tag.
     */
    public function countFor(string $tag): int
    {
        return $this->tags[$tag] ?? 0;
    }

    /**
     * Vérifie l'existence d'un tag.
     */
    public function has(string $tag): bool
    {
        return isset($this->tags[$tag]);
    }

    /**
     * Affiche la liste des tags.
     */
    public function render(): void
    {
        if ($this->tags === []) {
            return;
        }
        ?>

        <div class="tags">

            <?php foreach ($this->tags as $tag => $count): ?>

                <a
                    href="?keyword=<?= rawurlencode($tag) ?>"
                >
                    <?= h($tag) ?>

                    <small>(<?= $count ?>)</small>
                </a>

            <?php endforeach; ?>

        </div>

        <?php
    }
}

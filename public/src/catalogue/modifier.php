<?php
require_once __DIR__ . '/../../../lib/database.php';

$pdo = databaseConnexion();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT *
    FROM produits
    WHERE id = ?
");

$stmt->execute([$id]);
$produit = $stmt->fetch();

if (!$produit) {
    exit('Produit introuvable.');
}

$categories = $pdo->query("
    SELECT id, nom
    FROM categories
    ORDER BY nom
")->fetchAll();

$stmt = $pdo->prepare("
    SELECT mois
    FROM saisonnalite
    WHERE produit_id = ?
    AND type_saison = 'disponibilite'
");

$stmt->execute([$id]);

$moisSelectionnes = array_map(
    'intval',
    array_column($stmt->fetchAll(), 'mois')
);

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $nom = trim($_POST['nom'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $categorieId = (int) ($_POST['categorie_id'] ?? 0);
    $origine = trim($_POST['origine'] ?? '');

    $moisSelectionnes = $_POST['mois'] ?? [];

    $moisSelectionnes = array_values(array_unique(array_filter(
        array_map('intval', $moisSelectionnes),
        fn($m) => $m >= 1 && $m <= 12
    )));

    if ($nom === '' || mb_strlen($nom) > 150) {
        $erreur = 'Nom invalide.';
    } elseif (!in_array($categorieId, array_column($categories, 'id'), false)) {
        $erreur = 'Catégorie invalide.';
    } elseif ($origine === '' || mb_strlen($origine) > 100) {
        $erreur = 'Origine invalide.';
    } else {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE produits
                SET
                    nom = ?,
                    description = ?,
                    categorie_id = ?,
                    origine = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $nom,
                $description ?: null,
                $categorieId,
                $origine,
                $id
            ]);

            $stmt = $pdo->prepare("
                DELETE FROM saisonnalite
                WHERE produit_id = ?
                AND type_saison = 'disponibilite'
            ");

            $stmt->execute([$id]);

            $stmt = $pdo->prepare("
                INSERT INTO saisonnalite (
                    produit_id,
                    mois,
                    type_saison,
                    mode_culture
                )
                VALUES (?, ?, 'disponibilite', 'autre')
            ");

            foreach ($moisSelectionnes as $m) {
                $stmt->execute([$id, $m]);
            }

            $pdo->commit();

            $_SESSION['flash'] = 'Produit modifié avec succès !';

            header('Location: index.php');
            exit;

        } catch (PDOException $e) {

            $pdo->rollBack();

            $erreur = $e->getCode() === '23000'
                ? 'Un produit portant ce nom existe déjà dans cette catégorie.'
                : 'Erreur pendant la modification.';
        }
    }

    $produit['nom'] = $nom;
    $produit['description'] = $description;
    $produit['categorie_id'] = $categorieId;
    $produit['origine'] = $origine;
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Modifier un produit</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="style.css">

</head>

<body>

<div class="container py-5">

    <div class="form-card mx-auto">

        <h2 class="mb-2">✏️ Modifier le produit</h2>

        <p class="text-muted mb-4">
            Modification de <?= e($produit['nom']) ?>
        </p>

        <?php if ($erreur): ?>

            <div class="alert alert-danger">
                <?= e($erreur) ?>
            </div>

        <?php endif; ?>

        <form method="POST">

            <input type="hidden" name="id" value="<?= $id ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >

            <div class="mb-3">

                <label class="form-label">Nom</label>

                <input
                    type="text"
                    name="nom"
                    class="form-control"
                    maxlength="150"
                    value="<?= e($produit['nom']) ?>"
                    required
                >

            </div>

            <div class="mb-3">

                <label class="form-label">Catégorie</label>

                <select name="categorie_id" class="form-select">

                    <?php foreach ($categories as $cat): ?>

                        <option
                            value="<?= (int) $cat['id'] ?>"
                            <?= (int) $produit['categorie_id'] === (int) $cat['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($cat['nom']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="mb-3">

                <label class="form-label">Origine</label>

                <input
                    type="text"
                    name="origine"
                    class="form-control"
                    maxlength="100"
                    value="<?= e($produit['origine']) ?>"
                    required
                >

            </div>

            <div class="mb-3">

                <label class="form-label">Description</label>

                <textarea
                    name="description"
                    class="form-control"
                    rows="3"
                ><?= e($produit['description']) ?></textarea>

            </div>

            <hr>

            <h5 class="mb-3">📅 Disponibilité</h5>

            <div class="month-grid">

                <?php foreach ($mois as $numero => $nomMois): ?>

                    <label class="month-check">

                        <input
                            type="checkbox"
                            name="mois[]"
                            value="<?= $numero ?>"
                            <?= in_array($numero, $moisSelectionnes, true)
                                ? 'checked'
                                : '' ?>
                        >

                        <span><?= e($nomMois) ?></span>

                    </label>

                <?php endforeach; ?>

            </div>

            <div class="d-flex gap-2 mt-4">

                <button class="btn btn-success flex-fill">
                    Enregistrer les modifications
                </button>

                <a href="index.php" class="btn btn-outline-secondary">
                    Annuler
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>

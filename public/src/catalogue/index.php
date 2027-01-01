<?php

require_once '/var/www/compte/config/session.php';
require_once __DIR__ . '/../../../lib/database.php';

$pdo = databaseConnexion();

// Mois sélectionné
$moisActuel = (int) date('n');

// Par défaut : tous les mois.
// 0 = toute l'année.
$filtreMois = isset($_GET['mois'])
    ? (int) $_GET['mois']
    : 0;

// Sécurisation
if ($filtreMois < 0 || $filtreMois > 12) {
    $filtreMois = 0;
}


$recherche = trim($_GET['recherche'] ?? '');

$categorie = $_GET['categorie'] ?? '';

// Statistiques
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(c.nom = 'Fruit') AS fruits,
        SUM(c.nom = 'Légume') AS legumes
    FROM produits p
    JOIN categories c ON c.id = p.categorie_id
    WHERE p.actif = 1
")->fetch();

// Nombre de produits de saison
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT p.id)
    FROM produits p
    JOIN saisonnalite s ON s.produit_id = p.id
    WHERE s.mois = ?
    AND s.type_saison = 'disponibilite'
    AND p.actif = 1
");

$stmt->execute([$moisActuel]);
$totalSaison = $stmt->fetchColumn();

// Récupération des produits
$sql = "
    SELECT
        p.id,
        p.nom,
        p.description,
        p.origine,
        c.nom AS categorie,
        GROUP_CONCAT(
            DISTINCT s.mois
            ORDER BY s.mois
        ) AS mois_disponibilite
    FROM produits p
    JOIN categories c ON c.id = p.categorie_id
    LEFT JOIN saisonnalite s
        ON s.produit_id = p.id
        AND s.type_saison = 'disponibilite'
    WHERE p.actif = 1
";

$params = [];

if ($recherche !== '') {
    $sql .= " AND p.nom LIKE ?";
    $params[] = '%' . $recherche . '%';
}

if (in_array($categorie, ['Fruit', 'Légume'], true)) {
    $sql .= " AND c.nom = ?";
    $params[] = $categorie;
}

// Filtrer uniquement si un mois précis est sélectionné.
if ($filtreMois !== 0) {
    $sql .= "
        AND EXISTS (
            SELECT 1
            FROM saisonnalite sx
            WHERE sx.produit_id = p.id
            AND sx.mois = ?
            AND sx.type_saison = 'disponibilite'
        )
    ";

    $params[] = $filtreMois;
}


$sql .= "
    GROUP BY p.id, p.nom, p.description, p.origine, c.nom
    ORDER BY c.nom, p.nom
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$produits = $stmt->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mon catalogue saisonnier</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="container-fluid px-4 py-4">

    <!-- HEADER -->

    <header class="main-header mb-4">

        <div>
            <div class="brand">
                🍎 Mon catalogue saisonnier
            </div>

            <p class="text-muted mb-0">
                Les fruits et légumes de France métropolitaine
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

    <a href="/src/index.php" class="btn btn-outline-success btn-lg">
        📖 Retour aux recettes
    </a>

    <a href="ajouter.php" class="btn btn-success btn-lg">
        + Ajouter un produit
    </a>

</div>


    </header>


    <!-- MESSAGE -->

    <?php if ($flash): ?>

        <div class="alert alert-success">
            <?= e($flash) ?>
        </div>

    <?php endif; ?>


    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-icon">🌱</div>

                <div class="stat-label">Total produits</div>

                <div class="stat-value">
                    <?= (int) $stats['total'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-icon">🍓</div>

                <div class="stat-label">Fruits</div>

                <div class="stat-value">
                    <?= (int) $stats['fruits'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-icon">🥕</div>

                <div class="stat-label">Légumes</div>

                <div class="stat-value">
                    <?= (int) $stats['legumes'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-icon">☀️</div>

                <div class="stat-label">De saison ce mois-ci</div>

                <div class="stat-value">
                    <?= (int) $totalSaison ?>
                </div>

            </div>

        </div>

    </div>


    <!-- FILTRES -->

    <div class="filter-card mb-4">

        <form method="GET" class="row g-3">

            <div class="col-md-4">

                <label class="form-label">
                    Rechercher un produit
                </label>

                <input
                    type="text"
                    name="recherche"
                    class="form-control"
                    placeholder="Ex : pomme, carotte..."
                    value="<?= e($recherche) ?>"
                >

            </div>

            <div class="col-md-3">

                <label class="form-label">
                    Catégorie
                </label>

                <select name="categorie" class="form-select">

                    <option value="">Toutes les catégories</option>

                    <option
                        value="Fruit"
                        <?= $categorie === 'Fruit' ? 'selected' : '' ?>
                    >
                        Fruits
                    </option>

                    <option
                        value="Légume"
                        <?= $categorie === 'Légume' ? 'selected' : '' ?>
                    >
                        Légumes
                    </option>

                </select>

            </div>

            <div class="col-md-3">

                <label class="form-label">
                    Disponibilité
                </label>

                <select name="mois" class="form-select">

    <option
        value="0"
        <?= $filtreMois === 0 ? 'selected' : '' ?>
    >
        Toute l'année (tous les mois)
    </option>

    <?php foreach ($mois as $numero => $nom): ?>

        <option
            value="<?= $numero ?>"
            <?= $filtreMois === $numero ? 'selected' : '' ?>
        >
            <?= e($nom) ?>
        </option>

    <?php endforeach; ?>

</select>


            </div>

            <div class="col-md-2 d-flex align-items-end">

                <button class="btn btn-success w-100">
                    Filtrer
                </button>

            </div>

        </form>

        <div class="mt-3">
            <a href="index.php" class="text-decoration-none">
                Réinitialiser les filtres
            </a>
        </div>

    </div>


    <!-- TABLEAU -->

    <div class="catalog-card">

        <div class="d-flex justify-content-between align-items-center mb-3">

            <h4 class="mb-0">
                📋 Catalogue des produits
            </h4>

            <span class="badge bg-success">
                <?= count($produits) ?> résultat(s)
            </span>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>

                    <tr>
                        <th>Produit</th>
                        <th>Catégorie</th>
                        <th>Origine</th>
                        <th>Disponibilité</th>
                        <th class="text-end">Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($produits as $produit): ?>

                    <?php

                    $moisProduit = $produit['mois_disponibilite']
                        ? array_map(
                            'intval',
                            explode(',', $produit['mois_disponibilite'])
                        )
                        : [];

                    ?>

                    <tr>

                        <td>

                            <strong>
                                <?= e($produit['nom']) ?>
                            </strong>

                            <?php if ($produit['description']): ?>

                                <div class="small text-muted">
                                    <?= e($produit['description']) ?>
                                </div>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($produit['categorie'] === 'Fruit'): ?>

                                <span class="badge badge-fruit">
                                    🍓 Fruit
                                </span>

                            <?php else: ?>

                                <span class="badge badge-legume">
                                    🥕 Légume
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= e($produit['origine']) ?>
                        </td>

                        <td>

                            <div class="month-list">

                                <?php foreach ($mois as $numero => $nom): ?>

                                    <span
                                        class="month-pill
                                        <?= in_array($numero, $moisProduit, true)
                                            ? 'active'
                                            : '' ?>"
                                        title="<?= e($nom) ?>"
                                    >
                                        <?= $numero ?>
                                    </span>

                                <?php endforeach; ?>

                            </div>

                        </td>

                        <td class="text-end">

                            <a
                                href="modifier.php?id=<?= (int) $produit['id'] ?>"
                                class="btn btn-sm btn-outline-primary"
                            >
                                ✏️ Modifier
                            </a>

                            <form
                                method="POST"
                                action="supprimer.php"
                                class="d-inline"
                                onsubmit="return confirm('Supprimer ce produit ?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(csrfToken()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int) $produit['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="btn btn-sm btn-outline-danger"
                                >
                                    🗑️
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($produits)): ?>

                    <tr>
                        <td colspan="5" class="text-center py-5">
                            Aucun produit trouvé.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>

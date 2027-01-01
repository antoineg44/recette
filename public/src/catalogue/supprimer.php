<?php
require_once __DIR__ . '/../../../lib/database.php';

$pdo = databaseConnexion();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

verifyCsrf();

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("
    DELETE FROM produits
    WHERE id = ?
");

$stmt->execute([$id]);

$_SESSION['flash'] = $stmt->rowCount()
    ? 'Produit supprimé avec succès.'
    : 'Produit introuvable.';

header('Location: index.php');
exit;

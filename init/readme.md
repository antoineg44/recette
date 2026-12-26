# Problème de génération de certificat :
sudo certbot certonly --manual --preferred-challenges dns -d invitation.partitions.ovh

Dans la zone DNS de ton domaine OVH, ajoute un enregistrement :
Champ               Valeur
Type	            TXT
Sous-domaine	    _acme-challenge.invitation
Zone text           xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

relancer ensuite le script

## Base de données des événements

Sur le serveur MySQL/MariaDB, exécuter le script avec un compte administrateur
autorisé à créer une base et une table :

```sh
sudo mysql < init/database.sql
```

Le script crée la base `invitation` et la table `evenements` sans supprimer
les données existantes. Créer un compte MySQL dédié et lui accorder uniquement
le droit `SELECT` sur `invitation.evenements` pour l'affichage. Utiliser un
compte d'administration séparé pour ajouter ou modifier les événements.

Installer la configuration hors du répertoire public, puis renseigner le DSN,
le nom du compte dédié et son mot de passe :

```sh
sudo install -d -o root -g www-data -m 0750 /etc/invitation
sudo install -o root -g www-data -m 0640 init/database.example.php /etc/invitation/database.php
sudo editor /etc/invitation/database.php
```

```sql

CREATE USER 'recette'@'localhost'
IDENTIFIED BY 'MotDePasseSolide';

GRANT SELECT, UPDATE, INSERT, DELETE ON recette.* TO 'recette'@'localhost';
```

PHP doit disposer de l'extension PDO MySQL. Le serveur web doit pouvoir lire
la configuration ; ne pas déposer de mot de passe dans le dépôt Git.
La liste affiche tous les événements, triés par date puis par heure. Elle est
vide tant qu'aucun événement n'a été ajouté à la table.

PDOException: SQLSTATE[HY000] [1045] Access denied for user 'invitation'@'localhost' (using password: YES)

# Stockage des recettes

L'application stocke les recettes dans `/var/www/recette/public/src/data`.
Ce chemin est calculé à partir de `public/src/storage.php` et suit donc le
projet s'il est déplacé. Le dossier doit être accessible en écriture à
`www-data`. Il contient les recettes et ne doit pas être supprimé lors d'un
déploiement.

Pour corriger une installation existante sans effacer les données :

```sh
sudo install -d -o www-data -g recette -m 0750 /var/www/recette/public/src/data
sudo chown -R www-data:recette /var/www/recette/public/src/data
sudo find /var/www/recette/public/src/data -type d -exec chmod 0750 {} +
sudo find /var/www/recette/public/src/data -type f -exec chmod 0640 {} +
```

Le fichier Apache de ce dépôt interdit l'accès HTTP direct à ce dossier.
Pour appliquer sa nouvelle configuration à une installation existante :

```sh
sudo install -o root -g root -m 0644 init/recette.partitions.ovh-le-ssl.conf /etc/apache2/sites-available/recette.partitions.ovh-le-ssl.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Si l'erreur persiste, consulter
`/var/log/apache2/recette.partitions.ovh-error.log` pour connaître sa cause.

# Pour modifier tes CRON :

```sh
sudo crontab -e
```

00 5 * * * /usr/bin/php /var/www/recette/maintenance/sauvegarde_db.php
30 5 * * * /usr/bin/php /var/www/recette/maintenance/sauvegarde_data.php

# Pour les afficher :

```sh
sudo crontab -l
```

# Pour consulter les exécutions :

```sh
sudo grep CRON /var/log/syslog | grep sauvegarde
```


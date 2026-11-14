# Dukani — sauvegarde et restauration

Pour la personne qui héberge une installation de Dukani. Une boutique confie à cette installation son stock, ses ventes
et sa caisse : **une sauvegarde chaque nuit, copiée hors du serveur, et une restauration essayée** sont la condition pour
ne pas tout perdre le jour où le disque, l'hébergeur ou une fausse manœuvre lâche.

Deux choses à ne pas confondre :

| | Sauvegarde complète du serveur | « Télécharger mes données » |
|---|---|---|
| Qui | l'hébergeur (vous) | le propriétaire d'une boutique |
| Où | `php scripts/sauvegarder.php` | Paramètres › Sauvegarde |
| Contenu | toute la base (toutes les boutiques) + les fichiers déposés | les données d'une seule boutique, en JSON, sans mots de passe ni fichiers |
| Sert à | remettre l'installation en marche | emporter ou archiver ses données (portabilité) |

Ce guide traite de la première.

## 1. Ce que fait `scripts/sauvegarder.php`

```
php scripts/sauvegarder.php [--dossier=CHEMIN] [--garder=N] [--sans-fichiers] [--php] [--silencieux]
```

Chaque exécution produit, dans le dossier des sauvegardes, deux fichiers portant le même horodatage :

- `<base>_AAAAMMJJ-HHMMSS.sql.gz` — toute la base de données, compressée ;
- `<base>_AAAAMMJJ-HHMMSS_fichiers.tar.gz` — les fichiers déposés (photos d'articles, factures, reçus, preuves de remise).
  Absent tant qu'aucun fichier n'a été déposé, ou avec `--sans-fichiers`.

Puis il applique la **rotation** : les 14 sauvegardes les plus récentes sont gardées, les plus anciennes supprimées
(`--garder=N` ou réglage `sauvegardes_a_garder` ; `--garder=0` garde tout). Seuls les fichiers de sauvegarde de cette
base sont concernés : rien d'autre n'est jamais supprimé du dossier.

Ce qu'il faut savoir :

- **Dossier** : réglage `dossier_sauvegardes`. Par défaut `sauvegardes/` à côté du dossier des fichiers déposés — en local,
  `sauvegardes/` à la racine du projet (interdit au web par le `.htaccess`, ignoré par Git). Le script y pose aussi un
  `.htaccess` qui en ferme l'accès. En production, indiquez de préférence un dossier **hors du site**.
- **Méthode** : `mysqldump` quand il est disponible (instantané cohérent `--single-transaction`, sans bloquer
  l'application, jeu de caractères utf8mb4). Le mot de passe de la base lui est passé par un fichier d'options temporaire :
  il n'apparaît pas dans la liste des processus. Sans `mysqldump` (ou si l'hébergeur interdit `proc_open`), le script
  bascule seul sur un **export en PHP pur**, cohérent lui aussi. `--php` force ce mode. Chemins de `mysqldump` et `mysql` :
  recherche automatique (PATH, XAMPP, `/usr/bin`), ou réglages `mysqldump` et `mysql` de la configuration.
- **Formats ordinaires** : même sans Dukani, `gunzip < fichier.sql.gz | mysql base` et `tar -xzf fichier.tar.gz` suffisent.
  La sauvegarde ne contient ni `CREATE DATABASE` ni `USE` : elle se restaure dans une base du nom de votre choix.
- **Vérification intégrée** : la dernière ligne du `.sql.gz` porte le nombre de lignes de chaque table au moment de
  l'export ; `restaurer.php` le compare à ce qu'il retrouve.
- **Code de sortie** : 0 si la sauvegarde est complète, 1 sinon (message sur la sortie d'erreur). Aucun fichier incomplet
  n'est laissé dans le dossier.
- **Contenu sensible** : la sauvegarde contient les coordonnées des clients et les empreintes des mots de passe. Traitez-la
  comme la base elle-même.

## 2. Planifier la sauvegarde chaque nuit

Choisissez une heure creuse (la boutique fermée) et lancez une fois la commande à la main pour vérifier qu'elle aboutit.

### Windows (XAMPP) — Planificateur de tâches

1. Ouvrez **Planificateur de tâches** › *Créer une tâche de base…* › nom « Sauvegarde Dukani », déclencheur *Tous les jours*, 23:30.
2. Action *Démarrer un programme* :
   - Programme : `C:\xampp\php\php.exe`
   - Arguments : `scripts\sauvegarder.php --silencieux`
   - Commencer dans : `C:\xampp\htdocs\boutiques`
3. Dans les propriétés de la tâche : cochez *Exécuter même si l'utilisateur n'est pas connecté* et, dans *Paramètres*,
   *Exécuter la tâche dès que possible si un démarrage planifié est manqué* (ordinateur éteint la nuit).

La même chose en une commande (invite de commandes ouverte en tant qu'administrateur) :

```
schtasks /Create /TN "Sauvegarde Dukani" /SC DAILY /ST 23:30 /TR "cmd /c cd /d C:\xampp\htdocs\boutiques && C:\xampp\php\php.exe scripts\sauvegarder.php --silencieux >> sauvegardes\journal.log 2>&1"
```

MySQL doit tourner à cette heure-là (dans XAMPP, installez MySQL et Apache en service pour qu'ils démarrent avec Windows).

### Linux — cron

```
crontab -e
30 23 * * * cd /var/www/dukani && /usr/bin/php scripts/sauvegarder.php --silencieux >> /var/log/dukani-sauvegarde.log 2>&1
```

Cron envoie un courriel quand la commande écrit sur la sortie d'erreur : avec `--silencieux`, seul un échec en produit.

### Hostinger (hébergement mutualisé) — hPanel › Avancé › Tâches Cron

La commande `crontab` n'existe pas en SSH : la tâche se crée dans hPanel. Type *PHP*, ou *Personnalisé* avec :

```
/usr/bin/php /home/uXXXXXXXXX/domains/votre-domaine.com/public_html/scripts/sauvegarder.php --silencieux
```

Fréquence : une fois par jour (`30 23 * * *`). Le chemin exact de votre dossier est affiché par `pwd` en SSH. Réglez dans
`dukani.config.php` un dossier hors de `public_html` :

```php
'dossier_sauvegardes' => '/home/uXXXXXXXXX/domains/votre-domaine.com/dukani_sauvegardes',
```

Si `mysqldump` n'est pas autorisé sur votre offre, le script utilise l'export PHP sans que vous ayez rien à changer.

## 3. Copier les sauvegardes hors du serveur

Une sauvegarde rangée sur le même disque que la base disparaît avec lui (panne, vol, compte d'hébergement fermé,
rançongiciel). **Au moins une copie doit vivre ailleurs**, idéalement deux :

- Serveur en ligne : téléchargez le dossier des sauvegardes sur un ordinateur de la boutique (FTP/SFTP, gestionnaire de
  fichiers de l'hébergeur) ou synchronisez-le vers un stockage distant (`rclone`, `rsync` vers une autre machine).
- Ordinateur de la boutique (XAMPP) : copiez le dossier sur un disque externe ou une clé USB **qui ne reste pas branché**,
  et gardez-en un exemplaire hors du magasin.
- Chiffrez les copies qui quittent vos locaux (disque chiffré, archive protégée par mot de passe).

Rythme conseillé : sauvegarde **chaque nuit**, copie hors du serveur **au moins chaque semaine** (chaque jour si la boutique
vend beaucoup), 14 jours gardés sur place, une copie mensuelle gardée un an. Avant toute mise à jour de Dukani : une
sauvegarde à la main.

## 4. Restaurer

```
php scripts/restaurer.php <fichier.sql.gz> [--base=NOM] [--oui] [--fichiers=DOSSIER] [--php]
```

- Sans `--base`, la destination est la base de la configuration : **ses tables sont remplacées** par celles de la
  sauvegarde. Le script l'annonce et demande de **retaper le nom de la base** ; `--oui` supprime cette question
  (automatisation). Tout ce qui a été saisi après la sauvegarde est perdu : notez-le avant.
- `--base=NOM` restaure ailleurs (base créée au besoin ; sur un hébergement mutualisé, créez-la d'abord dans le panneau).
- `--fichiers=DOSSIER` extrait aussi l'archive `…_fichiers.tar.gz` de la même sauvegarde dans ce dossier (le dossier des
  fichiers déposés : `fichiers/` en local, `dukani_fichiers` à côté de `public_html` sur un hébergement mutualisé).
  Seuls les fichiers que l'application dépose elle-même sont extraits (`b<boutique>/<32 caractères hexadécimaux>.jpg|png|webp|pdf`
  et le `.htaccess` de la racine) : toute autre entrée de l'archive est ignorée, et le script en donne le nombre.
- `--php` restaure sans le client `mysql` (choisi automatiquement quand il est introuvable). Ce mode relit les sauvegardes
  produites par `sauvegarder.php`.

À la fin, le script affiche pour chaque table le nombre de lignes **attendu** (inscrit dans la sauvegarde) et **restauré**,
puis `CONFORME` ou la liste des écarts. Code de sortie 0 seulement si tout est conforme.

### Remise en marche après une panne

1. Installez Dukani sur le nouveau serveur (`docs/INSTALLATION.md`) : code, configuration, base vide.
2. `php scripts/restaurer.php <la dernière sauvegarde>.sql.gz --fichiers=<dossier des fichiers>` et confirmez.
3. `php scripts/installer.php` (applique les mises à niveau du schéma si le code est plus récent que la sauvegarde).
4. Connectez-vous et vérifiez (§ 5).

## 5. Essayer la restauration (à faire, pas seulement à lire)

Une sauvegarde qu'on n'a jamais restaurée n'est qu'un espoir. **Une fois par mois**, restaurez la dernière sauvegarde
dans une base d'essai — jamais dans la base en service :

```
php scripts/sauvegarder.php
php scripts/restaurer.php sauvegardes/<base>_<horodatage>.sql.gz --base=dukani_restauration --oui
```

Le résultat doit être `CONFORME`. Pour aller au bout, ouvrez l'application sur cette copie : en local, mettez
provisoirement `'db' => ['nom' => 'dukani_restauration']` dans `config/config.local.php`, connectez-vous, contrôlez le stock
d'un article, le solde d'une caisse, la dernière vente, l'ouverture d'une photo ; puis remettez la configuration et
supprimez la base d'essai (`DROP DATABASE dukani_restauration;`).

Sur une installation en activité, de petites différences avec la base en service sont normales : la base continue de
vivre après l'instant de la sauvegarde (connexions inscrites au journal, nouvelles ventes).

### Essai réalisé pendant le développement (14 novembre 2026, Windows 10, XAMPP, MariaDB 10.4, PHP 8.2)

- `php scripts/sauvegarder.php` sur la base de développement partagée `dukani` : 36 tables, 62 lignes, méthode mysqldump.
- `php scripts/restaurer.php … --base=dukani_restauration --oui` : 36 tables, 62 lignes, **CONFORME** (client mysql).
- Comparaison table par table avec `dukani` trente secondes plus tard : identiques, sauf `journal` (51 contre 43 lignes) —
  les connexions des autres développeurs entre-temps.
- Même essai avec `--php` des deux côtés : 36 tables, 70 lignes, **CONFORME**. Base d'essai supprimée ensuite.
- Un quart d'heure plus tard, avec des fichiers déposés (7 fichiers, dont 2 d'essai) et `--garder=1` : 36 tables,
  445 lignes, archive `…_fichiers.tar.gz` produite ; un second passage a supprimé la sauvegarde précédente (rotation) ;
  `restaurer.php … --base=dukani_restauration --oui --fichiers=<dossier d'essai>` : **CONFORME**, 7 fichiers extraits,
  photo d'essai identique à l'originale octet pour octet. Base d'essai supprimée ensuite.
- Tests automatisés (`php tests/lancer.php parametres`, base jetable) : sauvegarde puis restauration par trois
  combinaisons (mysqldump → mysql, PHP → PHP, mysqldump → PHP), **contenu identique table par table** (sommes de
  contrôle), accents, apostrophes, retours à la ligne et émojis compris ; rotation ; archive des fichiers aller-retour
  (relue aussi par la commande `tar` du système) ; refus d'une archive piégée ou endommagée.

Non essayé : une base de plusieurs centaines de milliers de lignes ou des gigaoctets de photos (durée, mémoire), un
hébergement mutualisé réel (Hostinger : tâche Cron, `proc_open` interdit), Linux, une restauration vers un serveur
MySQL 8, la tâche planifiée Windows elle-même (la commande qu'elle lance a été exécutée à la main), l'ouverture de
l'application sur la base restaurée (seuls les nombres de lignes et, dans les tests, les sommes de contrôle ont été comparés).

## 6. En cas de problème

| Message | Cause probable, remède |
|---|---|
| `mysqldump a échoué (code 2) : … Access denied` | identifiants de la base erronés dans la configuration, ou droit `SELECT`/`LOCK TABLES` manquant. Essayez `--php`. |
| `Impossible de créer le dossier des sauvegardes` | le compte qui lance PHP ne peut pas écrire là : créez le dossier, donnez-lui les droits, ou changez `dossier_sauvegardes`. |
| `L'extension PHP zlib est nécessaire` | activez `zlib` dans `php.ini` (présente par défaut sur XAMPP et la plupart des hébergeurs). |
| `Fichier de sauvegarde tronqué` (restauration PHP) | copie interrompue : reprenez le fichier depuis la source, comparez les tailles. |
| `ÉCART(S)` à la restauration | la base de destination contenait d'autres tables, ou la sauvegarde ne vient pas de `sauvegarder.php`. Restaurez dans une base vide pour trancher. |
| La tâche planifiée ne produit rien | lancez la même commande à la main avec le même compte ; vérifiez le dossier « Commencer dans » (Windows) ou le chemin complet de `php` (cron). |

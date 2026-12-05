# Dukani — installation et mises à jour

Dukani s'installe comme un site PHP classique : un dossier de fichiers, une base MariaDB, un fichier de configuration.
Aucune dépendance à télécharger (ni Composer, ni npm), aucun service externe.

## 1. Prérequis

| | Version | Remarques |
|---|---|---|
| PHP | 8.2 ou plus récent | extensions `pdo_mysql`, `mbstring`, `fileinfo`, `zlib` (sauvegardes) ; `curl` pour les tests seulement |
| MariaDB | 10.4 ou plus récent | le schéma utilise `ADD COLUMN IF NOT EXISTS` et des contraintes `CHECK` ; MySQL 8 n'a pas été essayé |
| Apache | 2.4 | `mod_rewrite` actif et `AllowOverride All` : le `.htaccess` ferme l'accès web à tout sauf `index.php`, `sw.js`, `manifest.webmanifest` et `assets/`, et sert les adresses propres (`/boutiques/ventes`) par `index.php` |
| PHP en ligne de commande | même version | pour `scripts/installer.php`, les sauvegardes et les tests |

Nginx n'est pas pris en charge tel quel : les interdictions du `.htaccess` devraient y être réécrites à la main.

## 2. Installation locale (Windows, XAMPP)

1. Installez [XAMPP](https://www.apachefriends.org) (PHP 8.2), démarrez **Apache** et **MySQL** dans son panneau.
2. Copiez le projet dans `C:\xampp\htdocs\boutiques`.
3. Dans une invite de commandes :
   ```
   cd C:\xampp\htdocs\boutiques
   C:\xampp\php\php.exe scripts\installer.php --demo
   ```
   La base `dukani` est créée avec son schéma, ainsi qu'une **boutique de démonstration** (données fictives) et un compte par
   rôle. Les numéros et le mot de passe, tirés au hasard, sont écrits dans `config/comptes_demo.local.txt` (non versionné).
4. Ouvrez http://localhost/boutiques/ et connectez-vous avec l'un de ces comptes, ou créez votre propre boutique par
   « Créer ma boutique ».

Réglages du poste : copiez `config/config.local.exemple.php` en `config/config.local.php` (non versionné) et gardez-y
seulement ce qui diffère de `config/config.php` — en local, typiquement :

```php
<?php
return [
    'url_site' => '',
    'debug' => true,          // affiche les erreurs PHP : sur un poste de développement uniquement
];
```

Sans `--demo`, l'installateur ne crée que le schéma : la première boutique se crée alors sur la page « Créer ma boutique ».
`php scripts/installer.php --reinitialiser` **supprime la base** avant de la recréer : réservé au développement.

Linux ou macOS : même procédure avec Apache, PHP et MariaDB du système ; le dossier du projet doit être servi par un hôte
virtuel dont `AllowOverride` vaut `All`.

## 3. Mise en ligne

### 3.1 Hébergement mutualisé (type Hostinger)

1. **Code** : hPanel › Avancé › Git — connectez le dépôt, branche `main`, dossier `public_html` (vide au départ). À défaut,
   envoyez les fichiers par le gestionnaire de fichiers ou SFTP. N'envoyez jamais `config/config.local.php` ni
   `config/*.local.txt`.
2. **Base** : hPanel › Bases de données — créez une base MySQL/MariaDB et son utilisateur (l'hébergeur préfixe les noms,
   par exemple `u123456789_dukani`).
3. **Configuration** : créez `dukani.config.php` **à côté de** `public_html` (pas dedans), sur le modèle de
   `config/config.local.exemple.php`. Placé là, il est hors de portée du web et n'est pas écrasé par un déploiement :
   ```php
   <?php
   return [
       'url_site' => 'https://boutique.exemple.com',
       'debug' => false,
       'inscriptions_ouvertes' => true,
       'contact_email' => 'contact@exemple.com',
       'dossier_sauvegardes' => '/home/u123456789/domains/exemple.com/dukani_sauvegardes',
       'db' => ['hote' => 'localhost', 'nom' => 'u123456789_dukani', 'utilisateur' => 'u123456789_dukani', 'mot_de_passe' => '…'],
   ];
   ```
4. **Schéma** : en SSH (hPanel › Avancé › Accès SSH), dans `public_html` : `php scripts/installer.php` (sans `--demo`).
5. **HTTPS** : hPanel › Sécurité › SSL — activez le certificat et l'option « Forcer HTTPS », puis ouvrez
   `https://boutique.exemple.com`.
6. **Sauvegarde nocturne** : hPanel › Avancé › Tâches Cron — voir `docs/SAUVEGARDE.md`. Ne mettez pas en service sans elle.
7. **Fichiers déposés** : rien à faire. Photos et justificatifs sont rangés dans `dukani_fichiers`, créé à côté de
   `public_html` au premier dépôt (hors du web).

### 3.2 Serveur dédié ou VPS (Linux)

Même principe : le projet dans un dossier servi par Apache (`AllowOverride All`, `mod_rewrite`, `mod_headers`), un
`config/config.local.php` (ou `dukani.config.php` dans le dossier parent), `php scripts/installer.php`, un certificat
(Let's Encrypt), une redirection de `http` vers `https` dans l'hôte virtuel, la tâche `cron` de sauvegarde. Donnez au
compte d'Apache le droit d'écrire dans le dossier des fichiers déposés (`fichiers/`, ou `dossier_fichiers`) et à celui qui
lance la sauvegarde le droit d'écrire dans le dossier des sauvegardes — et rien d'autre.

### 3.3 Vérifier après la mise en ligne

Ces adresses doivent répondre **403** (accès refusé) ; si l'une affiche son contenu, le `.htaccess` n'est pas lu
(`AllowOverride`) et l'installation n'est pas sûre :

```
https://boutique.exemple.com/config/config.php
https://boutique.exemple.com/sql/schema.sql
https://boutique.exemple.com/sauvegardes/
https://boutique.exemple.com/tests/http.php
https://boutique.exemple.com/CLAUDE.md
```

Vérifiez aussi que la page de connexion s'ouvre, que `debug` vaut `false` (aucun message d'erreur PHP à l'écran) et
complétez la page « Confidentialité » (`views/confidentialite.php`, passages « À PRÉCISER PAR L'HÉBERGEUR »).

## 4. HTTPS obligatoire en production

Sans HTTPS, les mots de passe et le cookie de session circulent en clair sur le réseau, et plusieurs fonctions ne
marchent pas : l'installation sur l'écran d'accueil du téléphone (PWA), le service worker (page « hors connexion »),
l'appareil photo et la position. En HTTPS, Dukani marque son cookie de session `Secure` et envoie l'en-tête
`Strict-Transport-Security`. La redirection de `http` vers `https` se règle chez l'hébergeur (« Forcer HTTPS ») ou dans
l'hôte virtuel. Seule exception : `http://localhost` pour le développement, ou une installation sur le réseau fermé de
la boutique.

## 5. Envoi de fichiers : réglages PHP

Une photo ou un justificatif pèse jusqu'à 8 Mo (`depot_taille_max` dans la configuration), et un formulaire peut en
porter plusieurs. Dans `php.ini` (XAMPP : `C:\xampp\php\php.ini` ; Hostinger : hPanel › Avancé › Configuration PHP) :

```
file_uploads = On
upload_max_filesize = 10M     ; au moins depot_taille_max
post_max_size = 50M           ; plusieurs fichiers dans un même envoi
max_file_uploads = 20
```

Redémarrez Apache après la modification. Un fichier trop lourd pour PHP est refusé avec le message « Ce fichier est trop
lourd ». Pour abaisser la limite de Dukani : `'depot_taille_max' => 4 * 1024 * 1024` dans la configuration.

## 6. L'administrateur de la plateforme

Sur une installation qui accueille plusieurs boutiques, un compte particulier voit la **liste des boutiques** (nom,
contact, activité) et peut suspendre ou rétablir l'accès de l'une d'elles. Il n'appartient à aucune boutique et n'a
accès aux données de gestion d'aucune. Il se crée en ligne de commande, jamais depuis le site :

```
php scripts/creer_admin.php "Nom complet" 0970000000 "mot de passe d'au moins 10 caractères" [e-mail]
```

Le numéro ne doit pas être celui d'un compte de boutique. Relancer la commande avec le même numéro change le nom et le
mot de passe. Ce compte se connecte par la page de connexion habituelle et arrive sur « Plateforme ».

La rubrique **Visites** lui montre la fréquentation de la plateforme : visiteurs du site public, comptes et boutiques
actifs, pages vues, sites d'où viennent les visiteurs, appareils, boutiques les plus actives, par période, avec export
CSV. La mesure est faite par Dukani lui-même, sans cookie ni outil extérieur : aucune adresse IP ni signature de
navigateur n'est enregistrée (voir `models/Visite.php` et la page « Confidentialité »). Les chiffres sont gardés
`visites_conservation_jours` jours (730 par défaut, réglage de `config/config.php`). Les visites ne sont comptées qu'à
partir de la mise à jour du schéma (`php scripts/installer.php`).

## 7. Installation réservée à une seule boutique

1. Installez, puis créez la boutique et son propriétaire par « Créer ma boutique ».
2. Fermez les inscriptions dans la configuration : `'inscriptions_ouvertes' => false`.

La page « Créer ma boutique » disparaît alors (liens compris) ; les autres personnes reçoivent leur compte du
propriétaire, dans Paramètres › Utilisateurs.

## 8. Mises à jour

```
php scripts/sauvegarder.php        # toujours avant
git pull                           # ou redéploiement depuis le panneau de l'hébergeur
php scripts/installer.php          # applique les mises à niveau du schéma
```

`installer.php` est rejouable sans perte : il ne fait que créer ce qui manque (`CREATE TABLE IF NOT EXISTS`, puis les
`ALTER TABLE … ADD COLUMN IF NOT EXISTS` de la fin de `sql/schema.sql`). Le relancer sur une base à jour ne change rien.
Après une mise à jour, les téléphones et postes reçoivent seuls les nouveaux fichiers de l'interface (chaque ressource
porte sa date de modification dans son adresse). En cas de problème : restaurez la sauvegarde (`docs/SAUVEGARDE.md`) et
revenez à la version précédente du code.

### 8.1 Déploiement automatique à chaque push (Hostinger)

Quand le dépôt est relié au site par hPanel › Avancé › Git (point 1 de la section 3.1), l'hébergeur peut faire le
`git pull` tout seul à chaque push sur GitHub :

1. Dans hPanel › Avancé › Git, sur la ligne du dépôt, ouvrez **Déploiement automatique** et copiez l'adresse proposée
   (`https://webhooks.hostinger.com/deploy/…`). Gardez-la pour vous : quiconque la connaît peut déclencher un pull.
2. Sur GitHub, dans le dépôt : Settings › Webhooks › Add webhook. *Payload URL* : l'adresse copiée ; *Content type* :
   `application/json` ; événement : *Just the push event* ; cochez *Active*.
3. Vérifiez : GitHub envoie aussitôt un *ping*, qui doit apparaître dans *Recent Deliveries* avec le code 200. Après le
   push suivant, la livraison `push` doit elle aussi répondre 200 et hPanel › Git afficher le nouveau commit.

Ce que fait ce déploiement, et ce qu'il ne fait pas :

- Il récupère la branche configurée dans hPanel (`main`), quelle que soit la branche poussée. **Un push sur `main` part
  donc en production aussitôt** : lancez `php tests/lancer.php` avant de pousser.
- Les fichiers que le dépôt ne suit pas sont conservés (`config/config.local.php`, `dukani.config.php`, fichiers déposés,
  sauvegardes). Une modification faite à la main sur le serveur à un fichier suivi est en revanche écrasée.
- Il ne sauvegarde pas la base et ne lance pas `installer.php`. Quand une mise à jour touche `sql/schema.sql`, faites une
  sauvegarde avant de pousser, puis lancez `php scripts/installer.php` sur le serveur (en SSH, ou par une tâche Cron
  ponctuelle à supprimer ensuite) : sans cela, le nouveau code tourne sur l'ancien schéma.

## 9. Tous les réglages (`config/config.php`)

| Clé | Rôle | Défaut |
|---|---|---|
| `url_site` | adresse publique (origine seule, sans `/` final) ; vide en local | `''` |
| `debug` | affiche les erreurs PHP (développement uniquement) | `false` |
| `fuseau` | fuseau horaire de l'application et de la base | `Africa/Lubumbashi` |
| `inscriptions_ouvertes` | page « Créer ma boutique » ouverte | `true` |
| `contact_email`, `contact_whatsapp` | contact affiché sur les pages publiques | vides |
| `depot_source` | adresse du dépôt du code (liens « Code source » ; vide = masqués) | `https://github.com/IntegerKABI/dukani` |
| `dossier_fichiers` | dossier des fichiers déposés, hors du web | `fichiers/`, ou `dukani_fichiers` à côté de `public_html` |
| `depot_taille_max` | taille maximale d'un fichier déposé (octets) | 8 Mo |
| `dossier_sauvegardes` | dossier des sauvegardes | `sauvegardes/` à côté du dossier des fichiers |
| `sauvegardes_a_garder` | nombre de sauvegardes conservées | 14 |
| `mysqldump`, `mysql` | chemins des programmes de sauvegarde et de restauration | recherche automatique |
| `db` | `hote`, `nom`, `utilisateur`, `mot_de_passe` de la base | `localhost`, `dukani`, `root`, vide |

Aucun secret ne va dans `config/config.php` (versionné) : mots de passe et adresses propres au serveur vont dans
`config/config.local.php` ou `dukani.config.php`.

## 10. Tests

```
php tests/lancer.php               # tous les tests, chacun sur sa base jetable dukani_test_<module>
php tests/lancer.php parametres    # un seul module
php tests/http.php vendeur "page=ventes"   # ouvre une page comme un compte de démonstration
```

Le compte MariaDB de la configuration doit pouvoir créer et supprimer des bases `dukani_test_…` (c'est le cas de `root`
sous XAMPP). Certains tests ouvrent aussi le site par HTTP (http://localhost/boutiques/, comptes de démonstration) : sans
serveur local, ils s'annoncent « non exécutés ». Ne lancez pas les tests sur un serveur de production.

**État de cette procédure** : l'installation locale sous XAMPP et les tests ont été exécutés pendant le développement.
La mise en ligne sur un hébergement mutualisé (§ 3.1) et sur un VPS (§ 3.2) est décrite d'après le fonctionnement du code
et la procédure éprouvée d'un projet de même architecture ; elle n'a pas encore été déroulée pour Dukani.

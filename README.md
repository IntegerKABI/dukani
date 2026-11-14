# Dukani

**Votre boutique, bien tenue.** Dukani est un logiciel libre de gestion de boutique — pensé pour une boutique de vêtements
qui vend au comptoir et en livraison, en République démocratique du Congo : stock par taille et par couleur, achats reçus
en plusieurs fois, ventes et acomptes, livraisons et reversements, caisse, dépenses, agents et rapports, **en dollars
comme en francs congolais**, depuis un simple téléphone.

Une même installation accueille **plusieurs boutiques**, chacune isolée des autres (SaaS), ou une seule.
Cahier des charges d'origine : [docs/CAHIER_DES_CHARGES.md](docs/CAHIER_DES_CHARGES.md).

## Fonctions

Périmètre de la première version ; l'avancement réel de chaque partie est donné plus bas, dans « État réel ».

- **Articles et variantes** : référence, catégorie, photos, une variante par taille et couleur avec son stock, son prix,
  son seuil d'alerte et son code-barres. Recherche par nom, référence ou code-barres.
- **Approvisionnements** : achats en USD ou CDF, frais de transport, manutention et douane répartis sur les articles,
  réceptions partielles — seul ce qui est reçu et contrôlé entre en stock.
- **Stock** : physique, réservé, disponible ; chaque mouvement daté, motivé, signé et relié à son opération ; inventaires
  validés par une personne autorisée ; coût de revient au coût moyen pondéré.
- **Ventes et paiements** : comptoir, téléphone, WhatsApp ; remises plafonnées ; acomptes et reste à payer ; espèces, mobile
  money, virement (saisie manuelle) ; reçu imprimable et en PDF ; annulations, retours et remboursements selon les rôles.
  Statuts de commande, de paiement et de livraison indépendants.
- **Livraisons** : affectation à un livreur, statuts horodatés, preuve de remise, encaissement par le livreur suivi à part
  de son reversement à la caisse.
- **Caisse et dépenses** : caisses, mobile money et banque par devise ; clôture quotidienne (théorique, compté, écart) ;
  apports et retraits du propriétaire à part ; dépenses classées avec justificatif.
- **Agents** : rémunérations par période, primes, commissions, avances imputées sans double décaissement.
- **Rapports** : ventes et encaissements, marge, résultat estimé, trésorerie, créances et dettes, livreurs ; exports CSV, PDF.
- **Comptes et rôles** : propriétaire, gérant, vendeur, magasinier, livreur — cumulables, vérifiés côté serveur ; journal
  des modifications sensibles ; chaque boutique télécharge ses propres données.
- **Partout** : interface en français, d'abord pensée pour le téléphone (installable sur l'écran d'accueil), enveloppe
  Windows (.exe), brouillons gardés sur l'appareil pendant une coupure d'Internet, aucune écriture en double après un
  double clic ou une nouvelle tentative réseau.

## Pile technique

PHP 8.2+ (MVC maison, **aucune dépendance** : ni framework, ni Composer, ni npm), MariaDB 10.4+, Apache. Interface en HTML,
CSS et JavaScript sans bibliothèque ni ressource externe, sous politique de sécurité de contenu stricte. Générateur de PDF
maison. Enveloppe Windows : Electron, cantonné au dossier `bureau/` et nécessaire seulement pour fabriquer l'installateur.

## Installation rapide (local, XAMPP)

```
cd C:\xampp\htdocs\boutiques
php scripts/installer.php --demo
```

Puis ouvrez http://localhost/boutiques/. L'option `--demo` crée une **boutique de démonstration** (données fictives) avec un
compte par rôle ; leurs numéros et leur mot de passe, tirés au hasard, sont écrits dans `config/comptes_demo.local.txt`
(non versionné). Sans `--demo`, créez votre boutique par « Créer ma boutique ».

Détails, prérequis et réglages : [docs/INSTALLATION.md](docs/INSTALLATION.md).

## Mise en ligne

Sur un hébergement mutualisé (type Hostinger), en résumé :

1. déployez le code dans `public_html` (Git ou SFTP) ;
2. créez la base et son utilisateur dans le panneau ;
3. créez `dukani.config.php` **à côté de** `public_html` (modèle : `config/config.local.exemple.php`) avec `url_site` et les
   accès de la base — hors du web, jamais écrasé par un déploiement ;
4. en SSH : `php scripts/installer.php` ;
5. activez le **SSL** et forcez HTTPS (obligatoire en production) ;
6. créez la tâche **Cron** de sauvegarde nocturne : `php scripts/sauvegarder.php --silencieux`, et copiez les sauvegardes
   hors du serveur.

Mises à jour : `php scripts/sauvegarder.php`, `git pull`, `php scripts/installer.php` (rejouable sans perte).

Procédures complètes : [docs/INSTALLATION.md](docs/INSTALLATION.md) · [docs/SAUVEGARDE.md](docs/SAUVEGARDE.md).

## Documentation

| Document | Pour qui |
|---|---|
| [docs/GUIDE_UTILISATEUR.md](docs/GUIDE_UTILISATEUR.md) | les personnes de la boutique, rôle par rôle |
| [docs/INSTALLATION.md](docs/INSTALLATION.md) | qui installe, met en ligne ou met à jour |
| [docs/SAUVEGARDE.md](docs/SAUVEGARDE.md) | qui héberge : sauvegarde, copie hors du serveur, restauration, vérification |
| [docs/BUREAU_WINDOWS.md](docs/BUREAU_WINDOWS.md) | fabriquer et installer l'application Windows |
| [docs/DESIGN.md](docs/DESIGN.md) | qui écrit une vue : tous les composants de l'interface |
| [CLAUDE.md](CLAUDE.md) | qui écrit du code : architecture, conventions, règles de gestion, contrats entre modules |
| [CONTRIBUTING.md](CONTRIBUTING.md) | qui veut contribuer |

## Tests

```
php tests/lancer.php               # tous les modules, chacun sur une base jetable dukani_test_<module>
php tests/lancer.php ventes        # un seul
php tests/http.php vendeur "page=ventes"   # ouvre une page comme un compte de démonstration
```

Sans dépendance : `tests/outils.php` fournit les quelques fonctions utiles. Chaque module teste au minimum sa règle
principale, le rejeu (idempotence), le refus pour un rôle non autorisé et l'étanchéité entre deux boutiques.

## Structure

```
index.php              routeur unique (adresses propres /<page>, réécrites par .htaccess), en-têtes de sécurité
config/                réglages, connexion, une table de routes par module (config/routes/)
core/                  fonctions communes, PDF, fichiers déposés
models/                une classe par entité ; chaque requête est filtrée par boutique
controllers/           permissions et CSRF vérifiés à chaque action
views/                 vues PHP, gabarits et partiels
assets/                feuilles de style, scripts, images (seul dossier public avec index.php)
sql/schema.sql         schéma complet, rejouable
scripts/               installer, créer l'administrateur de plateforme, données de démonstration, sauvegarder, restaurer
tests/                 tests automatisés et petit client HTTP
bureau/                enveloppe Windows (Electron)
docs/                  cahier des charges, guides
```

## État réel

> Règle du projet : ne pas déclarer « testé » ce qui ne l'a pas été. Cette section dit où en est chaque partie.

### Ce qui est fait

**Paramètres, exploitation, documentation** (état au 14 novembre 2026) :

- Paramètres de la boutique (coordonnées et mentions du reçu, taux du jour, remise maximale des vendeurs, répartition des
  frais par défaut), caisses et comptes (ajout, solde initial unique, renommage, désactivation à solde nul).
- Comptes et rôles : création, modification, désactivation et réactivation, réinitialisation du mot de passe, garde-fous
  (dernier administrateur, soi-même, autre boutique). « Mon compte ». Écran de la plateforme (liste des boutiques,
  suspension) et statistiques des visites (visiteurs du site public, comptes et boutiques actifs, pages vues, provenances,
  appareils ; sans cookie ni donnée personnelle, export CSV). Page publique « Confidentialité ».
- Journal : filtres par personne, type d'action et période, détails avant → après, export CSV.
- Export des données d'une boutique en JSON (sans mots de passe, sans autre boutique).
- Sauvegarde complète (`mysqldump` ou PHP pur, fichiers déposés, rotation) et restauration avec vérification.
- Enveloppe Windows : installateur NSIS généré, installé, lancé et désinstallé sur le poste de développement.
- **Testé** : `php tests/lancer.php parametres` — 232 vérifications réussies, 0 échec (règles de gestion sur base jetable,
  aller-retour sauvegarde → restauration à contenu identique, pages et formulaires par HTTP, refus par rôle, fichiers
  interdits au web). Essai réel sauvegarde → restauration vers une base séparée : conforme
  ([docs/SAUVEGARDE.md](docs/SAUVEGARDE.md) § 5). Essais de l'enveloppe : [docs/BUREAU_WINDOWS.md](docs/BUREAU_WINDOWS.md) § 4.
- **Non testé** : ces écrans dans un vrai navigateur (rendu à 360 px, comportements JavaScript : confirmation, bouton
  « Proposer », filtres à envoi automatique) ; la mise en ligne sur un hébergement mutualisé ; les tâches planifiées ;
  l'assistant d'installation Windows à l'écran.

**Modules métier** (état au 14 novembre 2026). Suite complète `php tests/lancer.php` : 10 fichiers, 2 148 vérifications,
0 échec (lancée seule : deux passages simultanés se gênent, ils partagent les mêmes bases jetables).

| Module | Ce qui est fait | Test (vérifications réussies / échecs) |
|---|---|---|
| Socle | Comptes, 5 rôles cumulables, permissions côté serveur, CSRF, jeton d'opération unique, journal de stock, journal de caisse, dépôt de fichiers, journal des modifications, multi-boutiques | `socle` : 59 / 0 |
| Articles, clients, fournisseurs | Articles et variantes (taille, couleur, code-barres, prix, seuil), photos, catégories, archivage, clients avec solde dû, fournisseurs avec dette | `catalogue` : 255 / 0 |
| Approvisionnements | Achats USD / CDF, frais répartis à la valeur ou à la quantité, statuts, réceptions partielles avec quantités acceptées et refusées, coût de revient, règlements | `appros` : 162 / 0 |
| Stock | État physique / réservé / disponible, mouvements, stocks faibles, pertes et dommages, inventaires saisis puis validés | `stock` : 84 / 0 |
| Ventes | Vente comptoir, commandes par téléphone ou WhatsApp, remises plafonnées, acomptes, paiements USD / CDF, reçu PDF, annulation, retours contrôlés, remboursements | `ventes` : 251 / 0 |
| Livraisons | Affectation, espace du livreur, preuve de remise (code, signature, photo), encaissement par le livreur, échec et retour, reversements | `livraisons` : 312 / 0 |
| Caisse, dépenses, agents | Journal par caisse, apports, retraits, transferts, clôture quotidienne ; dépenses par catégorie ; avances et rémunérations | `finances` : 276 / 0 |
| Tableau de bord, rapports | 8 indicateurs (ventes, encaissements, marge, résultat estimé, trésorerie, créances et dettes, stocks, livreurs), exports CSV, synthèse PDF | `rapports` : 190 / 0 |
| Recette de bout en bout | Les scénarios du cahier des charges § 12 à travers tous les modules, concordance des rapports, 120 pages × 5 rôles par HTTP | `recette` : 299 / 0 |
| Données de démonstration | « Boutique Démo » : 16 articles, 41 ventes, 5 achats, livraisons, dépenses, rémunérations, clôtures (`scripts/demo/`) ; 27 invariants de cohérence respectés (`php tests/invariants.php`) | — |

Scénarios de recette du cahier des charges (§ 12) : les n° 1 à 6 sont vérifiés de bout en bout par `tests/test_recette.php` ;
le n° 7 l'est en partie (voir « Ce qui reste »).

Revue de sécurité du 14 novembre 2026 : aucun constat critique ni élevé ; les constats moyens et faibles ont été corrigés
(blocage de connexion ciblé, essais comptés sous verrou, taux de change borné, quota de fichiers, mot de passe provisoire,
antidatage des paiements), sauf ceux listés dans « Ce qui reste ».

**Vu dans un navigateur** (largeurs de 1024, 800 et 375 px, boutique de démonstration) : accueil, connexion, tableau
de bord, liste et fiche d'une vente, formulaire de vente (recherche d'article, totaux, brouillon local restauré), fiche
d'un achat et écran de réception, caisse, livraisons, rapports.
**Non vu dans un navigateur** : les autres formulaires (article, achat, inventaire, clôture de caisse, dépense, agent),
l'espace du livreur, l'impression du reçu, l'installation de la PWA sur un téléphone réel, Safari et Firefox.

### Ce qui reste

- Relire [docs/GUIDE_UTILISATEUR.md](docs/GUIDE_UTILISATEUR.md) (sections 3 à 7) face aux écrans définitifs.
- Texte de la page « Confidentialité » à compléter par l'hébergeur de l'instance.
- Pas de récupération du mot de passe par e-mail ou SMS : c'est le propriétaire qui le réinitialise (et, pour le
  propriétaire lui-même, l'hébergeur).
- Suppression définitive d'une boutique et de ses données : à faire à la main par l'hébergeur.
- Scénario de recette n° 7 du cahier des charges (« restaurer une sauvegarde et vérifier les parcours sur Web, mobile et
  Windows ») : la restauration est testée ; le déroulé des parcours sur la base restaurée, sur téléphone et dans
  l'application Windows, reste à faire à la main.

- Rien ne vérifie qu'un numéro de téléphone appartient à la personne qui crée une boutique (il faudrait un code par SMS
  ou WhatsApp, donc un service externe) : un numéro peut être réservé par quelqu'un d'autre.
- Les dossiers `fichiers/` et `sauvegardes/` sont protégés par le `.htaccess` d'Apache : sur un serveur qui l'ignore
  (nginx, `AllowOverride None`), placez-les hors du site (`dossier_fichiers`, `dossier_sauvegardes`). Les adresses propres
  (`/boutiques/ventes`) y demandent aussi l'équivalent de la réécriture : sous nginx, `try_files $uri /index.php?$query_string;`
  (index.php lit la page dans le chemin) ; les anciennes adresses `?page=ventes` restent comprises partout.
- Aucun parcours complet par les formulaires, tous modules enchaînés, n'est automatisé : la recette enchaîne les modèles,
  les formulaires sont testés module par module.
- Deux opérations simultanées (deux encaissements, deux réceptions) : protégées par des verrous, éprouvées à la main lors
  de la revue de sécurité pour les encaissements et les retraits, pas dans la suite automatisée.
- Affichage : un règlement d'achat en francs payé depuis une caisse en dollars peut se réafficher à 2 francs près
  (92 000 → 91 998 FC) ; les montants comptables sont justes.

### Décisions de gestion prises par défaut, à faire confirmer par le propriétaire

Le cahier des charges (§ 11) demande de confirmer ces règles avant le lancement. Elles sont appliquées ainsi aujourd'hui :

- **Coût des stocks** : coût moyen unitaire pondéré, frais d'approvisionnement compris.
- **Répartition des frais d'achat** : au prorata de la valeur par défaut (ou à la quantité), choisie par achat ; des frais
  ajoutés après une réception ne modifient pas le coût des pièces déjà entrées.
- **Remises** : un vendeur accorde jusqu'au pourcentage réglé dans Paramètres (0 % à la création) ; au-delà, il faut le gérant.
- **Prix de vente** : seul le propriétaire modifie un prix existant ; le gérant ne le peut pas.
- **Rôles** : le gérant tient la caisse et les dépenses, voit les agents sans gérer leurs rémunérations, n'a pas les
  rapports ; le magasinier saisit les inventaires, le gérant ou le propriétaire les valide.
- **Marchandise refusée au contrôle** : elle n'est pas due au fournisseur.
- **Livraison échouée, tout revenu en stock** : les frais de livraison ne sont pas dus par le client.
- **Article retourné endommagé** : il ne revient pas au stock et reste compté comme une perte dans la marge.
- **Avance supérieure au salaire de la période** : le surplus reste une avance, imputée sur la période suivante.
- **Taux de change** : un taux saisi ne peut s'écarter de plus de 10 % du taux du jour, sauf par le propriétaire.
- **Paiements antidatés** : au plus 2 jours en arrière sans la permission de gérer la caisse.
- **Clôture d'une vente** : dès qu'elle est remise ou livrée et entièrement payée, sans attendre le reversement du livreur.
- **Moyen de paiement et compte** : non liés (un paiement « mobile money » peut être rangé dans une caisse d'espèces).
- **Créances clients** : les commandes en attente de confirmation y figurent, sur une ligne à part.
- **Appareils et imprimantes** : reçu au format A5 en PDF ; aucune imprimante de tickets n'a été essayée.

### Services externes à configurer

Aucun service externe n'est nécessaire au fonctionnement : pas d'opérateur de paiement (les encaissements sont saisis à
la main), pas d'envoi de SMS, de WhatsApp ni d'e-mail, aucune ressource chargée depuis un autre site. À prévoir par
l'hébergeur :

- un nom de domaine et un certificat **HTTPS** ;
- une **tâche planifiée** pour la sauvegarde nocturne et un lieu de copie hors du serveur ;
- pour diffuser l'application Windows sans avertissement SmartScreen : un certificat de signature de code (facultatif).

Vérifié sur l'ensemble du code (modèles, contrôleurs, vues, scripts de page) : aucun module n'appelle un service externe.

## Feuille de route

Hors de la première version (cahier des charges § 13) :

- boutique en ligne publique ;
- paiements intégrés aux opérateurs (mobile money, banque) ;
- notifications WhatsApp ou SMS ;
- suivi GPS des livraisons en temps réel ;
- application mobile native ;
- validation des ventes entièrement hors connexion.

Et, plus près : les points de « Ce qui reste » ci-dessus, la prise en charge de Nginx et de MySQL 8 (non essayés), la
signature de l'installateur Windows.

## Contribuer

Les contributions sont bienvenues : lisez [CONTRIBUTING.md](CONTRIBUTING.md). Le code, les commentaires et l'interface
sont en français.

## Licence

[MIT](LICENSE) — Copyright (c) 2026 Les contributeurs de Dukani.

Les photos de `assets/img/carrousel/` ne sont pas sous licence MIT : elles viennent de Wikimedia Commons et restent sous
la licence de leur original (CC BY-SA 4.0). Auteurs, sources et modifications : [docs/CREDITS.md](docs/CREDITS.md).

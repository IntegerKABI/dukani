# CLAUDE.md — Dukani

SaaS open source de gestion de boutique (vêtements et livraison) : articles et variantes, approvisionnements et réceptions,
stock, ventes et encaissements, livraisons et reversements, caisse, dépenses, agents, rapports. Plusieurs boutiques sur une
même installation, chacune isolée. Cahier des charges d'origine : `docs/CAHIER_DES_CHARGES.md`.

- Langue de l'interface ET du code : **français** (variables, tables, classes CSS, messages, commentaires).
- Architecture : **MVC maison** reprise d'UJUZIKA, **sans framework ni dépendance Composer/npm**. PHP 8.2+, MariaDB 10.4+, Apache.
- Front : `assets/css/app.css` + `assets/js/app.js`, **aucun CDN, aucune ressource externe**, mobile d'abord (360 px).
  Référence des composants : **`docs/DESIGN.md`** (à lire avant d'écrire une vue) et page vivante `/guide`.
- **CSP stricte** (`style-src 'self'; script-src 'self'`) : jamais d'attribut `style=""`, de `<style>`, de `<script>` en ligne
  ni de `onclick=`. Un complément propre à un module va dans `assets/css/<module>.css` / `assets/js/<module>.js`
  (chargés seuls quand la vue est dans `views/<module>/`), jamais dans `app.css` / `app.js`.

## Installation locale

```
php scripts/installer.php --demo            # base « dukani » + boutique de démonstration (comptes : config/comptes_demo.local.txt)
php scripts/installer.php --reinitialiser   # SUPPRIME la base puis la recrée
php scripts/creer_admin.php "Nom" 0970000000 "mot de passe"   # administrateur de la plateforme (liste des boutiques)
php tests/lancer.php [module]               # tests automatisés sur une base jetable dukani_test_<module>
php tests/lancer.php recette                # recette de bout en bout : les 7 scénarios du cahier des charges, tous modules enchaînés
php tests/invariants.php [base]             # contrôle (lecture seule) de la cohérence stock / caisse / ventes d'une base
php tests/http.php vendeur "ventes"         # ouvre une page comme un compte de démonstration (code HTTP, flashs, erreurs PHP)
```

Site : http://localhost/boutiques/ — réglages du poste dans `config/config.local.php` (non versionné ; `debug => true` affiche les erreurs).

## Structure

```
index.php              routeur unique : /<page>[/<id>][?…] (adresse propre ; l'ancien ?page=… est redirigé) → [Controleur, action] ; en-têtes de sécurité ; rattrape ErreurMetier
config/config.php      réglages ; config.local.php les surcharge ; Connexion.php (PDO singleton, bdd())
config/routes/*.php    UNE table de routes par module : return ['page' => ['XControleur', 'action'], …];
core/fonctions.php     e(), url(), vue(), partiel(), icone(), flash, CSRF, jeton_champ(), utilisateur(), boutique(), boutique_id(),
                       peut(), exiger_permission(), transaction(), argent(), convertir(), montant_saisi(), dates, recherche,
                       pagination(), periode_saisie(), exporter_csv(), envoyer_pdf(), repondre_json()
core/Pdf.php           générateur de PDF d'une page, sans dépendance (texte, traits, rectangles) — passer les textes par texte_pdf()
core/Depot.php         photos et justificatifs : contrôle du contenu, rangement hors du web, envoi par /fichier/<id>
models/                une classe statique par entité, requêtes préparées PDO, TOUJOURS filtrées par boutique_id()
controllers/           XControleur : exiger_permission() en tête de chaque action, csrf_verifier() en tête de chaque POST
views/<module>/        vues PHP ; views/layout/ (entete, pied), views/partiels/ (_pagination, _vide, _recherche, _filtres, icones)
sql/schema.sql         schéma complet, rejouable (CREATE TABLE IF NOT EXISTS ; mises à niveau en fin de fichier)
scripts/               installer.php, creer_admin.php, donnees_demo.php (+ scripts/demo/*.php), sauvegarder.php, restaurer.php
tests/                 lancer.php, outils.php, http.php, test_<module>.php
```

Le `.htaccess` bloque l'accès web à tout sauf `index.php`, `sw.js`, `manifest.webmanifest` et `assets/`.

## Conventions de code (comme UJUZIKA)

- **Contrôleur** : `public function action(): void`. D'abord `exiger_permission('x.y')`. En POST : `csrf_verifier()` puis lecture
  des champs avec `texte_saisi()`, `montant_saisi()`, `entier_saisi()`, `date_saisie()` ; erreurs de saisie → `flash('erreur', …)`,
  `garder_saisie()` et `rediriger()` vers le formulaire ; succès → `flash('succes', …)` puis `rediriger()` (jamais de vue après un POST).
  Une règle de gestion refusée lève `ErreurMetier` (message destiné à l'utilisateur) : on peut la laisser remonter, `index.php`
  annule la transaction, garde la saisie, affiche le message et revient à la page précédente.
- **Modèle** : méthodes statiques, `bdd()->prepare()` partout, **chaque requête porte `boutique_id = ?` avec `boutique_id()`**
  (un identifiant reçu du navigateur n'est jamais cru : `trouver($id)` renvoie null si la ligne est d'une autre boutique).
  Écritures liées dans `transaction(function () { … })`.
- **Vue** : tout ce qui vient de la base passe par `e()`. Montants : `argent($montant, $devise)`. Dates : `date_courte()`,
  `date_heure()`, `il_y_a()`. Téléphones : `tel()`. Statuts : `etiquette($libelle, $ton)`. Masquer avec `peut()` ce que le
  serveur refuserait (le contrôle réel reste côté serveur).
- **Formulaire qui crée une écriture** (vente, paiement, réception, dépense, mouvement…) : `<?= csrf_champ() ?><?= jeton_champ() ?>`
  et côté serveur `[$deja, $ref] = Operation::unique('action', fn() => …)` ; `$deja` vrai = déjà enregistré (double clic,
  nouvelle tentative réseau) → `flash('info', 'Déjà enregistré.')` et même redirection.
- Listes : `recherche_saisie()` + `condition_recherche()`, `pagination()`, partiels `_recherche`, `_filtres`, `_pagination`, `_vide`.
- Modification sensible (prix, annulation, remboursement, ajustement, clôture, comptes, réglages) : `Journal::noter('objet.action', 'objet', $id, [...])`.
- Statuts : `etiquette_statut('commande'|'paiement'|'livraison'|'remise'|'appro'|'charge'|'inventaire'|'retour', $statut)`,
  `libelle_statut()`, `statuts()` (table `STATUTS` de `core/fonctions.php` : libellés et tons, mêmes clés que la base).
- Brouillon local : `data-brouillon="cle"` sur le formulaire, puis `oublier_brouillon('cle')` avant `rediriger()` après un succès.
- Taux de change saisi pour un mouvement d'argent (transfert, règlement depuis une caisse d'une autre devise) : toujours
  `taux_operation($saisie)` — refusé au-delà de `TOLERANCE_TAUX` % du taux du jour sans `prix.modifier`.
- Essais limités (connexion, mot de passe, code de remise) : `Limiteur::essai()` AVANT la vérification, `Limiteur::effacer()`
  après un succès (jamais `depasse()` puis `noter()` : des envois simultanés passeraient ensemble).
- Compte créé ou réinitialisé par un administrateur : mot de passe provisoire (`utilisateurs.mdp_provisoire`), la personne est
  renvoyée vers « Mon compte » par `exiger_connexion()` tant qu'elle ne l'a pas remplacé.
- Fichiers déposés : `Depot` seulement (contrôle du contenu, quota `depot_quota_boutique` par boutique, 20 fichiers par objet).
- Pas de suppression de ce qui a servi : on **archive** (articles, clients, fournisseurs) ou on **annule** avec un motif.
- Commentaires : dire le *pourquoi* (la règle de gestion), pas paraphraser le code.

## Rôles et permissions (`models/Permission.php`)

Rôles cumulables : `admin` (tout), `gerant`, `vendeur`, `magasinier`, `livreur`. Matrice dans `Permission::MATRICE`.
Permissions : tableau.voir · articles.voir · articles.gerer · prix.modifier · couts.voir · appros.voir · appros.gerer ·
appros.recevoir · appros.payer · stock.voir · stock.inventorier · stock.ajuster · ventes.voir · ventes.creer · ventes.annuler ·
remises.accorder · paiements.encaisser · remboursements.faire · clients.voir · clients.gerer · fournisseurs.voir ·
fournisseurs.gerer · livraisons.voir · livraisons.gerer · livraisons.miennes · reversements.recevoir · caisse.voir ·
caisse.gerer · caisse.cloturer · apports.gerer · depenses.voir · depenses.gerer · agents.voir · agents.gerer · rapports.voir ·
parametres.gerer · utilisateurs.gerer · journal.voir · sauvegardes.gerer.
Les prix d'achat, coûts de revient et marges ne s'affichent qu'avec `couts.voir`. Un livreur ne voit que ses livraisons.

## Règles de gestion transversales

- **Marchandises et argent : deux journaux séparés**, liés à l'opération d'origine (`origine`, `origine_id`).
  `Stock` est le SEUL à modifier `variantes.stock_physique / stock_reserve` ; `Tresorerie` le SEUL à écrire `caisse_mouvements`.
  Chaque écriture porte une **clé d'idempotence** (`cle`) : rejouée, elle ne fait rien.
- **Stock** : physique (dans la boutique), réservé (commandes confirmées non sorties), disponible = physique − réservé.
  Réception contrôlée → `Stock::entrer` (seul ce qui est accepté entre en stock). Commande confirmée → `Stock::reserver`.
  Remise en boutique ou départ en livraison → `Stock::sortir` (une fois, solde la réservation). Annulation avant sortie →
  `Stock::liberer`. Retour contrôlé → `Stock::retourner` (seulement ce qui est revenu en bon état). Inventaire, perte, dommage
  → `Stock::ajuster` (motif obligatoire, permission stock.ajuster). Vendre au-delà du disponible est refusé.
  Clés : `reception-ligne:<id>`, `vente-ligne:<id>:reservation|liberation|sortie`, `retour-ligne:<id>`, `inventaire-ligne:<id>`.
- **Coût de revient** : coût moyen unitaire pondéré (CMUP), en devise principale, frais d'approvisionnement compris.
  Frais répartis sur les lignes d'un achat selon `appros.methode_repartition` : `valeur` (au prorata du montant) ou `quantite`.
- **Devises** : USD et CDF. Chaque opération garde sa `devise` et son `taux` (francs pour 1 dollar) du jour ; les rapports
  convertissent avec le taux de l'opération (`convertir()`), jamais avec le taux du jour. Prix du catalogue en devise principale.
  Un règlement peut sortir d'une caisse d'une autre devise que le document : le mouvement est dans la devise de la caisse
  (montant converti au taux saisi), le document garde son montant dans sa propre devise.
- **Vente** : trois statuts indépendants — commande (`en_attente`, `confirmee`, `annulee`, `cloturee`), paiement (`non_paye`,
  `partiel`, `paye`, `rembourse_partiel`, `rembourse`), livraison/remise (`a_preparer`, `prete`, `en_cours`, `livree`, `echec`,
  `retour`). Reste à payer = (total − total_retours) − (montant_encaisse − montant_rembourse). Montant vendu ≠ montant encaissé.
  Une commande livrée n'est pas réglée tant que son paiement est incomplet.
  Frais de livraison : un retour ne les reprend pas, SAUF si la livraison n'a jamais abouti (`echec`, `retour`) et que tout ce
  qui était sorti est revenu et contrôlé — `Retour::controler` les ajoute alors à `total_retours` (une fois, journal
  `vente.frais_livraison_annules`) ; lire `Vente::retoursMarchandises()` / `Vente::fraisLivraisonAnnules()`, jamais `total_retours` brut.
- **Retour endommagé** : l'unité ne revient pas en stock ; dans la marge, le chiffre exclut toutes les unités retournées mais le
  coût n'exclut que les unités réintégrées (`retour_lignes.quantite_reintegree`) : la perte reste dans le coût des ventes.
- **Achat** : reste dû = `total_articles − total_refuse + total_frais − montant_paye` (`Appro::reste`, `Appro::resteSql`) : ce qui
  est refusé au contrôle n'est pas dû (`total_refuse`, tenu à jour par `Appro::recevoir`) ; un reste négatif est un avoir chez
  le fournisseur, affiché sans rien bloquer.
- **Paiement** : `paiements` (devise, taux, moyen, référence, auteur, vente). Reçu en caisse → UN `caisse_mouvements`
  (cle `paiement:<id>`). Reçu par un livreur (`recu_par = 'livreur'`) → n'entre en caisse qu'au **reversement**
  (`reversements`, cle `reversement:<id>`). Reste à reverser d'un livreur = Σ reçus − Σ reversés, par devise.
  Sans `caisse.gerer`, un paiement ou un remboursement ne s'antidate pas de plus de `Vente::ANTIDATAGE_JOURS` jours.
- **Un seul décaissement par charge** : achat (`achat`, origine `appro`), dépense (`depense`), avance d'agent (`avance_agent`,
  cle `avance:<id>`), rémunération (`remuneration`). Une avance est décaissée une fois puis **imputée** sur la rémunération
  (reste = total_du − avances_deduites − montant_paye) : pas de second décaissement.
- **Clôture de caisse** quotidienne : solde théorique, montant compté, écart, justification ; après clôture d'une date, plus
  aucun mouvement à cette date ou avant (`Tresorerie::mouvement` le refuse). Apports et retraits du propriétaire sont des
  natures distinctes des ventes et des charges. Une caisse n'est jamais négative, à aucun moment de son histoire : une
  sortie antidatée est refusée si le solde ne suffisait pas à sa date (`Tresorerie::soldeMinimumDepuis`).
- **Mesure d'audience** (`models/Visite.php`, page « plateforme-visites » de l'administrateur de la plateforme) : `index.php`
  appelle `Visite::noter($page)` après l'action, donc seules les pages GET affichées en code 200 comptent. Jamais d'adresse IP,
  de signature de navigateur, d'URL complète ni d'identifiant de compte en clair : un visiteur n'est qu'une empreinte HMAC du
  jour (sel tiré au hasard, détruit le lendemain). Toute nouvelle donnée de fréquentation doit être reflétée dans
  `views/confidentialite.php`.
- Hors connexion : seuls des **brouillons locaux** sont possibles (`data-brouillon` sur le formulaire, voir DESIGN.md) ;
  valider une vente, un paiement ou un mouvement de stock exige la connexion.

## Contrats entre modules (signatures à respecter exactement)

Socle (déjà écrit, ne pas modifier sans raison) :
- `Stock::entrer($variante_id, $quantite, $cout_unitaire, $ctx)`, `reserver`, `liberer`, `sortir($variante_id, $quantite, $ctx, $reservee = true): ?float`,
  `retourner($variante_id, $quantite, $cout_unitaire, $ctx)`, `ajuster($variante_id, $ecart, $type, $ctx)`, `variante($id)`,
  `rechercher($saisie, $limite)`, `mouvementsDe($origine, $origine_id)`.
- `Tresorerie::mouvement($caisse_id, 'entree'|'sortie', $montant, $nature, $ctx): ?int`, `caisses($actives, $devise)`, `trouver`,
  `solde($caisse_id, $jusqu_au)`, `derniereCloture`, `mouvementsDe($origine, $origine_id)`, `caisseSaisie($caisse_id, $devise)`.
- `Operation::unique($action, $f)`, `Numero::suivant('V'|'A'|'I')`, `Journal::noter(...)`, `Depot::enregistrerEnvois($champ, $objet, $objet_id, $types)`,
  `Depot::liste`, `Depot::url($id)`, `Utilisateur::livreurs()`, `Utilisateur::tous($role)`.
- `articles-recherche?q=…` → JSON `{devise, taux, resultats: [{id, article_id, reference, libelle, code_barres, prix_vente, prix_achat|null, physique, reserve, disponible}]}`.

Catalogue : `Client::trouver(int $id): ?array`, `Client::rechercher(string $q, int $limite = 10): array`,
`Client::enregistrer(array $donnees, ?int $id = null): int` (clés : nom, telephone, email, adresse, commune, quartier, repere, notes ; lève ErreurMetier),
`Fournisseur::trouver(int $id): ?array`, `Fournisseur::actifs(): array` (id, nom), `Article::trouver(int $id): ?array`,
`Article::variantes(int $article_id): array`.

Finances : `Agent::actifs(): array` (id, nom, fonction), `Agent::trouver(int $id): ?array`.

Ventes : `Vente::trouver(int $id): ?array`, `Vente::lignes(int $vente_id): array`, `Vente::reste(array $vente): float`,
`Vente::encaisser(int $vente_id, float $montant, string $devise, string $moyen, array $options = []): int`
(options : `caisse_id` OU `recu_par => 'livreur'` + `livreur_id` + `livraison_id` ; `reference`, `taux`, `date_paiement`, `notes`, `jeton`),
`Vente::sortirStock(int $vente_id): void` (sortie physique unique : remise en boutique ou départ en livraison),
`Vente::changerStatutLivraison(int $vente_id, string $statut): void` (recalcule aussi la clôture),
`Retour::declarer(int $vente_id, array $quantites /* vente_ligne_id => quantité */, string $motif, ?int $livraison_id = null): int`.

Livraisons : `Livraison::creerPourVente(int $vente_id, array $donnees): int` (clés : client_nom, telephone, adresse, commune,
quartier, repere, gps_lat, gps_lng, frais, date_prevue ; appelée par Ventes dans la transaction de création d'une vente à livrer),
`Livraison::deVente(int $vente_id): ?array`, `Livraison::supprimerPourVente(int $vente_id): void` (vente annulée avant le départ).

## Tests

`tests/test_<module>.php` : scénarios métier du module sur une base jetable (voir `tests/outils.php` : `section`, `verifier`, `egal`,
`leve`, `connecter_comme`, `connecter_autre_boutique`, `jeton`, `variante_test`, `caisse_test`, `valeur_sql`). Tester au minimum :
la règle principale, le rejeu (idempotence), le refus pour un rôle non autorisé, l'étanchéité avec une autre boutique.
Ne jamais déclarer « testé » ce qui ne l'a pas été.

<?php
// Fonctions utilitaires partagées par les contrôleurs, les modèles et les vues.

function config(string $cle) {
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__) . '/config/config.php';
    }
    return $config[$cle] ?? null;
}

// Heure locale du site pour tout point d'entrée (site, scripts CLI) ; MariaDB est aligné dans config/Connexion.php.
date_default_timezone_set(config('fuseau'));

/**
 * Erreur de règle de gestion, dont le message est destiné à l'utilisateur (« Stock insuffisant… »).
 * Un contrôleur peut la laisser remonter : index.php annule la transaction, affiche le message et revient à la page.
 */
class ErreurMetier extends RuntimeException {
}

/** Échappe une valeur pour l'affichage HTML. */
function e($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function base_url(): string {
    return rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/';
}

/**
 * Adresse propre d'une page : url('vente', ['id' => 3]) → « /boutiques/vente/3 » ; url('ventes', ['q' => 'x']) →
 * « /boutiques/ventes?q=x » ; url() → « /boutiques/ ». L'identifiant d'une fiche va dans le chemin, le reste en paramètres.
 */
function url(string $page = 'accueil', array $params = []): string {
    $chemin = $page === 'accueil' ? '' : $page;
    if ($chemin !== '' && isset($params['id']) && preg_match('/^[1-9]\d{0,9}$/', (string) $params['id'])) {
        $chemin .= '/' . $params['id'];
        unset($params['id']);
    }
    return base_url() . $chemin . ($params ? '?' . http_build_query($params) : '');
}

/** Adresse complète (https://…) d'un chemin produit par url() ou asset(). En ligne, url_site doit être réglé. */
function absolu(string $chemin): string {
    $origine = rtrim((string) config('url_site'), '/');
    if ($origine === '') {
        $hote = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $origine = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://'
                 . (preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/i', $hote) ? $hote : 'localhost');
    }
    return $origine . $chemin;
}

/**
 * Chemin de l'adresse découpé en [page, identifiant] : « /boutiques/vente/3 » → ['vente', 3], « /boutiques/ventes » →
 * ['ventes', null], la racine du site → ['', null]. Le .htaccess envoie ces chemins à index.php ; le serveur intégré de
 * PHP (php -S, tests) le fait de lui-même.
 */
function chemin_demande(): array {
    $chemin = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
    $base = base_url();
    $reste = str_starts_with($chemin, $base) ? substr($chemin, strlen($base)) : '';
    if ($reste === 'index.php') {
        return ['', null];
    }
    if (preg_match('#^([a-z][a-z0-9\-]*)/([1-9]\d{0,9})$#', $reste, $m)) {
        return [$m[1], $m[2]];
    }
    return [$reste, null];
}

/** Page demandée par le chemin de l'adresse (« /boutiques/vente/3 » → « vente ») ; '' pour la racine du site. */
function page_du_chemin(): string {
    return chemin_demande()[0];
}

/** Page courante : le chemin de l'adresse, sinon l'ancien paramètre ?page= (favoris, scripts), sinon l'accueil. */
function page_courante(): string {
    $page = page_du_chemin();
    return $page !== '' ? $page : (string) ($_GET['page'] ?? 'accueil');
}

function actif(string ...$pages): string {
    return in_array(page_courante(), $pages, true) ? ' class="actif"' : '';
}

function asset(string $chemin): string {
    $fichier = dirname(__DIR__) . '/assets/' . $chemin;
    $version = is_file($fichier) ? filemtime($fichier) : 1;
    return base_url() . 'assets/' . $chemin . '?v=' . $version;
}

/**
 * Dossier des fichiers déposés (photos d'articles, justificatifs), jamais servis en direct (core/Depot.php).
 * Hébergement mutualisé (dukani.config.php à côté de public_html) : dukani_fichiers, à côté lui aussi ;
 * en local : fichiers/ dans le projet (bloqué par le .htaccess, non versionné).
 */
function dossier_prive(): string {
    $dossier = (string) config('dossier_fichiers');
    if ($dossier === '') {
        $dossier = is_file(dirname(__DIR__, 2) . '/dukani.config.php') ? dirname(__DIR__, 2) . '/dukani_fichiers' : dirname(__DIR__) . '/fichiers';
    }
    // Tests automatisés (base jetable désignée par DUKANI_BDD) : leurs fichiers ne se mêlent pas à ceux des vraies boutiques.
    if (getenv('DUKANI_BDD')) {
        return rtrim($dossier, '/\\') . '/_tests/' . preg_replace('/[^a-z0-9_]/i', '', (string) getenv('DUKANI_BDD'));
    }
    return rtrim($dossier, '/\\');
}

function rediriger(string $url): void {
    header('Location: ' . $url);
    exit;
}

/** N'accepte que les retours internes (« inventaire/3?p=2 », relatifs au site) pour éviter les redirections ouvertes. */
function retour_sur(?string $retour, string $defaut): string {
    if ($retour && preg_match('/^[a-z][a-z0-9\-]*(\/[1-9]\d{0,9})?(\?[A-Za-z0-9_=%\-]*(&[A-Za-z0-9_=%\-]*)*)?$/', $retour)) {
        return base_url() . $retour;
    }
    return $defaut;
}

/** Page précédente si elle appartient au site (retour après une erreur de formulaire), sinon $defaut. */
function page_precedente(string $defaut): string {
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '' || parse_url($ref, PHP_URL_HOST) !== ($_SERVER['SERVER_NAME'] ?? '')) {
        return $defaut;
    }
    $chemin = (string) parse_url($ref, PHP_URL_PATH);
    $requete = (string) parse_url($ref, PHP_URL_QUERY);
    $base = base_url();
    $page = str_starts_with($chemin, $base) ? substr($chemin, strlen($base)) : null;
    if ($page !== null && preg_match('#^([a-z][a-z0-9\-]*(/[1-9]\d{0,9})?)?$#', $page)
        && ($requete === '' || preg_match('/^[A-Za-z0-9_=%\-.+]+(&[A-Za-z0-9_=%\-.+]*)*$/', $requete))) {
        return $base . $page . ($requete !== '' ? '?' . $requete : '');
    }
    return $defaut;
}

/** Pages servies avec le gabarit public (sans la barre latérale de l'application). */
const VUES_PUBLIQUES = ['accueil', 'compte/connexion', 'compte/inscription', 'hors_ligne', 'confidentialite'];

/**
 * Affiche une vue entre l'en-tête et le pied. Les gabarits reçoivent $titre_page, $gabarit ('public' ou 'app') et
 * $module (premier segment du nom de la vue : assets/css/<module>.css et assets/js/<module>.js sont chargés s'ils existent).
 */
function vue(string $nom, array $donnees = [], string $titre = ''): void {
    extract($donnees, EXTR_SKIP);
    $titre_page = $titre;
    $module = explode('/', $nom)[0];
    $gabarit = (utilisateur() && !in_array($nom, VUES_PUBLIQUES, true)) ? 'app' : 'public';
    require dirname(__DIR__) . '/views/layout/entete.php';
    require dirname(__DIR__) . '/views/' . $nom . '.php';
    require dirname(__DIR__) . '/views/layout/pied.php';
}

/** Inclut un partiel (views/partiels/_nom.php) avec ses variables : partiel('_vide', ['vide_titre' => '…']). */
function partiel(string $nom, array $donnees = []): void {
    extract($donnees, EXTR_SKIP);
    require dirname(__DIR__) . '/views/partiels/' . $nom . '.php';
}

/** Icône au trait (views/partiels/icones.php), en SVG en ligne : hérite de la couleur du texte. */
function icone(string $nom, int $taille = 20): string {
    static $icones = null;
    if ($icones === null) {
        $fichier = dirname(__DIR__) . '/views/partiels/icones.php';
        $icones = is_file($fichier) ? require $fichier : [];
    }
    if (!isset($icones[$nom])) {
        return '';
    }
    return '<svg class="icone" width="' . $taille . '" height="' . $taille . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
         . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icones[$nom] . '</svg>';
}

// ------------------------------------------------------------------ Messages flash et saisie

/** $type : succes, erreur, info ou alerte. */
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashs(): array {
    $liste = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $liste;
}

/** Valeur saisie à réafficher après une erreur de formulaire (échappée). */
function ancien(string $champ, $defaut = ''): string {
    $valeur = $_SESSION['ancien'][$champ] ?? $defaut;
    return e(is_array($valeur) ? '' : $valeur);
}

/** Saisie brute gardée après une erreur (tableaux compris : lignes d'une vente…), ou null. */
function ancienne_saisie(): ?array {
    return $_SESSION['ancien'] ?? null;
}

function garder_saisie(?array $champs = null): void {
    $saisie = $_POST;
    unset($saisie['csrf'], $saisie['jeton']);
    // Aucun mot de passe (actuel, nouveau, provisoire) ne reste en session.
    $saisie = array_filter($saisie, fn($cle) => !str_contains((string) $cle, 'mot_de_passe'), ARRAY_FILTER_USE_KEY);
    $_SESSION['ancien'] = $champs === null ? $saisie : array_intersect_key($saisie, array_flip($champs));
}

function oublier_saisie(): void {
    unset($_SESSION['ancien']);
}

// ------------------------------------------------------------------ Sécurité : CSRF, session, permissions

function csrf_jeton(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_champ(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_jeton()) . '">';
}

/** À appeler en tête de toute action POST. Refuse aussi une requête qui n'est pas un POST. */
function csrf_verifier(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(csrf_jeton(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        flash('erreur', 'La session a expiré. Merci de recommencer.');
        rediriger(utilisateur() ? url('tableau') : url('connexion'));
    }
}

function est_post(): bool {
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/**
 * Jeton d'opération à placer dans tout formulaire qui crée une écriture (vente, paiement, mouvement, dépense…) :
 * le serveur n'accepte chaque jeton qu'une fois (Operation::unique), si bien qu'un double clic ou une nouvelle
 * tentative après une coupure réseau ne crée rien en double.
 */
function jeton_champ(): string {
    return '<input type="hidden" name="jeton" value="' . bin2hex(random_bytes(16)) . '">';
}

/** Compte connecté : ['id', 'nom', 'telephone', 'roles' => [...], 'boutique_id', 'plateforme'] ou null. */
function utilisateur(): ?array {
    return $_SESSION['utilisateur'] ?? null;
}

function utilisateur_id(): ?int {
    return isset($_SESSION['utilisateur']['id']) ? (int) $_SESSION['utilisateur']['id'] : null;
}

/** Identifiant de la boutique du compte connecté. Toute requête d'un modèle filtre sur cette valeur. */
function boutique_id(): int {
    $id = (int) ($_SESSION['utilisateur']['boutique_id'] ?? ($GLOBALS['boutique_cli'] ?? 0));
    if ($id <= 0) {
        throw new LogicException('Aucune boutique en cours : exiger_connexion() doit précéder tout accès aux données.');
    }
    return $id;
}

/** Ligne de la boutique en cours (nom, devise_principale, taux_usd_cdf, réglages…), ou null hors connexion. */
function boutique(bool $relire = false): ?array {
    static $cache = [];
    $id = (int) ($_SESSION['utilisateur']['boutique_id'] ?? ($GLOBALS['boutique_cli'] ?? 0));
    if ($id <= 0) {
        return null;
    }
    if ($relire || !isset($cache[$id])) {
        $cache[$id] = Boutique::trouver($id);
    }
    return $cache[$id];
}

function a_role(string ...$roles): bool {
    return (bool) array_intersect($roles, utilisateur()['roles'] ?? []);
}

/** Vrai si le compte connecté a AU MOINS UNE des permissions citées (models/Permission.php). */
function peut(string ...$permissions): bool {
    $u = utilisateur();
    return $u !== null && Permission::accorde($u['roles'] ?? [], $permissions);
}

function exiger_connexion(): array {
    $u = utilisateur();
    if (!$u) {
        if (est_post()) {
            flash('info', 'Votre session a expiré. Reconnectez-vous pour continuer.');
        }
        rediriger(url('connexion'));
    }
    // Mot de passe donné par un administrateur : rien d'autre que « Mon compte » tant qu'il n'est pas remplacé.
    if (!empty($u['mdp_provisoire']) && !in_array(page_courante(), ['profil', 'deconnexion'], true)) {
        flash('alerte', 'Votre mot de passe est provisoire : choisissez le vôtre pour continuer.');
        rediriger(url('profil'));
    }
    if (empty($u['boutique_id'])) {
        // Administrateur de la plateforme : il n'a pas de boutique, seulement les pages « plateforme ».
        if (!in_array(page_courante(), ['plateforme', 'plateforme-visites', 'profil'], true)) {
            rediriger(url('plateforme'));
        }
    }
    return $u;
}

/** Exige la connexion et AU MOINS UNE des permissions citées ; sinon page 403. Vérifié côté serveur à chaque action. */
function exiger_permission(string ...$permissions): array {
    $u = exiger_connexion();
    if (!Permission::accorde($u['roles'] ?? [], $permissions)) {
        refuser_acces();
    }
    return $u;
}

function refuser_acces(): void {
    http_response_code(403);
    vue('erreurs/403', [], 'Accès refusé');
    exit;
}

function page_introuvable(): void {
    http_response_code(404);
    vue('erreurs/404', [], 'Page introuvable');
    exit;
}

/** Entrées du menu de l'application visibles par le compte connecté (ordre du cahier des charges). */
function menu_application(): array {
    $entrees = [
        ['tableau', 'Tableau de bord', 'tableau', ['tableau.voir'], ['tableau']],
        ['articles', 'Articles', 'articles', ['articles.voir'], ['articles', 'article', 'article-nouveau', 'article-modifier', 'categories']],
        ['appros', 'Approvisionnements', 'appros', ['appros.voir'], ['appros', 'appro', 'appro-nouveau', 'appro-modifier', 'appro-reception']],
        ['stock', 'Stock', 'stock', ['stock.voir'], ['stock', 'stock-variante', 'stock-mouvements', 'stock-ajuster', 'inventaires', 'inventaire']],
        ['ventes', 'Ventes', 'ventes', ['ventes.voir'], ['ventes', 'vente', 'vente-nouvelle', 'vente-modifier', 'retours', 'retour']],
        ['clients', 'Clients', 'clients', ['clients.voir'], ['clients', 'client', 'client-nouveau', 'client-modifier']],
        ['livraisons', 'Livraisons', 'livraisons', ['livraisons.voir'], ['livraisons', 'livraison', 'reversements']],
        ['mes-livraisons', 'Mes livraisons', 'camion', ['livraisons.miennes'], ['mes-livraisons', 'ma-livraison']],
        ['caisse', 'Caisse', 'caisse', ['caisse.voir'], ['caisse', 'caisse-journal', 'caisse-cloture', 'caisse-clotures']],
        ['depenses', 'Dépenses', 'depenses', ['depenses.voir'], ['depenses', 'depense', 'depense-nouvelle', 'depense-categories']],
        ['agents', 'Agents', 'agents', ['agents.voir'], ['agents', 'agent', 'agent-nouveau', 'agent-modifier', 'remuneration']],
        ['fournisseurs', 'Fournisseurs', 'fournisseurs', ['fournisseurs.voir'], ['fournisseurs', 'fournisseur', 'fournisseur-nouveau', 'fournisseur-modifier']],
        ['rapports', 'Rapports', 'rapports', ['rapports.voir'], ['rapports', 'rapport']],
        ['parametres', 'Paramètres', 'parametres', ['parametres.gerer'], ['parametres', 'utilisateurs', 'utilisateur', 'journal', 'sauvegarde']],
    ];
    $menu = [];
    foreach ($entrees as [$page, $libelle, $icone, $permissions, $actives]) {
        // « Mes livraisons » ne s'ajoute que pour qui n'a pas déjà la liste complète des livraisons.
        if ($page === 'mes-livraisons' && peut('livraisons.voir')) {
            continue;
        }
        if (peut(...$permissions)) {
            $menu[] = ['page' => $page, 'libelle' => $libelle, 'icone' => $icone, 'actives' => $actives, 'compteur' => 0];
        }
    }
    return $menu;
}

/** Première page à ouvrir après la connexion, selon les rôles. */
function page_d_accueil(): string {
    $u = utilisateur();
    if ($u && empty($u['boutique_id'])) {
        return url('plateforme');
    }
    return url(menu_application()[0]['page'] ?? 'profil');
}

// ------------------------------------------------------------------ Transactions

/**
 * Exécute $f dans une transaction : tout est enregistré, ou rien. Imbriquable (une transaction déjà ouverte est réutilisée).
 * Les écritures liées (vente + réservation de stock, paiement + mouvement de caisse…) passent toujours par ici.
 */
function transaction(callable $f) {
    $pdo = bdd();
    if ($pdo->inTransaction()) {
        return $f();
    }
    $pdo->beginTransaction();
    try {
        $resultat = $f();
        $pdo->commit();
        return $resultat;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ------------------------------------------------------------------ Devises et montants

const DEVISES = ['USD' => '$', 'CDF' => 'FC'];
const MOYENS_PAIEMENT = ['especes' => 'Espèces', 'mobile_money' => 'Mobile money', 'virement' => 'Virement bancaire'];

function devise_valide($devise): bool {
    return is_string($devise) && isset(DEVISES[$devise]);
}

/** Devise principale de la boutique en cours (prix du catalogue, rapports). */
function devise_principale(): string {
    return boutique()['devise_principale'] ?? 'USD';
}

/** Taux du jour proposé à la saisie : nombre de francs congolais pour 1 dollar. */
function taux_du_jour(): float {
    return (float) (boutique()['taux_usd_cdf'] ?? 2800);
}

/** Écart maximal, en %, entre un taux de change saisi et le taux du jour de la boutique, sans la permission prix.modifier. */
const TOLERANCE_TAUX = 10;

/**
 * Taux de change saisi pour une opération (règlement depuis une caisse d'une autre devise, transfert entre caisses).
 * Vide ou nul : le taux du jour. Un taux qui s'écarte de plus de TOLERANCE_TAUX % du taux du jour est refusé, sauf au
 * propriétaire (prix.modifier) : sans cette borne, un taux fantaisiste ferait disparaître de l'argent des livres sans
 * aucun écart de caisse (convertir 2 800 000 FC en 0,10 $).
 */
function taux_operation($saisie): float {
    $jour = taux_du_jour();
    $taux = is_float($saisie) || is_int($saisie) ? (float) $saisie : (float) (montant_saisi($saisie) ?? 0);
    if ($taux <= 0) {
        return $jour;
    }
    if (!peut('prix.modifier') && abs($taux - $jour) / $jour * 100 > TOLERANCE_TAUX) {
        throw new ErreurMetier('Ce taux s\'écarte de plus de ' . TOLERANCE_TAUX . ' % du taux du jour (' . nombre($jour) . ' FC pour 1 $) : '
            . 'demandez au propriétaire de mettre à jour le taux dans Paramètres, ou de saisir lui-même l\'opération.');
    }
    return $taux;
}

/** « 1 250,50 $ », « 35 000 FC ». Les francs s'affichent sans décimales. */
function argent($montant, ?string $devise = null): string {
    $devise = $devise ?? devise_principale();
    $montant = (float) $montant;
    $decimales = ($devise === 'CDF' || abs($montant - round($montant)) < 0.005) ? 0 : 2;
    return number_format($montant, $decimales, ',', "\u{202F}") . "\u{00A0}" . (DEVISES[$devise] ?? $devise);
}

/** Nombre sans devise pour un tableau : « 1 250,50 ». */
function nombre($valeur, int $decimales = 0): string {
    return number_format((float) $valeur, $decimales, ',', "\u{202F}");
}

/**
 * Convertit un montant d'une devise à l'autre avec le taux de l'opération (CDF pour 1 USD), arrondi au centime.
 * Les rapports utilisent le taux enregistré sur chaque opération, jamais le taux du jour.
 */
function convertir($montant, string $de, string $vers, $taux): float {
    $montant = (float) $montant;
    $taux = (float) $taux;
    if ($de === $vers) {
        return round($montant, 2);
    }
    if ($taux <= 0) {
        throw new ErreurMetier('Le taux de change doit être supérieur à zéro.');
    }
    return round($de === 'USD' ? $montant * $taux : $montant / $taux, 2);
}

/** Montant saisi par l'utilisateur (« 1 250,50 », « 1250.5 », « 35 000 ») → float, ou null si ce n'est pas un nombre positif. */
function montant_saisi($saisie): ?float {
    $texte = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', trim((string) $saisie));
    if (substr_count($texte, ',') === 1 && !str_contains($texte, '.')) {
        $texte = str_replace(',', '.', $texte);
    } else {
        $texte = str_replace(',', '', $texte);
    }
    if ($texte === '' || !is_numeric($texte) || (float) $texte < 0 || (float) $texte > 99999999999) {
        return null;
    }
    return round((float) $texte, 2);
}

/** Entier positif saisi (quantité), ou null. */
function entier_saisi($saisie, int $minimum = 0, int $maximum = 1000000): ?int {
    $texte = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim((string) $saisie));
    if (!preg_match('/^\d{1,9}$/', $texte)) {
        return null;
    }
    $n = (int) $texte;
    return ($n >= $minimum && $n <= $maximum) ? $n : null;
}

/** Date saisie « AAAA-MM-JJ » (champ type="date") valide, ou null. */
function date_saisie($saisie): ?string {
    $texte = trim((string) $saisie);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
    return ($d && $d->format('Y-m-d') === $texte) ? $texte : null;
}

/** Date et heure saisies « AAAA-MM-JJTHH:MM » (champ type="datetime-local") → « AAAA-MM-JJ HH:MM:00 », ou null. */
function date_heure_saisie($saisie): ?string {
    $texte = str_replace('T', ' ', trim((string) $saisie));
    $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($texte, 0, 16));
    return $d ? $d->format('Y-m-d H:i:00') : null;
}

/** Texte saisi nettoyé : espaces réduits, longueur bornée. */
function texte_saisi($saisie, int $maximum = 255): string {
    return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $saisie)), 0, $maximum);
}

// ------------------------------------------------------------------ Formatage des dates et des numéros

const JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** « vendredi 13 novembre 2026 » ; sans le jour : « 13 novembre 2026 ». */
function date_fr(?string $date, bool $avec_jour = false): string {
    if (!$date) {
        return '';
    }
    $d = new DateTimeImmutable($date);
    $texte = (int) $d->format('j') . ($d->format('j') === '1' ? 'er' : '') . ' ' . MOIS[(int) $d->format('n')] . ' ' . $d->format('Y');
    return $avec_jour ? JOURS[(int) $d->format('N')] . ' ' . $texte : $texte;
}

/** « 13/11/2026 » */
function date_courte(?string $date): string {
    return $date ? date('d/m/Y', strtotime($date)) : '';
}

/** « 13/11/2026 à 14 h 05 » */
function date_heure(?string $date): string {
    return $date ? date('d/m/Y \à H \h i', strtotime($date)) : '';
}

/** Date relative : « il y a 5 min », « hier à 14 h 30 », sinon la date. */
function il_y_a(?string $date): string {
    if (!$date) {
        return '';
    }
    $moment = strtotime($date);
    $ecart = time() - $moment;
    if ($ecart < 60) {
        return 'à l\'instant';
    }
    if ($ecart < 3600) {
        return 'il y a ' . intdiv($ecart, 60) . ' min';
    }
    if (date('Y-m-d', $moment) === date('Y-m-d')) {
        return 'il y a ' . intdiv($ecart, 3600) . ' h';
    }
    if (date('Y-m-d', $moment) === date('Y-m-d', strtotime('-1 day'))) {
        return 'hier à ' . date('H \h i', $moment);
    }
    return date('d/m/Y', $moment);
}

/** Normalise un numéro congolais : « 097 65 26 633 », « +243 976… » → « 243976526633 ». */
function normaliser_telephone(string $saisie): ?string {
    $chiffres = preg_replace('/\D+/', '', $saisie);
    if (str_starts_with($chiffres, '00')) {
        $chiffres = substr($chiffres, 2);
    }
    if (strlen($chiffres) === 10 && $chiffres[0] === '0') {
        $chiffres = '243' . substr($chiffres, 1);
    } elseif (strlen($chiffres) === 9) {
        $chiffres = '243' . $chiffres;
    }
    return preg_match('/^\d{11,15}$/', $chiffres) ? $chiffres : null;
}

function telephone_affiche(?string $numero): string {
    $numero = (string) $numero;
    if ($numero === '') {
        return '';
    }
    if (str_starts_with($numero, '243') && strlen($numero) === 12) {
        return '+243 ' . substr($numero, 3, 2) . ' ' . substr($numero, 5, 2) . ' ' . substr($numero, 7, 2) . ' ' . substr($numero, 9);
    }
    return '+' . $numero;
}

/** Numéro affiché en HTML d'un seul tenant, cliquable sur téléphone. */
function tel(?string $numero): string {
    $numero = (string) $numero;
    return $numero === '' ? '' : '<a class="tel" href="tel:+' . e($numero) . '">' . e(telephone_affiche($numero)) . '</a>';
}

/** « 12 Ko », « 1,4 Mo » : taille d'un fichier déposé. */
function taille_fichier(int $octets): string {
    return $octets < 1048576 ? max(1, (int) round($octets / 1024)) . ' Ko' : number_format($octets / 1048576, 1, ',', ' ') . ' Mo';
}

/**
 * Nom complet d'une variante : « Chemise blanche — M / Blanc ». $ligne : toute ligne portant designation, taille, couleur
 * (jointure variantes + articles).
 */
function designation_variante(array $ligne): string {
    $details = implode(' / ', array_filter([trim((string) ($ligne['taille'] ?? '')), trim((string) ($ligne['couleur'] ?? ''))], fn($x) => $x !== ''));
    return trim((string) ($ligne['designation'] ?? '')) . ($details !== '' ? ' — ' . $details : '');
}

/**
 * Texte destiné à core/Pdf.php (polices standard, encodage Windows-1252) : les espaces fines et insécables d'argent()
 * et de nombre() y deviennent des espaces simples, les caractères absents de l'encodage sont remplacés.
 */
function texte_pdf(string $texte): string {
    return str_replace(["\u{202F}", "\u{00A0}", '→', '≥', '≤', '✓'], [' ', ' ', '>', '>=', '<=', 'x'], $texte);
}

/** Accord simple : pluriel(3, 'article', 'articles') → « 3 articles ». */
function pluriel(int $n, string $singulier, string $pluriel): string {
    return nombre($n) . ' ' . ($n > 1 ? $pluriel : $singulier);
}

/** Étiquette de statut : etiquette('Payé', 'succes') → <span class="etiquette etiquette-succes">Payé</span>. */
function etiquette(string $libelle, string $ton = 'neutre'): string {
    return '<span class="etiquette etiquette-' . e($ton) . '">' . e($libelle) . '</span>';
}

/** Libellés et tons des statuts, par domaine (mêmes clés que la base ; tons décrits dans docs/DESIGN.md § 10). */
const STATUTS = [
    'commande' => ['en_attente' => ['En attente', 'alerte'], 'confirmee' => ['Confirmée', 'info'], 'cloturee' => ['Clôturée', 'succes'], 'annulee' => ['Annulée', 'danger']],
    'paiement' => ['non_paye' => ['Non payé', 'danger'], 'partiel' => ['Partiellement payé', 'alerte'], 'paye' => ['Payé', 'succes'],
                   'rembourse_partiel' => ['Partiellement remboursé', 'violet'], 'rembourse' => ['Remboursé', 'violet']],
    'livraison' => ['a_preparer' => ['À préparer', 'neutre'], 'prete' => ['Prête', 'info'], 'en_cours' => ['En cours', 'accent'],
                    'livree' => ['Livrée', 'succes'], 'echec' => ['Échec', 'danger'], 'retour' => ['Retour', 'violet']],
    // Vente remise au comptoir : mêmes clés que la livraison, autres mots.
    'remise' => ['a_preparer' => ['À remettre', 'neutre'], 'prete' => ['Prête', 'info'], 'en_cours' => ['En cours', 'accent'],
                 'livree' => ['Remise', 'succes'], 'echec' => ['Échec', 'danger'], 'retour' => ['Retour', 'violet']],
    'appro' => ['brouillon' => ['Brouillon', 'contour'], 'achete' => ['Acheté', 'info'], 'en_acheminement' => ['En acheminement', 'accent'],
                'recu_partiel' => ['Reçu partiellement', 'alerte'], 'recu_total' => ['Reçu totalement', 'succes'], 'annule' => ['Annulé', 'danger']],
    'charge' => ['a_payer' => ['À payer', 'danger'], 'partiel' => ['Partiellement payée', 'alerte'], 'payee' => ['Payée', 'succes'], 'annulee' => ['Annulée', 'neutre']],
    'inventaire' => ['brouillon' => ['Brouillon', 'contour'], 'valide' => ['Validé', 'succes'], 'annule' => ['Annulé', 'neutre']],
    'retour' => ['declare' => ['À contrôler', 'alerte'], 'controle' => ['Contrôlé', 'succes']],
];

/** Libellé d'un statut : libelle_statut('paiement', 'partiel') → « Partiellement payé ». */
function libelle_statut(string $domaine, ?string $statut): string {
    return STATUTS[$domaine][$statut][0] ?? (string) $statut;
}

/** Étiquette colorée d'un statut : etiquette_statut('commande', $vente['statut']). Domaines : clés de STATUTS. */
function etiquette_statut(string $domaine, ?string $statut): string {
    [$libelle, $ton] = STATUTS[$domaine][$statut] ?? [(string) $statut, 'neutre'];
    return etiquette($libelle, $ton);
}

/** Libellés seuls d'un domaine, pour un filtre ou un select : ['en_attente' => 'En attente', …]. */
function statuts(string $domaine): array {
    return array_map(fn($s) => $s[0], STATUTS[$domaine] ?? []);
}

/**
 * Après l'enregistrement réussi d'un formulaire à brouillon local (data-brouillon="cle"), à appeler avant rediriger() :
 * la page suivante dira au navigateur d'oublier ce brouillon.
 */
function oublier_brouillon(string $cle): void {
    $_SESSION['brouillons_effaces'][] = $cle;
}

// ------------------------------------------------------------------ Listes : recherche, pagination, période, export

/** Texte de recherche d'une liste (GET q), 100 caractères au plus. */
function recherche_saisie(): string {
    return mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
}

/**
 * Condition SQL d'une recherche : la saisie est contenue dans l'une des colonnes texte ou, si elle ressemble à un
 * numéro (au moins 4 chiffres), dans l'une des colonnes téléphone. Renvoie ['(…)', valeurs], ou ['', []] sans saisie.
 */
function condition_recherche(string $saisie, array $colonnes, array $telephones = []): array {
    if ($saisie === '') {
        return ['', []];
    }
    $motif = '%' . addcslashes($saisie, '%_\\') . '%';
    $parties = array_map(fn($c) => "$c LIKE ?", $colonnes);
    $valeurs = array_fill(0, count($colonnes), $motif);
    $chiffres = preg_replace('/\D+/', '', $saisie);
    if ($telephones && strlen($chiffres) >= 4 && preg_match('/^[\d\s+().\/-]+$/', $saisie)) {
        $numero = normaliser_telephone($saisie) ?? ltrim($chiffres, '0');
        foreach ($telephones as $c) {
            $parties[] = "$c LIKE ?";
            $valeurs[] = '%' . $numero . '%';
        }
    }
    return ['(' . implode(' OR ', $parties) . ')', $valeurs];
}

/** Page demandée d'une liste (GET p), bornée au nombre de pages. */
function pagination(int $total, int $par_page = 25): array {
    $pages = max(1, (int) ceil($total / $par_page));
    $page = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    return ['page' => $page, 'pages' => $pages, 'par_page' => $par_page, 'decalage' => ($page - 1) * $par_page, 'total' => $total];
}

/**
 * Période choisie dans un rapport ou une liste (GET du, au ; ou GET periode = jour, semaine, mois, mois_dernier, annee).
 * Renvoie ['du' => 'AAAA-MM-JJ', 'au' => 'AAAA-MM-JJ', 'cle' => …, 'libelle' => …]. Par défaut : le mois en cours.
 */
function periode_saisie(string $defaut = 'mois'): array {
    $aujourdhui = new DateTimeImmutable('today');
    $du = date_saisie($_GET['du'] ?? '');
    $au = date_saisie($_GET['au'] ?? '');
    if ($du && $au && $du <= $au) {
        return ['du' => $du, 'au' => $au, 'cle' => 'libre', 'libelle' => 'Du ' . date_courte($du) . ' au ' . date_courte($au)];
    }
    $cle = (string) ($_GET['periode'] ?? $defaut);
    [$debut, $fin, $libelle] = match ($cle) {
        'jour' => [$aujourdhui, $aujourdhui, 'Aujourd\'hui'],
        'hier' => [$aujourdhui->modify('-1 day'), $aujourdhui->modify('-1 day'), 'Hier'],
        'semaine' => [$aujourdhui->modify('monday this week'), $aujourdhui, 'Cette semaine'],
        'mois_dernier' => [$aujourdhui->modify('first day of last month'), $aujourdhui->modify('last day of last month'), 'Le mois dernier'],
        'annee' => [$aujourdhui->setDate((int) $aujourdhui->format('Y'), 1, 1), $aujourdhui, 'Cette année'],
        default => [$aujourdhui->modify('first day of this month'), $aujourdhui, 'Ce mois-ci'],
    };
    if (!in_array($cle, ['jour', 'hier', 'semaine', 'mois_dernier', 'annee'], true)) {
        $cle = 'mois';
    }
    return ['du' => $debut->format('Y-m-d'), 'au' => $fin->format('Y-m-d'), 'cle' => $cle, 'libelle' => $libelle];
}

const PERIODES = ['jour' => 'Aujourd\'hui', 'hier' => 'Hier', 'semaine' => 'Cette semaine', 'mois' => 'Ce mois-ci',
                  'mois_dernier' => 'Le mois dernier', 'annee' => 'Cette année'];

/**
 * Envoie un fichier CSV lisible par Excel (UTF-8 avec BOM, séparateur « ; », nombres à virgule) puis termine la requête.
 * Les cellules commençant par = + - @ sont neutralisées (injection de formules).
 */
function exporter_csv(string $nom_fichier, array $entetes, iterable $lignes): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $nom_fichier) . '_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $sortie = fopen('php://output', 'w');
    fwrite($sortie, "\xEF\xBB\xBF");
    $nettoyer = function ($cellule) {
        if (is_float($cellule) || (is_string($cellule) && preg_match('/^-?\d+\.\d+$/', $cellule))) {
            return str_replace('.', ',', (string) $cellule);
        }
        $cellule = (string) $cellule;
        return preg_match('/^[=+\-@\t\r]/', $cellule) && !is_numeric($cellule) ? "'" . $cellule : $cellule;
    };
    fputcsv($sortie, $entetes, ';');
    foreach ($lignes as $ligne) {
        fputcsv($sortie, array_map($nettoyer, array_values($ligne)), ';');
    }
    fclose($sortie);
    exit;
}

/** Envoie un PDF produit par core/Pdf.php puis termine la requête. $telecharger = false : affichage dans le navigateur. */
function envoyer_pdf(string $contenu, string $nom_fichier, bool $telecharger = false): void {
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($telecharger ? 'attachment' : 'inline') . '; filename="' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $nom_fichier) . '.pdf"');
    header('Content-Length: ' . strlen($contenu));
    header('Cache-Control: private, no-store');
    echo $contenu;
    exit;
}

/** Réponse JSON (recherche d'articles au fil de la saisie…) puis fin de la requête. */
function repondre_json($donnees, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

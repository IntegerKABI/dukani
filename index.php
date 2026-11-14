<?php
// Point d'entrée unique : la page de l'adresse (/boutiques/ventes) choisit le contrôleur et l'action (config/routes/).
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/core/fonctions.php';
require __DIR__ . '/config/Connexion.php';

// Derrière un proxy qui termine le HTTPS (hébergeur, Cloudflare…), PHP ne voit que du HTTP : l'adresse publique du site
// (config « url_site » en https://) fait alors foi, pour que le cookie de session reste marqué « Secure ».
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || str_starts_with((string) config('url_site'), 'https://');
// Mode strict : un identifiant de session inventé ou volé avant la connexion est refusé (fixation de session).
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '28800');   // = Utilisateur::INACTIVITE
session_name('dukani');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
session_start();

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
// Appareil photo (photos d'articles, justificatifs) et position (point GPS facultatif d'une livraison) : ce site seulement.
header('Permissions-Policy: camera=(self), microphone=(), geolocation=(self), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');
// Aucune ressource externe, aucun style ni script en ligne : tout vient de assets/.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; "
     . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if ($https) {
    header('Strict-Transport-Security: max-age=31536000');
}

if (config('debug')) {
    ini_set('display_errors', '1');
}

spl_autoload_register(function ($classe) {
    foreach (['models', 'controllers', 'core'] as $dossier) {
        $fichier = __DIR__ . "/$dossier/$classe.php";
        if (is_file($fichier)) {
            require $fichier;
            return;
        }
    }
});

// Session fermée après 8 h sans activité, si le mot de passe a changé ailleurs, si le compte ou la boutique est
// désactivé ; les rôles sont relus en base à chaque requête (Utilisateur::verifierSession).
Utilisateur::verifierSession();

// Chaque module déclare ses routes dans config/routes/<module>.php : ['page' => ['Controleur', 'action'], …].
$routes = [];
foreach (glob(__DIR__ . '/config/routes/*.php') as $fichier_routes) {
    $routes += require $fichier_routes;
}

$page = page_courante();
// Identifiant d'une fiche porté par le chemin (« vente/3 ») : les contrôleurs le lisent, comme avant, dans $_GET['id'].
$id_du_chemin = chemin_demande()[1];
if ($id_du_chemin !== null) {
    $_GET['id'] = $id_du_chemin;
}

// Anciennes adresses (?page=vente&id=3 : favoris, liens déjà partagés) : renvoyées une fois pour toutes vers l'adresse
// propre (vente/3). Un POST n'est jamais redirigé : le formulaire serait perdu.
// « sauvegardes » est devenue « sauvegarde » : /sauvegardes est le dossier protégé des sauvegardes du serveur.
if (isset($_GET['page']) && page_du_chemin() === '' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    $page = ['sauvegardes' => 'sauvegarde'][$page] ?? $page;
    if (isset($routes[$page])) {
        $params = $_GET;
        unset($params['page']);
        header('Location: ' . url($page, $params), true, 301);
        exit;
    }
}
if (!isset($routes[$page])) {
    page_introuvable();
}

// Les pages de l'application ne sont jamais gardées en cache (téléphone partagé, bouton « retour » après déconnexion).
if (utilisateur()) {
    header('Cache-Control: no-store, private');
}

[$classe, $action] = $routes[$page];
try {
    (new $classe())->$action();
    // Mesure d'audience (models/Visite.php) : arrivée ici, l'action a affiché une page ; une redirection, un export ou une
    // erreur ont terminé la requête avant. Visite::noter ne compte que les pages GET affichées en entier (code 200).
    Visite::noter($page);
} catch (ErreurMetier $e) {
    // Règle de gestion refusée (stock insuffisant, montant supérieur au solde…) : rien n'est enregistré,
    // le message est affiché et l'utilisateur revient au formulaire, sa saisie conservée.
    if (bdd()->inTransaction()) {
        bdd()->rollBack();
    }
    if (est_post()) {
        garder_saisie();
    }
    flash('erreur', $e->getMessage());
    rediriger(page_precedente(page_d_accueil()));
} catch (Throwable $e) {
    if (bdd()->inTransaction()) {
        bdd()->rollBack();
    }
    error_log('Dukani [' . $page . '] ' . get_class($e) . ' : ' . $e->getMessage() . ' — ' . $e->getFile() . ':' . $e->getLine());
    if (config('debug')) {
        throw $e;
    }
    http_response_code(500);
    vue('erreurs/500', [], 'Erreur');
}

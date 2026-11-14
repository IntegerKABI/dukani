<?php
/**
 * En-tête commun à toutes les pages, inclus par vue() avant la vue.
 * Variables reçues : $titre_page (string), $gabarit ('public' | 'app'), $module (1er segment du nom de la vue).
 * Facultatives, à passer dans les données de vue() :
 *   'scripts' => ['lignes']        scripts supplémentaires de assets/js/ (sans extension), chargés après app.js ;
 *   'styles'  => ['…']             feuilles supplémentaires de assets/css/ ;
 *   'description_page' => '…'      description pour les moteurs de recherche (pages publiques) ;
 *   'brouillon_efface' => 'cle'    brouillon local à oublier (voir data-brouillon dans docs/DESIGN.md).
 * assets/css/<module>.css et assets/js/<module>.js sont chargés d'office s'ils existent.
 * Tout est enfermé dans une fonction : aucune variable du gabarit ne déborde sur celles de la vue.
 */
(static function (array $v): void {
    $titre_page = (string) ($v['titre_page'] ?? '');
    $u = utilisateur();
    $est_app = ($v['gabarit'] ?? 'public') === 'app' && $u !== null;
    $boutique = $est_app ? boutique() : null;
    $nom_app = (string) config('app_nom');
    $racine = dirname(__DIR__, 2);

    // Compléments de module : un fichier par module, plus ceux que la vue demande.
    $noms = fn(array $liste) => array_values(array_unique(array_filter($liste, fn($n) => is_string($n) && preg_match('/^[a-z0-9_\-]+$/', $n) && $n !== 'app')));
    $styles = array_filter($noms(array_merge([$v['module'] ?? ''], (array) ($v['styles'] ?? []))), fn($n) => is_file("$racine/assets/css/$n.css"));
    // Le guide de style montre aussi les lignes de saisie : il charge lignes.js sans que son contrôleur ait à le demander.
    $demandes = array_merge((array) ($v['scripts'] ?? []), ($v['module'] ?? '') === 'guide' ? ['lignes'] : []);
    $scripts = array_filter($noms(array_merge($demandes, [$v['module'] ?? ''])), fn($n) => is_file("$racine/assets/js/$n.js"));

    // Brouillons locaux à oublier après un envoi réussi : clé passée par la vue, ou déposée en session avant la redirection.
    $brouillons = array_merge((array) ($v['brouillon_efface'] ?? []), (array) ($_SESSION['brouillons_effaces'] ?? []));
    unset($_SESSION['brouillons_effaces']);
    $brouillons = array_filter($brouillons, fn($c) => is_string($c) && preg_match('/^[A-Za-z0-9_\-]+$/', $c));

    $titre_complet = $titre_page !== '' ? $titre_page . ' · ' . $nom_app : $nom_app . ' – ' . config('slogan');
    $description = (string) ($v['description_page'] ?? 'Dukani : le logiciel libre de gestion de boutique. Stock par variante, ventes et acomptes, livraisons, caisse et rapports en dollars et en francs congolais, depuis un téléphone.');
    $portee = $u ? 'b' . (int) ($u['boutique_id'] ?? 0) . '-u' . (int) $u['id'] : 'public';

    // Les erreurs d'un même envoi sont réunies en une seule notification : moins de place sur téléphone.
    $afficher_flashs = static function (): void {
        $flashs = flashs();
        $erreurs = array_column(array_filter($flashs, fn($f) => $f['type'] === 'erreur'), 'message');
        $autres = array_filter($flashs, fn($f) => $f['type'] !== 'erreur');
        $croix = '<button type="button" class="flash-fermer" data-fermer-flash aria-label="Fermer">' . icone('fermer', 18) . '</button>';
        if ($erreurs) {
            echo '<div class="flash flash-erreur" role="alert">', icone('erreur'), '<div class="flash-corps">';
            if (count($erreurs) > 1) {
                echo '<ul class="flash-liste">';
                foreach ($erreurs as $m) {
                    echo '<li>', e($m), '</li>';
                }
                echo '</ul>';
            } else {
                echo '<p>', e($erreurs[0]), '</p>';
            }
            echo '</div>', $croix, '</div>';
        }
        foreach ($autres as $f) {
            $type = in_array($f['type'], ['succes', 'info', 'alerte'], true) ? $f['type'] : 'info';
            echo '<div class="flash flash-', $type, '">', icone($type), '<div class="flash-corps"><p>', e($f['message']), '</p></div>', $croix, '</div>';
        }
    };
    $bandeau_hors_ligne = '<div class="hors-ligne" data-hors-ligne hidden role="status">' . icone('hors-ligne')
        . '<span>Hors connexion : vous pouvez préparer un brouillon, la validation attendra le retour d\'Internet.</span></div>';
    ?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($titre_complet) ?></title>
    <?php if ($est_app || http_response_code() !== 200): ?>
    <meta name="robots" content="noindex">
    <?php else: ?>
    <meta name="description" content="<?= e($description) ?>">
    <?php endif; ?>
    <meta name="theme-color" content="#014086">
    <meta name="format-detection" content="telephone=no">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="<?= e($nom_app) ?>">
    <link rel="manifest" href="<?= e(base_url()) ?>manifest.webmanifest">
    <link rel="icon" href="<?= asset('img/icone.svg') ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="<?= asset('img/icone-180.png') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <?php foreach ($styles as $nom): ?>
    <link rel="stylesheet" href="<?= asset("css/$nom.css") ?>">
    <?php endforeach; ?>
    <script src="<?= asset('js/app.js') ?>" defer></script>
    <?php foreach ($scripts as $nom): ?>
    <script src="<?= asset("js/$nom.js") ?>" defer></script>
    <?php endforeach; ?>
</head>
<body<?= $est_app ? ' class="app"' : '' ?> data-portee="<?= e($portee) ?>"<?= $brouillons ? ' data-brouillon-efface="' . e(implode(' ', $brouillons)) . '"' : '' ?>>
<a class="evitement" href="#contenu">Aller au contenu</a>
<?php if ($est_app):
    $menu = menu_application();
    if (!empty($u['plateforme'])) {
        $menu[] = ['page' => 'plateforme', 'libelle' => 'Plateforme', 'icone' => 'boutique', 'actives' => ['plateforme'], 'compteur' => 0];
        $menu[] = ['page' => 'plateforme-visites', 'libelle' => 'Visites', 'icone' => 'rapports', 'actives' => ['plateforme-visites'], 'compteur' => 0];
    }
    $accueil_app = page_d_accueil();
    $roles = array_map(fn($r) => Permission::ROLES_COURTS[$r] ?? ucfirst(str_replace('_', ' ', (string) $r)), (array) ($u['roles'] ?? []));
    if (!$roles && !empty($u['plateforme'])) {
        $roles = ['Administrateur de la plateforme'];
    }
    $mots = preg_split('/\s+/u', trim((string) $u['nom'])) ?: [];
    $initiales = mb_strtoupper(mb_substr($mots[0] ?? '', 0, 1) . mb_substr($mots[1] ?? '', 0, 1));
    ?>
<header class="barre-haut">
    <a href="<?= e($accueil_app) ?>" class="barre-haut-marque" aria-label="<?= e($nom_app) ?>, accueil">
        <img src="<?= asset('img/icone.svg') ?>" alt="" width="32" height="32">
    </a>
    <div class="barre-haut-titre">
        <strong><?= e($boutique['nom'] ?? $nom_app) ?></strong>
        <?php if ($titre_page !== ''): ?><span><?= e($titre_page) ?></span><?php endif; ?>
    </div>
    <a href="#lateral" class="bouton bouton-icone" role="button" data-tiroir aria-controls="lateral" aria-expanded="false" aria-label="Ouvrir le menu"><?= icone('menu', 24) ?></a>
</header>

<aside class="lateral" id="lateral" aria-label="Menu de l'application">
    <div class="lateral-tete">
        <a href="<?= e($accueil_app) ?>" class="lateral-marque" aria-label="<?= e($nom_app) ?>, accueil">
            <img src="<?= asset('img/logo-blanc.svg') ?>" alt="<?= e($nom_app) ?>" width="131" height="30">
        </a>
        <a href="#contenu" class="bouton bouton-icone lateral-fermer" role="button" data-tiroir-fermer aria-label="Fermer le menu"><?= icone('fermer', 22) ?></a>
    </div>
    <?php if ($boutique): ?>
    <div class="lateral-boutique">
        <?= icone('boutique', 22) ?>
        <div>
            <strong><?= e($boutique['nom']) ?></strong>
            <span><?= e(implode(' · ', array_filter([(string) ($boutique['ville'] ?? ''), (string) ($boutique['devise_principale'] ?? '')]))) ?></span>
        </div>
    </div>
    <?php endif; ?>
    <nav class="menu-app" aria-label="Rubriques">
        <?php foreach ($menu as $entree): $courante = actif(...$entree['actives']) !== ''; ?>
        <a href="<?= e(url($entree['page'])) ?>"<?= $courante ? ' class="actif" aria-current="page"' : '' ?>>
            <?= icone($entree['icone']) ?>
            <span><?= e($entree['libelle']) ?></span>
            <?php if (!empty($entree['compteur'])): ?><span class="compteur"><?= (int) $entree['compteur'] ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </nav>
    <div class="lateral-compte">
        <span class="avatar" aria-hidden="true"><?= e($initiales) ?></span>
        <a href="<?= e(url('profil')) ?>" class="lateral-compte-texte" title="Mon compte">
            <strong><?= e($u['nom']) ?></strong>
            <span><?= e(implode(', ', $roles)) ?></span>
        </a>
        <form method="post" action="<?= e(url('deconnexion')) ?>">
            <?= csrf_champ() ?>
            <button class="bouton bouton-icone" aria-label="Se déconnecter" title="Se déconnecter"><?= icone('deconnexion') ?></button>
        </form>
    </div>
</aside>
<a href="#contenu" class="voile" data-tiroir-fermer tabindex="-1" aria-label="Fermer le menu"></a>

<div class="contenu">
    <?= $bandeau_hors_ligne ?>
    <main class="page" id="contenu" tabindex="-1">
        <div class="flashs" data-flashs role="status"><?php $afficher_flashs(); ?></div>
<?php else: ?>
<?php
    // Bouton d'action de l'en-tête : la suite la plus utile pour la personne qui regarde la page.
    $ouvert = (bool) config('inscriptions_ouvertes');
    if ($u) {
        $action = [page_d_accueil(), 'Ouvrir ma boutique', 'boutique'];
    } elseif ($ouvert && page_courante() !== 'inscription') {
        $action = [url('inscription'), 'Créer ma boutique', 'boutique'];
    } else {
        $action = [url('connexion'), 'Se connecter', 'cadenas'];
    }
    // Les rubriques sont des ancres de la page d'accueil : depuis une autre page publique, le lien y ramène.
    $rubriques = ['fonctions' => 'Fonctions', 'debuter' => 'Pour commencer', 'libre' => 'Logiciel libre'];
    ?>
<header class="site-tete" data-site-tete>
    <div class="site-barre">
        <div class="conteneur site-barre-ligne">
            <p>Logiciel libre de gestion de boutique · dollars et francs congolais</p>
            <nav aria-label="Liens utiles">
                <a href="<?= e(url('confidentialite')) ?>">Confidentialité</a>
                <?php if (config('depot_source')): ?><a href="<?= e(config('depot_source')) ?>" rel="noopener">Code source</a><?php endif; ?>
                <?php if (!$u): ?><a href="<?= e(url('connexion')) ?>" class="site-barre-fort">Connexion</a><?php endif; ?>
            </nav>
        </div>
    </div>
    <div class="conteneur site-tete-ligne">
        <a href="<?= e(url()) ?>" class="site-marque" aria-label="<?= e($nom_app) ?>, accueil">
            <img src="<?= asset('img/logo.svg') ?>" alt="<?= e($nom_app) ?>" width="140" height="32">
        </a>
        <nav class="site-nav" id="site-menu" aria-label="Navigation principale">
            <a href="<?= e(url()) ?>"<?= page_courante() === 'accueil' ? ' class="actif" aria-current="page"' : '' ?>>Accueil</a>
            <?php foreach ($rubriques as $ancre => $libelle): ?>
            <a href="<?= e(url() . '#' . $ancre) ?>"><?= e($libelle) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="site-actions">
            <a href="<?= e($action[0]) ?>" class="bouton site-action"><?= icone($action[2], 18) ?> <?= e($action[1]) ?></a>
            <a href="#site-menu" class="site-menu-bouton" role="button" data-menu-site aria-controls="site-menu" aria-expanded="false" aria-label="Ouvrir le menu"><?= icone('menu', 24) ?></a>
        </div>
    </div>
</header>
<?= $bandeau_hors_ligne ?>
<main id="contenu" tabindex="-1">
    <div class="conteneur"><div class="flashs espace-haut" data-flashs role="status"><?php $afficher_flashs(); ?></div></div>
<?php endif; ?>
<?php
})(get_defined_vars());

<?php
// Paramètres généraux de Dukani.
// Les valeurs propres à un serveur (base de données, URL) se surchargent dans config/config.local.php,
// qui n'est pas versionné. Aucun secret ne doit figurer ici.
$config = [
    'app_nom' => 'Dukani',
    'slogan' => 'Votre boutique, bien tenue.',
    'fuseau' => 'Africa/Lubumbashi',
    // Adresse publique du site (origine seule, sans chemin), ex. 'https://app.exemple.com'. Vide en local.
    'url_site' => '',
    // true : les erreurs PHP s'affichent à l'écran (développement uniquement).
    'debug' => false,
    // false : la page « Créer ma boutique » est fermée (instance privée d'une seule boutique).
    'inscriptions_ouvertes' => true,
    // Contact affiché sur la page d'accueil et dans le pied de page (vide = non affiché).
    'contact_email' => '',
    'contact_whatsapp' => '',                 // format wa.me, sans « + »
    // Adresse du dépôt du code source (liens « Code source » de l'en-tête, du pied de page et de la section
    // « Logiciel libre » de l'accueil ; vide = non affichés). Une version modifiée indique son propre dépôt.
    'depot_source' => 'https://github.com/IntegerKABI/dukani',
    // Dossier des fichiers déposés (photos, justificatifs), hors du web. Vide = fichiers/ dans le projet en local,
    // ou dukani_fichiers à côté de public_html quand dukani.config.php existe (hébergement mutualisé).
    'dossier_fichiers' => '',
    // Dossier des sauvegardes produites par scripts/sauvegarder.php. Vide = sauvegardes/ à côté du dossier des fichiers.
    'dossier_sauvegardes' => '',
    // Nombre de sauvegardes conservées par scripts/sauvegarder.php (les plus anciennes sont supprimées).
    'sauvegardes_a_garder' => 14,
    // Chemins de mysqldump et de mysql (scripts/sauvegarder.php, scripts/restaurer.php). Vide = recherche automatique
    // (PATH, XAMPP, /usr/bin) ; introuvables ou interdits par l'hébergeur : export et restauration en PHP pur.
    'mysqldump' => '',
    'mysql' => '',
    // Taille maximale d'un fichier déposé, en octets (photo d'article, facture, reçu).
    'depot_taille_max' => 8 * 1024 * 1024,
    // Espace total des fichiers déposés par UNE boutique, en octets (500 Mo) : protège le disque partagé par toutes.
    'depot_quota_boutique' => 500 * 1024 * 1024,
    // Durée de conservation des statistiques de visites (anonymes), en jours : au-delà, elles sont effacées (models/Visite.php).
    'visites_conservation_jours' => 730,
    'db' => [
        'hote' => 'localhost',
        'nom' => 'dukani',
        'utilisateur' => 'root',
        'mot_de_passe' => '',
    ],
];

// En local : config/config.local.php. Sur un hébergement mutualisé : dukani.config.php à côté de public_html,
// hors de portée du web et des déploiements Git.
foreach ([__DIR__ . '/config.local.php', dirname(__DIR__, 2) . '/dukani.config.php'] as $fichier_local) {
    if (is_file($fichier_local)) {
        $config = array_replace_recursive($config, require $fichier_local);
        break;
    }
}

// Tests automatisés : tests/lancer.php désigne une base jetable par cette variable d'environnement.
if (getenv('DUKANI_BDD')) {
    $config['db']['nom'] = getenv('DUKANI_BDD');
}

return $config;

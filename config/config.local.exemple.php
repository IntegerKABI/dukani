<?php
// Modèle de configuration d'un serveur. En local : le copier en config/config.local.php.
// Sur un hébergement mutualisé (Hostinger…) : le copier en dukani.config.php À CÔTÉ de public_html (hors du web,
// conservé par les déploiements Git). Ne jamais le versionner. Seules les clés présentes ici remplacent
// celles de config/config.php.
return [
    // Adresse publique du site, sans « / » final.
    'url_site' => 'https://app.exemple.com',
    // true uniquement sur un poste de développement.
    'debug' => false,
    // false pour une instance réservée à une seule boutique (plus de page « Créer ma boutique »).
    'inscriptions_ouvertes' => true,
    'contact_email' => '',
    'contact_whatsapp' => '',
    // Dépôt du code source : laisser 'https://github.com/IntegerKABI/dukani' (valeur par défaut), ou l'adresse
    // de votre propre dépôt si vous diffusez une version modifiée ; '' masque les liens « Code source ».
    'depot_source' => 'https://github.com/IntegerKABI/dukani',
    // Sauvegardes (scripts/sauvegarder.php, voir docs/SAUVEGARDE.md). Dossier : vide = sauvegardes/ à côté du dossier
    // des fichiers déposés ; indiquez de préférence un dossier hors du site. Nombre de sauvegardes gardées : 14 par défaut.
    'dossier_sauvegardes' => '',
    'sauvegardes_a_garder' => 14,
    // Chemins de mysqldump et de mysql si la recherche automatique ne les trouve pas
    // (XAMPP : 'C:/xampp/mysql/bin/mysqldump.exe' et 'C:/xampp/mysql/bin/mysql.exe').
    'mysqldump' => '',
    'mysql' => '',
    'db' => [
        'hote' => 'localhost',
        'nom' => 'u000000000_dukani',
        'utilisateur' => 'u000000000_dukani',
        'mot_de_passe' => '',
    ],
];

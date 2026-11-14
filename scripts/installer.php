<?php
// Installe ou met à jour la base de Dukani : crée la base au besoin puis exécute sql/schema.sql (rejouable sans perte).
// Options : --demo           crée la boutique de démonstration « Boutique Démo » avec ses comptes par rôle et ses
//                            données fictives (scripts/donnees_demo.php), si elle n'existe pas encore ;
//           --reinitialiser  SUPPRIME la base avant de la recréer (développement uniquement).
// Usage : php scripts/installer.php [--demo] [--reinitialiser]
if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}
require dirname(__DIR__) . '/core/fonctions.php';

$db = config('db');
$pdo = new PDO("mysql:host={$db['hote']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'],
               [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if (in_array('--reinitialiser', $argv, true)) {
    $pdo->exec("DROP DATABASE IF EXISTS `{$db['nom']}`");
    echo "Base supprimée.\n";
}

// La base porte le nom de la configuration (hébergement mutualisé : créée dans le panneau, sans droit de création) :
// on ignore les lignes CREATE DATABASE / USE du schéma, écrites pour une installation à la main.
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['nom']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // La base existe déjà et seul son utilisateur y a accès.
}
$pdo->exec("USE `{$db['nom']}`");
$schema = preg_replace('/^(CREATE DATABASE|USE)\b[^;]*;/mi', '', file_get_contents(dirname(__DIR__) . '/sql/schema.sql'));
$pdo->exec($schema);
echo "Schéma en place (base « {$db['nom']} »).\n";

if (in_array('--demo', $argv, true)) {
    require dirname(__DIR__) . '/config/Connexion.php';
    spl_autoload_register(function ($classe) {
        foreach (['models', 'core'] as $dossier) {
            $fichier = dirname(__DIR__) . "/$dossier/$classe.php";
            if (is_file($fichier)) {
                require $fichier;
                return;
            }
        }
    });
    require __DIR__ . '/donnees_demo.php';
    charger_demo();
}
echo "Terminé.\n";

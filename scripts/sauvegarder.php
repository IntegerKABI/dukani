<?php
// Sauvegarde complète de l'instance : toute la base (toutes les boutiques) + les fichiers déposés (photos, justificatifs).
// À lancer chaque nuit par une tâche planifiée (voir docs/SAUVEGARDE.md), puis à copier HORS du serveur.
//
// Usage : php scripts/sauvegarder.php [options]
//   --dossier=CHEMIN   dossier de destination (défaut : config 'dossier_sauvegardes', sinon sauvegardes/)
//   --garder=N         nombre de sauvegardes conservées (défaut : config 'sauvegardes_a_garder', 14) ; 0 = tout garder
//   --sans-fichiers    ne pas archiver les fichiers déposés (base seule)
//   --php              export en PHP pur, sans mysqldump (essai du mode « hébergement mutualisé »)
//   --silencieux       n'affiche que les erreurs (tâche planifiée)
//
// Produit <base>_AAAAMMJJ-HHMMSS.sql.gz et <base>_AAAAMMJJ-HHMMSS_fichiers.tar.gz.
// Code de sortie : 0 si la sauvegarde est complète, 1 sinon (la tâche planifiée peut alerter).
if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}
require dirname(__DIR__) . '/core/fonctions.php';
require dirname(__DIR__) . '/models/Sauvegarde.php';

$options = ['php' => in_array('--php', $argv, true), 'sans_fichiers' => in_array('--sans-fichiers', $argv, true)];
$silencieux = in_array('--silencieux', $argv, true);
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--dossier=(.+)$/', $argument, $m)) {
        $options['dossier'] = $m[1];
    } elseif (preg_match('/^--garder=(\d+)$/', $argument, $m)) {
        $options['garder'] = (int) $m[1];
    } elseif (!in_array($argument, ['--php', '--sans-fichiers', '--silencieux'], true)) {
        fwrite(STDERR, "Option inconnue : $argument\nUsage : php scripts/sauvegarder.php [--dossier=CHEMIN] [--garder=N] [--sans-fichiers] [--php] [--silencieux]\n");
        exit(1);
    }
}
if (!extension_loaded('zlib')) {
    fwrite(STDERR, "L'extension PHP zlib est nécessaire à la compression des sauvegardes.\n");
    exit(1);
}

$dire = function (string $message) use ($silencieux): void {
    if (!$silencieux) {
        echo $message . "\n";
    }
};

$debut = microtime(true);
try {
    $r = Sauvegarde::creer($options, $dire);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ÉCHEC de la sauvegarde : ' . $e->getMessage() . "\n");
    exit(1);
}

$lignes = array_sum($r['tables']);
$dire('Base : ' . $r['base'] . ' (' . taille_fichier((int) filesize($r['base'])) . ', ' . count($r['tables']) . ' tables, '
    . number_format($lignes, 0, ',', ' ') . ' lignes, méthode ' . $r['methode'] . ')');
if ($r['fichiers'] !== null) {
    $dire('Fichiers : ' . $r['fichiers'] . ' (' . taille_fichier((int) filesize($r['fichiers'])) . ', ' . $r['pieces'] . ' fichier(s))');
} elseif (empty($options['sans_fichiers'])) {
    $dire('Fichiers : aucun fichier déposé pour l\'instant (dossier ' . dossier_prive() . ' absent).');
}
foreach ($r['supprimes'] as $ancien) {
    $dire('Rotation : ' . basename($ancien) . ' supprimé');
}
$dire('Sauvegarde terminée en ' . number_format(microtime(true) - $debut, 1, ',', ' ') . ' s. Copiez ces fichiers hors du serveur.');
exit(0);

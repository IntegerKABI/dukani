<?php
// Restaure une sauvegarde produite par scripts/sauvegarder.php, puis vérifie ce qui a été restauré
// (nombre de tables, nombre de lignes de chaque table, comparés à ce que la sauvegarde annonçait).
//
// Usage : php scripts/restaurer.php <fichier.sql.gz> [options]
//   --base=NOM          base de destination (défaut : celle de la configuration). Pour un essai : --base=dukani_restauration
//   --oui               ne demande pas de confirmation (automatisation) ; sans elle, il faut retaper le nom de la base
//   --fichiers=DOSSIER  extrait aussi l'archive des fichiers déposés de la même sauvegarde (…_fichiers.tar.gz) dans DOSSIER
//   --php               restauration en PHP pur, sans le client mysql (essai du mode « hébergement mutualisé »)
//
// ATTENTION : les tables de la sauvegarde REMPLACENT celles du même nom dans la base de destination.
// Code de sortie : 0 si tout est restauré et conforme, 1 en cas d'échec ou d'écart.
if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}
require dirname(__DIR__) . '/core/fonctions.php';
require dirname(__DIR__) . '/models/Sauvegarde.php';

$usage = "Usage : php scripts/restaurer.php <fichier.sql.gz> [--base=NOM] [--oui] [--fichiers=DOSSIER] [--php]\n";
$fichier = null;
$base = (string) config('db')['nom'];
$dossier_fichiers = null;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--base=(.+)$/', $argument, $m)) {
        $base = $m[1];
    } elseif (preg_match('/^--fichiers=(.+)$/', $argument, $m)) {
        $dossier_fichiers = $m[1];
    } elseif (in_array($argument, ['--oui', '--php'], true)) {
        continue;
    } elseif ($argument[0] !== '-' && $fichier === null) {
        $fichier = $argument;
    } else {
        fwrite(STDERR, "Option inconnue : $argument\n$usage");
        exit(1);
    }
}
if ($fichier === null) {
    fwrite(STDERR, $usage);
    exit(1);
}
if (!is_file($fichier)) {
    fwrite(STDERR, "Fichier de sauvegarde introuvable : $fichier\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $base)) {
    fwrite(STDERR, "Nom de base invalide : $base (lettres, chiffres et « _ » seulement).\n");
    exit(1);
}

// Ce que contient déjà la base de destination : on prévient avant d'écraser.
$existant = 0;
try {
    $existant = count(Sauvegarde::compterLignes($base));
} catch (Throwable $e) {
    // La base n'existe pas encore : elle sera créée.
}
echo "Sauvegarde : $fichier (" . taille_fichier((int) filesize($fichier)) . ")\n";
echo "Destination : base « $base »" . ($existant ? " — elle contient déjà $existant table(s), qui seront REMPLACÉES" : ' (vide ou à créer)') . "\n";

if (!in_array('--oui', $argv, true)) {
    echo "Pour confirmer, tapez le nom de la base de destination : ";
    $saisie = trim((string) fgets(STDIN));
    if ($saisie !== $base) {
        fwrite(STDERR, "Restauration abandonnée : rien n'a été modifié.\n");
        exit(1);
    }
}

$debut = microtime(true);
try {
    $r = Sauvegarde::restaurer($fichier, $base, ['php' => in_array('--php', $argv, true)], function (string $message): void {
        echo $message . "\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR, 'ÉCHEC de la restauration : ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\nVérification de la base « $base » (méthode {$r['methode']})"
   . ($r['date'] ? ', sauvegarde du ' . date('d/m/Y à H:i:s', strtotime($r['date'])) : '') . " :\n";
printf("  %-28s %10s %10s\n", 'Table', 'Attendu', 'Restauré');
foreach ($r['tables'] as $table => $lignes) {
    $attendu = $r['attendu'][$table] ?? null;
    printf("  %-28s %10s %10d%s\n", $table, $attendu === null ? '—' : (string) $attendu, $lignes, isset($r['ecarts'][$table]) ? '   <-- ÉCART' : '');
}
foreach ($r['ecarts'] as $table => [$attendu, $trouve]) {
    if ($trouve === null) {
        printf("  %-28s %10d %10s   <-- TABLE ABSENTE\n", $table, $attendu, '—');
    }
}
echo '  ' . count($r['tables']) . ' table(s), ' . number_format(array_sum($r['tables']), 0, ',', ' ') . " ligne(s) restaurées.\n";

$code = 0;
if ($r['conforme'] === true) {
    echo "Résultat : CONFORME — chaque table contient le nombre de lignes annoncé par la sauvegarde.\n";
} elseif ($r['conforme'] === false) {
    echo 'Résultat : ' . count($r['ecarts']) . " ÉCART(S) entre la sauvegarde et la base restaurée (voir ci-dessus).\n";
    $code = 1;
} else {
    echo "Résultat : restauré. Cette sauvegarde ne porte pas de ligne de vérification (elle ne vient pas de sauvegarder.php) : comparez les nombres à la main.\n";
}

if ($dossier_fichiers !== null) {
    $archive = preg_replace('/\.sql(\.gz)?$/', '_fichiers.tar.gz', $fichier);
    if (!is_file($archive)) {
        fwrite(STDERR, "Archive des fichiers introuvable : $archive\n");
        $code = 1;
    } else {
        try {
            $n = Sauvegarde::extraireArchive($archive, $dossier_fichiers, $ignores);
            echo "Fichiers déposés : $n fichier(s) extrait(s) de " . basename($archive) . " dans $dossier_fichiers\n";
            if ($ignores > 0) {
                echo "  $ignores entrée(s) de l'archive IGNORÉE(S) : leur nom n'est pas celui d'un fichier déposé par l'application "
                   . "(b<boutique>/<32 caractères hexadécimaux>.jpg|png|webp|pdf, ou le .htaccess de la racine).\n";
            }
        } catch (Throwable $e) {
            fwrite(STDERR, 'ÉCHEC de l\'extraction des fichiers : ' . $e->getMessage() . "\n");
            $code = 1;
        }
    }
}
echo 'Terminé en ' . number_format(microtime(true) - $debut, 1, ',', ' ') . " s.\n";
exit($code);

<?php
// Lance les tests automatisés. Chaque fichier tests/test_<module>.php tourne dans son propre processus, sur sa propre
// base jetable « dukani_test_<module> » (créée, remplie d'une boutique d'essai, puis supprimée).
//   php tests/lancer.php            tous les tests
//   php tests/lancer.php ventes     seulement tests/test_ventes.php
//   php tests/lancer.php ventes --garder   conserve la base après le test (pour l'inspecter)
if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}
$module = isset($argv[1]) && $argv[1][0] !== '-' ? preg_replace('/[^a-z0-9_]/', '', strtolower($argv[1])) : null;

if ($module === null) {
    $echecs = 0;
    foreach (glob(__DIR__ . '/test_*.php') as $fichier) {
        $nom = substr(basename($fichier, '.php'), 5);
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($nom), $code);
        $echecs += $code === 0 ? 0 : 1;
    }
    echo $echecs ? "\n=== $echecs fichier(s) de test en échec ===\n" : "\n=== Tous les tests passent ===\n";
    exit($echecs ? 1 : 0);
}

$fichier = __DIR__ . "/test_$module.php";
if (!is_file($fichier)) {
    exit("Test introuvable : tests/test_$module.php\n");
}
$base = 'dukani_test_' . $module;
putenv('DUKANI_BDD=' . $base);

require dirname(__DIR__) . '/core/fonctions.php';
$db = config('db');
$pdo = new PDO("mysql:host={$db['hote']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `$base`");
$pdo->exec("CREATE DATABASE `$base` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$base`");
$pdo->exec(preg_replace('/^(CREATE DATABASE|USE)\b[^;]*;/mi', '', file_get_contents(dirname(__DIR__) . '/sql/schema.sql')));
$pdo = null;

require dirname(__DIR__) . '/config/Connexion.php';
spl_autoload_register(function ($classe) {
    foreach (['models', 'controllers', 'core'] as $dossier) {
        $f = dirname(__DIR__) . "/$dossier/$classe.php";
        if (is_file($f)) {
            require $f;
            return;
        }
    }
});
require __DIR__ . '/outils.php';
$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

// Boutique d'essai (USD, taux 2 800) avec un compte par rôle, et une seconde boutique pour les tests d'étanchéité.
[$boutique, $admin] = Boutique::creer('Boutique Test', 'Bukavu', 'USD', 'Admin Test', '243990000101', null, 'mot-de-passe-test');
bdd()->prepare('UPDATE boutiques SET taux_usd_cdf = 2800, remise_max_vendeur = 5 WHERE id = ?')->execute([$boutique]);
$GLOBALS['boutique_test'] = $boutique;
$GLOBALS['comptes_test'] = ['admin' => ['id' => $admin, 'nom' => 'Admin Test', 'telephone' => '243990000101']];
foreach (['gerant' => 2, 'vendeur' => 3, 'magasinier' => 4, 'livreur' => 5] as $role => $n) {
    $telephone = '24399000010' . $n;
    $id = Utilisateur::creer($boutique, ucfirst($role) . ' Test', $telephone, null, 'mot-de-passe-test', [$role]);
    $GLOBALS['comptes_test'][$role] = ['id' => $id, 'nom' => ucfirst($role) . ' Test', 'telephone' => $telephone];
}
[$GLOBALS['autre_boutique_test'], $GLOBALS['autre_admin_test']] =
    Boutique::creer('Autre Boutique', 'Goma', 'USD', 'Autre Admin', '243990001000', null, 'mot-de-passe-test');

echo "\n=== test_$module ===\n";
connecter_comme('admin');
try {
    require $fichier;
} catch (Throwable $e) {
    if (bdd()->inTransaction()) {
        bdd()->rollBack();
    }
    $GLOBALS['tests']['echecs'][] = 'Exception non prévue : ' . get_class($e) . ' — ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
    echo '    ÉCHEC ' . end($GLOBALS['tests']['echecs']) . "\n";
}

if (!in_array('--garder', $argv, true)) {
    bdd()->exec("DROP DATABASE IF EXISTS `$base`");
}
$echecs = $GLOBALS['tests']['echecs'];
echo "\n  " . $GLOBALS['tests']['ok'] . ' vérification(s) réussie(s), ' . count($echecs) . " en échec.\n";
foreach ($echecs as $e) {
    echo "  - $e\n";
}
exit($echecs ? 1 : 0);

<?php
// Plateforme : mesure d'audience sans donnée personnelle (models/Visite.php) et page « Visites » de l'administrateur de la plateforme.

$telephone = 'Mozilla/5.0 (Linux; Android 13; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36';
$bureau = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
$tablette = 'Mozilla/5.0 (Linux; Android 12; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
$cubot = 'Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';
$aujourdhui = date('Y-m-d');
$nombre = fn(string $sql, array $v = []) => (int) valeur_sql($sql, $v);
$_SERVER['HTTP_HOST'] = 'localhost';

section('Visites : un visiteur du site public');
verifier(Visite::enregistrer('accueil', '41.243.1.10', $telephone, 'https://www.google.com/search?q=boutique+bukavu', null), 'Première page d\'un visiteur : comptée');
verifier(Visite::enregistrer('inscription', '41.243.1.10', $telephone, 'http://localhost/boutiques/accueil', null), 'Deuxième page du même visiteur : comptée');
egal(1, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]), 'Deux pages le même jour : un seul visiteur');
egal(2, $nombre('SELECT SUM(pages_vues) FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]), '… et deux pages vues');
egal('google.com', valeur_sql('SELECT provenance FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]),
     'Provenance : le site de la première page, sans « www. » ni la recherche ; le lien interne suivant ne la remplace pas');
egal('mobile', valeur_sql('SELECT appareil FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]), 'Appareil reconnu : téléphone');
egal(1, $nombre("SELECT vues FROM visites_pages WHERE jour = ? AND page = 'inscription' AND espace = 'public'", [$aujourdhui]), 'Page « inscription » comptée dans l\'espace public');

$colonnes = array_column(bdd()->query('SHOW COLUMNS FROM visites')->fetchAll(), 'Field');
verifier(!array_intersect(['ip', 'adresse_ip', 'agent', 'user_agent', 'navigateur', 'utilisateur_id', 'url'], $colonnes),
         'La table des visites n\'a aucune colonne pour l\'adresse IP, le navigateur, le compte ou l\'adresse complète');
$visiteur = (string) valeur_sql('SELECT visiteur FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]);
verifier(strlen($visiteur) === 32 && !str_contains(substr(hash('sha256', 'public:41.243.1.10|' . $telephone), 0, 32), $visiteur),
         'Le visiteur n\'est connu que par une empreinte salée (pas l\'empreinte nue de son adresse et de son navigateur)');
egal(0, $nombre("SELECT COUNT(*) FROM visites WHERE provenance LIKE '%bukavu%' OR provenance LIKE '%?%'"), 'La recherche faite sur le site d\'origine n\'est pas gardée');

verifier(Visite::enregistrer('accueil', '41.243.1.11', $bureau, '', null), 'Autre adresse : comptée');
egal(2, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]), 'Autre adresse : autre visiteur');
egal(1, $nombre("SELECT COUNT(*) FROM visites WHERE jour = ? AND appareil = 'ordinateur' AND provenance IS NULL", [$aujourdhui]), 'Ordinateur, accès direct (aucune provenance)');
verifier(Visite::enregistrer('accueil', '41.243.1.12', $tablette, '', null) && Visite::enregistrer('accueil', '41.243.1.13', $cubot, '', null), 'Tablette et téléphone Cubot comptés');
egal(1, $nombre("SELECT COUNT(*) FROM visites WHERE jour = ? AND appareil = 'tablette'", [$aujourdhui]), 'Tablette Android (sans « Mobile ») reconnue comme tablette');
egal(4, $nombre("SELECT vues FROM visites_pages WHERE jour = ? AND page = 'accueil'", [$aujourdhui]), 'Accueil : quatre pages vues (quatre visiteurs)');

section('Visites : ce qui n\'est pas compté');
verifier(!Visite::enregistrer('accueil', '66.249.66.1', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '', null), 'Robot d\'indexation ignoré');
verifier(!Visite::enregistrer('accueil', '31.13.1.1', 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', '', null), 'Aperçu de lien Facebook ignoré');
verifier(!Visite::enregistrer('accueil', '31.13.1.2', 'WhatsApp/2.23.20.0 A', '', null), 'Aperçu de lien WhatsApp ignoré');
verifier(!Visite::enregistrer('accueil', '127.0.0.1', 'curl/8.4.0', '', null), 'Outil en ligne de commande ignoré');
verifier(!Visite::enregistrer('accueil', '127.0.0.1', '', '', null), 'Requête sans signature de navigateur ignorée');
verifier(!Visite::enregistrer('accueil', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0 Safari/537.36', '', null), 'Navigateur piloté (sans écran) ignoré');
verifier(!Visite::enregistrer('hors-ligne', '41.243.1.10', $telephone, '', null), 'Page de repli hors connexion (préchargée par le service worker) ignorée');
verifier(!Visite::enregistrer('plateforme-visites', '41.243.1.50', $bureau, '', ['id' => 999, 'boutique_id' => null, 'plateforme' => true]),
         'L\'administrateur de la plateforme ne compte pas ses propres pages');
egal(4, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ?', [$aujourdhui]), 'Aucun de ces refus n\'a laissé de ligne');

section('Visites : comptes connectés');
$admin = ['id' => $GLOBALS['comptes_test']['admin']['id'], 'boutique_id' => $GLOBALS['boutique_test']];
$vendeur = ['id' => $GLOBALS['comptes_test']['vendeur']['id'], 'boutique_id' => $GLOBALS['boutique_test']];
Visite::enregistrer('tableau', '41.243.1.20', $bureau, '', $admin);
Visite::enregistrer('ventes', '41.243.7.77', $telephone, '', $admin);
egal(1, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 1 AND boutique_id = ?', [$aujourdhui, $GLOBALS['boutique_test']]),
     'Un compte connecté depuis deux appareils le même jour : un seul compte actif');
egal(2, $nombre('SELECT pages_vues FROM visites WHERE jour = ? AND connecte = 1', [$aujourdhui]), '… avec ses deux pages vues');
Visite::enregistrer('vente-nouvelle', '41.243.1.20', $bureau, '', $vendeur);
egal(2, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 1', [$aujourdhui]), 'Deux comptes de la même boutique, même adresse : deux comptes actifs');
egal(1, $nombre("SELECT vues FROM visites_pages WHERE jour = ? AND page = 'tableau' AND espace = 'application'", [$aujourdhui]), 'Page de l\'application comptée dans l\'espace « application »');
egal(4, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]), 'Les comptes connectés ne s\'ajoutent pas aux visiteurs du site public');

section('Visites : sel du jour détruit le lendemain');
egal(1, $nombre('SELECT COUNT(*) FROM visites_sels'), 'Un seul sel, celui du jour');
$sel = (string) valeur_sql('SELECT sel FROM visites_sels WHERE jour = ?', [$aujourdhui]);
egal(substr(hash_hmac('sha256', 'public:41.243.1.10|' . $telephone, $sel), 0, 32), $visiteur, 'L\'empreinte est celle de la clé du jour');
// Simule un changement de jour : la clé d'hier existe encore, celle d'aujourd'hui pas encore.
bdd()->prepare('UPDATE visites_sels SET jour = ? WHERE jour = ?')->execute([date('Y-m-d', strtotime('-1 day')), $aujourdhui]);
Visite::enregistrer('accueil', '41.243.1.10', $telephone, '', null);
egal(1, $nombre('SELECT COUNT(*) FROM visites_sels'), 'Nouvelle clé tirée : celle de la veille est effacée');
verifier((string) valeur_sql('SELECT sel FROM visites_sels') !== $sel, 'La nouvelle clé est différente de l\'ancienne');
egal(5, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ? AND connecte = 0', [$aujourdhui]),
     'Avec une nouvelle clé, le même visiteur n\'est plus reconnaissable (on ne peut pas suivre quelqu\'un d\'un jour à l\'autre)');

section('Statistiques d\'une période');
$j = fn(int $n) => date('Y-m-d', strtotime("-$n days"));
[$autre] = Boutique::creer('Autre Visitée', 'Goma', 'USD', 'Autre Visitée', '243990002001', null, 'mot-de-passe-test');
$b = $GLOBALS['boutique_test'];
$ligne = bdd()->prepare('INSERT INTO visites (jour, visiteur, connecte, boutique_id, appareil, provenance, pages_vues) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([[$j(12), 'a', 0, null, 'mobile', 'facebook.com', 3], [$j(12), 'b', 0, null, 'ordinateur', null, 1], [$j(12), 'c', 1, $b, 'mobile', null, 12],
          [$j(11), 'a2', 0, null, 'mobile', 'facebook.com', 2], [$j(11), 'c2', 1, $b, 'mobile', null, 8], [$j(11), 'd2', 1, $autre, 'ordinateur', null, 5]] as $l) {
    $ligne->execute($l);
}
$page = bdd()->prepare('INSERT INTO visites_pages (jour, page, espace, vues) VALUES (?, ?, ?, ?)');
foreach ([[$j(12), 'accueil', 'public', 4], [$j(12), 'tableau', 'application', 12], [$j(11), 'accueil', 'public', 2], [$j(11), 'ventes', 'application', 13]] as $l) {
    $page->execute($l);
}
bdd()->prepare('INSERT INTO boutiques (nom, demo, cree_le) VALUES (?, 0, ?), (?, 1, ?)')->execute(['Inscrite', $j(11) . ' 15:00:00', 'Démo', $j(11) . ' 16:00:00']);

$t = Visite::totaux($j(12), $j(10));
egal(3, $t['visiteurs'], 'Visiteurs du site public : somme des visiteurs de chaque jour (2 + 1)');
egal(3, $t['comptes'], 'Comptes actifs : somme des comptes de chaque jour (1 + 2)');
egal(31, $t['pages_vues'], 'Pages vues : 31');
egal(6, $t['pages_publiques'], 'Dont 6 sur le site public');
egal(2, $t['boutiques_actives'], 'Deux boutiques actives');
egal(4, $t['mobiles'], 'Quatre visiteurs sur téléphone');
egal(1, $t['boutiques_creees'], 'Une boutique créée sur la période (la démonstration n\'est pas une inscription)');
egal(3, $t['jours'], 'Période de trois jours');
egal(0, Visite::totaux($j(9), $j(9))['lignes'], 'Un jour sans visite : aucune ligne');

$c = Visite::courbe($j(12), $j(10));
verifier($c['pas'] === 'jour' && count($c['points']) === 3, 'Courbe : un point par jour, jours sans visite compris');
verifier($c['points'][0]['visiteurs'] === 2 && $c['points'][0]['comptes'] === 1 && $c['points'][0]['pages_vues'] === 16, 'Premier jour : 2 visiteurs, 1 compte, 16 pages');
verifier($c['points'][2]['visiteurs'] === 0 && $c['points'][2]['pages_vues'] === 0, 'Dernier jour sans visite : zéro');
$long = Visite::courbe($j(100), $aujourdhui);
verifier($long['pas'] === 'mois' && $long['points'][0]['debut'] === $j(100) && end($long['points'])['fin'] === $aujourdhui, 'Plus de deux mois : un point par mois, bornés à la période');
egal(Visite::totaux($j(100), $aujourdhui)['visiteurs'], array_sum(array_column($long['points'], 'visiteurs')), 'Les mois additionnés redonnent le total de la période');

$p = Visite::pages($j(12), $j(10));
verifier(array_column($p, 'page') === ['ventes', 'tableau', 'accueil'] && (int) $p[2]['vues'] === 6, 'Pages les plus vues, dans l\'ordre (accueil : 4 + 2)');
$pr = Visite::provenances($j(12), $j(10));
verifier($pr[0]['provenance'] === 'facebook.com' && (int) $pr[0]['visiteurs'] === 2 && $pr[1]['provenance'] === null, 'Provenances du site public : facebook.com (2), accès direct (1)');
egal(['mobile' => 4, 'tablette' => 0, 'ordinateur' => 2], Visite::appareils($j(12), $j(10)), 'Visiteurs par appareil');
$bo = Visite::boutiques($j(12), $j(10));
verifier((int) $bo[0]['id'] === $b && (int) $bo[0]['jours_actifs'] === 2 && (int) $bo[0]['comptes'] === 2 && (int) $bo[0]['pages_vues'] === 20
         && (int) $bo[1]['id'] === $autre, 'Boutiques les plus actives : jours actifs, comptes, pages vues');
egal([$j(15), $j(13)], Visite::periodePrecedente($j(12), $j(10)), 'Période précédente : même durée, juste avant');
egal('Nouvelle vente', Visite::libellePage('vente-nouvelle'), 'Libellé d\'une page connue');
egal('Stock mouvements', Visite::libellePage('stock-mouvements'), 'Libellé déduit de la route pour les autres');

section('Visites : conservation limitée');
$ligne->execute([$j(800), 'vieux', 0, null, 'mobile', null, 1]);
$page->execute([$j(800), 'accueil', 'public', 1]);
Visite::purger();
egal(0, $nombre('SELECT COUNT(*) FROM visites WHERE jour = ?', [$j(800)]) + $nombre('SELECT COUNT(*) FROM visites_pages WHERE jour = ?', [$j(800)]),
     'Au-delà de la durée de conservation, les visites sont effacées');
egal(6, $nombre('SELECT COUNT(*) FROM visites WHERE jour IN (?, ?)', [$j(12), $j(11)]), 'Les visites récentes restent');

// ------------------------------------------------------------------ Par le site lui-même (http://localhost/boutiques/)
section('HTTP : page « Visites » et comptage par le routeur');
require_once __DIR__ . '/http.php';
$jetable = getenv('DUKANI_BDD');
putenv('DUKANI_BDD');
$reel = (require dirname(__DIR__) . '/config/config.php')['db'];
putenv('DUKANI_BDD=' . $jetable);
$sonde = curl_init('http://localhost/boutiques/connexion');
curl_setopt_array($sonde, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
curl_exec($sonde);
$en_ligne = (int) curl_getinfo($sonde, CURLINFO_RESPONSE_CODE) === 200;
curl_close($sonde);
if (!$en_ligne) {
    echo "    (non exécuté : http://localhost/boutiques/ ne répond pas)\n";
    return;
}
$vraie = new PDO("mysql:host={$reel['hote']};dbname={$reel['nom']};charset=utf8mb4", $reel['utilisateur'], $reel['mot_de_passe'],
                 [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (!$vraie->query("SHOW TABLES LIKE 'visites_pages'")->fetchColumn()) {
    echo "    (non exécuté : la base « {$reel['nom']} » n'a pas encore les tables des visites — lancez php scripts/installer.php)\n";
    return;
}
$vues_confidentialite = fn() => (int) $vraie->query("SELECT COALESCE(SUM(vues), 0) FROM visites_pages WHERE jour = CURDATE() AND page = 'confidentialite' AND espace = 'public'")->fetchColumn();
$ouvrir = function (string $agent) {
    $ch = curl_init('http://localhost/boutiques/confidentialite');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => $agent]);
    curl_exec($ch);
    curl_close($ch);
};
$avant = $vues_confidentialite();
$ouvrir('');
egal($avant, $vues_confidentialite(), 'Page ouverte sans signature de navigateur : pas comptée');
$agent_test = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0 Safari/537.36 DukaniTest/' . bin2hex(random_bytes(4));
$ouvrir($agent_test);
egal($avant + 1, $vues_confidentialite(), 'Page publique ouverte par un navigateur : comptée par index.php');
// Ménage : la visite d'essai est retirée de la vraie base (empreinte recalculée avec la clé du jour, encore connue aujourd'hui).
$sel_reel = (string) $vraie->query('SELECT sel FROM visites_sels WHERE jour = CURDATE()')->fetchColumn();
$empreintes = array_map(fn($ip) => substr(hash_hmac('sha256', "public:$ip|$agent_test", $sel_reel), 0, 32), ['127.0.0.1', '::1']);
$retirees = $vraie->prepare('DELETE FROM visites WHERE jour = CURDATE() AND visiteur IN (?, ?)');
$retirees->execute($empreintes);
$vraie->exec("UPDATE visites_pages SET vues = vues - 1 WHERE jour = CURDATE() AND page = 'confidentialite' AND espace = 'public' AND vues > 0");
egal(1, $retirees->rowCount(), 'La visite d\'essai a été retirée de la vraie base');

$demo = ClientHttp::comptesDemo();
if (!isset($demo['plateforme'], $demo['admin'])) {
    echo "    (non exécuté : pas de comptes de démonstration « plateforme » et « admin » dans config/comptes_demo.local.txt)\n";
    return;
}
$saine = fn(array $r, string $titre) => $r['code'] === 200 && !ClientHttp::erreursPhp($r['corps']) && str_contains($r['corps'], '<title>' . $titre);
$p = new ClientHttp();
$p->connecter(...$demo['plateforme']);
foreach (['mois', 'jour', 'annee'] as $cle) {
    verifier($saine($p->get('plateforme-visites', ['periode' => $cle]), 'Visites'), "Compte de plateforme : « plateforme-visites » ($cle) s'ouvre (200, sans erreur PHP)");
}
verifier($saine($p->get('plateforme-visites', ['du' => $j(800), 'au' => $aujourdhui]), 'Visites'), 'Compte de plateforme : période libre de plus de deux ans (200)');
$r = $p->get('plateforme-visites', ['periode' => 'annee', 'export' => 'csv']);
verifier($r['code'] === 200 && str_starts_with($r['type'], 'text/csv') && str_contains($r['corps'], 'Visiteurs du site public'), 'Export CSV des visites');
verifier(str_contains($p->get('plateforme')['corps'], '/plateforme-visites"'), 'Le menu de la plateforme mène aux visites');

$a = new ClientHttp();
$a->connecter(...$demo['admin']);
egal(403, $a->get('plateforme-visites')['code'], 'Administrateur d\'une boutique : « plateforme-visites » → 403');
$anonyme = new ClientHttp();
verifier(str_contains($anonyme->get('plateforme-visites')['adresse'], '/connexion'), 'Sans connexion : renvoi vers la connexion');

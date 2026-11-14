<?php
// Petit client HTTP pour essayer l'application comme un navigateur (session, jeton CSRF, redirections), sans dépendance.
//
// En ligne de commande, avec les comptes de la boutique de démonstration (config/comptes_demo.local.txt) :
//   php tests/http.php vendeur "ventes"                      GET en tant que vendeur : code HTTP, titre, messages, erreurs PHP
//   php tests/http.php vendeur "vente/3"                     une fiche (l'ancienne forme « page=vente&id=3 » marche aussi)
//   php tests/http.php livreur "ventes"                      → 403 attendu
//   php tests/http.php admin "ventes" --corps                affiche aussi le HTML reçu
//   php tests/http.php - "connexion"                         sans connexion
//
// Dans un test ou un script :
//   $c = new ClientHttp(); $c->connecter('243990000003', $mdp);
//   $r = $c->get('ventes');                       // ['code' => 200, 'corps' => '…', 'adresse' => '…']
//   $r = $c->post('vente-paiement', ['vente_id' => 3, 'montant' => '10', 'jeton' => $c->jeton($r['corps'])]);
//   (le champ csrf est ajouté tout seul ; les redirections sont suivies)

class ClientHttp {
    private string $base;
    private string $temoins;
    private string $csrf = '';
    /** Dernière page affichée : envoyée comme Referer, comme le ferait un navigateur. */
    private string $derniere = '';

    public function __construct(string $base = 'http://localhost/boutiques/') {
        $this->base = rtrim($base, '/') . '/';
        $this->temoins = tempnam(sys_get_temp_dir(), 'dkn');
    }

    public function __destruct() {
        @unlink($this->temoins);
    }

    public function connecter(string $identifiant, string $mot_de_passe): array {
        $this->get('connexion');
        return $this->post('connexion', ['identifiant' => $identifiant, 'mot_de_passe' => $mot_de_passe]);
    }

    /** Adresse propre, comme url() : « …/boutiques/vente/3 », « …/boutiques/ventes?q=x ». */
    private function adresse(string $page, array $params): string {
        $chemin = $page === 'accueil' ? '' : $page;
        if ($chemin !== '' && isset($params['id']) && preg_match('/^[1-9]\d{0,9}$/', (string) $params['id'])) {
            $chemin .= '/' . $params['id'];
            unset($params['id']);
        }
        return $this->base . $chemin . ($params ? '?' . http_build_query($params) : '');
    }

    /** $page : 'ventes' ; $params : ['id' => 3]. */
    public function get(string $page, array $params = []): array {
        return $this->requete($this->adresse($page, $params));
    }

    /** Envoie un formulaire (le jeton CSRF de la dernière page reçue est ajouté). $fichiers : ['piece' => '/chemin/fichier.jpg']. */
    public function post(string $page, array $champs = [], array $params = [], array $fichiers = []): array {
        $champs += ['csrf' => $this->csrf];
        foreach ($fichiers as $nom => $chemin) {
            $champs[$nom] = new CURLFile($chemin);
        }
        return $this->requete($this->adresse($page, $params), $fichiers ? $champs : http_build_query($champs));
    }

    /** Jeton d'opération (champ caché « jeton ») du premier formulaire d'une page, ou du formulaire contenant $repere. */
    public function jeton(string $html, string $repere = ''): string {
        if ($repere !== '' && ($p = strpos($html, $repere)) !== false) {
            $html = substr($html, $p);
        }
        return preg_match('/name="jeton" value="([a-f0-9]{32})"/', $html, $m) ? $m[1] : '';
    }

    private function requete(string $adresse, $corps = null): array {
        $ch = curl_init($adresse);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_COOKIEJAR => $this->temoins, CURLOPT_COOKIEFILE => $this->temoins, CURLOPT_TIMEOUT => 30,
            CURLOPT_REFERER => $this->derniere !== '' ? $this->derniere : $adresse,
        ]);
        if ($corps !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corps);
        }
        $html = (string) curl_exec($ch);
        $reponse = ['code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'corps' => $html,
                    'adresse' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), 'type' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE)];
        curl_close($ch);
        if (str_starts_with($reponse['type'], 'text/html') && $reponse['code'] < 400) {
            $this->derniere = $reponse['adresse'];
        }
        if (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $html, $m)) {
            $this->csrf = $m[1];
        }
        return $reponse;
    }

    /** Messages flash d'une page : [['type' => 'succes', 'message' => '…'], …]. */
    public static function flashs(string $html): array {
        preg_match_all('/class="flash flash-([a-z]+)"[^>]*>(.*?)<\/div>/s', $html, $m, PREG_SET_ORDER);
        return array_map(fn($x) => ['type' => $x[1], 'message' => trim(html_entity_decode(strip_tags($x[2])))], $m);
    }

    /** Avertissements et erreurs PHP visibles dans une page (mode debug). */
    public static function erreursPhp(string $html): array {
        preg_match_all('/(?:<b>)?(Warning|Notice|Deprecated|Fatal error|Parse error)(?:<\/b>)?:\s+(.{0,300})/', $html, $m, PREG_SET_ORDER);
        return array_map(fn($x) => $x[1] . ' : ' . trim(strip_tags($x[2])), $m);
    }

    /** Comptes de la boutique de démonstration : ['vendeur' => ['243990000003', 'mot de passe'], …]. */
    public static function comptesDemo(): array {
        $comptes = [];
        foreach (@file(dirname(__DIR__) . '/config/comptes_demo.local.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            if ($ligne[0] !== '#' && count($p = explode(';', $ligne)) === 3) {
                $comptes[$p[0]] = [$p[1], $p[2]];
            }
        }
        return $comptes;
    }
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    [, $role, $requete] = array_pad($argv, 3, '');
    if ($requete === '') {
        exit("Usage : php tests/http.php <admin|gerant|vendeur|magasinier|livreur|-> \"vente/3\" [--corps]\n");
    }
    $client = new ClientHttp();
    if ($role !== '-') {
        $comptes = ClientHttp::comptesDemo();
        if (!isset($comptes[$role])) {
            exit("Compte de démonstration « $role » introuvable : lancez d'abord php scripts/installer.php --demo\n");
        }
        $client->connecter(...$comptes[$role]);
    }
    // « vente/3 », « ventes?q=x » (adresse propre) ou, comme avant, « page=vente&id=3 ».
    if (!str_starts_with($requete, 'page=')) {
        [$chemin, $requete] = array_pad(explode('?', $requete, 2), 2, '');
        [$chemin, $id] = array_pad(explode('/', $chemin, 2), 2, '');
        $requete = 'page=' . ($chemin !== '' ? $chemin : 'accueil') . ($id !== '' ? '&id=' . $id : '') . ($requete !== '' ? '&' . $requete : '');
    }
    parse_str($requete, $params);
    $page = (string) ($params['page'] ?? 'accueil');
    unset($params['page']);
    $r = $client->get($page, $params);
    preg_match('/<title>(.*?)<\/title>/s', $r['corps'], $titre);
    echo "HTTP {$r['code']} · {$r['type']} · " . strlen($r['corps']) . " octets\n";
    echo 'Adresse finale : ' . $r['adresse'] . "\n";
    echo 'Titre : ' . trim(html_entity_decode($titre[1] ?? '(aucun)')) . "\n";
    foreach (ClientHttp::flashs($r['corps']) as $f) {
        echo "Flash [{$f['type']}] {$f['message']}\n";
    }
    foreach (ClientHttp::erreursPhp($r['corps']) as $e) {
        echo "PHP ! $e\n";
    }
    if (in_array('--corps', $argv, true)) {
        echo "\n" . $r['corps'] . "\n";
    }
}

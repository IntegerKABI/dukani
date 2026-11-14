<?php
/**
 * Mesure d'audience de la plateforme, sans cookie ni traceur : une ligne par visiteur et par jour (visites) et un compteur
 * par page et par jour (visites_pages). Rien n'y permet de retrouver une personne : ni adresse IP, ni navigateur, ni adresse
 * complète des pages (seulement le nom de la route : aucune recherche, aucun identifiant de fiche).
 *
 * Un visiteur est reconnu pour la journée seulement, par une empreinte salée : celle de son compte s'il est connecté, sinon
 * celle de son adresse IP et de son navigateur. Le sel est tiré au hasard chaque jour et celui des jours passés est détruit :
 * passé minuit, plus personne, pas même l'hébergeur, ne peut relier une empreinte à une adresse ni suivre un visiteur d'un
 * jour à l'autre. Conséquence assumée : sur une période, les visiteurs sont la somme des visiteurs distincts de chaque jour.
 *
 * Lue seulement par l'administrateur de la plateforme (SocleControleur::visites), dont les propres pages ne sont pas comptées.
 */
class Visite {
    /** Pages qui ne sont pas des visites : repli hors connexion préchargé par le service worker, déconnexion, fichiers. */
    const PAGES_IGNOREES = ['hors-ligne', 'deconnexion', 'fichier'];

    /**
     * Robots d'indexation, aperçus de liens (WhatsApp, Facebook, Telegram…), outils en ligne de commande, navigateurs pilotés.
     * « (?<!cu)bot » : les téléphones Cubot, répandus dans la région, ne sont pas des robots.
     */
    const ROBOTS = '/(?<!cu)bot\b|crawl|spider|slurp|archiver|facebookexternalhit|whatsapp|telegram|skype|preview|curl|wget|python|'
                 . 'java\/|go-http|okhttp|httpclient|libwww|headless|phantom|selenium|lighthouse|pingdom|uptime|monitoring/i';

    const APPAREILS = ['mobile' => 'Téléphone', 'tablette' => 'Tablette', 'ordinateur' => 'Ordinateur'];

    /** Au-delà de ce nombre de jours, la courbe passe d'une barre par jour à une barre par mois. */
    const JOURS_MAX_PAR_JOUR = 62;

    /** Noms lisibles des pages les plus courantes ; les autres s'affichent d'après leur route (« stock-mouvements » → « Stock mouvements »). */
    const LIBELLES = [
        'accueil' => 'Accueil', 'inscription' => 'Créer ma boutique', 'connexion' => 'Connexion', 'confidentialite' => 'Confidentialité',
        'profil' => 'Mon compte', 'tableau' => 'Tableau de bord', 'vente-nouvelle' => 'Nouvelle vente', 'vente' => 'Fiche d\'une vente',
        'vente-recu' => 'Reçu d\'une vente', 'appro-nouveau' => 'Nouvel achat', 'appros' => 'Approvisionnements', 'appro' => 'Fiche d\'un achat',
        'article' => 'Fiche d\'un article', 'article-nouveau' => 'Nouvel article', 'client' => 'Fiche d\'un client',
        'livraison' => 'Fiche d\'une livraison', 'mes-livraisons' => 'Mes livraisons', 'ma-livraison' => 'Ma livraison',
        'caisse-journal' => 'Journal de caisse', 'caisse-cloture' => 'Clôture de caisse', 'depense-nouvelle' => 'Nouvelle dépense',
        'parametres' => 'Paramètres', 'guide' => 'Guide de style',
    ];

    // ------------------------------------------------------------------ Enregistrement

    /**
     * Compte la page que la requête en cours vient d'afficher. Appelée par index.php après l'action : une redirection, une
     * erreur, un export ou un envoi de formulaire n'arrivent jamais ici, ou pas avec le code 200. Ne fait jamais échouer la page.
     */
    public static function noter(string $page): void {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || http_response_code() !== 200 || self::prechargement()) {
                return;
            }
            self::enregistrer($page, Limiteur::ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_REFERER'] ?? ''), utilisateur());
        } catch (Throwable $e) {
            error_log('Dukani [visites] ' . get_class($e) . ' : ' . $e->getMessage());
        }
    }

    /**
     * Compte une page vue par $compte (session de utilisateur(), null hors connexion). Renvoie false quand elle n'est pas
     * comptée : page technique, robot, navigateur sans signature, ou administrateur de la plateforme (il ne se compte pas lui-même).
     */
    public static function enregistrer(string $page, string $ip, string $agent, string $referent, ?array $compte): bool {
        if (in_array($page, self::PAGES_IGNOREES, true) || trim($agent) === '' || preg_match(self::ROBOTS, $agent)) {
            return false;
        }
        if ($compte !== null && empty($compte['boutique_id'])) {
            return false;
        }
        $jour = date('Y-m-d');
        $connecte = $compte !== null;
        $empreinte = $connecte ? 'compte:' . (int) $compte['id'] : 'public:' . $ip . '|' . $agent;
        $visiteur = substr(hash_hmac('sha256', $empreinte, self::sel($jour)), 0, 32);

        // La provenance et l'appareil sont ceux de la première page du jour : les suivantes ne font qu'ajouter une page vue.
        bdd()->prepare('INSERT INTO visites (jour, visiteur, connecte, boutique_id, appareil, provenance, pages_vues)
                        VALUES (?, ?, ?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE pages_vues = pages_vues + 1')
             ->execute([$jour, $visiteur, (int) $connecte, $connecte ? (int) $compte['boutique_id'] : null,
                        self::appareil($agent), self::provenance($referent)]);
        bdd()->prepare('INSERT INTO visites_pages (jour, page, espace, vues) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE vues = vues + 1')
             ->execute([$jour, mb_substr($page, 0, 60), $connecte ? 'application' : 'public']);

        if (mt_rand(1, 200) === 1) {
            self::purger();
        }
        return true;
    }

    /** Requête de préchargement (le navigateur devine la page suivante) : personne ne l'a encore ouverte. */
    private static function prechargement(): bool {
        $but = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_MOZ'] ?? ''));
        return str_contains($but, 'prefetch') || str_contains($but, 'prerender');
    }

    /** Sel du jour, créé au premier passage ; ceux des jours passés sont détruits dans le même geste. */
    private static function sel(string $jour): string {
        $lire = bdd()->prepare('SELECT sel FROM visites_sels WHERE jour = ?');
        $lire->execute([$jour]);
        $sel = $lire->fetchColumn();
        if ($sel === false) {
            // INSERT IGNORE puis relecture : deux premières visites simultanées partagent le même sel.
            bdd()->prepare('INSERT IGNORE INTO visites_sels (jour, sel) VALUES (?, ?)')->execute([$jour, bin2hex(random_bytes(32))]);
            $lire->execute([$jour]);
            $sel = $lire->fetchColumn();
            bdd()->prepare('DELETE FROM visites_sels WHERE jour < ?')->execute([$jour]);
        }
        return (string) $sel;
    }

    /** Téléphone, tablette ou ordinateur, d'après la signature du navigateur (qui n'est pas conservée). */
    public static function appareil(string $agent): string {
        if (preg_match('/iPad|Tablet|PlayBook|Kindle|Silk|Android(?!.*Mobi)/i', $agent)) {
            return 'tablette';
        }
        return preg_match('/Mobi|iPhone|iPod|Android|Opera Mini|IEMobile|KaiOS/i', $agent) ? 'mobile' : 'ordinateur';
    }

    /** Nom du site d'où vient le visiteur (« google.com », « facebook.com ») ; null pour un accès direct ou un lien interne. */
    public static function provenance(string $referent): ?string {
        $hote = strtolower((string) parse_url($referent, PHP_URL_HOST));
        if ($hote === '') {
            return null;
        }
        $ici = strtolower((string) parse_url((string) config('url_site'), PHP_URL_HOST));
        if ($ici === '') {
            $ici = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        }
        if ($hote === $ici) {
            return null;
        }
        // m.facebook.com, l.facebook.com, www.google.com : un seul nom par site.
        return mb_substr((string) preg_replace('/^(www\d*|m|l|lm|mobile|amp)\./', '', $hote), 0, 100);
    }

    /** Oublie les jours au-delà de la durée de conservation (config « visites_conservation_jours »). */
    public static function purger(): void {
        $limite = date('Y-m-d', strtotime('-' . max(31, (int) (config('visites_conservation_jours') ?? 730)) . ' days'));
        bdd()->prepare('DELETE FROM visites WHERE jour < ?')->execute([$limite]);
        bdd()->prepare('DELETE FROM visites_pages WHERE jour < ?')->execute([$limite]);
    }

    // ------------------------------------------------------------------ Statistiques (administrateur de la plateforme)

    /**
     * Chiffres d'une période (dates AAAA-MM-JJ incluses) : pages vues (dont site public), visiteurs du site public et comptes
     * actifs (sommes des visiteurs distincts de chaque jour), boutiques actives et boutiques créées, visiteurs sur téléphone.
     */
    public static function totaux(string $du, string $au): array {
        $st = bdd()->prepare("SELECT COALESCE(SUM(pages_vues), 0) AS pages_vues,
                                     COALESCE(SUM(CASE WHEN connecte = 0 THEN pages_vues END), 0) AS pages_publiques,
                                     COALESCE(SUM(connecte = 0), 0) AS visiteurs, COALESCE(SUM(connecte = 1), 0) AS comptes,
                                     COUNT(DISTINCT boutique_id) AS boutiques_actives,
                                     COALESCE(SUM(appareil = 'mobile'), 0) AS mobiles, COUNT(*) AS lignes
                              FROM visites WHERE jour BETWEEN ? AND ?");
        $st->execute([$du, $au]);
        $t = array_map('intval', $st->fetch());
        // Une boutique de démonstration n'est pas une inscription.
        $st = bdd()->prepare('SELECT COUNT(*) FROM boutiques WHERE demo = 0 AND cree_le >= ? AND cree_le < ? + INTERVAL 1 DAY');
        $st->execute([$du, $au]);
        $t['boutiques_creees'] = (int) $st->fetchColumn();
        $t['jours'] = self::nombreDeJours($du, $au);
        return $t;
    }

    /**
     * Courbe de la période : une entrée par jour (une par mois au-delà de JOURS_MAX_PAR_JOUR jours), y compris les jours sans visite.
     * Renvoie ['pas' => 'jour'|'mois', 'points' => [['debut', 'fin', 'visiteurs', 'comptes', 'pages_vues'], …]].
     */
    public static function courbe(string $du, string $au): array {
        $par_mois = self::nombreDeJours($du, $au) > self::JOURS_MAX_PAR_JOUR;
        $cle = $par_mois ? "DATE_FORMAT(jour, '%Y-%m')" : 'jour';
        $st = bdd()->prepare("SELECT $cle AS cle, SUM(connecte = 0) AS visiteurs, SUM(connecte = 1) AS comptes, SUM(pages_vues) AS pages_vues
                              FROM visites WHERE jour BETWEEN ? AND ? GROUP BY cle");
        $st->execute([$du, $au]);
        $lignes = [];
        foreach ($st->fetchAll() as $l) {
            $lignes[(string) $l['cle']] = $l;
        }
        $points = [];
        $curseur = new DateTimeImmutable($par_mois ? substr($du, 0, 7) . '-01' : $du);
        $fin = new DateTimeImmutable($au);
        while ($curseur <= $fin) {
            $cle_point = $curseur->format($par_mois ? 'Y-m' : 'Y-m-d');
            $suivant = $curseur->modify($par_mois ? '+1 month' : '+1 day');
            $l = $lignes[$cle_point] ?? [];
            $points[] = [
                'debut' => max($du, $curseur->format('Y-m-d')), 'fin' => min($au, $suivant->modify('-1 day')->format('Y-m-d')),
                'visiteurs' => (int) ($l['visiteurs'] ?? 0), 'comptes' => (int) ($l['comptes'] ?? 0), 'pages_vues' => (int) ($l['pages_vues'] ?? 0),
            ];
            $curseur = $suivant;
        }
        return ['pas' => $par_mois ? 'mois' : 'jour', 'points' => $points];
    }

    /** Pages les plus vues : [['page', 'espace', 'vues'], …]. */
    public static function pages(string $du, string $au, int $limite = 12): array {
        $st = bdd()->prepare('SELECT page, espace, SUM(vues) AS vues FROM visites_pages WHERE jour BETWEEN ? AND ?
                              GROUP BY page, espace ORDER BY vues DESC, page LIMIT ' . (int) $limite);
        $st->execute([$du, $au]);
        return $st->fetchAll();
    }

    /** D'où arrivent les visiteurs du site public : [['provenance' (null = accès direct), 'visiteurs'], …]. */
    public static function provenances(string $du, string $au, int $limite = 10): array {
        $st = bdd()->prepare('SELECT provenance, COUNT(*) AS visiteurs FROM visites WHERE connecte = 0 AND jour BETWEEN ? AND ?
                              GROUP BY provenance ORDER BY visiteurs DESC, provenance LIMIT ' . (int) $limite);
        $st->execute([$du, $au]);
        return $st->fetchAll();
    }

    /** Visiteurs (site public et comptes) par appareil : ['mobile' => n, 'tablette' => n, 'ordinateur' => n]. */
    public static function appareils(string $du, string $au): array {
        $st = bdd()->prepare('SELECT appareil, COUNT(*) AS n FROM visites WHERE jour BETWEEN ? AND ? GROUP BY appareil');
        $st->execute([$du, $au]);
        $n = array_fill_keys(array_keys(self::APPAREILS), 0);
        foreach ($st->fetchAll() as $l) {
            $n[$l['appareil']] = (int) $l['n'];
        }
        return $n;
    }

    /**
     * Boutiques les plus utilisées : jours où au moins un compte s'est connecté, comptes actifs (somme par jour), pages vues.
     * Aucune donnée de gestion : seulement l'usage de l'application.
     */
    public static function boutiques(string $du, string $au, int $limite = 10): array {
        $st = bdd()->prepare('SELECT b.id, b.nom, b.ville, b.statut, b.demo, COUNT(DISTINCT v.jour) AS jours_actifs,
                                     COUNT(*) AS comptes, SUM(v.pages_vues) AS pages_vues
                              FROM visites v JOIN boutiques b ON b.id = v.boutique_id
                              WHERE v.connecte = 1 AND v.jour BETWEEN ? AND ?
                              GROUP BY b.id ORDER BY pages_vues DESC, b.nom LIMIT ' . (int) $limite);
        $st->execute([$du, $au]);
        return $st->fetchAll();
    }

    /** Période de même durée juste avant [$du, $au], pour comparer : [du, au]. */
    public static function periodePrecedente(string $du, string $au): array {
        $jours = self::nombreDeJours($du, $au);
        $debut = new DateTimeImmutable($du);
        return [$debut->modify("-$jours days")->format('Y-m-d'), $debut->modify('-1 day')->format('Y-m-d')];
    }

    public static function nombreDeJours(string $du, string $au): int {
        return (int) (new DateTimeImmutable($du))->diff(new DateTimeImmutable($au))->days + 1;
    }

    public static function libellePage(string $page): string {
        return self::LIBELLES[$page] ?? ucfirst(str_replace('-', ' ', $page));
    }
}

<?php
/**
 * Paramètres : réglages de la boutique (identité, devises, règles de gestion, caisses et comptes), comptes des
 * utilisateurs et leurs rôles, journal des modifications sensibles, export des données de la boutique, page de
 * confidentialité.
 *
 * Les actions (parametres, utilisateurs, utilisateur, journal, sauvegardes) contrôlent la permission, lisent la saisie
 * et redirigent. Les RÈGLES sont dans les méthodes statiques du bas de la classe (réglages, comptes, journal) et dans
 * models/Compte.php (caisses) : elles lèvent une ErreurMetier et inscrivent chaque modification au journal ; les tests
 * (tests/test_parametres.php) les appellent directement.
 */
class ParametreControleur {
    const ONGLETS = ['boutique' => 'Boutique', 'devises' => 'Devises', 'regles' => 'Règles de gestion', 'caisses' => 'Caisses et comptes'];

    /** Libellé lisible des actions du journal connues de ce module ; les autres modules sont affichés par leur code. */
    const ACTIONS = [
        'connexion' => 'Connexion',
        'boutique.creer' => 'Création de la boutique',
        'compte.profil' => 'Compte personnel modifié',
        'compte.mot_de_passe' => 'Mot de passe personnel changé',
        'parametres.boutique' => 'Coordonnées de la boutique modifiées',
        'parametres.devises' => 'Taux du jour modifié',
        'parametres.regles' => 'Règles de gestion modifiées',
        'parametres.caisse.creer' => 'Caisse ou compte ajouté',
        'parametres.caisse.modifier' => 'Caisse ou compte modifié',
        'parametres.caisse.solde_initial' => 'Solde initial enregistré',
        'parametres.caisse.desactiver' => 'Caisse ou compte désactivé',
        'parametres.caisse.reactiver' => 'Caisse ou compte réactivé',
        'utilisateurs.creer' => 'Compte créé',
        'utilisateurs.modifier' => 'Compte modifié',
        'utilisateurs.desactiver' => 'Compte désactivé',
        'utilisateurs.reactiver' => 'Compte réactivé',
        'utilisateurs.mot_de_passe' => 'Mot de passe réinitialisé',
        'sauvegarde.exporter' => 'Données de la boutique téléchargées',
        'plateforme.boutique.active' => 'Boutique réactivée par la plateforme',
        'plateforme.boutique.suspendue' => 'Boutique suspendue par la plateforme',
        // Actions des autres modules rencontrées dans le code au 14/11/2026 (une action absente d'ici reste lisible par son code).
        'prix.modifier' => 'Prix de vente modifié', 'prix.creer' => 'Prix de vente fixé sur une nouvelle variante', 'prix_achat.modifier' => 'Prix d\'achat modifié',
        'article.supprimer' => 'Article supprimé', 'variante.supprimer' => 'Variante supprimée',
        'appro.annuler' => 'Approvisionnement annulé', 'appro.frais.retirer' => 'Frais d\'approvisionnement retiré',
        'inventaire.valider' => 'Inventaire validé', 'inventaire.annuler' => 'Inventaire annulé',
        'vente.annuler' => 'Vente annulée', 'vente.prix' => 'Prix modifié sur une vente', 'vente.remise' => 'Remise accordée',
        'vente.rembourser' => 'Client remboursé', 'retour.controler' => 'Retour contrôlé',
        'vente.frais_livraison_annules' => 'Frais de livraison annulés (livraison non aboutie, tout est revenu)',
        'livraison.corriger' => 'Livraison corrigée', 'reversement.recevoir' => 'Reversement d\'un livreur reçu',
        'caisse.cloturer' => 'Caisse clôturée', 'caisse.transfert' => 'Transfert entre caisses', 'depense.annuler' => 'Dépense annulée',
        'agent.creer' => 'Agent ajouté', 'agent.modifier' => 'Agent modifié', 'remuneration.creer' => 'Rémunération enregistrée',
        'remuneration.corriger' => 'Rémunération corrigée', 'avance.scinder' => 'Avance répartie',
    ];

    /** Familles d'actions (premier segment du code) proposées dans le filtre du journal. */
    const FAMILLES = [
        'connexion' => 'Connexions', 'compte' => 'Compte personnel', 'boutique' => 'Boutique', 'parametres' => 'Réglages',
        'utilisateurs' => 'Comptes et rôles', 'sauvegarde' => 'Exports de données', 'plateforme' => 'Plateforme',
        'article' => 'Articles', 'articles' => 'Articles', 'prix' => 'Prix', 'appro' => 'Approvisionnements', 'appros' => 'Approvisionnements',
        'stock' => 'Stock', 'inventaire' => 'Inventaires', 'vente' => 'Ventes', 'ventes' => 'Ventes', 'paiement' => 'Paiements',
        'remboursement' => 'Remboursements', 'retour' => 'Retours', 'client' => 'Clients', 'fournisseur' => 'Fournisseurs',
        'livraison' => 'Livraisons', 'reversement' => 'Reversements', 'caisse' => 'Caisse', 'cloture' => 'Clôtures',
        'depense' => 'Dépenses', 'agent' => 'Agents', 'remuneration' => 'Rémunérations', 'avance' => 'Avances',
    ];

    /** Libellé des champs qui apparaissent dans les détails (avant / après) du journal. */
    const CHAMPS = [
        'nom' => 'Nom', 'nom_complet' => 'Nom', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'adresse' => 'Adresse', 'ville' => 'Ville',
        'mentions_recu' => 'Mentions du reçu', 'taux_usd_cdf' => 'Taux (FC pour 1 $)', 'repartition_frais' => 'Répartition des frais',
        'remise_max_vendeur' => 'Remise maximale des vendeurs (%)', 'roles' => 'Rôles', 'actif' => 'Actif', 'type' => 'Type', 'devise' => 'Devise',
        'montant' => 'Montant', 'motif' => 'Motif', 'prix_vente' => 'Prix de vente', 'prix_achat' => 'Prix d\'achat', 'statut' => 'Statut',
        'lignes' => 'Lignes exportées', 'tables' => 'Tables exportées',
    ];

    const REPARTITIONS = ['valeur' => 'Au prorata de la valeur', 'quantite' => 'Au prorata des quantités'];

    // ================================================================== Réglages de la boutique

    public function parametres(): void {
        exiger_permission('parametres.gerer');
        if (est_post()) {
            $this->enregistrerParametres();
        }
        $onglet = (string) ($_GET['onglet'] ?? 'boutique');
        if (!isset(self::ONGLETS[$onglet])) {
            $onglet = 'boutique';
        }
        $donnees = ['section' => $onglet, 'onglet' => $onglet, 'boutique' => boutique(true), 'saisie' => self::saisieGardee()];
        if ($onglet === 'caisses') {
            $donnees['comptes'] = Compte::tous();
            $donnees['compte'] = null;
            $choisi = (int) ($_GET['compte'] ?? 0);
            foreach ($donnees['comptes'] as $compte) {
                if ((int) $compte['id'] === $choisi) {
                    $donnees['compte'] = $compte + ['a_servi' => Compte::aServi($choisi)];
                }
            }
        }
        vue('parametres/index', $donnees, 'Paramètres');
    }

    private function enregistrerParametres(): void {
        csrf_verifier();
        $action = (string) ($_POST['action'] ?? '');
        $onglet = match (true) {
            str_starts_with($action, 'caisse-') => 'caisses',
            isset(self::ONGLETS[$action]) => $action,
            default => 'boutique',
        };
        $retour = url('parametres', ['onglet' => $onglet]);
        try {
            switch ($action) {
                case 'boutique':
                    $modifies = self::reglerBoutique($_POST);
                    flash($modifies ? 'succes' : 'info', $modifies ? 'Coordonnées de la boutique enregistrées.' : 'Aucun changement à enregistrer.');
                    break;
                case 'devises':
                    $modifies = self::reglerDevises($_POST);
                    flash($modifies ? 'succes' : 'info', $modifies
                        ? 'Taux du jour enregistré : 1 $ = ' . nombre(taux_du_jour(), 2) . ' FC. Les opérations déjà enregistrées gardent leur taux.'
                        : 'Aucun changement à enregistrer.');
                    break;
                case 'regles':
                    $modifies = self::reglerRegles($_POST);
                    flash($modifies ? 'succes' : 'info', $modifies ? 'Règles de gestion enregistrées.' : 'Aucun changement à enregistrer.');
                    break;
                case 'caisse-ajouter':
                    $solde = trim((string) ($_POST['solde_initial'] ?? '')) === '' ? null : montant_saisi($_POST['solde_initial']);
                    if ($solde === null && trim((string) ($_POST['solde_initial'] ?? '')) !== '') {
                        throw new ErreurMetier('Le solde initial n\'est pas un montant valide.');
                    }
                    // Jeton d'opération : un double clic ne crée ni deux comptes ni deux soldes initiaux.
                    [$deja] = Operation::unique('caisse-ajouter', fn() => Compte::creer((string) ($_POST['nom'] ?? ''), (string) ($_POST['type'] ?? ''),
                                                                                         (string) ($_POST['devise'] ?? ''), $solde));
                    flash($deja ? 'info' : 'succes', $deja ? 'Ce compte était déjà enregistré.' : 'Compte ajouté.');
                    break;
                case 'caisse-modifier':
                    $id = (int) ($_POST['id'] ?? 0);
                    $retour = url('parametres', ['onglet' => 'caisses', 'compte' => $id]);
                    Compte::modifier($id, (string) ($_POST['nom'] ?? ''), isset($_POST['type']) ? (string) $_POST['type'] : null,
                                     isset($_POST['devise']) ? (string) $_POST['devise'] : null);
                    flash('succes', 'Compte enregistré.');
                    $retour = url('parametres', ['onglet' => 'caisses']);
                    break;
                case 'caisse-solde':
                    $id = (int) ($_POST['id'] ?? 0);
                    $retour = url('parametres', ['onglet' => 'caisses', 'compte' => $id]);
                    $montant = montant_saisi($_POST['solde_initial'] ?? '');
                    if ($montant === null || $montant <= 0) {
                        throw new ErreurMetier('Indiquez le solde de départ (un montant supérieur à zéro).');
                    }
                    $ecrit = Compte::soldeInitial($id, $montant);
                    flash($ecrit ? 'succes' : 'info', $ecrit ? 'Solde de départ enregistré.' : 'Le solde de départ de ce compte était déjà enregistré.');
                    $retour = url('parametres', ['onglet' => 'caisses']);
                    break;
                case 'caisse-desactiver':
                case 'caisse-reactiver':
                    Compte::activer((int) ($_POST['id'] ?? 0), $action === 'caisse-reactiver');
                    flash('succes', $action === 'caisse-reactiver' ? 'Compte réactivé.' : 'Compte désactivé : il n\'est plus proposé à la saisie.');
                    break;
                default:
                    flash('erreur', 'Action inconnue.');
            }
            oublier_saisie();
        } catch (ErreurMetier $e) {
            if (bdd()->inTransaction()) {
                bdd()->rollBack();
            }
            garder_saisie();
            flash('erreur', $e->getMessage());
        }
        rediriger($retour);
    }

    // ================================================================== Comptes et rôles

    public function utilisateurs(): void {
        exiger_permission('utilisateurs.gerer');
        vue('parametres/utilisateurs', ['section' => 'utilisateurs', 'comptes' => Utilisateur::tous(), 'moi' => (int) utilisateur_id()], 'Utilisateurs');
    }

    /** Fiche d'un compte : création (sans id), modification, désactivation / réactivation, réinitialisation du mot de passe. */
    public function utilisateur(): void {
        exiger_permission('utilisateurs.gerer');
        $id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
        $compte = null;
        if ($id > 0) {
            // Un compte d'une autre boutique est « introuvable » : on ne dit même pas qu'il existe.
            $compte = Utilisateur::deLaBoutique($id);
            if (!$compte) {
                page_introuvable();
            }
        }
        if (est_post()) {
            csrf_verifier();
            $action = (string) ($_POST['action'] ?? 'enregistrer');
            $retour = $id > 0 ? url('utilisateur', ['id' => $id]) : url('utilisateur');
            try {
                if ($action === 'enregistrer') {
                    $nouveau = self::enregistrerCompte($id > 0 ? $id : null, $_POST);
                    flash('succes', $id > 0 ? 'Compte enregistré.' : 'Compte créé. Communiquez à la personne son numéro et son mot de passe provisoire : elle devra choisir le sien à sa première connexion.');
                    $retour = $id > 0 ? url('utilisateur', ['id' => $nouveau]) : url('utilisateurs');
                } elseif ($action === 'desactiver' || $action === 'reactiver') {
                    self::activerCompte($id, $action === 'reactiver');
                    flash('succes', $action === 'reactiver' ? 'Compte réactivé.' : 'Compte désactivé : cette personne ne peut plus se connecter et a été déconnectée.');
                } elseif ($action === 'mot_de_passe') {
                    self::reinitialiserMotDePasse($id, (string) ($_POST['mot_de_passe'] ?? ''));
                    flash('succes', 'Mot de passe réinitialisé. La personne a été déconnectée de tous ses appareils : communiquez-lui ce mot de passe provisoire, elle devra choisir le sien à sa prochaine connexion.');
                } else {
                    flash('erreur', 'Action inconnue.');
                }
                oublier_saisie();
            } catch (ErreurMetier $e) {
                garder_saisie();
                flash('erreur', $e->getMessage());
            }
            rediriger($retour);
        }
        $roles = $compte ? Utilisateur::roles($compte) : [];
        vue('parametres/utilisateur', [
            'section' => 'utilisateurs', 'compte' => $compte, 'saisie' => self::saisieGardee(),
            'est_moi' => $compte !== null && (int) $compte['id'] === (int) utilisateur_id(),
            // Dernier administrateur actif : ni rétrogradé ni désactivé (la boutique n'aurait plus personne pour la régler).
            'dernier_admin' => $compte !== null && $compte['actif'] && in_array('admin', $roles, true) && Utilisateur::compterAdmins() <= 1,
        ], $compte ? $compte['nom_complet'] : 'Nouveau compte');
    }

    // ================================================================== Journal

    public function journal(): void {
        exiger_permission('journal.voir');
        $tout = ($_GET['periode'] ?? '') === 'tout';
        $periode = $tout ? ['du' => null, 'au' => null, 'cle' => 'tout', 'libelle' => 'Depuis le début'] : periode_saisie('mois');
        $famille = preg_replace('/[^a-z_]/', '', (string) ($_GET['type'] ?? ''));
        $filtres = ['utilisateur_id' => (int) ($_GET['personne'] ?? 0), 'action' => $famille, 'du' => $periode['du'], 'au' => $periode['au']];

        if (($_GET['export'] ?? '') === 'csv') {
            $lignes = (function () use ($filtres) {
                // Par tranches : un journal de plusieurs années ne passe jamais entier en mémoire.
                for ($decalage = 0; $tranche = self::journalLignes($filtres, 500, $decalage); $decalage += 500) {
                    foreach ($tranche as $j) {
                        $details = array_map(fn($d) => $d['libelle'] . ' : ' . ($d['avant'] !== null ? $d['avant'] . ' → ' : '') . $d['apres'], self::detailsLisibles($j['details']));
                        yield [$j['cree_le'], (string) $j['auteur'], self::libelleAction($j['action']), $j['action'], $j['objet'], (string) $j['objet_id'],
                               implode(' | ', $details), $j['ip']];
                    }
                }
            })();
            exporter_csv('journal', ['Date', 'Personne', 'Action', 'Code', 'Objet', 'N°', 'Détails', 'Adresse IP'], $lignes);
        }

        $pagination = pagination(self::journalCompter($filtres), 50);
        $st = bdd()->prepare("SELECT DISTINCT SUBSTRING_INDEX(action, '.', 1) FROM journal WHERE boutique_id = ? ORDER BY 1");
        $st->execute([boutique_id()]);
        $familles = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN, 0) as $code) {
            $familles[$code] = self::FAMILLES[$code] ?? ucfirst(str_replace('_', ' ', $code));
        }
        asort($familles);
        vue('parametres/journal', [
            'section' => 'journal', 'entrees' => self::journalLignes($filtres, $pagination['par_page'], $pagination['decalage']),
            'pagination' => $pagination, 'periode' => $periode, 'famille' => $famille, 'familles' => $familles,
            'personne' => $filtres['utilisateur_id'], 'personnes' => Utilisateur::tous(),
        ], 'Journal');
    }

    // ================================================================== Sauvegarde : export des données de la boutique

    public function sauvegardes(): void {
        exiger_permission('sauvegardes.gerer');
        if (est_post()) {
            csrf_verifier();
            // L'export est d'abord écrit en entier dans un fichier temporaire : en cas d'erreur, rien de tronqué n'est envoyé.
            $flux = fopen('php://temp', 'w+');
            $comptes = Sauvegarde::exporterBoutique($flux);
            Journal::noter('sauvegarde.exporter', 'boutique', boutique_id(), ['tables' => count($comptes), 'lignes' => array_sum($comptes)]);
            // Nom de fichier sans accents (table fixe : iconv ne translittère pas de la même façon sur tous les serveurs).
            $sans_accents = strtr(mb_strtolower((string) boutique()['nom']), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
                'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe']);
            $nom = trim((string) preg_replace('/[^a-z0-9]+/', '-', $sans_accents), '-');
            $taille = ftell($flux);
            rewind($flux);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="dukani_' . ($nom !== '' ? $nom : 'boutique') . '_' . date('Y-m-d_Hi') . '.json"');
            header('Content-Length: ' . $taille);
            header('Cache-Control: no-store, private');
            fpassthru($flux);
            fclose($flux);
            exit;
        }
        // Date de la dernière sauvegarde complète du serveur, si le dossier est lisible d'ici (jamais son chemin).
        $derniere = Sauvegarde::liste()[0] ?? null;
        $st = bdd()->prepare("SELECT j.cree_le, u.nom_complet AS auteur FROM journal j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
                              WHERE j.boutique_id = ? AND j.action = 'sauvegarde.exporter' ORDER BY j.id DESC LIMIT 5");
        $st->execute([boutique_id()]);
        vue('parametres/sauvegardes', ['section' => 'sauvegardes', 'derniere' => $derniere, 'exports' => $st->fetchAll(),
                                       'a_garder' => (int) (config('sauvegardes_a_garder') ?: 14)], 'Sauvegarde');
    }

    // ================================================================== Page publique

    public function confidentialite(): void {
        vue('confidentialite', ['description_page' => 'Quelles données Dukani enregistre, où elles sont conservées et qui peut les consulter.'],
            'Confidentialité');
    }

    // ================================================================== Règles : réglages de la boutique
    // (appelables sans requête HTTP : elles lèvent une ErreurMetier et journalisent ; voir tests/test_parametres.php)

    /** Coordonnées de la boutique et mentions du reçu. Renvoie les champs réellement modifiés. */
    public static function reglerBoutique(array $saisie): array {
        $nom = texte_saisi($saisie['nom'] ?? '', 120);
        if (mb_strlen($nom) < 2) {
            throw new ErreurMetier('Indiquez le nom de la boutique.');
        }
        $telephone = trim((string) ($saisie['telephone'] ?? ''));
        if ($telephone !== '') {
            $telephone = normaliser_telephone($telephone);
            if (!$telephone) {
                throw new ErreurMetier('Le numéro de téléphone de la boutique n\'est pas valide (exemple : 097 65 26 633).');
            }
        }
        $email = strtolower(trim((string) ($saisie['email'] ?? '')));
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)) {
            throw new ErreurMetier('L\'adresse e-mail de la boutique n\'est pas valide.');
        }
        return self::appliquerReglages('parametres.boutique', [
            'nom' => $nom, 'telephone' => $telephone, 'email' => $email, 'adresse' => texte_saisi($saisie['adresse'] ?? '', 255),
            'ville' => texte_saisi($saisie['ville'] ?? '', 80), 'mentions_recu' => texte_saisi($saisie['mentions_recu'] ?? '', 255),
        ]);
    }

    /**
     * Taux du jour USD → CDF (francs pour 1 dollar) proposé à la saisie. La devise principale ne se modifie pas : tous
     * les prix et coûts du catalogue y sont exprimés. Les opérations déjà enregistrées gardent leur propre taux.
     */
    public static function reglerDevises(array $saisie): array {
        $taux = montant_saisi($saisie['taux_usd_cdf'] ?? '');
        if ($taux === null || $taux < 1 || $taux > 1000000) {
            throw new ErreurMetier('Indiquez le taux du jour : le nombre de francs congolais pour 1 dollar (exemple : 2 850).');
        }
        return self::appliquerReglages('parametres.devises', ['taux_usd_cdf' => $taux]);
    }

    /** Remise maximale des vendeurs (%) et méthode par défaut de répartition des frais d'approvisionnement. */
    public static function reglerRegles(array $saisie): array {
        $remise = montant_saisi($saisie['remise_max_vendeur'] ?? '');
        if ($remise === null || $remise > 100) {
            throw new ErreurMetier('La remise maximale des vendeurs est un pourcentage entre 0 et 100.');
        }
        $repartition = (string) ($saisie['repartition_frais'] ?? '');
        if (!isset(self::REPARTITIONS[$repartition])) {
            throw new ErreurMetier('Choisissez la méthode de répartition des frais : à la valeur ou à la quantité.');
        }
        return self::appliquerReglages('parametres.regles', ['remise_max_vendeur' => $remise, 'repartition_frais' => $repartition]);
    }

    /** Enregistre les seuls champs qui changent et les inscrit au journal (avant / après). */
    private static function appliquerReglages(string $action, array $nouveaux): array {
        $boutique = boutique(true);
        $avant = [];
        $apres = [];
        foreach ($nouveaux as $champ => $valeur) {
            $actuel = $boutique[$champ] ?? null;
            $identique = is_float($valeur) ? abs((float) $actuel - $valeur) < 0.00005 : (string) $actuel === (string) $valeur;
            if (!$identique) {
                $avant[$champ] = is_float($valeur) ? (float) $actuel : $actuel;
                $apres[$champ] = $valeur;
            }
        }
        if ($apres) {
            Boutique::mettreAJour(boutique_id(), $apres);
            Journal::noter($action, 'boutique', boutique_id(), ['avant' => $avant, 'apres' => $apres]);
        }
        return $apres;
    }

    // ================================================================== Règles : comptes des utilisateurs

    /**
     * Crée ($id null) ou modifie un compte de la boutique. $saisie : nom, telephone, email, roles[] et, à la création,
     * mot_de_passe (provisoire). Renvoie l'identifiant du compte.
     * Refuse : un numéro ou un e-mail déjà pris (sur toute la plateforme : ce sont les identifiants de connexion), un
     * compte d'une autre boutique, son propre compte, le retrait du rôle admin au dernier administrateur actif.
     * Le mot de passe n'est jamais inscrit au journal.
     */
    public static function enregistrerCompte(?int $id, array $saisie): int {
        $compte = null;
        if ($id !== null) {
            $compte = Utilisateur::deLaBoutique($id);
            if (!$compte) {
                throw new ErreurMetier('Compte introuvable.');
            }
        }
        $nom = texte_saisi($saisie['nom'] ?? '', 120);
        $telephone = normaliser_telephone((string) ($saisie['telephone'] ?? ''));
        $email = strtolower(trim((string) ($saisie['email'] ?? ''))) ?: null;
        $roles = Permission::rolesValides($saisie['roles'] ?? []);
        if (mb_strlen($nom) < 3) {
            throw new ErreurMetier('Indiquez le nom complet de la personne.');
        }
        if (!$telephone) {
            throw new ErreurMetier('Le numéro de téléphone n\'est pas valide (exemple : 097 65 26 633).');
        }
        if ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)) {
            throw new ErreurMetier('L\'adresse e-mail n\'est pas valide.');
        }
        // Les réponses « déjà un compte » portent sur TOUTE la plateforme : sans limite, un inscrit pourrait y tester des
        // numéros en masse. L'essai est compté avant les contrôles d'unicité, à la création et à tout changement d'identifiant.
        $identifiant_nouveau = $compte === null || $telephone !== (string) $compte['telephone'] || (string) $email !== (string) $compte['email'];
        if ($identifiant_nouveau && !Limiteur::essai('compte-unicite', (string) boutique_id(), 20, 60)) {
            throw new ErreurMetier('Trop de créations ou de changements de numéro en une heure. Réessayez plus tard.');
        }
        if (Utilisateur::telephoneExiste($telephone, (int) $id)) {
            throw new ErreurMetier('Ce numéro de téléphone a déjà un compte Dukani : chaque personne a un seul compte, avec son propre numéro.');
        }
        if ($email !== null && Utilisateur::emailExiste($email, (int) $id)) {
            throw new ErreurMetier('Cette adresse e-mail est déjà utilisée par un autre compte.');
        }
        if (!$roles) {
            throw new ErreurMetier('Cochez au moins un rôle : sans rôle, la personne ne pourrait rien ouvrir.');
        }

        if ($compte === null) {
            $mot_de_passe = (string) ($saisie['mot_de_passe'] ?? '');
            if ($erreur = Utilisateur::erreurMotDePasse($mot_de_passe, 8, $telephone)) {
                throw new ErreurMetier($erreur);
            }
            // Mot de passe choisi par l'administrateur : provisoire, la personne devra le remplacer à sa première connexion.
            $nouveau = Utilisateur::creer(boutique_id(), $nom, $telephone, $email, $mot_de_passe, $roles, false, true);
            Journal::noter('utilisateurs.creer', 'utilisateur', $nouveau, ['apres' => ['nom' => $nom, 'telephone' => $telephone, 'email' => (string) $email, 'roles' => $roles]]);
            return $nouveau;
        }

        $roles_avant = Utilisateur::roles($compte);
        // L'ordre des deux contrôles compte : le dernier administrateur est presque toujours la personne connectée,
        // et c'est la raison de fond qu'il faut lui donner.
        if ($compte['actif'] && in_array('admin', $roles_avant, true) && !in_array('admin', $roles, true) && Utilisateur::compterAdmins() <= 1) {
            throw new ErreurMetier('Ce compte est le dernier administrateur actif de la boutique : il doit garder le rôle Administrateur. '
                . 'Donnez d\'abord ce rôle à une autre personne.');
        }
        if ((int) $compte['id'] === (int) utilisateur_id()) {
            throw new ErreurMetier('Vous ne pouvez pas modifier votre propre compte ici : vos coordonnées et votre mot de passe se changent dans '
                . '« Mon compte », vos rôles par un autre administrateur.');
        }
        $avant = ['nom' => $compte['nom_complet'], 'telephone' => $compte['telephone'], 'email' => (string) $compte['email'], 'roles' => implode(',', $roles_avant)];
        $apres = ['nom' => $nom, 'telephone' => $telephone, 'email' => (string) $email, 'roles' => implode(',', $roles)];
        if ($avant !== $apres) {
            Utilisateur::mettreAJour((int) $compte['id'], $nom, $telephone, $email, $roles, (bool) $compte['actif']);
            Journal::noter('utilisateurs.modifier', 'utilisateur', (int) $compte['id'],
                           ['avant' => array_diff_assoc($avant, $apres), 'apres' => array_diff_assoc($apres, $avant)]);
        }
        return (int) $compte['id'];
    }

    /**
     * Désactive ou réactive un compte. Un compte désactivé ne peut plus se connecter et sa session est fermée à sa
     * prochaine requête (Utilisateur::verifierSession). Refusé pour soi-même et pour le dernier administrateur actif.
     */
    public static function activerCompte(int $id, bool $actif): void {
        $compte = Utilisateur::deLaBoutique($id);
        if (!$compte) {
            throw new ErreurMetier('Compte introuvable.');
        }
        if ((bool) $compte['actif'] === $actif) {
            return;
        }
        $roles = Utilisateur::roles($compte);
        if (!$actif && in_array('admin', $roles, true) && Utilisateur::compterAdmins() <= 1) {
            throw new ErreurMetier('Ce compte est le dernier administrateur actif de la boutique : il ne peut pas être désactivé.');
        }
        if (!$actif && (int) $compte['id'] === (int) utilisateur_id()) {
            throw new ErreurMetier('Vous ne pouvez pas désactiver votre propre compte.');
        }
        Utilisateur::mettreAJour((int) $compte['id'], $compte['nom_complet'], $compte['telephone'], $compte['email'], $roles, $actif);
        Journal::noter($actif ? 'utilisateurs.reactiver' : 'utilisateurs.desactiver', 'utilisateur', (int) $compte['id'], ['nom' => $compte['nom_complet']]);
    }

    /**
     * Donne un nouveau mot de passe provisoire à un compte de la boutique. La personne est déconnectée partout
     * (l'empreinte de sa session ne correspond plus). Son propre mot de passe se change dans « Mon compte », qui
     * redemande l'actuel.
     */
    public static function reinitialiserMotDePasse(int $id, string $mot_de_passe): void {
        $compte = Utilisateur::deLaBoutique($id);
        if (!$compte) {
            throw new ErreurMetier('Compte introuvable.');
        }
        if ((int) $compte['id'] === (int) utilisateur_id()) {
            throw new ErreurMetier('Votre propre mot de passe se change dans « Mon compte ».');
        }
        if ($erreur = Utilisateur::erreurMotDePasse($mot_de_passe, 8, $compte['telephone'])) {
            throw new ErreurMetier($erreur);
        }
        // Provisoire : l'administrateur le connaît, la personne devra choisir le sien à sa prochaine connexion.
        Utilisateur::changerMotDePasse((int) $compte['id'], $mot_de_passe, true);
        Journal::noter('utilisateurs.mot_de_passe', 'utilisateur', (int) $compte['id'], ['nom' => $compte['nom_complet']]);
    }

    // ================================================================== Journal : lecture filtrée
    // (Journal::lister ne filtre pas par période : la requête est ici en attendant que le socle l'offre.)

    /** Filtres : utilisateur_id, action (préfixe), du, au (AAAA-MM-JJ). Toujours limité à la boutique en cours. */
    private static function journalCondition(array $filtres): array {
        $parties = ['j.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (!empty($filtres['utilisateur_id'])) {
            $parties[] = 'j.utilisateur_id = ?';
            $valeurs[] = (int) $filtres['utilisateur_id'];
        }
        if (!empty($filtres['action'])) {
            // « vente » retient « vente » et « vente.annuler », pas « ventes.… ».
            $parties[] = '(j.action = ? OR j.action LIKE ?)';
            $valeurs[] = (string) $filtres['action'];
            $valeurs[] = addcslashes((string) $filtres['action'], '%_\\') . '.%';
        }
        if (!empty($filtres['du'])) {
            $parties[] = 'j.cree_le >= ?';
            $valeurs[] = $filtres['du'] . ' 00:00:00';
        }
        if (!empty($filtres['au'])) {
            $parties[] = 'j.cree_le < ? + INTERVAL 1 DAY';
            $valeurs[] = $filtres['au'];
        }
        return [implode(' AND ', $parties), $valeurs];
    }

    public static function journalLignes(array $filtres = [], int $limite = 50, int $decalage = 0): array {
        [$condition, $valeurs] = self::journalCondition($filtres);
        $st = bdd()->prepare("SELECT j.*, u.nom_complet AS auteur FROM journal j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
                              WHERE $condition ORDER BY j.id DESC LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function journalCompter(array $filtres = []): int {
        [$condition, $valeurs] = self::journalCondition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM journal j WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** « Compte modifié » pour 'utilisateurs.modifier' ; une action inconnue d'ici est rendue lisible telle quelle. */
    public static function libelleAction(string $action): string {
        return self::ACTIONS[$action] ?? ucfirst(str_replace(['.', '_'], [' › ', ' '], $action));
    }

    /**
     * Détails d'une entrée du journal (JSON) rendus lisibles : [['libelle' => 'Taux…', 'avant' => '2 800'|null, 'apres' => '2 850'], …].
     * Un détail « avant / après » donne une ligne par champ modifié ; tout autre détail, une ligne par clé.
     */
    public static function detailsLisibles(?string $json): array {
        $details = $json ? json_decode($json, true) : null;
        if (!is_array($details)) {
            return [];
        }
        $lignes = [];
        $avant = is_array($details['avant'] ?? null) ? $details['avant'] : [];
        $apres = is_array($details['apres'] ?? null) ? $details['apres'] : [];
        foreach (array_unique(array_merge(array_keys($avant), array_keys($apres))) as $champ) {
            $lignes[] = ['libelle' => self::libelleChamp((string) $champ),
                         'avant' => array_key_exists($champ, $avant) ? self::valeurLisible((string) $champ, $avant[$champ]) : null,
                         'apres' => self::valeurLisible((string) $champ, $apres[$champ] ?? '')];
        }
        foreach ($details as $champ => $valeur) {
            if (($champ === 'avant' || $champ === 'apres') && is_array($valeur)) {
                continue;
            }
            $lignes[] = ['libelle' => self::libelleChamp((string) $champ), 'avant' => null, 'apres' => self::valeurLisible((string) $champ, $valeur)];
        }
        return $lignes;
    }

    private static function libelleChamp(string $champ): string {
        return self::CHAMPS[$champ] ?? ucfirst(str_replace('_', ' ', $champ));
    }

    private static function valeurLisible(string $champ, $valeur): string {
        if ($champ === 'roles') {
            $roles = is_array($valeur) ? $valeur : array_filter(explode(',', (string) $valeur));
            return $roles ? Permission::libelles(array_values($roles)) : 'aucun';
        }
        if ($champ === 'repartition_frais') {
            return self::REPARTITIONS[(string) $valeur] ?? (string) $valeur;
        }
        if ($champ === 'type' && isset(Tresorerie::TYPES[(string) $valeur])) {
            return Tresorerie::TYPES[(string) $valeur];
        }
        if ($champ === 'telephone' && is_string($valeur) && $valeur !== '') {
            return telephone_affiche($valeur);
        }
        if (is_bool($valeur)) {
            return $valeur ? 'oui' : 'non';
        }
        if (is_array($valeur)) {
            return json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_float($valeur) || (is_string($valeur) && preg_match('/^-?\d+\.\d+$/', $valeur))) {
            return rtrim(rtrim(number_format((float) $valeur, 4, ',', "\u{202F}"), '0'), ',');
        }
        return (string) $valeur === '' ? '(vide)' : (string) $valeur;
    }

    /**
     * Saisie d'un formulaire de ce module revenue en erreur, lue une seule fois : au rechargement suivant, la page
     * montre de nouveau ce qui est enregistré. Clé « action » : chaque formulaire ne reprend que SA saisie.
     */
    private static function saisieGardee(): array {
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        return isset($saisie['action']) && is_string($saisie['action']) ? $saisie : [];
    }
}

<?php
/**
 * Livraisons : écrans du gérant (liste, fiche, articles confiés, reversements) et espace du livreur (ses missions).
 * Le livreur n'a que la permission livraisons.miennes : chacune de ses pages et de ses actions passe par
 * Livraison::mienne(), qui ne connaît que les livraisons qui lui sont affectées.
 */
class LivraisonControleur {
    // ------------------------------------------------------------------ Gérant

    public function liste(): void {
        exiger_permission('livraisons.voir');
        if (($_GET['vue'] ?? '') === 'confies') {
            vue('livraisons/confies', ['groupes' => Livraison::articlesConfies()], 'Articles en cours de livraison');
            return;
        }
        $statut = isset(STATUTS['livraison'][$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : null;
        $livreurs = Utilisateur::tous('livreur');
        $livreur_id = (int) ($_GET['livreur'] ?? 0);
        if (!in_array($livreur_id, array_map('intval', array_column($livreurs, 'id')), true)) {
            $livreur_id = 0;
        }
        $recherche = recherche_saisie();
        $filtres = ['recherche' => $recherche, 'livreur_id' => $livreur_id];
        $comptes = Livraison::compterParStatut($filtres);
        $pagination = pagination($statut ? $comptes[$statut] : array_sum($comptes));
        vue('livraisons/liste', [
            'livraisons' => Livraison::lister($filtres + ['statut' => $statut], $pagination['par_page'], $pagination['decalage']),
            'statut' => $statut, 'livreur_id' => $livreur_id, 'livreurs' => $livreurs, 'recherche' => $recherche,
            'comptes' => $comptes, 'pagination' => $pagination,
        ], 'Livraisons');
    }

    public function fiche(): void {
        exiger_permission('livraisons.voir');
        $livraison = Livraison::trouver((int) ($_GET['id'] ?? 0));
        if (!$livraison) {
            page_introuvable();
        }
        $vente = Vente::trouver((int) $livraison['vente_id']);
        // Saisie revenue après un refus (correction d'adresse, preuve, motif) : affichée une fois, puis oubliée.
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        vue('livraisons/fiche', [
            'livraison' => $livraison, 'vente' => $vente, 'saisie' => $saisie,
            'lignes' => Vente::lignes((int) $livraison['vente_id']),
            'reste' => $vente ? Vente::reste($vente) : 0.0,
            'evenements' => Livraison::evenements((int) $livraison['id']),
            'preuves' => Depot::liste('livraison', (int) $livraison['id']),
            'paiements' => Livraison::paiementsDe((int) $livraison['id']),
            'retour' => Livraison::retourDe((int) $livraison['id']),
            'livreurs' => Utilisateur::livreurs(),
        ], 'Livraison ' . $livraison['vente_numero']);
    }

    public function action(): void {
        exiger_permission('livraisons.gerer');
        csrf_verifier();
        $id = (int) ($_POST['id'] ?? 0);
        if (!Livraison::trouver($id)) {
            page_introuvable();
        }
        $this->executer((string) ($_POST['action'] ?? ''), $id, false);
        rediriger(url('livraison', ['id' => $id]));
    }

    /** Situation des livreurs (encaissé, reversé, reste à reverser par devise), réception d'un reversement, historique. */
    public function reversements(): void {
        exiger_permission('reversements.recevoir');
        if (est_post()) {
            csrf_verifier();
            $livreur_id = (int) ($_POST['livreur_id'] ?? 0);
            $montant = montant_saisi($_POST['montant'] ?? '');
            $devise = (string) ($_POST['devise'] ?? '');
            $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
            $erreurs = [];
            if ($livreur_id <= 0) {
                $erreurs[] = 'Choisissez le livreur qui remet l\'argent.';
            }
            if ($montant === null || $montant <= 0) {
                $erreurs[] = 'Indiquez le montant remis par le livreur.';
            }
            if (!devise_valide($devise)) {
                $erreurs[] = 'Choisissez la devise du reversement.';
            }
            if ($date === null) {
                $erreurs[] = 'La date du reversement n\'est pas valide.';
            }
            if ($erreurs) {
                array_map(fn($message) => flash('erreur', $message), $erreurs);
                garder_saisie();
                rediriger(url('reversements'));
            }
            $caisse = Tresorerie::caisseSaisie($_POST['caisse_id'] ?? 0, $devise);
            [$deja] = Operation::unique('reversement', fn() => Reversement::enregistrer(
                $livreur_id, $montant, $devise, (int) $caisse['id'], $date, (string) ($_POST['notes'] ?? '')));
            oublier_saisie();
            if ($deja) {
                flash('info', 'Ce reversement était déjà enregistré.');
            } else {
                $reste = Reversement::resteAReverser($livreur_id)[$devise];
                flash('succes', 'Reversement de ' . argent($montant, $devise) . ' reçu dans « ' . $caisse['nom'] . ' ». '
                    . ($reste > 0.004 ? 'Il reste ' . argent($reste, $devise) . ' à reverser.' : 'Plus rien à reverser dans cette devise.'));
            }
            rediriger(url('reversements'));
        }

        $soldes = Reversement::soldes();
        // Préremplissage depuis le bouton « Recevoir » d'une ligne : livreur, devise et reste de cette ligne.
        $choix = ['livreur_id' => (int) ($_GET['livreur'] ?? 0), 'devise' => (string) ($_GET['devise'] ?? ''), 'montant' => ''];
        foreach ($soldes as $solde) {
            if ($solde['livreur_id'] === $choix['livreur_id'] && $solde['devise'] === $choix['devise'] && $solde['reste'] > 0) {
                $choix['montant'] = rtrim(rtrim(number_format($solde['reste'], 2, ',', ''), '0'), ',');
            }
        }
        $pagination = pagination(Reversement::compter());
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        vue('livraisons/reversements', [
            'soldes' => $soldes, 'totaux' => Reversement::totalAReverser(),
            'caisses' => Tresorerie::caisses(true), 'choix' => $choix, 'saisie' => $saisie,
            'historique' => Reversement::historique(null, $pagination['par_page'], $pagination['decalage']), 'pagination' => $pagination,
        ], 'Reversements des livreurs');
    }

    // ------------------------------------------------------------------ Livreur

    public function mesLivraisons(): void {
        exiger_permission('livraisons.miennes');
        $moi = (int) utilisateur_id();
        $groupes = ['en_cours' => [], 'aujourdhui' => [], 'plus_tard' => [], 'a_encaisser' => [], 'terminees' => []];
        $demain = date('Y-m-d', strtotime('+1 day'));
        foreach (Livraison::duLivreur($moi) as $l) {
            if (in_array($l['statut'], Livraison::CHEZ_LE_LIVREUR, true)) {
                $groupes['en_cours'][] = $l;
            } elseif (in_array($l['statut'], Livraison::AVANT_DEPART, true)) {
                // Sans date prévue, ou prévue jusqu'à ce soir (retards compris) : c'est pour aujourd'hui.
                $groupes[$l['date_prevue'] !== null && $l['date_prevue'] >= $demain ? 'plus_tard' : 'aujourdhui'][] = $l;
            } elseif ($l['statut'] === 'livree' && (float) $l['reste'] > 0.004 && $l['vente_statut'] !== 'annulee') {
                $groupes['a_encaisser'][] = $l;
            } else {
                $groupes['terminees'][] = $l;
            }
        }
        usort($groupes['terminees'], fn($a, $b) => strcmp((string) $b['dernier_evenement'], (string) $a['dernier_evenement']));
        vue('livraisons/mes', [
            'groupes' => $groupes, 'restes' => Reversement::resteAReverser($moi),
            'reversements' => Reversement::historique($moi, 5),
        ], 'Mes livraisons');
    }

    public function maLivraison(): void {
        exiger_permission('livraisons.miennes');
        $livraison = Livraison::mienne((int) ($_GET['id'] ?? 0));
        if (!$livraison) {
            page_introuvable();
        }
        $vente = Vente::trouver((int) $livraison['vente_id']);
        // Seulement ce qu'il faut pour remettre le colis : désignation et quantité, jamais de coût ni de marge.
        $articles = array_map(fn($ligne) => ['designation' => $ligne['designation'], 'quantite' => (int) $ligne['quantite']],
                              Vente::lignes((int) $livraison['vente_id']));
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        vue('livraisons/ma', [
            'livraison' => $livraison, 'articles' => $articles, 'saisie' => $saisie,
            'reste' => $vente ? max(0.0, Vente::reste($vente)) : 0.0,
            'evenements' => Livraison::evenements((int) $livraison['id']),
            'preuves' => Depot::liste('livraison', (int) $livraison['id']),
            'paiements' => Livraison::paiementsDe((int) $livraison['id']),
        ], 'Livraison ' . $livraison['vente_numero']);
    }

    public function monAction(): void {
        exiger_permission('livraisons.miennes');
        csrf_verifier();
        $id = (int) ($_POST['id'] ?? 0);
        // La livraison d'un collègue ou d'une autre boutique n'existe pas pour ce livreur.
        if (!Livraison::mienne($id)) {
            page_introuvable();
        }
        $this->executer((string) ($_POST['action'] ?? ''), $id, true);
        rediriger(url('ma-livraison', ['id' => $id]));
    }

    // ------------------------------------------------------------------ Interne

    /**
     * Exécute un geste sur une livraison et prépare le message. $livreur : la demande vient de l'espace du livreur
     * (il n'a pas les gestes du gérant ; lui seul encaisse ici). Les refus de règle (ErreurMetier) remontent à index.php.
     */
    private function executer(string $action, int $id, bool $livreur): void {
        $position = ['lat' => $_POST['position_lat'] ?? null, 'lng' => $_POST['position_lng'] ?? null];
        $gestes_gerant = ['preparer', 'affecter', 'corriger'];
        if (($livreur && in_array($action, $gestes_gerant, true)) || (!$livreur && $action === 'encaisser')) {
            $action = '';
        }
        switch ($action) {
            case 'preparer':
                Livraison::preparer($id);
                flash('succes', 'Commande prête : le livreur peut partir.');
                break;

            case 'affecter':
                $livreur_id = (int) ($_POST['livreur_id'] ?? 0);
                Livraison::affecter($id, $livreur_id > 0 ? $livreur_id : null);
                flash('succes', $livreur_id > 0 ? 'Livraison affectée.' : 'Livreur retiré de cette livraison.');
                break;

            case 'corriger':
                Livraison::corriger($id, [
                    'client_nom' => $_POST['client_nom'] ?? '', 'telephone' => $_POST['telephone'] ?? '', 'adresse' => $_POST['adresse'] ?? '',
                    'commune' => $_POST['commune'] ?? '', 'quartier' => $_POST['quartier'] ?? '', 'repere' => $_POST['repere'] ?? '',
                    'gps_lat' => $_POST['gps_lat'] ?? '', 'gps_lng' => $_POST['gps_lng'] ?? '', 'date_prevue' => $_POST['date_prevue'] ?? '',
                ]);
                oublier_saisie();
                flash('succes', 'Coordonnées de livraison mises à jour.');
                break;

            case 'partir':
            case 'retenter':
                if (Livraison::partir($id)) {
                    flash('succes', $action === 'retenter' ? 'Nouvelle tentative : la livraison est repartie.'
                                                           : 'Livraison démarrée : les articles sont sortis du stock et confiés au livreur.');
                } else {
                    flash('info', 'Cette livraison était déjà en cours.');
                }
                break;

            case 'remettre':
                $type = (string) ($_POST['preuve_type'] ?? '');
                $detail = (string) match ($type) {
                    'code' => $_POST['code'] ?? '',
                    'signature' => $_POST['signataire'] ?? '',
                    'photo' => $_POST['observation'] ?? '',
                    'autre' => $_POST['explication'] ?? '',
                    default => '',
                };
                if (!Livraison::remettre($id, $type, $detail, $position)) {
                    flash('info', 'Cette remise était déjà enregistrée.');
                    break;
                }
                oublier_saisie();
                flash('succes', 'Remise au client confirmée.');
                $vente = Vente::trouver((int) Livraison::trouver($id)['vente_id']);
                $reste = $vente ? Vente::reste($vente) : 0.0;
                if ($reste > 0.004) {
                    // Remise et paiement sont deux gestes distincts : livrée ne veut pas dire payée.
                    flash('alerte', 'La commande est livrée mais pas entièrement payée : il reste ' . argent($reste, $vente['devise']) . ' à encaisser.');
                }
                break;

            case 'echec':
                $cle = (string) ($_POST['motif'] ?? '');
                $precision = texte_saisi($_POST['precision'] ?? '', 150);
                if (!isset(Livraison::MOTIFS_ECHEC[$cle])) {
                    throw new ErreurMetier('Choisissez le motif de l\'échec.');
                }
                if ($cle === 'autre' && $precision === '') {
                    throw new ErreurMetier('Précisez pourquoi la livraison a échoué.');
                }
                $motif = $cle === 'autre' ? $precision : Livraison::MOTIFS_ECHEC[$cle] . ($precision !== '' ? ' — ' . $precision : '');
                if (Livraison::echouer($id, $motif, $position)) {
                    oublier_saisie();
                    flash('succes', 'Échec enregistré. Vous pouvez retenter la livraison ou rapporter les articles à la boutique.');
                } else {
                    flash('info', 'Cet échec était déjà enregistré.');
                }
                break;

            case 'retour':
                Livraison::retourner($id);
                flash('succes', 'Retour en boutique déclaré. Les articles reviendront en stock après leur contrôle.');
                break;

            case 'encaisser':
                $montant = montant_saisi($_POST['montant'] ?? '');
                if ($montant === null || $montant <= 0) {
                    throw new ErreurMetier('Indiquez le montant reçu du client.');
                }
                $devise = (string) ($_POST['devise'] ?? '');
                [$deja] = Operation::unique('paiement-livreur', fn() => Livraison::encaisser($id, $montant, $devise, (string) ($_POST['moyen'] ?? ''), [
                    'reference' => $_POST['reference'] ?? '', 'jeton' => $_POST['jeton'] ?? null,
                ]));
                oublier_saisie();
                if ($deja) {
                    flash('info', 'Cet encaissement était déjà enregistré.');
                } else {
                    flash('succes', 'Encaissement de ' . argent($montant, devise_valide($devise) ? $devise : null)
                        . ' enregistré. Cet argent est à reverser à la boutique.');
                }
                break;

            default:
                flash('erreur', 'Action inconnue.');
        }
    }
}

<?php
/** Ventes : liste, fiche, saisie d'une commande, étapes (confirmer, remettre, annuler), encaissements, reçu, retours, remboursements. */
class VenteControleur {
    /** Champs de l'en-tête du formulaire de vente (ceux que garde la saisie et que lit Vente::creer). */
    const CHAMPS = ['canal', 'mode_remise', 'client_id', 'client_nom', 'client_telephone', 'devise', 'taux', 'remise', 'frais_livraison', 'notes',
                    'adresse', 'commune', 'quartier', 'repere', 'date_prevue',
                    'paiement_moyen', 'paiement_caisse_id', 'paiement_montant', 'paiement_reference'];

    // ------------------------------------------------------------------ Liste et fiche

    public function liste(): void {
        exiger_permission('ventes.voir');
        $recherche = recherche_saisie();
        $statut = isset(STATUTS['commande'][$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : null;
        $paiement = isset(STATUTS['paiement'][$_GET['paiement'] ?? '']) ? (string) $_GET['paiement'] : null;
        // Toutes les dates par défaut : une commande ancienne qui n'est pas soldée doit rester sous les yeux.
        $periode = (isset(PERIODES[$_GET['periode'] ?? '']) || (date_saisie($_GET['du'] ?? '') && date_saisie($_GET['au'] ?? ''))) ? periode_saisie() : null;
        $filtres = ['statut' => $statut, 'paiement' => $paiement, 'q' => $recherche, 'du' => $periode['du'] ?? null, 'au' => $periode['au'] ?? null];
        $comptes = Vente::comptesParStatut($filtres);
        $pagination = pagination($statut === null ? array_sum($comptes) : ($comptes[$statut] ?? 0));
        vue('ventes/liste', [
            'ventes' => Vente::lister($filtres, $pagination['par_page'], $pagination['decalage']),
            'recherche' => $recherche, 'statut' => $statut, 'paiement' => $paiement, 'periode' => $periode,
            'comptes' => $comptes, 'pagination' => $pagination,
            'retours_a_controler' => Retour::compter(['statut' => 'declare']),
        ], 'Ventes');
    }

    public function fiche(): void {
        exiger_permission('ventes.voir');
        $vente = Vente::trouver((int) ($_GET['id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        $id = (int) $vente['id'];
        $lignes = Vente::lignes($id);
        $retours = Retour::deVente($id);
        // Mouvements de stock de la vente et de ses retours, dans l'ordre où ils ont eu lieu.
        $mouvements = Stock::mouvementsDe('vente', $id);
        foreach ($retours as $r) {
            $mouvements = array_merge($mouvements, Stock::mouvementsDe('retour', (int) $r['id']));
        }
        usort($mouvements, fn($a, $b) => $a['id'] <=> $b['id']);

        // Coût des articles et marge : seulement pour qui peut voir les coûts. Le coût est figé à la sortie du stock ;
        // avant, c'est le coût de revient actuel (estimation). Il est en devise principale : converti au taux de la vente.
        $marge = null;
        if (peut('couts.voir')) {
            $cout = 0.0;
            foreach ($lignes as $l) {
                $unitaire = (int) $l['quantite_sortie'] > 0 ? (float) $l['cout_unitaire'] : (float) $l['cout_actuel'];
                $cout += $unitaire * ((int) $l['quantite'] - (int) $l['quantite_retournee']);
            }
            // Comme dans le rapport de marge : une unité retournée endommagée ne revient pas en stock, son coût reste une perte de la vente.
            foreach ($retours as $r) {
                if ($r['statut'] === 'controle' && (int) $r['endommagees'] > 0) {
                    foreach (Retour::lignes((int) $r['id']) as $rl) {
                        $cout += (float) $rl['cout_unitaire'] * (int) $rl['quantite_endommagee'];
                    }
                }
            }
            $cout = convertir($cout, devise_principale(), $vente['devise'], $vente['taux']);
            // Les frais de livraison annulés sont dans total_retours sans être des marchandises : ils ne touchent pas la marge.
            $net = round(Vente::marchandises($vente) - Vente::retoursMarchandises($vente), 2);
            $marge = ['cout' => $cout, 'net' => $net, 'marge' => round($net - $cout, 2), 'estime' => $vente['sortie_le'] === null];
        }
        // Saisie d'un paiement, d'un remboursement ou d'une annulation revenue en erreur : réaffichée une fois dans sa fenêtre.
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        vue('ventes/fiche', [
            'vente' => $vente, 'lignes' => $lignes, 'paiements' => Vente::paiements($id), 'retours' => $retours, 'saisie' => $saisie,
            'mouvements' => $mouvements, 'marge' => $marge,
            'livraison' => $vente['mode_remise'] === 'livraison' && $vente['statut'] !== 'annulee' ? Livraison::deVente($id) : null,
            'caisses' => peut('paiements.encaisser', 'remboursements.faire') ? Tresorerie::caisses(true) : [],
            'reste' => Vente::reste($vente), 'a_rembourser' => Vente::aRembourser($vente),
        ], 'Vente ' . $vente['numero']);
    }

    // ------------------------------------------------------------------ Saisie

    public function nouvelle(): void {
        exiger_permission('ventes.creer');
        if (!est_post()) {
            $this->formulaire(null);
            return;
        }
        csrf_verifier();
        $suite = in_array($_POST['suite'] ?? '', ['confirmer', 'comptoir'], true) ? (string) $_POST['suite'] : 'enregistrer';
        if ($suite === 'comptoir' && !peut('paiements.encaisser')) {
            refuser_acces();
        }
        $donnees = array_intersect_key($_POST, array_flip(self::CHAMPS));
        $lignes = is_array($_POST['lignes'] ?? null) ? $_POST['lignes'] : [];
        try {
            [$deja, $id] = Operation::unique('vente', function () use ($suite, $donnees, $lignes) {
                if ($suite === 'comptoir') {
                    $montant = trim((string) ($donnees['paiement_montant'] ?? '')) === '' ? null : montant_saisi($donnees['paiement_montant']);
                    if (trim((string) ($donnees['paiement_montant'] ?? '')) !== '' && $montant === null) {
                        throw new ErreurMetier('Le montant encaissé n\'est pas valide.');
                    }
                    return Vente::comptoir($donnees, $lignes, [
                        'moyen' => (string) ($donnees['paiement_moyen'] ?? 'especes'), 'caisse_id' => (int) ($donnees['paiement_caisse_id'] ?? 0),
                        'montant' => $montant, 'reference' => (string) ($donnees['paiement_reference'] ?? ''), 'jeton' => (string) ($_POST['jeton'] ?? ''),
                    ]);
                }
                $id = Vente::creer($donnees, $lignes);
                if ($suite === 'confirmer') {
                    Vente::confirmer($id);
                }
                return $id;
            });
        } catch (ErreurMetier $e) {
            garder_saisie();
            flash('erreur', $e->getMessage());
            rediriger(url('vente-nouvelle'));
        }
        oublier_saisie();
        oublier_brouillon('vente-nouvelle');
        $vente = Vente::trouver((int) $id);
        if (!$vente) {
            rediriger(url('ventes'));
        }
        if ($deja) {
            flash('info', 'Cette vente était déjà enregistrée.');
        } elseif ($suite === 'comptoir') {
            $reste = Vente::reste($vente);
            flash('succes', 'Vente ' . $vente['numero'] . ' remise au client'
                . ($reste > 0.004 ? ' : il reste ' . argent($reste, $vente['devise']) . ' à payer.' : ' et encaissée.'));
        } else {
            flash('succes', $suite === 'confirmer'
                ? 'Commande ' . $vente['numero'] . ' confirmée : les articles sont réservés.'
                : 'Commande ' . $vente['numero'] . ' enregistrée, en attente de confirmation (rien n\'est encore réservé).');
        }
        rediriger(url('vente', ['id' => $vente['id']]));
    }

    public function modifier(): void {
        exiger_permission('ventes.creer');
        $vente = Vente::trouver((int) ($_GET['id'] ?? $_POST['id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        $fiche = url('vente', ['id' => $vente['id']]);
        if ($vente['statut'] !== 'en_attente') {
            flash('erreur', 'Seule une commande en attente peut être modifiée.');
            rediriger($fiche);
        }
        if (!est_post()) {
            $this->formulaire($vente);
            return;
        }
        csrf_verifier();
        $donnees = array_intersect_key($_POST, array_flip(self::CHAMPS));
        $lignes = is_array($_POST['lignes'] ?? null) ? $_POST['lignes'] : [];
        $confirmer = ($_POST['suite'] ?? '') === 'confirmer';
        try {
            transaction(function () use ($vente, $donnees, $lignes, $confirmer) {
                Vente::modifier((int) $vente['id'], $donnees, $lignes);
                if ($confirmer) {
                    Vente::confirmer((int) $vente['id']);
                }
            });
        } catch (ErreurMetier $e) {
            garder_saisie();
            flash('erreur', $e->getMessage());
            rediriger(url('vente-modifier', ['id' => $vente['id']]));
        }
        oublier_saisie();
        oublier_brouillon('vente-' . $vente['id']);
        flash('succes', $confirmer ? 'Commande modifiée et confirmée : les articles sont réservés.' : 'Commande modifiée.');
        rediriger($fiche);
    }

    /** Affiche le formulaire de vente : valeurs par défaut, puis celles de la commande modifiée, puis la saisie revenue en erreur. */
    private function formulaire(?array $vente): void {
        $valeurs = ['canal' => 'boutique', 'mode_remise' => 'boutique', 'devise' => devise_principale(), 'taux' => taux_du_jour(),
                    'paiement_moyen' => 'especes'] + array_fill_keys(self::CHAMPS, '');
        $lignes = [];
        if ($vente) {
            foreach (['canal', 'mode_remise', 'client_id', 'client_nom', 'devise', 'notes'] as $champ) {
                $valeurs[$champ] = (string) $vente[$champ];
            }
            $valeurs['client_telephone'] = $vente['client_telephone'] !== '' ? telephone_affiche($vente['client_telephone']) : '';
            $valeurs['taux'] = (float) $vente['taux'];
            $valeurs['remise'] = (float) $vente['remise'] > 0 ? (float) $vente['remise'] : '';
            $valeurs['frais_livraison'] = (float) $vente['frais_livraison'] > 0 ? (float) $vente['frais_livraison'] : '';
            if ($vente['mode_remise'] === 'livraison' && ($livraison = Livraison::deVente((int) $vente['id']))) {
                foreach (['adresse', 'commune', 'quartier', 'repere'] as $champ) {
                    $valeurs[$champ] = (string) ($livraison[$champ] ?? '');
                }
                $valeurs['date_prevue'] = !empty($livraison['date_prevue']) ? substr(str_replace(' ', 'T', (string) $livraison['date_prevue']), 0, 16) : '';
            }
            foreach (Vente::lignes((int) $vente['id']) as $l) {
                $lignes[] = ['variante_id' => (int) $l['variante_id'], 'libelle' => $l['designation'], 'quantite' => (int) $l['quantite'],
                             'prix' => (float) $l['prix_unitaire'], 'disponible' => (int) $l['disponible'], 'reference' => $l['reference'],
                             'prix_catalogue' => (float) $l['prix_catalogue']];
            }
        }
        // Lien « Nouvelle vente » d'une fiche client (?client=…) : le client est déjà choisi.
        if (!$vente && isset($_GET['client']) && ($client = Client::trouver((int) $_GET['client']))) {
            $valeurs['client_id'] = (string) $client['id'];
            $valeurs['client_nom'] = (string) $client['nom'];
            $valeurs['client_telephone'] = $client['telephone'] !== '' ? telephone_affiche($client['telephone']) : '';
            foreach (['adresse', 'commune', 'quartier', 'repere'] as $champ) {
                $valeurs[$champ] = (string) $client[$champ];
            }
        }
        $ancienne = ancienne_saisie();
        if ($ancienne !== null) {
            foreach (self::CHAMPS as $champ) {
                if (isset($ancienne[$champ]) && !is_array($ancienne[$champ])) {
                    $valeurs[$champ] = (string) $ancienne[$champ];
                }
            }
            if (is_array($ancienne['lignes'] ?? null)) {
                // Lignes de la saisie refusée : l'article est relu en base (libellé, stock), quantité et prix sont ceux saisis.
                $lignes = [];
                foreach (array_slice($ancienne['lignes'], 0, Vente::LIGNES_MAX) as $s) {
                    $v = is_array($s) ? Stock::variante((int) ($s['variante_id'] ?? 0)) : null;
                    if ($v) {
                        $lignes[] = ['variante_id' => (int) $v['id'], 'libelle' => designation_variante($v), 'quantite' => (string) ($s['quantite'] ?? '1'),
                                     'prix' => (string) ($s['prix'] ?? ''), 'disponible' => (int) $v['disponible'], 'reference' => $v['reference'],
                                     'prix_catalogue' => (float) $v['prix_vente']];
                    }
                }
            }
            oublier_saisie();
        }
        vue('ventes/formulaire', [
            'vente' => $vente, 'valeurs' => $valeurs, 'lignes' => $lignes,
            'caisses' => peut('paiements.encaisser') ? Tresorerie::caisses(true) : [],
            'plafond_remise' => peut('remises.accorder') ? null : (float) (boutique()['remise_max_vendeur'] ?? 0),
            'scripts' => ['lignes'],
        ], $vente ? 'Modifier ' . $vente['numero'] : 'Nouvelle vente');
    }

    // ------------------------------------------------------------------ Étapes de la commande

    /** POST : confirmer (réserve), remettre (sortie du stock), annuler (motif obligatoire), clôturer. */
    public function action(): void {
        exiger_permission('ventes.creer', 'ventes.annuler');
        if (!est_post()) {
            rediriger(url('ventes'));
        }
        csrf_verifier();
        $vente = Vente::trouver((int) ($_POST['id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        $id = (int) $vente['id'];
        $action = (string) ($_POST['action'] ?? '');
        $permissions = ['confirmer' => 'ventes.creer', 'remettre' => 'ventes.creer', 'cloturer' => 'ventes.creer', 'annuler' => 'ventes.annuler'];
        if (!isset($permissions[$action])) {
            page_introuvable();
        }
        exiger_permission($permissions[$action]);
        try {
            if ($action === 'confirmer') {
                Vente::confirmer($id);
                flash('succes', 'Commande confirmée : les articles sont réservés.');
            } elseif ($action === 'remettre') {
                Vente::remettre($id);
                $apres = Vente::trouver($id);
                $reste = Vente::reste($apres);
                flash('succes', $apres['statut'] === 'cloturee' ? 'Articles remis au client : la vente est soldée et clôturée.'
                    : 'Articles remis au client. Il reste ' . argent($reste, $apres['devise']) . ' à payer.');
            } elseif ($action === 'annuler') {
                Vente::annuler($id, (string) ($_POST['motif'] ?? ''));
                $a_rembourser = Vente::aRembourser(Vente::trouver($id));
                flash('succes', 'Vente annulée : le stock réservé est libéré.'
                    . ($a_rembourser > 0 ? ' ' . argent($a_rembourser, $vente['devise']) . ' sont à rembourser au client.' : ''));
            } else {
                Vente::cloturer($id);
                flash('succes', 'Vente clôturée.');
            }
        } catch (ErreurMetier $e) {
            if ($action === 'annuler') {
                garder_saisie(['motif', 'formulaire']);
            }
            flash('erreur', $e->getMessage());
        }
        rediriger(url('vente', ['id' => $id]));
    }

    // ------------------------------------------------------------------ Argent

    /** POST : encaisse un paiement (acompte ou solde). Le jeton du formulaire empêche tout doublon. */
    public function paiement(): void {
        exiger_permission('paiements.encaisser');
        $this->ecritureArgent('paiement');
    }

    /** POST : rembourse le client (trop-perçu après un retour, ou vente annulée après encaissement). */
    public function rembourser(): void {
        exiger_permission('remboursements.faire');
        $this->ecritureArgent('remboursement');
    }

    private function ecritureArgent(string $sens): void {
        if (!est_post()) {
            rediriger(url('ventes'));
        }
        csrf_verifier();
        $vente = Vente::trouver((int) ($_POST['vente_id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        $id = (int) $vente['id'];
        $fiche = url('vente', ['id' => $id]);
        $champs = ['formulaire', 'montant', 'devise', 'moyen', 'caisse_id', 'reference', 'date_paiement'];
        $montant = montant_saisi($_POST['montant'] ?? '');
        $devise = devise_valide($_POST['devise'] ?? null) ? (string) $_POST['devise'] : (string) $vente['devise'];
        $moyen = (string) ($_POST['moyen'] ?? '');
        $date = trim((string) ($_POST['date_paiement'] ?? '')) === '' ? null : date_heure_saisie($_POST['date_paiement']);
        $erreurs = [];
        if ($montant === null || $montant <= 0) {
            $erreurs[] = 'Indiquez un montant supérieur à zéro.';
        }
        if (!isset(MOYENS_PAIEMENT[$moyen])) {
            $erreurs[] = 'Choisissez le moyen de paiement.';
        }
        if (trim((string) ($_POST['date_paiement'] ?? '')) !== '' && $date === null) {
            $erreurs[] = 'La date du paiement n\'est pas valide.';
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            garder_saisie($champs);
            rediriger($fiche);
        }
        $options = [
            'caisse_id' => (int) ($_POST['caisse_id'] ?? 0), 'reference' => (string) ($_POST['reference'] ?? ''), 'date_paiement' => $date,
            'jeton' => (string) ($_POST['jeton'] ?? ''),
            // Autre devise que la vente : conversion au taux du jour (un taux saisi n'est retenu que pour qui peut modifier les prix).
            'taux' => $devise !== $vente['devise'] ? Vente::tauxAutorise($_POST['taux'] ?? null) : (float) $vente['taux'],
        ];
        try {
            [$deja] = Operation::unique($sens, fn() => $sens === 'paiement'
                ? Vente::encaisser($id, $montant, $devise, $moyen, $options)
                : Vente::rembourser($id, $montant, $devise, $moyen, $options));
        } catch (ErreurMetier $e) {
            garder_saisie($champs);
            flash('erreur', $e->getMessage());
            rediriger($fiche);
        }
        oublier_saisie();
        $apres = Vente::trouver($id);
        $reste = Vente::reste($apres);
        if ($deja) {
            flash('info', $sens === 'paiement' ? 'Ce paiement était déjà enregistré.' : 'Ce remboursement était déjà enregistré.');
        } elseif ($sens === 'paiement') {
            flash('succes', 'Paiement de ' . argent($montant, $devise) . ' encaissé. '
                . ($reste > 0.004 ? 'Reste à payer : ' . argent($reste, $apres['devise']) . '.' : 'La vente est entièrement payée.'));
        } else {
            flash('succes', 'Remboursement de ' . argent($montant, $devise) . ' enregistré.'
                . ($reste < -0.004 ? ' Il reste ' . argent(-$reste, $apres['devise']) . ' à rembourser.' : ''));
        }
        rediriger($fiche);
    }

    /** Reçu en PDF : affiché dans le navigateur, ou téléchargé avec &telecharger=1. */
    public function recu(): void {
        exiger_permission('ventes.voir', 'paiements.encaisser');
        $vente = Vente::trouver((int) ($_GET['id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        envoyer_pdf(Recu::pdf($vente), Recu::nomFichier($vente), !empty($_GET['telecharger']));
    }

    // ------------------------------------------------------------------ Retours

    /** Retours déclarés, ceux à contrôler d'abord. */
    public function retours(): void {
        exiger_permission('ventes.voir');
        $recherche = recherche_saisie();
        $statut = array_key_exists('statut', $_GET) ? (isset(STATUTS['retour'][$_GET['statut']]) ? (string) $_GET['statut'] : null) : 'declare';
        $filtres = ['statut' => $statut, 'q' => $recherche];
        $comptes = Retour::comptesParStatut($filtres);
        $pagination = pagination($statut === null ? array_sum($comptes) : ($comptes[$statut] ?? 0));
        vue('ventes/retours', [
            'retours' => Retour::lister($filtres, $pagination['par_page'], $pagination['decalage']),
            'recherche' => $recherche, 'statut' => $statut, 'comptes' => $comptes, 'pagination' => $pagination,
        ], 'Retours');
    }

    /**
     * ?vente=<id> : déclarer un retour sur une vente ; ?id=<id> : fiche d'un retour, avec son contrôle.
     * POST action=declarer (ventes.creer) ou action=controler (ventes.annuler).
     */
    public function retour(): void {
        exiger_permission('ventes.voir');
        if (est_post()) {
            csrf_verifier();
            if (($_POST['action'] ?? '') === 'controler') {
                $this->controlerRetour();
            }
            $this->declarerRetour();
        }
        if (isset($_GET['id'])) {
            $retour = Retour::trouver((int) $_GET['id']);
            if (!$retour) {
                page_introuvable();
            }
            vue('ventes/retour_fiche', ['retour' => $retour, 'lignes' => Retour::lignes((int) $retour['id']),
                                        'mouvements' => Stock::mouvementsDe('retour', (int) $retour['id']),
                                        'saisie' => $this->saisieRetour('controle')], 'Retour sur ' . $retour['numero']);
            return;
        }
        exiger_permission('ventes.creer', 'ventes.annuler');
        $vente = Vente::trouver((int) ($_GET['vente'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        if ($vente['sortie_le'] === null || $vente['statut'] === 'annulee') {
            flash('erreur', $vente['statut'] === 'annulee' ? 'Cette vente est annulée : il n\'y a rien à retourner.'
                : 'La marchandise n\'est pas encore sortie du stock : annulez la vente au lieu d\'enregistrer un retour.');
            rediriger(url('vente', ['id' => $vente['id']]));
        }
        vue('ventes/retour', ['vente' => $vente, 'lignes' => Retour::retournables((int) $vente['id']),
                              'saisie' => $this->saisieRetour('quantites')], 'Retour sur ' . $vente['numero']);
    }

    /** Saisie d'un formulaire de retour revenue en erreur (tableau $cle + motif), puis oubliée. */
    private function saisieRetour(string $cle): array {
        $ancienne = ancienne_saisie() ?? [];
        oublier_saisie();
        return ['motif' => is_string($ancienne['motif'] ?? null) ? $ancienne['motif'] : '',
                $cle => is_array($ancienne[$cle] ?? null) ? $ancienne[$cle] : []];
    }

    private function declarerRetour(): void {
        exiger_permission('ventes.creer', 'ventes.annuler');
        $vente = Vente::trouver((int) ($_POST['vente_id'] ?? 0));
        if (!$vente) {
            page_introuvable();
        }
        $formulaire = url('retour', ['vente' => $vente['id']]);
        $motif = texte_saisi($_POST['motif'] ?? '', 255);
        $quantites = is_array($_POST['quantites'] ?? null) ? $_POST['quantites'] : [];
        try {
            if ($motif === '') {
                throw new ErreurMetier('Indiquez le motif du retour.');
            }
            [$deja, $retour_id] = Operation::unique('retour', fn() => Retour::declarer((int) $vente['id'], $quantites, $motif));
        } catch (ErreurMetier $e) {
            garder_saisie(['motif', 'quantites']);
            flash('erreur', $e->getMessage());
            rediriger($formulaire);
        }
        oublier_saisie();
        flash($deja ? 'info' : 'succes', $deja ? 'Ce retour était déjà enregistré.'
            : 'Retour déclaré. Rien ne revient en stock avant son contrôle' . (peut('ventes.annuler') ? ' : contrôlez-le ci-dessous.' : ' par un gérant.'));
        rediriger($retour_id ? url('retour', ['id' => $retour_id]) : url('vente', ['id' => $vente['id']]));
    }

    private function controlerRetour(): void {
        exiger_permission('ventes.annuler');
        $retour = Retour::trouver((int) ($_POST['id'] ?? 0));
        if (!$retour) {
            page_introuvable();
        }
        $fiche = url('retour', ['id' => $retour['id']]);
        $controle = is_array($_POST['controle'] ?? null) ? $_POST['controle'] : [];
        try {
            [$deja] = Operation::unique('retour-controle', function () use ($retour, $controle) {
                Retour::controler((int) $retour['id'], $controle);
                return (int) $retour['id'];
            });
        } catch (ErreurMetier $e) {
            garder_saisie(['controle']);
            flash('erreur', $e->getMessage());
            rediriger($fiche);
        }
        oublier_saisie();
        if ($deja) {
            flash('info', 'Ce contrôle était déjà enregistré.');
            rediriger($fiche);
        }
        $vente = Vente::trouver((int) $retour['vente_id']);
        $a_rembourser = Vente::aRembourser($vente);
        flash('succes', 'Retour contrôlé : seuls les articles en bon état sont revenus en stock.'
            . ($a_rembourser > 0 ? ' ' . argent($a_rembourser, $vente['devise']) . ' sont à rembourser au client.' : ''));
        rediriger(url('vente', ['id' => $vente['id']]));
    }
}

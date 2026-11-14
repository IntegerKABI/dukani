<?php
/** Approvisionnements : liste, fiche, saisie d'un achat, frais, réception et contrôle, règlement du fournisseur. */
class ApproControleur {
    public function liste(): void {
        exiger_permission('appros.voir');
        $recherche = recherche_saisie();
        $statut = isset(STATUTS['appro'][$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : null;
        // Sans période choisie, tous les achats : un achat ancien peut encore attendre sa réception ou son règlement.
        $periode = isset(PERIODES[$_GET['periode'] ?? '']) || (date_saisie($_GET['du'] ?? '') && date_saisie($_GET['au'] ?? '')) ? periode_saisie() : null;
        $filtres = ['q' => $recherche, 'statut' => $statut, 'du' => $periode['du'] ?? null, 'au' => $periode['au'] ?? null];
        $pagination = pagination(Appro::compter($filtres));
        vue('appros/liste', [
            'appros' => Appro::lister($filtres, $pagination['par_page'], $pagination['decalage']),
            'comptes' => Appro::comptes($filtres), 'synthese' => Appro::synthese(),
            'recherche' => $recherche, 'statut' => $statut, 'periode' => $periode, 'pagination' => $pagination, 'couts' => peut('couts.voir'),
        ], 'Approvisionnements');
    }

    public function fiche(): void {
        exiger_permission('appros.voir');
        $appro = $this->appro();
        $id = (int) $appro['id'];
        $couts = peut('couts.voir');
        // Saisie d'un règlement, d'un frais ou d'une annulation revenue en erreur : réaffichée une fois dans sa fenêtre.
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        if (($saisie['formulaire'] ?? '') !== 'appro-fiche-' . $id) {
            $saisie = [];
        }
        vue('appros/fiche', [
            'appro' => $appro, 'lignes' => Appro::lignes($id), 'frais' => Appro::frais($id), 'receptions' => Appro::receptions($id),
            'reglements' => $couts ? Appro::reglements($appro) : [], 'pieces' => Depot::liste('appro', $id),
            'caisses' => peut('appros.payer') ? Tresorerie::caisses(true) : [], 'couts' => $couts, 'saisie' => $saisie,
        ], 'Achat ' . $appro['numero']);
    }

    public function nouveau(): void {
        exiger_permission('appros.gerer');
        if (!est_post()) {
            $this->formulaire(null);
            return;
        }
        csrf_verifier();
        [$donnees, $lignes, $frais] = $this->saisie();
        [$deja, $id] = Operation::unique('appro', fn() => Appro::creer($donnees, $lignes, $frais));
        oublier_saisie();
        oublier_brouillon('appro-nouveau');
        if ($deja) {
            flash('info', 'Cet achat était déjà enregistré.');
            rediriger($id ? url('appro', ['id' => $id]) : url('appros'));
        }
        $this->joindrePieces((int) $id);
        $appro = Appro::trouver((int) $id);
        flash('succes', $appro['statut'] === 'brouillon'
            ? 'Brouillon ' . $appro['numero'] . ' enregistré. Validez l\'achat quand il est conclu.'
            : 'Achat ' . $appro['numero'] . ' enregistré. Le stock augmentera à la réception des marchandises.');
        rediriger(url('appro', ['id' => $id]));
    }

    public function modifier(): void {
        exiger_permission('appros.gerer');
        $appro = $this->appro();
        $id = (int) $appro['id'];
        if ($appro['statut'] !== 'brouillon') {
            flash('info', 'Cet achat n\'est plus un brouillon : ses articles ne sont plus modifiables. Les frais s\'ajoutent depuis sa fiche.');
            rediriger(url('appro', ['id' => $id]));
        }
        if (!est_post()) {
            $this->formulaire($appro);
            return;
        }
        csrf_verifier();
        [$donnees, $lignes, $frais] = $this->saisie();
        Appro::modifier($id, $donnees, $lignes, $frais);
        oublier_saisie();
        oublier_brouillon('appro-' . $id);
        $this->joindrePieces($id);
        flash('succes', $donnees['statut'] === 'achete' ? 'Achat ' . $appro['numero'] . ' validé. Le stock augmentera à la réception des marchandises.'
                                                         : 'Brouillon ' . $appro['numero'] . ' mis à jour.');
        rediriger(url('appro', ['id' => $id]));
    }

    /** Actions de la fiche (POST) : valider, acheminer, annuler, frais, frais-retirer, payer, pieces. */
    public function action(): void {
        exiger_permission('appros.gerer', 'appros.payer');
        csrf_verifier();
        $id = (int) ($_POST['id'] ?? 0);
        $appro = Appro::trouver($id);
        if (!$appro) {
            page_introuvable();
        }
        $retour = url('appro', ['id' => $id]);
        $action = (string) ($_POST['action'] ?? '');
        exiger_permission($action === 'payer' ? 'appros.payer' : 'appros.gerer');

        switch ($action) {
            case 'valider':
                Appro::valider($id);
                flash('succes', 'Achat ' . $appro['numero'] . ' validé. Réceptionnez les marchandises à leur arrivée.');
                break;

            case 'acheminer':
                Appro::acheminer($id);
                flash('succes', 'Achat ' . $appro['numero'] . ' marqué en acheminement.');
                break;

            case 'annuler':
                Appro::annuler($id, (string) ($_POST['motif'] ?? ''));
                flash('succes', 'Achat ' . $appro['numero'] . ' annulé.');
                break;

            case 'frais':
                $montant = montant_saisi($_POST['montant'] ?? '');
                if ($montant === null || $montant <= 0) {
                    flash('erreur', 'Indiquez le montant du frais (un nombre supérieur à zéro).');
                    garder_saisie();
                    rediriger($retour);
                }
                [$deja] = Operation::unique('appro-frais', fn() => Appro::ajouterFrais($id, (string) ($_POST['type'] ?? ''), (string) ($_POST['libelle'] ?? ''), $montant));
                flash($deja ? 'info' : 'succes', $deja ? 'Ce frais était déjà enregistré.'
                    : 'Frais de ' . argent($montant, $appro['devise']) . ' ajouté : le coût de revient des prochaines réceptions en tient compte.');
                break;

            case 'frais-retirer':
                Appro::retirerFrais((int) ($_POST['frais_id'] ?? 0));
                flash('succes', 'Frais retiré.');
                break;

            case 'payer':
                $montant = montant_saisi($_POST['montant'] ?? '');
                // Taux laissé vide : celui du jour ; il ne sert que si la caisse n'est pas dans la devise de l'achat.
                $taux_saisi = trim((string) ($_POST['taux'] ?? ''));
                $taux = $taux_saisi === '' ? null : montant_saisi($taux_saisi);
                $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
                $erreur = match (true) {
                    $montant === null || $montant <= 0 => 'Indiquez le montant du règlement (un nombre supérieur à zéro).',
                    $taux_saisi !== '' && ($taux === null || $taux <= 0) => 'Le taux de change n\'est pas valide.',
                    $date === null => 'La date du règlement n\'est pas valide.',
                    default => null,
                };
                if ($erreur) {
                    flash('erreur', $erreur);
                    garder_saisie();
                    rediriger($retour);
                }
                [$deja, $mouvement] = Operation::unique('appro-paiement', fn() => Appro::payer($id, $montant, (int) ($_POST['caisse_id'] ?? 0), [
                    'jeton' => (string) ($_POST['jeton'] ?? ''), 'date' => $date, 'taux' => $taux, 'reference' => (string) ($_POST['reference'] ?? ''),
                ]));
                if ($deja || $mouvement === null) {
                    flash('info', 'Ce règlement était déjà enregistré.');
                } else {
                    $reste = Appro::trouver($id)['reste_du'];
                    flash('succes', 'Règlement de ' . argent($montant, $appro['devise']) . ' enregistré. '
                        . ($reste > 0.004 ? 'Reste dû : ' . argent($reste, $appro['devise']) . '.' : 'L\'achat est soldé.'));
                }
                break;

            case 'pieces':
                $n = Depot::enregistrerEnvois('pieces', 'appro', $id);
                flash($n ? 'succes' : 'erreur', $n ? pluriel($n, 'pièce jointe ajoutée', 'pièces jointes ajoutées') . '.' : 'Choisissez au moins une photo ou un PDF.');
                break;

            default:
                flash('erreur', 'Action inconnue.');
        }
        oublier_saisie();
        rediriger($retour);
    }

    /** Réception et contrôle : quantités acceptées (entrées en stock) et refusées, ligne par ligne. */
    public function reception(): void {
        exiger_permission('appros.recevoir');
        $appro = $this->appro();
        $id = (int) $appro['id'];
        if (!in_array($appro['statut'], Appro::RECEVABLES, true)) {
            flash('info', match ($appro['statut']) {
                'brouillon' => 'Cet achat est encore un brouillon : validez-le avant de le réceptionner.',
                'recu_total' => 'Cet achat est déjà reçu totalement.',
                default => 'Cet achat est annulé : il ne peut pas être réceptionné.',
            });
            rediriger(url('appro', ['id' => $id]));
        }
        if (!est_post()) {
            $saisie = ancienne_saisie() ?? [];
            oublier_saisie();
            vue('appros/reception', [
                'appro' => $appro, 'lignes' => array_values(array_filter(Appro::lignes($id), fn($l) => $l['reste'] > 0)),
                'saisie' => ($saisie['formulaire'] ?? '') === 'appro-reception-' . $id ? $saisie : [], 'couts' => peut('couts.voir'),
            ], 'Réception ' . $appro['numero']);
            return;
        }
        csrf_verifier();
        $formulaire = url('appro-reception', ['id' => $id]);
        $quantites = [];
        foreach ((array) ($_POST['lignes'] ?? []) as $ligne_id => $l) {
            if (!is_array($l)) {
                continue;
            }
            $acceptee = trim((string) ($l['acceptee'] ?? '')) === '' ? 0 : entier_saisi($l['acceptee']);
            $refusee = trim((string) ($l['refusee'] ?? '')) === '' ? 0 : entier_saisi($l['refusee']);
            if ($acceptee === null || $refusee === null) {
                flash('erreur', 'Les quantités reçues doivent être des nombres entiers, zéro ou plus.');
                garder_saisie();
                rediriger($formulaire);
            }
            $quantites[(int) $ligne_id] = ['acceptee' => $acceptee, 'refusee' => $refusee, 'observation' => (string) ($l['observation'] ?? '')];
        }
        $date = trim((string) ($_POST['date_reception'] ?? '')) === '' ? date('Y-m-d H:i:s') : date_heure_saisie($_POST['date_reception']);
        if ($date === null) {
            flash('erreur', 'La date de réception n\'est pas valide.');
            garder_saisie();
            rediriger($formulaire);
        }
        [$deja] = Operation::unique('reception', fn() => Appro::recevoir($id, $quantites, ['date_reception' => $date, 'notes' => (string) ($_POST['notes'] ?? '')]));
        oublier_saisie();
        if ($deja) {
            flash('info', 'Cette réception était déjà enregistrée.');
            rediriger(url('appro', ['id' => $id]));
        }
        $acceptees = array_sum(array_column($quantites, 'acceptee'));
        $refusees = array_sum(array_column($quantites, 'refusee'));
        $reste = Appro::trouver($id)['reste_a_recevoir'];
        flash('succes', 'Réception enregistrée : ' . pluriel($acceptees, 'pièce entrée', 'pièces entrées') . ' en stock'
            . ($refusees ? ', ' . pluriel($refusees, 'refusée', 'refusées') : '') . '. '
            . ($reste > 0 ? 'Il reste ' . pluriel($reste, 'pièce', 'pièces') . ' à recevoir.' : 'L\'achat est reçu totalement.'));
        rediriger(url('appro', ['id' => $id]));
    }

    // ------------------------------------------------------------------ Interne

    /** Achat désigné par ?id=… dans la boutique en cours, ou page 404. */
    private function appro(): array {
        $appro = Appro::trouver((int) ($_GET['id'] ?? 0));
        if (!$appro) {
            page_introuvable();
        }
        return $appro;
    }

    /** Nombre affiché dans un champ de saisie : « 18,50 », « 12 ». */
    private static function nombreChamp($valeur): string {
        $valeur = (float) $valeur;
        return abs($valeur - round($valeur)) < 0.00005 ? (string) (int) round($valeur) : rtrim(rtrim(number_format($valeur, 4, ',', ''), '0'), ',');
    }

    /** Formulaire de création ($appro null) ou de modification d'un brouillon, prérempli par la saisie refusée s'il y en a une. */
    private function formulaire(?array $appro): void {
        $cle = 'appro-' . ($appro['id'] ?? 'nouveau');
        $saisie = ancienne_saisie();
        oublier_saisie();
        if (($saisie['formulaire'] ?? '') !== $cle) {
            $saisie = null;   // saisie d'un autre formulaire, abandonné en erreur
        }
        $defauts = [
            'date_achat' => $appro['date_achat'] ?? date('Y-m-d'),
            'fournisseur_id' => $appro['fournisseur_id'] ?? (int) ($_GET['fournisseur'] ?? 0),
            'acheteur_id' => $appro['acheteur_id'] ?? '',
            'devise' => $appro['devise'] ?? devise_principale(),
            'taux' => self::nombreChamp($appro['taux'] ?? taux_du_jour()),
            'methode_repartition' => $appro['methode_repartition'] ?? (boutique()['repartition_frais'] ?? 'valeur'),
            'notes' => $appro['notes'] ?? '',
        ];
        $valeurs = [];
        foreach ($defauts as $champ => $defaut) {
            $valeurs[$champ] = (string) (is_scalar($saisie[$champ] ?? null) ? $saisie[$champ] : $defaut);
        }
        $lignes = [];
        $frais = [];
        if ($saisie !== null) {
            foreach ((array) ($saisie['lignes'] ?? []) as $l) {
                if (is_array($l)) {
                    $lignes[] = ['variante_id' => (int) ($l['variante_id'] ?? 0), 'libelle' => (string) ($l['libelle'] ?? ''),
                                 'quantite' => (string) ($l['quantite'] ?? '1'), 'prix' => (string) ($l['prix'] ?? '')];
                }
            }
            foreach ((array) ($saisie['frais'] ?? []) as $f) {
                if (is_array($f)) {
                    $frais[] = ['type' => (string) ($f['type'] ?? ''), 'libelle' => (string) ($f['libelle'] ?? ''), 'montant' => (string) ($f['montant'] ?? '')];
                }
            }
        } elseif ($appro) {
            foreach (Appro::lignes((int) $appro['id']) as $l) {
                $lignes[] = ['variante_id' => (int) $l['variante_id'], 'libelle' => $l['libelle'], 'quantite' => (string) $l['quantite'],
                             'prix' => self::nombreChamp($l['prix_unitaire'])];
            }
            foreach (Appro::frais((int) $appro['id']) as $f) {
                $frais[] = ['type' => $f['type'], 'libelle' => $f['libelle'], 'montant' => self::nombreChamp($f['montant'])];
            }
        }
        // Le fournisseur ou l'agent d'un brouillon peut avoir été archivé depuis : il reste proposé pour cet achat.
        $fournisseurs = Fournisseur::actifs();
        if ($appro && $appro['fournisseur_id'] && !in_array((int) $appro['fournisseur_id'], array_map('intval', array_column($fournisseurs, 'id')), true)) {
            $fournisseurs[] = ['id' => $appro['fournisseur_id'], 'nom' => $appro['fournisseur']];
        }
        $agents = Agent::actifs();
        if ($appro && $appro['acheteur_id'] && !in_array((int) $appro['acheteur_id'], array_map('intval', array_column($agents, 'id')), true)) {
            $agents[] = ['id' => $appro['acheteur_id'], 'nom' => $appro['acheteur'], 'fonction' => ''];
        }
        vue('appros/formulaire', [
            'appro' => $appro, 'cle' => $cle, 'valeurs' => $valeurs, 'lignes' => $lignes, 'frais' => $frais,
            'fournisseurs' => $fournisseurs, 'agents' => $agents, 'pieces' => $appro ? Depot::liste('appro', (int) $appro['id']) : [],
            'couts' => peut('couts.voir'), 'scripts' => ['lignes'],
        ], $appro ? 'Modifier ' . $appro['numero'] : 'Nouvel achat');
    }

    /**
     * Lit le formulaire d'un achat : [$donnees, $lignes, $frais] au format d'Appro::creer. Les lignes laissées vides
     * sont ignorées ; une valeur illisible est transmise nulle, et le modèle la refuse avec un message précis.
     */
    private function saisie(): array {
        $donnees = [
            'date_achat' => (string) ($_POST['date_achat'] ?? ''),
            'fournisseur_id' => (int) ($_POST['fournisseur_id'] ?? 0),
            'acheteur_id' => (int) ($_POST['acheteur_id'] ?? 0),
            'devise' => (string) ($_POST['devise'] ?? ''),
            'taux' => montant_saisi($_POST['taux'] ?? '') ?? 0,
            'methode_repartition' => (string) ($_POST['methode_repartition'] ?? ''),
            'notes' => (string) ($_POST['notes'] ?? ''),
            'statut' => ($_POST['statut'] ?? '') === 'achete' ? 'achete' : 'brouillon',
        ];
        $lignes = [];
        foreach ((array) ($_POST['lignes'] ?? []) as $l) {
            if (!is_array($l)) {
                continue;
            }
            $variante_id = (int) ($l['variante_id'] ?? 0);
            if ($variante_id <= 0 && trim((string) ($l['libelle'] ?? '')) === '' && trim((string) ($l['prix'] ?? '')) === '') {
                continue;   // ligne vide ajoutée d'office par le formulaire
            }
            $lignes[] = ['variante_id' => $variante_id, 'quantite' => entier_saisi($l['quantite'] ?? '', 1) ?? 0, 'prix_unitaire' => montant_saisi($l['prix'] ?? '')];
        }
        $frais = [];
        foreach ((array) ($_POST['frais'] ?? []) as $f) {
            if (!is_array($f) || (trim((string) ($f['montant'] ?? '')) === '' && trim((string) ($f['libelle'] ?? '')) === '')) {
                continue;
            }
            $frais[] = ['type' => (string) ($f['type'] ?? ''), 'libelle' => (string) ($f['libelle'] ?? ''), 'montant' => montant_saisi($f['montant'] ?? '')];
        }
        return [$donnees, $lignes, $frais];
    }

    /** Photos des factures et reçus. L'achat est déjà enregistré : un fichier refusé ne l'annule pas, il est signalé. */
    private function joindrePieces(int $appro_id): void {
        try {
            Depot::enregistrerEnvois('pieces', 'appro', $appro_id);
        } catch (ErreurMetier $e) {
            flash('alerte', 'L\'achat est enregistré, mais une pièce jointe n\'a pas pu l\'être : ' . $e->getMessage());
        }
    }
}

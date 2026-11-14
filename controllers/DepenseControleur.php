<?php
/**
 * Dépenses (autres charges) : liste, fiche, saisie, règlement, annulation, catégories.
 * La charge constatée et son règlement sont deux actes liés ; un règlement ne décaisse qu'une fois.
 */
class DepenseControleur {
    public function liste(): void {
        exiger_permission('depenses.voir');
        $periode = periode_saisie('mois');
        $recherche = recherche_saisie();
        $statut = isset(STATUTS['charge'][$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : null;
        $categorie_id = (int) ($_GET['categorie_id'] ?? 0);
        $filtres = ['categorie_id' => $categorie_id, 'statut' => $statut, 'du' => $periode['du'], 'au' => $periode['au'], 'q' => $recherche];

        if (($_GET['export'] ?? '') === 'csv') {
            $lignes = array_map(fn($d) => [
                date_courte($d['date_depense']), (string) $d['categorie'], $d['beneficiaire'], $d['motif'], (float) $d['montant'], (float) $d['montant_paye'],
                Depense::reste($d), $d['devise'], (float) $d['taux'], libelle_statut('charge', $d['statut']),
            ], Depense::lister($filtres, 10000));
            exporter_csv('depenses', ['Date', 'Catégorie', 'Bénéficiaire', 'Motif', 'Montant', 'Payé', 'Reste à payer', 'Devise', 'Taux', 'Statut'], $lignes);
        }

        $pagination = pagination(Depense::compter($filtres));
        vue('depenses/liste', [
            'depenses' => Depense::lister($filtres, $pagination['par_page'], $pagination['decalage']),
            'totaux' => Depense::totaux($filtres), 'comptes' => Depense::comptesParStatut($filtres),
            'categories' => Depense::categories(), 'categorie_id' => $categorie_id, 'statut' => $statut,
            'periode' => $periode, 'recherche' => $recherche, 'pagination' => $pagination,
        ], 'Dépenses');
    }

    /** Fiche : la charge, ses règlements (mouvements de caisse liés) et ses justificatifs. */
    public function fiche(): void {
        exiger_permission('depenses.voir');
        $depense = Depense::trouver((int) ($_GET['id'] ?? 0));
        if (!$depense) {
            page_introuvable();
        }
        vue('depenses/fiche', [
            'depense' => $depense, 'reste' => Depense::reste($depense),
            'reglements' => Tresorerie::mouvementsDe('depense', (int) $depense['id']),
            'pieces' => Depot::liste('depense', (int) $depense['id']),
            'caisses' => peut('depenses.gerer') ? Tresorerie::caisses() : [],
            'annulation' => $depense['statut'] === 'annulee' ? Depense::annulation((int) $depense['id']) : null,
        ], 'Dépense');
        oublier_saisie();
    }

    /** Saisie d'une dépense, avec l'option de la payer tout de suite depuis une caisse. */
    public function nouvelle(): void {
        exiger_permission('depenses.gerer');
        if (!est_post()) {
            vue('depenses/nouvelle', ['categories' => Depense::categories(), 'caisses' => Tresorerie::caisses()], 'Nouvelle dépense');
            oublier_saisie();
            return;
        }
        csrf_verifier();
        $retour = url('depense-nouvelle');
        $montant = montant_saisi($_POST['montant'] ?? '');
        $taux = montant_saisi($_POST['taux'] ?? '');
        $date = trim((string) ($_POST['date_depense'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date_depense']);
        $erreurs = [];
        if (!$date) {
            $erreurs[] = 'La date de la dépense n\'est pas valide.';
        }
        if ($montant === null || $montant <= 0) {
            $erreurs[] = 'Indiquez un montant supérieur à zéro.';
        }
        if (!devise_valide($_POST['devise'] ?? null)) {
            $erreurs[] = 'Choisissez la devise.';
        }
        if (trim((string) ($_POST['taux'] ?? '')) !== '' && ($taux === null || $taux <= 0)) {
            $erreurs[] = 'Le taux de change n\'est pas valide.';
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            garder_saisie();
            rediriger($retour);
        }
        $caisse_id = (int) ($_POST['caisse_id'] ?? 0);
        $jeton = (string) ($_POST['jeton'] ?? '');
        [$deja, $id] = $this->tenter(fn() => Operation::unique('depense', function () use ($date, $montant, $taux, $caisse_id, $jeton) {
            $id = Depense::creer([
                'date_depense' => $date, 'beneficiaire' => $_POST['beneficiaire'] ?? '', 'categorie_id' => $_POST['categorie_id'] ?? 0,
                'motif' => $_POST['motif'] ?? '', 'montant' => $montant, 'devise' => $_POST['devise'], 'taux' => $taux,
            ]);
            Depot::enregistrerEnvois('justificatif', 'depense', $id);
            if ($caisse_id > 0) {
                // « Payer maintenant » : même envoi, même transaction ; le décaissement porte la date de la dépense.
                Depense::payer($id, $montant, $caisse_id, ['jeton' => $jeton, 'date' => $date, 'taux' => $taux]);
            }
            return $id;
        }), $retour);
        oublier_saisie();
        oublier_brouillon('depense-nouvelle');
        flash($deja ? 'info' : 'succes', $deja ? 'Cette dépense était déjà enregistrée.'
            : ($caisse_id > 0 ? 'Dépense enregistrée et payée.' : 'Dépense enregistrée : elle reste à payer.'));
        rediriger($id ? url('depense', ['id' => (int) $id]) : url('depenses'));
    }

    /** POST depuis la fiche : payer (tout ou partie du reste), annuler (si rien n'est payé), joindre une pièce. */
    public function action(): void {
        exiger_permission('depenses.gerer');
        csrf_verifier();
        $id = (int) ($_POST['id'] ?? 0);
        $depense = Depense::trouver($id);
        if (!$depense) {
            page_introuvable();
        }
        $retour = url('depense', ['id' => $id]);
        switch ((string) ($_POST['action'] ?? '')) {
            case 'payer':
                $montant = montant_saisi($_POST['montant'] ?? '');
                $taux = montant_saisi($_POST['taux'] ?? '');
                $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
                if ($montant === null || $montant <= 0 || !$date) {
                    flash('erreur', !$date ? 'La date du règlement n\'est pas valide.' : 'Indiquez un montant supérieur à zéro.');
                    garder_saisie();
                    rediriger($retour);
                }
                $jeton = (string) ($_POST['jeton'] ?? '');
                [$deja] = $this->tenter(fn() => Operation::unique('depense-paiement', function () use ($id, $montant, $taux, $date, $jeton) {
                    $mouvement = Depense::payer($id, $montant, (int) ($_POST['caisse_id'] ?? 0), ['jeton' => $jeton, 'date' => $date, 'taux' => $taux]);
                    Depot::enregistrerEnvois('justificatif', 'depense', $id);
                    return $mouvement;
                }), $retour);
                flash($deja ? 'info' : 'succes', $deja ? 'Ce règlement était déjà enregistré.' : 'Règlement enregistré.');
                break;

            case 'annuler':
                $this->tenter(fn() => Depense::annuler($id, (string) ($_POST['motif'] ?? '')), $retour);
                flash('succes', 'Dépense annulée.');
                break;

            case 'joindre':
                $nombre = $this->tenter(fn() => Depot::enregistrerEnvois('justificatif', 'depense', $id), $retour);
                flash($nombre ? 'succes' : 'erreur', $nombre ? 'Pièce justificative ajoutée.' : 'Choisissez d\'abord un fichier (photo ou PDF).');
                break;

            default:
                page_introuvable();
        }
        oublier_saisie();
        rediriger($retour);
    }

    /** Catégories de dépenses : ajout, renommage, suppression si inutilisée. */
    public function categories(): void {
        exiger_permission('depenses.gerer');
        if (!est_post()) {
            vue('depenses/categories', ['categories' => Depense::categories()], 'Catégories de dépenses');
            oublier_saisie();
            return;
        }
        csrf_verifier();
        $retour = url('depense-categories');
        $id = (int) ($_POST['id'] ?? 0);
        switch ((string) ($_POST['action'] ?? '')) {
            case 'ajouter':
                $this->tenter(fn() => Depense::enregistrerCategorie((string) ($_POST['nom'] ?? '')), $retour);
                flash('succes', 'Catégorie ajoutée.');
                break;
            case 'renommer':
                $this->tenter(fn() => Depense::enregistrerCategorie((string) ($_POST['nom'] ?? ''), $id), $retour);
                flash('succes', 'Catégorie renommée.');
                break;
            case 'supprimer':
                $this->tenter(fn() => Depense::supprimerCategorie($id), $retour);
                flash('succes', 'Catégorie supprimée.');
                break;
            default:
                page_introuvable();
        }
        oublier_saisie();
        rediriger($retour);
    }

    /**
     * Exécute une écriture ; si une règle de gestion la refuse, revient à $retour avec le message et la saisie
     * (comme index.php, mais vers une page connue : le retour ne dépend pas de l'en-tête Referer).
     */
    private function tenter(callable $f, string $retour) {
        try {
            return $f();
        } catch (ErreurMetier $e) {
            if (bdd()->inTransaction()) {
                bdd()->rollBack();
            }
            garder_saisie();
            flash('erreur', $e->getMessage());
            rediriger($retour);
        }
    }
}

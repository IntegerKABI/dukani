<?php
/**
 * Caisse : vue d'ensemble, journal en lecture seule, apports et retraits du propriétaire, transferts entre caisses,
 * clôture quotidienne. Les encaissements de ventes et les charges ne se saisissent jamais ici : ils naissent dans
 * leurs modules et n'apparaissent dans le journal qu'une fois.
 */
class CaisseControleur {
    /** Une tuile par caisse et compte, totaux par devise, dernière clôture de chacune, derniers mouvements. */
    public function ensemble(): void {
        exiger_permission('caisse.voir');
        $caisses = Caisse::vueEnsemble();
        $mouvements = Caisse::derniersMouvements(12);
        vue('caisse/ensemble', [
            'caisses' => $caisses,
            'caisses_actives' => array_values(array_filter($caisses, fn($c) => (bool) $c['actif'])),
            'totaux' => Caisse::totauxParDevise($caisses),
            'mouvements' => $mouvements,
            'justificatifs' => Caisse::justificatifs($mouvements),
        ], 'Caisse');
        oublier_saisie();
    }

    /** Journal d'une caisse sur une période : chaque mouvement avec son opération d'origine et le solde progressif. Export CSV. */
    public function journal(): void {
        exiger_permission('caisse.voir');
        $caisses = Tresorerie::caisses(false);
        if (!$caisses) {
            flash('info', 'Aucune caisse n\'existe encore : créez-en une dans les paramètres.');
            rediriger(url('caisse'));
        }
        $caisse = isset($_GET['caisse_id']) ? Tresorerie::trouver((int) $_GET['caisse_id']) : $caisses[0];
        if (!$caisse) {
            page_introuvable();
        }
        $periode = periode_saisie('mois');
        $nature = isset(Tresorerie::NATURES[$_GET['nature'] ?? '']) ? (string) $_GET['nature'] : null;
        $sens = in_array($_GET['sens'] ?? '', ['entree', 'sortie'], true) ? (string) $_GET['sens'] : null;
        $journal = Caisse::journal((int) $caisse['id'], $periode['du'], $periode['au'], $nature, $sens);

        if (($_GET['export'] ?? '') === 'csv') {
            $lignes = (function () use ($journal, $caisse) {
                foreach ($journal['lignes'] as $m) {
                    yield [
                        date('d/m/Y H:i', strtotime($m['date_operation'])), Tresorerie::NATURES[$m['nature']] ?? $m['nature'], $m['motif'],
                        Caisse::lienOrigine($m)['libelle'] ?? '', $m['sens'] === 'entree' ? (float) $m['montant'] : '',
                        $m['sens'] === 'sortie' ? (float) $m['montant'] : '', (float) $m['solde'], $caisse['devise'], (string) $m['auteur'],
                    ];
                }
            })();
            exporter_csv('journal_' . $caisse['nom'], ['Date', 'Nature', 'Motif', 'Opération liée', 'Entrée', 'Sortie', 'Solde', 'Devise', 'Auteur'], $lignes);
        }

        // Le journal est chronologique : la dernière page (la plus récente) s'ouvre d'abord.
        $par_page = 100;
        if (!isset($_GET['p'])) {
            $_GET['p'] = max(1, (int) ceil(count($journal['lignes']) / $par_page));
        }
        $pagination = pagination(count($journal['lignes']), $par_page);
        $lignes = array_slice($journal['lignes'], $pagination['decalage'], $par_page);
        vue('caisse/journal', [
            'caisses' => $caisses, 'caisse' => $caisse, 'periode' => $periode, 'nature' => $nature, 'sens' => $sens,
            'journal' => $journal, 'lignes' => $lignes, 'pagination' => $pagination,
            'justificatifs' => Caisse::justificatifs($lignes),
            'cloture' => Tresorerie::derniereCloture((int) $caisse['id']),
        ], 'Journal de caisse');
    }

    /** POST : apport ou retrait du propriétaire (apports.gerer), transfert entre deux caisses (caisse.gerer). */
    public function operation(): void {
        $type = (string) ($_POST['type'] ?? '');
        exiger_permission($type === 'transfert' ? 'caisse.gerer' : 'apports.gerer');
        csrf_verifier();
        if ($type !== 'transfert' && !isset(Caisse::OPERATIONS[$type])) {
            page_introuvable();
        }
        $retour = url('caisse');
        $montant = montant_saisi($_POST['montant'] ?? '');
        $motif = texte_saisi($_POST['motif'] ?? '', 255);
        $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
        $erreurs = [];
        if ($montant === null || $montant <= 0) {
            $erreurs[] = 'Indiquez un montant supérieur à zéro.';
        }
        if (mb_strlen($motif) < 3) {
            $erreurs[] = 'Indiquez le motif de l\'opération.';
        }
        if (!$date) {
            $erreurs[] = 'La date n\'est pas valide.';
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            garder_saisie();
            rediriger($retour);
        }
        $jeton = (string) ($_POST['jeton'] ?? '');

        if ($type === 'transfert') {
            $taux = montant_saisi($_POST['taux'] ?? '') ?? 0.0;
            [$deja] = $this->tenter(fn() => Operation::unique('caisse-transfert', function () use ($montant, $motif, $date, $taux, $jeton) {
                $t = Caisse::transferer((int) ($_POST['source_id'] ?? 0), (int) ($_POST['destination_id'] ?? 0), $montant, $motif,
                                        ['taux' => $taux, 'date' => $date, 'jeton' => $jeton]);
                if ($t === null) {
                    return null;
                }
                Depot::enregistrerEnvois('justificatif', 'caisse', $t['sortie']);
                return $t['sortie'];
            }), $retour);
            oublier_saisie();
            flash($deja ? 'info' : 'succes', $deja ? 'Ce transfert était déjà enregistré.' : 'Transfert enregistré : une sortie et une entrée au journal.');
            rediriger($retour);
        }

        [$deja] = $this->tenter(fn() => Operation::unique('caisse-' . $type, function () use ($type, $montant, $motif, $date, $jeton) {
            $id = Caisse::operation($type, (int) ($_POST['caisse_id'] ?? 0), $montant, $motif, ['date' => $date, 'jeton' => $jeton]);
            if ($id !== null) {
                Depot::enregistrerEnvois('justificatif', 'caisse', $id);
            }
            return $id;
        }), $retour);
        oublier_saisie();
        flash($deja ? 'info' : 'succes', $deja ? 'Cette opération était déjà enregistrée.'
            : ($type === 'apport' ? 'Apport du propriétaire enregistré.' : 'Retrait du propriétaire enregistré.'));
        rediriger($retour);
    }

    /** Clôture quotidienne d'une caisse : solde théorique, montant compté, écart, justification. */
    public function cloture(): void {
        exiger_permission('caisse.cloturer');
        if (est_post()) {
            csrf_verifier();
            $caisse_id = (int) ($_POST['caisse_id'] ?? 0);
            $date = date_saisie($_POST['date'] ?? '') ?? date('Y-m-d');
            $retour = url('caisse-cloture', ['caisse_id' => $caisse_id, 'date' => $date]);
            $compte = montant_saisi($_POST['montant_compte'] ?? '');
            if ($compte === null) {
                flash('erreur', 'Indiquez le montant compté dans la caisse (0 si elle est vide).');
                garder_saisie();
                rediriger($retour);
            }
            [$deja, $cloture_id] = $this->tenter(fn() => Operation::unique('caisse-cloture',
                fn() => Caisse::cloturer($caisse_id, $date, $compte, (string) ($_POST['justification'] ?? ''))), $retour);
            oublier_saisie();
            flash($deja ? 'info' : 'succes', $deja ? 'Cette clôture était déjà enregistrée.'
                : 'Journée du ' . date_courte($date) . ' clôturée : plus aucun mouvement ne peut être enregistré à cette date pour cette caisse.');
            rediriger(url('caisse-clotures', ['caisse_id' => $caisse_id]));
        }

        $caisses = Tresorerie::caisses();
        if (!$caisses) {
            flash('info', 'Aucune caisse active à clôturer.');
            rediriger(url('caisse'));
        }
        $caisse = isset($_GET['caisse_id']) ? Tresorerie::trouver((int) $_GET['caisse_id']) : $caisses[0];
        if (!$caisse || !$caisse['actif']) {
            page_introuvable();
        }
        $date = date_saisie($_GET['date'] ?? '') ?? date('Y-m-d');
        if ($date > date('Y-m-d')) {
            $date = date('Y-m-d');
        }
        $derniere = Tresorerie::derniereCloture((int) $caisse['id']);
        vue('caisse/cloture', [
            'caisses' => $caisses, 'caisse' => $caisse, 'date' => $date, 'derniere' => $derniere,
            'deja_cloturee' => $derniere !== null && $date <= $derniere['date_cloture'],
            'recap' => Caisse::recapitulatif((int) $caisse['id'], $date),
        ], 'Clôture de caisse');
        oublier_saisie();
    }

    /** Historique des clôtures, toutes caisses ou une seule. */
    public function clotures(): void {
        exiger_permission('caisse.voir');
        $caisses = Tresorerie::caisses(false);
        $caisse = isset($_GET['caisse_id']) && $_GET['caisse_id'] !== '' ? Tresorerie::trouver((int) $_GET['caisse_id']) : null;
        $caisse_id = $caisse ? (int) $caisse['id'] : null;
        $pagination = pagination(Caisse::compterClotures($caisse_id));
        vue('caisse/clotures', [
            'caisses' => $caisses, 'caisse' => $caisse, 'pagination' => $pagination,
            'clotures' => Caisse::clotures($caisse_id, $pagination['par_page'], $pagination['decalage']),
        ], 'Clôtures de caisse');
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

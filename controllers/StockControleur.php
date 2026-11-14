<?php
/** Stock : état par variante, fiche d'une variante, journal des mouvements, pertes et ajustements, inventaires. */
class StockControleur {
    const PAR_PAGE = 50;
    /** Lignes d'inventaire par page : reste sous la limite PHP du nombre de champs d'un formulaire (max_input_vars). */
    const LIGNES_INVENTAIRE = 100;

    /** Natures proposées à l'écran « Perte ou ajustement » → [type du mouvement, sens de l'écart]. */
    const NATURES = [
        'perte' => ['perte', -1, 'Perte (vol, article introuvable)'],
        'dommage' => ['dommage', -1, 'Article endommagé, invendable'],
        'retrait' => ['ajustement', -1, 'Ajustement : retirer du stock'],
        'ajout' => ['ajustement', 1, 'Ajustement : ajouter au stock'],
    ];

    public function etat(): void {
        exiger_permission('stock.voir');
        $recherche = recherche_saisie();
        $niveau = isset(StockEtat::NIVEAUX[$_GET['niveau'] ?? '']) ? (string) $_GET['niveau'] : null;
        $categorie_id = (int) ($_GET['categorie'] ?? 0) ?: null;
        $filtres = ['q' => $recherche, 'niveau' => $niveau, 'categorie_id' => $categorie_id];
        $couts = peut('couts.voir');

        if (($_GET['export'] ?? '') === 'csv') {
            $entetes = ['Référence', 'Article', 'Catégorie', 'Code-barres', 'Stock physique', 'Réservé', 'Disponible', 'Seuil d\'alerte', 'Niveau',
                        'Prix de vente (' . devise_principale() . ')'];
            if ($couts) {
                array_push($entetes, 'Coût de revient (' . devise_principale() . ')', 'Valeur du stock (' . devise_principale() . ')');
            }
            $niveaux = ['rupture' => 'Rupture', 'faible' => 'Stock faible', 'normal' => 'Normal'];
            $lignes = [];
            foreach (StockEtat::etat($filtres, 0) as $v) {
                $ligne = [$v['reference'], $v['libelle'], (string) $v['categorie'], (string) $v['code_barres'], (int) $v['stock_physique'], (int) $v['stock_reserve'],
                          $v['disponible'], (int) $v['seuil_alerte'], $niveaux[$v['niveau']], (float) $v['prix_vente']];
                if ($couts) {
                    array_push($ligne, (float) $v['cout_revient'], (float) $v['valeur']);
                }
                $lignes[] = $ligne;
            }
            exporter_csv('stock', $entetes, $lignes);
        }

        $pagination = pagination(StockEtat::compter($filtres), self::PAR_PAGE);
        vue('stock/etat', [
            'variantes' => StockEtat::etat($filtres, $pagination['par_page'], $pagination['decalage']),
            'comptes' => StockEtat::comptes($filtres), 'totaux' => StockEtat::valeur($filtres), 'categories' => StockEtat::categories(),
            'recherche' => $recherche, 'niveau' => $niveau, 'categorie_id' => $categorie_id, 'pagination' => $pagination, 'couts' => $couts,
        ], 'Stock');
    }

    /** Fiche d'une variante : ses trois stocks et tous ses mouvements. */
    public function variante(): void {
        exiger_permission('stock.voir');
        $variante = Stock::variante((int) ($_GET['id'] ?? 0));
        if (!$variante) {
            page_introuvable();
        }
        $filtres = ['variante_id' => (int) $variante['id']];
        $pagination = pagination(StockEtat::compterMouvements($filtres), self::PAR_PAGE);
        vue('stock/variante', [
            'variante' => $variante, 'mouvements' => StockEtat::mouvements($filtres, $pagination['par_page'], $pagination['decalage']),
            'pagination' => $pagination, 'couts' => peut('couts.voir'),
        ], designation_variante($variante));
    }

    /** Journal de tous les mouvements de stock, filtrable par type et par période, exportable. */
    public function mouvements(): void {
        exiger_permission('stock.voir');
        $recherche = recherche_saisie();
        $type = isset(Stock::TYPES[$_GET['type'] ?? '']) ? (string) $_GET['type'] : null;
        // Sans période choisie, tout le journal (les plus récents d'abord).
        $periode = isset(PERIODES[$_GET['periode'] ?? '']) || (date_saisie($_GET['du'] ?? '') && date_saisie($_GET['au'] ?? '')) ? periode_saisie() : null;
        $filtres = ['q' => $recherche, 'type' => $type, 'du' => $periode['du'] ?? null, 'au' => $periode['au'] ?? null];
        $couts = peut('couts.voir');

        if (($_GET['export'] ?? '') === 'csv') {
            $entetes = ['Date', 'Référence', 'Article', 'Type', 'Quantité', 'Effet sur le réservé', 'Stock physique après', 'Réservé après', 'Motif', 'Opération liée', 'Auteur'];
            if ($couts) {
                $entetes[] = 'Coût unitaire (' . devise_principale() . ')';
            }
            $lignes = [];
            foreach (StockEtat::mouvements($filtres, 0) as $m) {
                $ligne = [date('d/m/Y H:i', strtotime($m['cree_le'])), $m['reference'], $m['libelle'], Stock::TYPES[$m['type']] ?? $m['type'], (int) $m['quantite'],
                          (int) $m['effet_reserve'], (int) $m['physique_apres'], (int) $m['reserve_apres'], $m['motif'], $m['operation']['libelle'], (string) $m['auteur']];
                if ($couts) {
                    $ligne[] = $m['cout_unitaire'] === null ? '' : (float) $m['cout_unitaire'];
                }
                $lignes[] = $ligne;
            }
            exporter_csv('mouvements_stock', $entetes, $lignes);
        }

        $pagination = pagination(StockEtat::compterMouvements($filtres), self::PAR_PAGE);
        vue('stock/mouvements', [
            'mouvements' => StockEtat::mouvements($filtres, $pagination['par_page'], $pagination['decalage']),
            'recherche' => $recherche, 'type' => $type, 'periode' => $periode, 'pagination' => $pagination, 'couts' => $couts,
        ], 'Mouvements de stock');
    }

    /** Perte, dommage ou ajustement d'une variante : motif obligatoire, réservé à stock.ajuster, journalisé. */
    public function ajuster(): void {
        exiger_permission('stock.ajuster');
        if (!est_post()) {
            $saisie = ancienne_saisie() ?? [];
            oublier_saisie();
            if (($saisie['formulaire'] ?? '') !== 'stock-ajuster') {
                $saisie = [];
            }
            $variante = Stock::variante((int) ($saisie['variante_id'] ?? ($_GET['id'] ?? 0)));
            vue('stock/ajuster', ['variante' => $variante, 'saisie' => $saisie, 'natures' => self::NATURES, 'scripts' => ['lignes']], 'Perte ou ajustement');
            return;
        }
        csrf_verifier();
        $variante = Stock::variante((int) ($_POST['variante_id'] ?? 0));
        $nature = self::NATURES[$_POST['nature'] ?? ''] ?? null;
        $quantite = entier_saisi($_POST['quantite'] ?? '', 1);
        $motif = texte_saisi($_POST['motif'] ?? '', 200);
        $erreurs = [];
        if (!$variante) {
            $erreurs[] = 'Choisissez l\'article dans la liste proposée.';
        }
        if (!$nature) {
            $erreurs[] = 'Choisissez la nature de la correction.';
        }
        if ($quantite === null) {
            $erreurs[] = 'Indiquez la quantité (un nombre entier d\'au moins 1).';
        }
        if ($motif === '') {
            $erreurs[] = 'Un motif est obligatoire pour corriger le stock.';
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            garder_saisie();
            rediriger(url('stock-ajuster', $variante ? ['id' => $variante['id']] : []));
        }
        [$type, $sens] = $nature;
        $ecart = $sens * $quantite;
        $jeton = (string) ($_POST['jeton'] ?? '');
        [$deja] = Operation::unique('stock-ajustement', function () use ($variante, $type, $ecart, $motif, $jeton) {
            Stock::ajuster((int) $variante['id'], $ecart, $type, ['cle' => 'ajustement:' . $jeton, 'origine' => 'manuel', 'motif' => $motif]);
            Journal::noter('stock.ajuster', 'variante', (int) $variante['id'], [
                'article' => designation_variante($variante), 'type' => $type, 'ecart' => $ecart, 'motif' => $motif,
                'stock_avant' => (int) $variante['stock_physique'], 'stock_apres' => (int) $variante['stock_physique'] + $ecart,
            ]);
            return (int) $variante['id'];
        });
        oublier_saisie();
        flash($deja ? 'info' : 'succes', $deja ? 'Cette correction était déjà enregistrée.'
            : 'Stock de « ' . designation_variante($variante) . ' » corrigé : ' . ($ecart > 0 ? '+' : '−') . abs($ecart) . ' (' . mb_strtolower(Stock::TYPES[$type]) . ').');
        rediriger(url('stock-variante', ['id' => $variante['id']]));
    }

    public function inventaires(): void {
        exiger_permission('stock.voir');
        $statut = isset(STATUTS['inventaire'][$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : null;
        $comptes = Inventaire::comptes();
        $pagination = pagination($statut === null ? array_sum($comptes) : ($comptes[$statut] ?? 0));
        vue('stock/inventaires', [
            'inventaires' => Inventaire::lister($statut, $pagination['par_page'], $pagination['decalage']),
            'comptes' => $comptes, 'statut' => $statut, 'pagination' => $pagination, 'categories' => StockEtat::categories(), 'couts' => peut('couts.voir'),
        ], 'Inventaires');
    }

    /** Un inventaire : saisie des quantités comptées, écarts, validation. POST : creer, saisir, valider, annuler. */
    public function inventaire(): void {
        exiger_permission('stock.voir');
        if (est_post()) {
            $this->actionInventaire();
            return;
        }
        $inventaire = Inventaire::trouver((int) ($_GET['id'] ?? 0));
        if (!$inventaire) {
            page_introuvable();
        }
        $id = (int) $inventaire['id'];
        $recherche = recherche_saisie();
        $vue = isset(Inventaire::VUES[$_GET['vue'] ?? '']) ? (string) $_GET['vue'] : null;
        $filtres = ['q' => $recherche, 'vue' => $vue];
        $pagination = pagination(Inventaire::compterLignes($id, $filtres), self::LIGNES_INVENTAIRE);
        $saisie = ancienne_saisie() ?? [];
        oublier_saisie();
        vue('stock/inventaire', [
            'inventaire' => $inventaire, 'lignes' => Inventaire::lignes($id, $filtres, $pagination['par_page'], $pagination['decalage']),
            'comptes_vues' => ['a_compter' => $inventaire['lignes'] - $inventaire['comptees'], 'comptees' => $inventaire['comptees'], 'ecarts' => $inventaire['ecarts']],
            'recherche' => $recherche, 'vue' => $vue, 'pagination' => $pagination, 'couts' => peut('couts.voir'),
            'saisie' => ($saisie['formulaire'] ?? '') === 'inventaire-' . $id ? $saisie : [],
        ], 'Inventaire ' . $inventaire['numero']);
    }

    // ------------------------------------------------------------------ Interne

    private function actionInventaire(): void {
        csrf_verifier();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'creer') {
            exiger_permission('stock.inventorier');
            $date = trim((string) ($_POST['date_inventaire'] ?? '')) === '' ? date('Y-m-d') : (string) $_POST['date_inventaire'];
            [$deja, $id] = Operation::unique('inventaire', fn() => Inventaire::creer((int) ($_POST['categorie_id'] ?? 0) ?: null, $date));
            flash($deja ? 'info' : 'succes', $deja ? 'Cet inventaire était déjà ouvert.' : 'Inventaire ouvert. Comptez les articles puis saisissez les quantités : vous pouvez enregistrer en plusieurs fois.');
            rediriger($id ? url('inventaire', ['id' => $id]) : url('inventaires'));
        }

        $id = (int) ($_POST['id'] ?? 0);
        $inventaire = Inventaire::trouver($id);
        if (!$inventaire) {
            page_introuvable();
        }
        $fiche = url('inventaire', ['id' => $id]);
        switch ($action) {
            case 'saisir':
                exiger_permission('stock.inventorier');
                // Retour à la même page de la liste (pagination, vue, recherche) pour continuer le comptage.
                $retour = retour_sur((string) ($_POST['retour'] ?? ''), $fiche);
                $comptes = [];
                foreach ((array) ($_POST['comptes'] ?? []) as $ligne_id => $valeur) {
                    $valeur = trim((string) (is_scalar($valeur) ? $valeur : ''));
                    if ($valeur !== '' && entier_saisi($valeur) === null) {
                        flash('erreur', 'Une quantité comptée doit être un nombre entier, zéro ou plus.');
                        garder_saisie();
                        rediriger($retour);
                    }
                    $comptes[(int) $ligne_id] = $valeur === '' ? null : entier_saisi($valeur);
                }
                $n = Inventaire::saisir($id, $comptes);
                $i = Inventaire::trouver($id);
                flash('succes', ($n ? pluriel($n, 'quantité enregistrée', 'quantités enregistrées') : 'Aucun changement') . '. '
                    . nombre($i['comptees']) . ' sur ' . pluriel($i['lignes'], 'ligne comptée', 'lignes comptées') . '.');
                oublier_saisie();
                rediriger($retour);
                // rediriger() termine la requête.

            case 'valider':
                exiger_permission('stock.ajuster');
                [$deja, $ajustees] = Operation::unique('inventaire-validation', fn() => Inventaire::valider($id, (string) ($_POST['motif'] ?? '')));
                flash($deja ? 'info' : 'succes', $deja ? 'Cet inventaire était déjà validé.'
                    : 'Inventaire ' . $inventaire['numero'] . ' validé : ' . ((int) $ajustees ? pluriel((int) $ajustees, 'article corrigé', 'articles corrigés') . ' dans le stock.' : 'aucun écart, le stock est inchangé.'));
                break;

            case 'annuler':
                exiger_permission('stock.inventorier', 'stock.ajuster');
                Inventaire::annuler($id);
                flash('succes', 'Inventaire ' . $inventaire['numero'] . ' annulé : le stock n\'a pas été modifié.');
                break;

            default:
                flash('erreur', 'Action inconnue.');
        }
        oublier_saisie();
        rediriger($fiche);
    }
}

<?php
/**
 * Rapports : synthèse des huit indicateurs sur une période, rapports détaillés, exports CSV et synthèse PDF.
 * Lecture seule. Tout exige rapports.voir ; les coûts, marges et le résultat exigent en plus couts.voir.
 */
class RapportControleur {
    /** ?page=rapports[&periode=… | &du=…&au=…][&export=pdf] */
    public function synthese(): void {
        exiger_permission('rapports.voir');
        $periode = periode_saisie();
        $couts = peut('couts.voir');
        $donnees = Rapport::synthese($periode['du'], $periode['au'], $couts);
        if (($_GET['export'] ?? '') === 'pdf') {
            envoyer_pdf(Synthese::pdf($periode, $couts, $donnees), 'synthese_' . $periode['du'] . '_' . $periode['au']);
        }
        vue('rapports/index', ['periode' => $periode, 'params_periode' => self::paramsPeriode($periode), 'couts' => $couts, 's' => $donnees], 'Rapports');
    }

    /** ?page=rapport&type=ventes|encaissements|marge|resultat|tresorerie|creances|stocks|livreurs[&export=csv[&tableau=cle]] */
    public function detail(): void {
        exiger_permission('rapports.voir');
        $type = (string) ($_GET['type'] ?? '');
        if (!isset(Rapport::TYPES[$type])) {
            page_introuvable();
        }
        $couts = peut('couts.voir');
        if (in_array($type, Rapport::TYPES_COUTS, true) && !$couts) {
            refuser_acces();
        }
        $periode = periode_saisie();
        $tableaux = Rapport::detail($type, $periode['du'], $periode['au'], $couts);

        if (($_GET['export'] ?? '') === 'csv') {
            // Un fichier par tableau : le premier par défaut, ou celui désigné par &tableau=.
            $cle = (string) ($_GET['tableau'] ?? '');
            $tableau = $tableaux[0];
            foreach ($tableaux as $t) {
                if ($t['cle'] === $cle) {
                    $tableau = $t;
                }
            }
            [$entetes, $lignes] = Rapport::csv($tableau);
            $nom = 'rapport_' . $type . ($tableau['cle'] !== $type ? '_' . $tableau['cle'] : '')
                 . (in_array($type, Rapport::TYPES_INSTANTANES, true) ? '' : '_' . $periode['du'] . '_' . $periode['au']);
            exporter_csv($nom, $entetes, $lignes);
        }

        vue('rapports/detail', [
            'type' => $type, 'periode' => $periode, 'params_periode' => self::paramsPeriode($periode), 'couts' => $couts, 'tableaux' => $tableaux,
            'resume' => self::resume($type, $periode, $couts),
        ], Rapport::TYPES[$type]);
    }

    /** Paramètres GET qui reconduisent la période d'une page à l'autre : un raccourci, ou des dates libres. */
    private static function paramsPeriode(array $periode): array {
        return $periode['cle'] === 'libre' ? ['du' => $periode['du'], 'au' => $periode['au']] : ['periode' => $periode['cle']];
    }

    /**
     * Chiffres clés affichés en tête d'un rapport détaillé : [['libelle', 'valeur', 'aide', 'ton' (facultatif)], …].
     * Mêmes fonctions que la synthèse : les totaux d'en-tête, ceux du pied des tableaux et ceux du CSV concordent.
     */
    private static function resume(string $type, array $periode, bool $couts): array {
        [$du, $au, $p] = [$periode['du'], $periode['au'], devise_principale()];
        $def = Rapport::DEFINITIONS;
        switch ($type) {
            case 'ventes':
                $v = Rapport::ventes($du, $au);
                return [
                    ['Montant vendu', argent($v['montant'], $p), $def['ventes'], 'accent'],
                    ['Nombre de ventes', nombre($v['nombre']), 'Ventes confirmées ou clôturées dans la période.'],
                    ['Panier moyen', argent($v['panier_moyen'], $p), $def['panier']],
                    ['Retours déduits', argent($v['retours'], $p), 'Valeur des articles retournés et contrôlés sur ces ventes, déjà retranchée du montant vendu.'],
                ];
            case 'encaissements':
                $e = Rapport::encaissements($du, $au);
                return [
                    ['Encaissé net', argent($e['net'], $p), $def['encaissements'], 'accent'],
                    ['Encaissements', argent($e['encaisse'], $p), 'Paiements reçus des clients dans la période.'],
                    ['Remboursements', argent($e['rembourse'], $p), 'Sommes rendues aux clients dans la période.'],
                    ['Reçu par un livreur', argent($e['par_recepteur']['livreur'], $p), 'Cet argent n\'entre en caisse qu\'au reversement du livreur.'],
                ];
            case 'marge':
                $m = Rapport::marge($du, $au);
                return [
                    ['Marge commerciale', argent($m['marge'], $p), $def['marge'], 'accent'],
                    ['Chiffre net des articles sortis', argent($m['ca'], $p), 'Prix de vente des articles sortis du stock, remise et retours déduits.'],
                    ['Coût des articles vendus', argent($m['cout'], $p), $def['cout']],
                    ['Pertes sur retours endommagés', argent($m['pertes_retours']['cout'], $p) . ' · ' . pluriel($m['pertes_retours']['quantite'], 'pièce', 'pièces'),
                     $def['pertes_retours']],
                    ['Taux de marge', $m['taux'] === null ? '—' : nombre($m['taux'], 1) . ' %', 'Marge divisée par le chiffre net.'],
                    ['Frais de livraison', argent($m['frais_livraison'], $p), 'Facturés sur ces ventes : ni dans le chiffre ni dans la marge.'],
                ];
            case 'resultat':
                $r = Rapport::resultat($du, $au);
                return [
                    ['Résultat de gestion estimé', argent($r['resultat'], $p), $def['resultat'], $r['resultat'] < 0 ? 'danger' : 'accent'],
                    ['Marge commerciale', argent($r['marge']['marge'], $p), $def['marge']],
                    ['Dépenses', argent($r['depenses'], $p), 'Dépenses non annulées datées dans la période, payées ou non.'],
                    ['Rémunérations', argent($r['remunerations'], $p), 'Total dû des rémunérations dont la période se termine dans l\'intervalle. Les avances n\'y sont pas ajoutées : elles en font déjà partie.'],
                ];
            case 'tresorerie':
                $t = Rapport::tresorerie($du, $au);
                $tuiles = [];
                foreach ($t['par_devise'] as $devise => $solde) {
                    $tuiles[] = ['Total des caisses en ' . $devise, argent($solde, $devise), $def['tresorerie']];
                }
                $tuiles[] = ['Total réuni au taux du jour', argent($t['total_jour'], $p), $def['tresorerie_total'] . ' Taux du jour : ' . nombre($t['taux_jour']) . ' FC pour 1 $.'];
                $tuiles[] = ['Entrées de la période', argent($t['mouvements']['entrees'], $p), 'Hors apports du propriétaire, transferts et soldes initiaux.'];
                $tuiles[] = ['Sorties de la période', argent($t['mouvements']['sorties'], $p), 'Hors retraits du propriétaire et transferts.'];
                $tuiles[] = ['Apports du propriétaire', argent($t['mouvements']['apports'], $p), 'Argent apporté par le propriétaire : ni une vente ni un produit.'];
                $tuiles[] = ['Retraits du propriétaire', argent($t['mouvements']['retraits'], $p), 'Argent repris par le propriétaire : ni une dépense ni une charge.'];
                return $tuiles;
            case 'creances':
                $c = Rapport::creances();
                return [
                    ['Clients : restes à payer', Rapport::texteDevises($c['clients']['par_devise']), $def['creances_clients']],
                    ['Fournisseurs : restes dus', Rapport::texteDevises($c['fournisseurs']['par_devise']), $def['dettes_fournisseurs']],
                    ['Rémunérations à payer', Rapport::texteDevises($c['remunerations']['par_devise']), $def['remunerations_dues']],
                    ['Argent chez les livreurs', Rapport::texteDevises($c['livreurs']['par_devise']), $def['livreurs']],
                ];
            case 'stocks':
                $s = Rapport::stocks($du, $au, $couts);
                $tuiles = [
                    ['Stocks faibles', nombre($s['faibles']), $def['stocks_faibles'], $s['faibles'] ? 'alerte' : null],
                    ['Ruptures', nombre($s['ruptures']), 'Variantes non archivées sans aucune pièce disponible.', $s['ruptures'] ? 'danger' : null],
                    ['Livraisons en attente', nombre(count($s['livraisons'])), $def['livraisons_attente']],
                    ['Réceptions attendues', nombre(count($s['appros'])), $def['receptions_attendues']],
                ];
                if ($s['valeur'] !== null) {
                    $tuiles[] = ['Valeur du stock', argent($s['valeur']['valeur'], $p), $def['valeur_stock']];
                }
                return $tuiles;
            case 'livreurs':
                $l = Rapport::livreurs($du, $au);
                return [
                    ['Reste à reverser à ce jour', Rapport::texteDevises($l['reste_par_devise']), $def['livreurs'], 'accent'],
                    ['Encaissé par les livreurs', Rapport::texteDevises($l['encaisse_par_devise']), 'Paiements reçus des clients par les livreurs dans la période.'],
                    ['Reversé à la caisse', Rapport::texteDevises($l['reverse_par_devise']), 'Reversements enregistrés dans la période.'],
                    ['Livrées / en échec', nombre($l['livrees']) . ' / ' . nombre($l['echecs']), 'Livraisons remises et tentatives échouées dans la période.'],
                ];
        }
        return [];
    }
}

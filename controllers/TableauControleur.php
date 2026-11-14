<?php
/** Tableau de bord : la journée et le mois en un coup d'œil, chaque bloc selon les permissions de la personne. */
class TableauControleur {
    public function index(): void {
        exiger_permission('tableau.voir');
        vue('tableau/index', self::donnees(), 'Tableau de bord');
    }

    /**
     * Données du tableau de bord. Un bloc que la personne n'a pas le droit de voir n'est PAS chargé (sa clé reste null) :
     * la vue ne peut donc pas le montrer par erreur, quoi qu'elle teste avec peut().
     *   ventes.voir            ventes et encaissements du jour et du mois, graphique des 14 derniers jours, restes à payer
     *   rapports.voir + couts.voir   marge du mois
     *   caisse.voir            soldes des caisses actives
     *   livraisons.voir        livraisons en attente, argent à reverser
     *   appros.voir, stock.voir, ventes.annuler, stock.ajuster   compteurs « à faire » correspondants
     */
    public static function donnees(): array {
        $aujourdhui = date('Y-m-d');
        $debut_mois = date('Y-m-01');
        $d = [
            'devise' => devise_principale(), 'aujourdhui' => $aujourdhui, 'demarrage' => Rapport::demarrage(),
            'ventes_jour' => null, 'ventes_mois' => null, 'encaisse_jour' => null, 'encaisse_mois' => null, 'graphique' => null,
            'restes_clients' => null, 'marge_mois' => null, 'caisses' => null, 'a_reverser' => null,
        ];
        if (peut('ventes.voir')) {
            $d['ventes_jour'] = Rapport::ventes($aujourdhui, $aujourdhui);
            $d['ventes_mois'] = Rapport::ventes($debut_mois, $aujourdhui);
            $d['encaisse_jour'] = Rapport::encaissements($aujourdhui, $aujourdhui);
            $d['encaisse_mois'] = Rapport::encaissements($debut_mois, $aujourdhui);
            $d['graphique'] = Rapport::ventesParJour(date('Y-m-d', strtotime('-13 days')), $aujourdhui);
            $d['restes_clients'] = Rapport::restesClients();
        }
        // La marge révèle les coûts de revient : il faut les deux permissions (l'administrateur les a).
        if (peut('rapports.voir') && peut('couts.voir')) {
            $d['marge_mois'] = Rapport::marge($debut_mois, $aujourdhui);
        }
        if (peut('caisse.voir')) {
            $d['caisses'] = Tresorerie::caisses(true);
        }
        if (peut('livraisons.voir')) {
            $d['a_reverser'] = Rapport::resteAReverser();
        }
        $compteurs = [];
        foreach (self::A_FAIRE as $cle => [$permission]) {
            if (peut($permission)) {
                $compteurs[] = $cle;
            }
        }
        $d['a_faire'] = Rapport::aFaire($compteurs);
        return $d;
    }

    /** Compteurs « à faire » : clé => [permission exigée, page de la liste, icône, singulier, pluriel, paramètres de la liste (facultatif)]. */
    const A_FAIRE = [
        'commandes_en_attente' => ['ventes.voir', 'ventes', 'ventes', 'commande à confirmer', 'commandes à confirmer', ['statut' => 'en_attente']],
        'a_remettre' => ['ventes.voir', 'ventes', 'articles', 'vente à remettre au client', 'ventes à remettre aux clients', ['statut' => 'confirmee']],
        'livraisons_en_attente' => ['livraisons.voir', 'livraisons', 'camion', 'livraison en attente', 'livraisons en attente'],
        'receptions_attendues' => ['appros.voir', 'appros', 'appros', 'réception attendue', 'réceptions attendues'],
        'stocks_faibles' => ['stock.voir', 'stock', 'alerte', 'article au stock faible', 'articles au stock faible'],
        'retours_a_controler' => ['ventes.annuler', 'retours', 'retour', 'retour à contrôler', 'retours à contrôler'],
        'inventaires_a_valider' => ['stock.ajuster', 'inventaires', 'stock', 'inventaire à valider', 'inventaires à valider'],
    ];

    /** Raccourcis d'action : [permission, page, libellé, icône]. Les deux premiers accordés vont en tête de page. */
    const RACCOURCIS = [
        ['ventes.creer', 'vente-nouvelle', 'Nouvelle vente', 'plus'],
        ['appros.gerer', 'appro-nouveau', 'Nouvel achat', 'appros'],
        ['articles.gerer', 'article-nouveau', 'Nouvel article', 'articles'],
        ['depenses.gerer', 'depense-nouvelle', 'Nouvelle dépense', 'depenses'],
        ['stock.inventorier', 'inventaires', 'Inventaire', 'stock'],
        ['caisse.cloturer', 'caisse-cloture', 'Clôturer la caisse', 'cadenas'],
        ['rapports.voir', 'rapports', 'Rapports', 'rapports'],
    ];
}

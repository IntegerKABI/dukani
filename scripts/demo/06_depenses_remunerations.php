<?php
// Démonstration — charges : dépenses (payées, une partiellement, une à payer, une réglée depuis une caisse de l'autre
// devise) et rémunérations du mois écoulé. Deux agents ont reçu une AVANCE avant la paie : elle est décaissée une
// seule fois puis imputée sur la rémunération (reste = total dû − avances − payé), sans second décaissement.

return function (array $ctx): void {
    // ---------------------------------------------------------------- Dépenses (gérant)
    // [jours, catégorie, bénéficiaire, motif, montant, devise, taux, règlements [[jours, montant, caisse], …]]
    $depenses = [
        [42, 'Loyer', 'Bailleur du local', 'Loyer du magasin, premier mois', 120, 'USD', 2800, [[42, 120, 'Caisse USD']]],
        [38, 'Électricité', 'Compagnie d\'électricité', 'Facture d\'électricité', 85000, 'CDF', 2800, [[38, 85000, 'Caisse CDF']]],
        [36, 'Internet', 'Fournisseur d\'accès', 'Abonnement Internet du mois', 25, 'USD', 2800, [[36, 25, 'Mobile money USD']]],
        [33, 'Emballages', 'Papeterie du marché', 'Sachets et papier de soie', 60000, 'CDF', 2800, [[33, 60000, 'Caisse CDF']]],
        [25, 'Publicité', 'Radio locale', 'Annonces radio d\'ouverture', 20, 'USD', 2820, [[25, 20, 'Caisse USD']]],
        [20, 'Transport', 'Taxi-moto', 'Courses en ville (banque, fournisseurs)', 25000, 'CDF', 2820, [[20, 25000, 'Caisse CDF']]],
        // Payée en partie : il reste 50 $ à verser au bailleur.
        [12, 'Loyer', 'Bailleur du local', 'Loyer du magasin, deuxième mois', 120, 'USD', 2840, [[12, 70, 'Caisse USD']]],
        [10, 'Emballages', 'Papeterie du marché', 'Sachets imprimés au nom de la boutique', 30000, 'CDF', 2840, [[10, 30000, 'Caisse CDF']]],
        // Facture en francs réglée depuis la caisse en dollars : le mouvement est converti au taux de la dépense.
        [8, 'Électricité', 'Compagnie d\'électricité', 'Facture d\'électricité', 92000, 'CDF', 2850, [[8, 92000, 'Caisse USD']]],
        // Constatée, pas encore payée.
        [6, 'Internet', 'Fournisseur d\'accès', 'Abonnement Internet du mois', 25, 'USD', 2850, []],
        [5, 'Autres frais', 'Serrurier du quartier', 'Réparation de la serrure du magasin', 15, 'USD', 2850, [[5, 15, 'Caisse USD']]],
    ];
    foreach ($depenses as [$jours, $categorie, $beneficiaire, $motif, $montant, $devise, $taux, $reglements]) {
        $id = demo_le($jours, '09:00', function (string $jour) use ($ctx, $categorie, $beneficiaire, $motif, $montant, $devise, $taux) {
            demo_comme($ctx, 'gerant');
            return Depense::creer(['date_depense' => $jour, 'beneficiaire' => $beneficiaire, 'categorie_id' => demo_categorie_depense($categorie),
                                   'motif' => $motif, 'montant' => (float) $montant, 'devise' => $devise, 'taux' => $taux]);
        });
        foreach ($reglements as [$jours_reglement, $paye, $caisse]) {
            demo_le($jours_reglement, '09:30', fn(string $jour) => Depense::payer($id, $paye, demo_caisse($caisse), ['jeton' => demo_jeton(), 'date' => $jour]));
        }
    }

    // ---------------------------------------------------------------- Avances puis rémunérations (propriétaire)
    // La paie du mois écoulé est constatée le 1er du mois en cours ; les avances ont été remises au milieu du mois écoulé.
    $paie = (int) date('j') - 1;                       // jours écoulés depuis le 1er
    $mois = date('Y-m', strtotime('first day of last month'));
    $usd = fn() => demo_caisse('Caisse USD');
    demo_comme($ctx, 'admin');

    demo_le(min(45, $paie + 15), '16:00', fn(string $jour) => Agent::avancer(demo_agent('Chantal Furaha'), 30, 'USD', $usd(), ['date' => $jour, 'motif' => 'Avance de mi-mois']));
    demo_le(min(44, $paie + 9), '16:00', fn(string $jour) => Agent::avancer(demo_agent('Eric Bahati'), 20, 'USD', $usd(), ['date' => $jour, 'motif' => 'Avance pour frais de famille']));
    // L'acheteur est payé à la mission : la première est réglée, la seconde reste due.
    demo_le(40, '17:00', function (string $jour) use ($usd) {
        $id = Remuneration::creer(demo_agent('Faustin Amani'), ['periode' => 'Mission 1', 'base' => '25', 'notes' => 'Achat du stock de départ.']);
        Remuneration::payer($id, 25, $usd(), ['jeton' => demo_jeton(), 'date' => $jour]);
    });
    demo_le(8, '17:00', fn() => Remuneration::creer(demo_agent('Faustin Amani'), ['periode' => 'Mission 2', 'base' => '25', 'notes' => 'Achat de la collection de fin d\'année.']));

    demo_le($paie, '08:30', function (string $jour) use ($mois, $usd) {
        // [agent, base, primes, commissions, montant payé (null = tout le reste), caisse]
        foreach ([
            ['Bruno Kasereka', '120', '', '', null, 'Banque USD'],
            ['Chantal Furaha', '70', '', '15', null, 'Caisse USD'],       // 85 dus, 30 d'avance imputés : 55 à payer
            ['Daniel Mugisho', '60', '', '', null, 'Caisse USD'],
            ['Eric Bahati', '50', '10', '', 25, 'Caisse USD'],            // 60 dus, 20 d'avance, 25 payés : il reste 15
        ] as [$agent, $base, $primes, $commissions, $paye, $caisse]) {
            $id = Remuneration::creer(demo_agent($agent), ['periode' => $mois, 'base' => $base, 'primes' => $primes, 'commissions' => $commissions]);
            $reste = Remuneration::reste(Remuneration::trouver($id));
            Remuneration::payer($id, $paye ?? $reste, demo_caisse($caisse), ['jeton' => demo_jeton(), 'date' => $jour]);
        }
    });
};

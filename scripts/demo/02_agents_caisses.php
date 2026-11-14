<?php
// Démonstration — agents (personnel, dont l'acheteur), compte bancaire et fonds de départ.
// Les caisses de base (Caisse USD, Caisse CDF, Mobile money USD, Mobile money CDF) existent déjà (Boutique::creer) ;
// elles sont alimentées par des APPORTS du propriétaire, une nature distincte des ventes et des charges.

return function (array $ctx): void {
    demo_comme($ctx, 'admin');
    demo_le(46, '10:00', function (string $jour) use ($ctx) {
        // Les quatre employés qui ont un compte de connexion, et l'acheteur (sans compte), payé à la mission.
        foreach ([
            ['Bruno Kasereka', '099 000 00 02', 'Gérant', '120', 'mensuelle', 'gerant'],
            ['Chantal Furaha', '099 000 00 03', 'Vendeuse-caissière', '70', 'mensuelle', 'vendeur'],
            ['Daniel Mugisho', '099 000 00 04', 'Magasinier', '60', 'mensuelle', 'magasinier'],
            ['Eric Bahati', '099 000 00 05', 'Livreur', '50', 'mensuelle', 'livreur'],
            ['Faustin Amani', '099 000 13 01', 'Acheteur (approvisionnements)', '25', 'a_la_tache', null],
        ] as [$nom, $telephone, $fonction, $convenue, $periodicite, $compte]) {
            Agent::enregistrer(['nom' => $nom, 'telephone' => $telephone, 'fonction' => $fonction, 'remuneration_convenue' => $convenue,
                                'devise' => 'USD', 'periodicite' => $periodicite, 'utilisateur_id' => $compte ? $ctx['utilisateurs'][$compte] : '']);
        }

        // Compte bancaire, sans solde initial : son argent arrive par un apport daté, comme celui des caisses.
        Compte::creer('Banque USD', 'banque', 'USD');
        foreach ([['Caisse USD', 2200], ['Banque USD', 2000], ['Mobile money USD', 150], ['Caisse CDF', 2500000]] as [$caisse, $montant]) {
            Caisse::operation('apport', demo_caisse($caisse), $montant, 'Fonds de départ apportés par la propriétaire', ['date' => $jour, 'jeton' => demo_jeton()]);
        }
    });
};

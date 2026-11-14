<?php
// Démonstration — ventes à la boutique sur six semaines : ventes au comptoir payées (dollars, francs, mobile money),
// remises, commandes avec acompte, commande en attente, commande annulée (acompte à rembourser), retour contrôlé
// (1 en bon état, 1 endommagé) suivi d'un remboursement. Les ventes à livrer sont dans 05_livraisons.php.
// Chaque vente passe par Vente::creer → confirmer (réservation) → remettre (sortie du stock) → encaisser.

return function (array $ctx): void {
    // ---------------------------------------------------------------- Ventes au comptoir, payées et remises sur-le-champ
    $comptoir = [
        ['jours' => 40, 'heure' => '10:15', 'articles' => [['CHM-001|M|Blanc', 2], ['ACC-001||Noir', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 39, 'heure' => '11:00', 'client' => 'Grâce Nabintu', 'articles' => [['PAN-001|40|Beige', 1], ['POL-001|M|Noir', 2]], 'paiement' => [null, 'especes']],
        ['jours' => 38, 'heure' => '15:30', 'articles' => [['CHA-001|41|Blanc', 1], ['CHA-001|40|Blanc', 1]], 'paiement' => [null, 'mobile_money']],
        ['jours' => 37, 'heure' => '09:40', 'client' => 'Patrick Mulume', 'articles' => [['PAN-003|40|Noir', 2]], 'paiement' => [null, 'especes']],
        ['jours' => 36, 'heure' => '16:10', 'devise' => 'CDF', 'articles' => [['ACC-003||Rouge', 2], ['ACC-001||Marron', 1]], 'paiement' => [null, 'especes']],
        // Remise de 2,50 $ : sous le plafond de 5 % qu'une vendeuse peut accorder seule.
        ['jours' => 34, 'heure' => '12:20', 'client' => 'Esther Bisimwa', 'articles' => [['PAN-002|32|Bleu brut', 1], ['CHM-002|L|Bleu ciel', 1], ['PAN-002|30|Bleu brut', 1]],
         'remise' => '2,50', 'paiement' => [null, 'especes']],
        ['jours' => 31, 'heure' => '17:00', 'client' => 'Jean-Claude Cirhuza', 'articles' => [['CHA-001|39|Blanc', 1], ['ACC-003||Bleu', 2]], 'paiement' => [null, 'mobile_money']],
        ['jours' => 30, 'heure' => '10:45', 'client' => 'Christian Murhula', 'articles' => [['POL-001|L|Noir', 3], ['PAN-001|40|Beige', 2]], 'paiement' => [null, 'especes'],
         'notes' => 'Tenues pour son équipe.'],
        ['jours' => 29, 'heure' => '11:30', 'client' => 'Solange Mukenge', 'articles' => [['PAN-003|40|Noir', 1], ['CHM-001|L|Blanc', 3]], 'paiement' => [null, 'especes']],
        ['jours' => 27, 'heure' => '14:00', 'devise' => 'CDF', 'articles' => [['CHM-003|M|Wax jaune', 2]], 'paiement' => [null, 'especes']],
        // Remise au-delà du plafond : accordée par le gérant (permission remises.accorder), journalisée.
        ['jours' => 26, 'heure' => '10:30', 'comme' => 'gerant', 'client' => 'Dieudonné Balagizi', 'articles' => [['ROB-001|M|Wax bleu', 1], ['ACC-002||Noir', 1]],
         'remise' => '9', 'paiement' => [null, 'especes'], 'notes' => 'Geste commercial pour un client fidèle.'],
        ['jours' => 24, 'heure' => '16:45', 'client' => 'Patrick Mulume', 'articles' => [['PAN-003|40|Noir', 1], ['PAN-003|42|Noir', 1], ['CHM-002|L|Bleu ciel', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 23, 'heure' => '09:50', 'articles' => [['ROB-003|S|Vert sapin', 1], ['ACC-003||Vert', 2]], 'paiement' => [null, 'especes']],
        ['jours' => 21, 'heure' => '13:15', 'devise' => 'CDF', 'client' => 'Nadine Zawadi', 'articles' => [['CHA-002|39|Marron', 2]], 'paiement' => [null, 'mobile_money']],
        ['jours' => 19, 'heure' => '11:10', 'client' => 'Olivier Bashige', 'articles' => [['CHM-002|XL|Bleu ciel', 2], ['PAN-001|42|Beige', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 16, 'heure' => '15:00', 'articles' => [['CHA-001|39|Blanc', 1], ['POL-001|M|Noir', 1], ['POL-001|L|Bordeaux', 2]], 'paiement' => [null, 'especes']],
        // Vente en francs par la propriétaire, à un taux négocié (seul le rôle qui peut modifier les prix choisit le taux).
        ['jours' => 14, 'heure' => '10:40', 'comme' => 'admin', 'devise' => 'CDF', 'taux' => '2830', 'articles' => [['ROB-001|L|Wax bleu', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 13, 'heure' => '15:40', 'client' => 'Jean-Claude Cirhuza', 'articles' => [['PAN-002|32|Bleu brut', 2], ['CHM-001|L|Blanc', 2]], 'paiement' => [null, 'especes']],
        ['jours' => 11, 'heure' => '12:00', 'client' => 'Furaha Chibalonza', 'articles' => [['PAN-001|42|Beige', 1], ['CHM-001|XL|Blanc', 2]], 'paiement' => [null, 'especes']],
        ['jours' => 8, 'heure' => '16:30', 'articles' => [['ACC-001||Noir', 2], ['CHA-001|40|Blanc', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 6, 'heure' => '10:05', 'articles' => [['CHA-001|41|Blanc', 1], ['PAN-002|30|Bleu brut', 1]], 'paiement' => [null, 'mobile_money']],
        ['jours' => 4, 'heure' => '11:20', 'client' => 'Grâce Nabintu', 'articles' => [['ROB-002|M|Noir', 1], ['CHA-003|39|Noir', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 2, 'heure' => '15:10', 'articles' => [['CHA-003|38|Noir', 1], ['ACC-001||Noir', 1]], 'paiement' => [null, 'mobile_money']],
        ['jours' => 1, 'heure' => '10:00', 'client' => 'Christian Murhula', 'articles' => [['CHM-003|L|Wax jaune', 2], ['ROB-003|M|Vert sapin', 1]], 'paiement' => [null, 'especes']],
        ['jours' => 0, 'heure' => '09:15', 'articles' => [['POL-001|L|Noir', 2]], 'paiement' => [null, 'especes']],
    ];
    foreach ($comptoir as $v) {
        demo_comme($ctx, $v['comme'] ?? 'vendeur');
        demo_vente($v);
    }

    /** Encaissement en caisse d'un complément, comme la vendeuse (ou par le gérant quand la date est trop ancienne pour elle). */
    $encaisser = function (int $vente_id, float $montant, string $moyen, string $moment) {
        $vente = Vente::trouver($vente_id);
        demo_argent_date($moment, fn() => Vente::encaisser($vente_id, $montant, $vente['devise'], $moyen, [
            'caisse_id' => demo_caisse_paiement($moyen, $vente['devise']), 'date_paiement' => $moment, 'jeton' => demo_jeton()]));
    };

    // ---------------------------------------------------------------- Commande par téléphone : acompte, puis solde au retrait
    demo_comme($ctx, 'vendeur');
    $commande = demo_vente(['jours' => 22, 'heure' => '10:00', 'canal' => 'telephone', 'client' => 'Esther Bisimwa', 'articles' => [['PAN-002|34|Bleu brut', 2]],
                            'remettre' => false, 'paiement' => [20, 'especes'], 'notes' => 'Passera retirer en fin de semaine.']);
    demo_le(20, '15:00', function (string $jour, string $moment) use ($commande, $encaisser) {
        $encaisser($commande, 36, 'especes', $moment);
        Vente::remettre($commande);   // soldée et remise : la vente se clôture toute seule
    });

    // ---------------------------------------------------------------- Commande WhatsApp avec acompte, pas encore retirée
    demo_vente(['jours' => 10, 'heure' => '18:20', 'canal' => 'whatsapp', 'client' => 'Rachel Ntakwinja', 'articles' => [['ROB-001|S|Wax bleu', 1], ['CHA-002|38|Marron', 1]],
                'remettre' => false, 'paiement' => [25, 'mobile_money'], 'notes' => 'Articles mis de côté.']);

    // ---------------------------------------------------------------- Remise faite, solde encore dû (vendu ≠ encaissé)
    $a_credit = demo_vente(['jours' => 5, 'heure' => '11:45', 'client' => 'Solange Mukenge', 'articles' => [['PAN-001|44|Beige', 2]],
                            'remettre' => false, 'paiement' => [15, 'mobile_money'], 'notes' => 'Solde promis à la fin du mois.']);
    demo_le(3, '10:10', fn() => Vente::remettre($a_credit));

    // ---------------------------------------------------------------- Commande en attente (non confirmée : rien n'est réservé)
    demo_vente(['jours' => 1, 'heure' => '19:05', 'canal' => 'whatsapp', 'client' => 'Bénédicte Kahindo', 'articles' => [['CHA-001|43|Blanc', 1], ['ACC-002||Camel', 1]],
                'confirmer' => false, 'notes' => 'La cliente doit confirmer la pointure.']);

    // ---------------------------------------------------------------- Commande annulée avant la sortie : l'acompte reste à rembourser
    $annulee = demo_vente(['jours' => 15, 'heure' => '14:30', 'canal' => 'telephone', 'client' => 'Olivier Bashige', 'articles' => [['ROB-003|S|Vert sapin', 2]],
                           'remettre' => false, 'paiement' => [10, 'especes']]);
    demo_le(13, '09:20', function () use ($ctx, $annulee) {
        demo_comme($ctx, 'gerant');
        Vente::annuler($annulee, 'Le client a changé d\'avis.');   // la réservation est libérée, le stock physique n'a pas bougé
    });

    // ---------------------------------------------------------------- Retour contrôlé : 1 chemise en bon état, 1 endommagée, puis remboursement
    demo_comme($ctx, 'vendeur');
    $retournee = demo_vente(['jours' => 18, 'heure' => '10:50', 'client' => 'Dieudonné Balagizi', 'articles' => [['CHM-001|M|Blanc', 2]], 'paiement' => [null, 'especes']]);
    $retour = demo_le(16, '11:00', function () use ($ctx, $retournee) {
        demo_comme($ctx, 'vendeur');
        return Retour::declarer($retournee, [(int) Vente::lignes($retournee)[0]['id'] => 2], 'Mauvaise taille ; une chemise rapportée tachée.');
    });
    demo_le(16, '11:30', function (string $jour, string $moment) use ($ctx, $retournee, $retour) {
        demo_comme($ctx, 'gerant');
        // Seule la chemise en bon état revient au stock ; l'autre est constatée endommagée.
        Retour::controler($retour, [(int) Retour::lignes($retour)[0]['id'] => ['reintegree' => 1, 'endommagee' => 1]]);
        Vente::rembourser($retournee, 36, 'USD', 'especes', ['caisse_id' => demo_caisse('Caisse USD'), 'date_paiement' => $moment, 'jeton' => demo_jeton(),
                                                             'notes' => 'Remboursement du retour.']);
    });

    demo_comme($ctx, 'admin');
};

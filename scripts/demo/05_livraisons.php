<?php
// Démonstration — ventes à livrer, dans tous les états : à préparer, prête, en cours, livrée et payée, livrée non
// payée, échec, retour en boutique. Le livreur encaisse chez le client (l'argent n'entre PAS en caisse), puis reverse :
// un reversement total, deux partiels — il lui reste de l'argent à reverser, en dollars et en francs.
// Marchandise (sortie au départ), remise (preuve) et argent (encaissement puis reversement) restent trois suivis séparés.

return function (array $ctx): void {
    $livreur = (int) $ctx['utilisateurs']['livreur'];

    /** Le gérant enregistre et confirme une commande à livrer chez un client connu ; renvoie [vente_id, livraison_id]. */
    $commander = function (int $jours, string $heure, string $client, array $articles, string $frais, string $devise = 'USD') use ($ctx): array {
        return demo_le($jours, $heure, function () use ($ctx, $jours, $client, $articles, $frais, $devise) {
            demo_comme($ctx, 'gerant');
            $c = demo_client($client);
            $vente_id = Vente::creer([
                'canal' => 'whatsapp', 'mode_remise' => 'livraison', 'client_id' => $c['id'], 'devise' => $devise, 'frais_livraison' => $frais,
                'adresse' => $c['adresse'], 'commune' => $c['commune'], 'quartier' => $c['quartier'], 'repere' => $c['repere'],
                'date_prevue' => demo_jour(max(0, $jours - 1)) . ' 10:00',
            ], demo_lignes($articles));
            Vente::confirmer($vente_id);
            return [$vente_id, (int) Livraison::deVente($vente_id)['id']];
        });
    };
    /** Le gérant emballe la commande et la confie au livreur. */
    $preparer = fn(int $jours, string $heure, int $livraison_id) => demo_le($jours, $heure, function () use ($ctx, $livraison_id, $livreur) {
        demo_comme($ctx, 'gerant');
        Livraison::preparer($livraison_id);
        Livraison::affecter($livraison_id, $livreur);
    });
    /** Geste du livreur sur SA livraison. */
    $en_livreur = fn(int $jours, string $heure, callable $f) => demo_le($jours, $heure, function () use ($ctx, $f) {
        demo_comme($ctx, 'livreur');
        return $f();
    });
    /** Argent reçu du client par le livreur : aucun mouvement de caisse, son reste à reverser augmente. */
    $encaisser = function (int $livraison_id, float $montant, string $devise, string $moyen, string $reference = '') {
        $jeton = demo_jeton();
        Operation::unique('paiement-livreur', fn() => Livraison::encaisser($livraison_id, $montant, $devise, $moyen, ['jeton' => $jeton, 'reference' => $reference]), $jeton);
    };
    /** Le gérant reçoit en caisse l'argent du livreur : l'unique moment où cet argent entre en caisse. */
    $reverser = fn(int $jours, float $montant, string $devise, string $notes) => demo_le($jours, '17:30', function (string $jour) use ($ctx, $livreur, $montant, $devise, $notes) {
        demo_comme($ctx, 'gerant');
        $jeton = demo_jeton();
        Operation::unique('reversement', fn() => Reversement::enregistrer($livreur, $montant, $devise, demo_caisse('Caisse ' . $devise), $jour, $notes), $jeton);
    });
    $code = fn(int $livraison_id) => (string) Livraison::trouver($livraison_id)['code_remise'];

    // ---------------------------------------------------------------- 1. Livrée, payée au livreur, reversée en totalité
    [, $l1] = $commander(32, '16:00', 'Nadine Zawadi', [['CHM-001|S|Blanc', 1], ['PAN-001|38|Beige', 1]], '2');
    $preparer(32, '17:00', $l1);
    $en_livreur(31, '09:00', fn() => Livraison::partir($l1));
    $en_livreur(31, '10:30', function () use ($l1, $code, $encaisser) {
        Livraison::remettre($l1, 'code', $code($l1));
        $encaisser($l1, 45, 'USD', 'especes');
    });
    $reverser(30, 45, 'USD', 'Tournée de la veille');

    // ---------------------------------------------------------------- 2. Payée d'avance par mobile money (en caisse), livrée contre signature
    [$v2, $l2] = $commander(25, '11:00', 'Furaha Chibalonza', [['CHA-001|42|Blanc', 1]], '3');
    demo_le(25, '11:20', fn(string $jour, string $moment) => demo_argent_date($moment, fn() => Vente::encaisser($v2, 41, 'USD', 'mobile_money', [
        'caisse_id' => demo_caisse('Mobile money USD'), 'date_paiement' => $moment, 'jeton' => demo_jeton(), 'reference' => 'MM482913'])));
    $preparer(25, '15:00', $l2);
    $en_livreur(24, '09:30', fn() => Livraison::partir($l2));
    $en_livreur(24, '11:15', fn() => Livraison::remettre($l2, 'signature', 'Furaha Chibalonza'));

    // ---------------------------------------------------------------- 3. En francs : payée au livreur, reversée EN PARTIE
    [, $l3] = $commander(17, '10:00', 'Jean-Claude Cirhuza', [['ROB-001|M|Wax bleu', 1], ['ACC-003||Rouge', 1]], '5000', 'CDF');
    $preparer(17, '12:00', $l3);
    $en_livreur(16, '14:00', fn() => Livraison::partir($l3));
    $en_livreur(16, '15:20', function () use ($l3, $code, $encaisser) {
        Livraison::remettre($l3, 'code', $code($l3));
        $encaisser($l3, 119000, 'CDF', 'especes');
    });
    $reverser(15, 100000, 'CDF', 'Reversement partiel : le reste suivra');

    // ---------------------------------------------------------------- 4. Livrée mais payée en partie seulement : la vente reste ouverte
    [, $l4] = $commander(12, '09:30', 'Christian Murhula', [['PAN-002|36|Bleu brut', 1], ['POL-001|M|Bordeaux', 1]], '2');
    $preparer(12, '11:00', $l4);
    $en_livreur(11, '10:00', fn() => Livraison::partir($l4));
    $en_livreur(11, '11:40', function () use ($l4, $encaisser) {
        Livraison::remettre($l4, 'autre', 'Colis remis au gardien de la parcelle, confirmé au téléphone par le client');
        $encaisser($l4, 20, 'USD', 'especes');
    });
    $reverser(10, 20, 'USD', 'Acompte reçu à la livraison');

    // ---------------------------------------------------------------- 5. Échec, puis retour en boutique (à contrôler avant de revenir en stock)
    [, $l6] = $commander(9, '15:00', 'Bénédicte Kahindo', [['ACC-002||Noir', 1]], '3');
    $preparer(9, '16:30', $l6);
    $en_livreur(8, '10:00', fn() => Livraison::partir($l6));
    $en_livreur(8, '11:30', fn() => Livraison::echouer($l6, 'Adresse introuvable, la cliente ne répond plus au téléphone'));
    $en_livreur(8, '16:45', fn() => Livraison::retourner($l6));

    // ---------------------------------------------------------------- 6. Échec : les articles sont encore chez le livreur
    [, $l5] = $commander(7, '10:20', 'Patrick Mulume', [['CHM-002|M|Bleu ciel', 1]], '2');
    $preparer(7, '14:00', $l5);
    $en_livreur(6, '09:15', fn() => Livraison::partir($l5));
    $en_livreur(6, '10:40', fn() => Livraison::echouer($l5, 'Client absent, téléphone éteint'));

    // ---------------------------------------------------------------- 7. Livrée et payée par mobile money au livreur : pas encore reversée
    [, $l7] = $commander(3, '13:00', 'Grâce Nabintu', [['ROB-002|S|Noir', 1], ['CHA-003|37|Noir', 1]], '2');
    $preparer(3, '15:00', $l7);
    $en_livreur(2, '09:00', fn() => Livraison::partir($l7));
    $en_livreur(2, '10:10', function () use ($l7, $code, $encaisser) {
        Livraison::remettre($l7, 'code', $code($l7));
        $encaisser($l7, 77, 'USD', 'mobile_money', 'MM771204');
    });

    // ---------------------------------------------------------------- 8. En cours : partie ce matin
    [, $l8] = $commander(1, '16:00', 'Dieudonné Balagizi', [['ROB-002|L|Noir', 1]], '2');
    $preparer(1, '17:15', $l8);
    $en_livreur(0, '08:30', fn() => Livraison::partir($l8));

    // ---------------------------------------------------------------- 9. Prête : emballée et confiée au livreur
    [, $l9] = $commander(1, '18:00', 'Rachel Ntakwinja', [['ROB-002|S|Noir', 1]], '2');
    $preparer(0, '08:00', $l9);

    // ---------------------------------------------------------------- 10. À préparer, avec un acompte déjà versé en caisse
    [$v10] = $commander(0, '09:40', 'Esther Bisimwa', [['ROB-002|M|Noir', 1], ['ACC-001||Marron', 1]], '2');
    demo_le(0, '09:45', fn(string $jour, string $moment) => Vente::encaisser($v10, 20, 'USD', 'especes', [
        'caisse_id' => demo_caisse('Caisse USD'), 'date_paiement' => $moment, 'jeton' => demo_jeton()]));

    demo_comme($ctx, 'admin');
};

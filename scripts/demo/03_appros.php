<?php
// Démonstration — approvisionnements : cinq achats dans tous les états.
//   A1  dollars, frais de transport et de douane, reçu totalement, réglé en deux fois (soldé) ;
//   A2  FRANCS congolais (taux de l'achat : 2 840), reçu totalement, réglé en partie (dette fournisseur en francs) ;
//   A3  reçu PARTIELLEMENT : 10 robes achetées, 8 reçues (reliquat de 2), une paire refusée au contrôle, réglé en partie ;
//   A4  en acheminement, acompte versé par virement ;
//   A5  brouillon.
// Seules les quantités reçues ET acceptées entrent en stock (Appro::recevoir → Stock::entrer).

return function (array $ctx): void {
    /** Enregistre un achat validé comme le magasinier. $frais : [[type, libellé, montant], …]. */
    $acheter = function (string $jour, string $fournisseur, ?string $acheteur, string $devise, float $taux, array $articles, array $frais,
                         string $notes, string $statut = 'achete') use ($ctx): int {
        demo_comme($ctx, 'magasinier');
        return Appro::creer([
            'date_achat' => $jour, 'fournisseur_id' => demo_fournisseur($fournisseur), 'acheteur_id' => $acheteur ? demo_agent($acheteur) : 0,
            'devise' => $devise, 'taux' => $taux, 'methode_repartition' => 'valeur', 'notes' => $notes, 'statut' => $statut,
        ], demo_lignes($articles, true), array_map(fn($f) => ['type' => $f[0], 'libelle' => $f[1], 'montant' => $f[2]], $frais));
    };
    /** Réception contrôlée par le magasinier : tout est accepté, sauf les exceptions [variante_id => [acceptée, refusée, observation]]. */
    $recevoir = function (int $appro_id, string $moment, array $exceptions = [], string $notes = '') use ($ctx): void {
        demo_comme($ctx, 'magasinier');
        $quantites = [];
        foreach (Appro::lignes($appro_id) as $l) {
            [$acceptee, $refusee, $observation] = $exceptions[(int) $l['variante_id']] ?? [(int) $l['reste'], 0, ''];
            $quantites[(int) $l['id']] = ['acceptee' => $acceptee, 'refusee' => $refusee, 'observation' => $observation];
        }
        Appro::recevoir($appro_id, $quantites, ['date_reception' => $moment, 'notes' => $notes]);
    };
    /** Règlement du fournisseur par le gérant (un mouvement de caisse par règlement). */
    $payer = function (int $appro_id, float $montant, string $caisse, string $jour, string $reference = '', ?float $taux = null) use ($ctx): void {
        demo_comme($ctx, 'gerant');
        Appro::payer($appro_id, $montant, demo_caisse($caisse), ['jeton' => demo_jeton(), 'date' => $jour, 'reference' => $reference] + ($taux ? ['taux' => $taux] : []));
    };

    // ---------------------------------------------------------------- A1 : stock de départ, en dollars
    $a1 = demo_le(43, '09:30', function (string $jour) use ($acheter, $payer) {
        $id = $acheter($jour, 'Comptoir Modèle Import', 'Faustin Amani', 'USD', 2800, [
            ['CHM-001|S|Blanc', 6, 9], ['CHM-001|M|Blanc', 10, 9], ['CHM-001|L|Blanc', 10, 9], ['CHM-001|XL|Blanc', 6, 9],
            ['CHM-002|M|Bleu ciel', 6, 11], ['CHM-002|L|Bleu ciel', 6, 11], ['CHM-002|XL|Bleu ciel', 4, 11],
            ['POL-001|M|Noir', 8, 7], ['POL-001|L|Noir', 8, 7], ['POL-001|M|Bordeaux', 6, 7], ['POL-001|L|Bordeaux', 6, 7],
            ['PAN-001|38|Beige', 5, 13], ['PAN-001|40|Beige', 8, 13], ['PAN-001|42|Beige', 8, 13], ['PAN-001|44|Beige', 5, 13],
            ['PAN-002|30|Bleu brut', 5, 15], ['PAN-002|32|Bleu brut', 8, 15], ['PAN-002|34|Bleu brut', 8, 15], ['PAN-002|36|Bleu brut', 5, 15],
            ['PAN-003|40|Noir', 4, 19], ['PAN-003|42|Noir', 5, 19], ['PAN-003|44|Noir', 4, 19],
            ['CHA-001|39|Blanc', 4, 21], ['CHA-001|40|Blanc', 6, 21], ['CHA-001|41|Blanc', 6, 21], ['CHA-001|42|Blanc', 6, 21], ['CHA-001|43|Blanc', 4, 21],
            ['ACC-001||Noir', 12, 4], ['ACC-001||Marron', 10, 4],
            ['ACC-003||Rouge', 10, 3], ['ACC-003||Bleu', 10, 3], ['ACC-003||Vert', 8, 3],
        ], [['transport', 'Camion jusqu\'à Bukavu', 85], ['douane', 'Dédouanement à la frontière', 60]], 'Stock de départ de la boutique.');
        Appro::acheminer($id);
        $payer($id, 1500, 'Banque USD', $jour, 'VIR-DEMO-0001');
        return $id;
    });
    demo_le(41, '14:00', fn(string $jour, string $moment) => $recevoir($a1, $moment, [], 'Tout est conforme au bon de livraison.'));
    demo_le(35, '11:00', fn(string $jour) => $payer($a1, 998, 'Caisse USD', $jour, 'Reçu n° 114'));

    // ---------------------------------------------------------------- A2 : confection locale, en francs
    $a2 = demo_le(30, '10:15', function (string $jour) use ($acheter, $payer) {
        $id = $acheter($jour, 'Atelier Exemple Couture', null, 'CDF', 2840, [
            ['ROB-001|S|Wax bleu', 4, 45000], ['ROB-001|M|Wax bleu', 6, 45000], ['ROB-001|L|Wax bleu', 5, 45000],
            ['CHM-003|M|Wax jaune', 6, 28000], ['CHM-003|L|Wax jaune', 6, 28000], ['CHM-003|XL|Wax jaune', 4, 28000],
            ['ROB-003|S|Vert sapin', 5, 25000], ['ROB-003|M|Vert sapin', 5, 25000],
            ['CHA-002|38|Marron', 4, 28000], ['CHA-002|39|Marron', 5, 28000], ['CHA-002|40|Marron', 4, 28000],
            ['ACC-002||Noir', 4, 40000], ['ACC-002||Camel', 4, 40000],
        ], [['transport', 'Taxi et porteurs depuis l\'atelier', 60000]], 'Commande passée à l\'atelier, payée en francs.');
        $payer($id, 1200000, 'Caisse CDF', $jour);
        return $id;
    });
    demo_le(28, '15:30', fn(string $jour, string $moment) => $recevoir($a2, $moment));
    demo_le(20, '09:45', fn(string $jour) => $payer($a2, 500000, 'Caisse CDF', $jour));

    // ---------------------------------------------------------------- A3 : reçu partiellement (10 achetées, 8 reçues)
    $a3 = demo_le(9, '09:00', function (string $jour) use ($acheter, $payer) {
        $id = $acheter($jour, 'Maison Fictive Mode', 'Faustin Amani', 'USD', 2850, [
            ['ROB-002|S|Noir', 4, 24], ['ROB-002|M|Noir', 10, 24], ['ROB-002|L|Noir', 4, 24],
            ['CHA-003|37|Noir', 3, 16], ['CHA-003|38|Noir', 4, 16], ['CHA-003|39|Noir', 3, 16],
        ], [['transport', 'Bateau Goma–Bukavu', 30], ['manutention', 'Porteurs au port', 15]], 'Collection de fin d\'année.');
        Appro::acheminer($id);
        $payer($id, 300, 'Caisse USD', $jour, 'Acompte à la commande');
        return $id;
    });
    demo_le(6, '16:00', fn(string $jour, string $moment) => $recevoir($a3, $moment, [
        demo_variante('ROB-002', 'M', 'Noir') => [8, 0, ''],
        demo_variante('CHA-003', '38', 'Noir') => [3, 1, 'Talon décollé à l\'ouverture du carton'],
    ], 'Un carton manque : 2 robes taille M restent à recevoir.'));

    // ---------------------------------------------------------------- A4 : en acheminement, acompte par virement
    $a4 = demo_le(3, '10:30', function (string $jour) use ($acheter, $payer) {
        $id = $acheter($jour, 'Grossiste Démo Textiles', null, 'USD', 2850, [
            ['CHM-001|M|Blanc', 12, 9], ['CHM-001|L|Blanc', 12, 9], ['PAN-002|32|Bleu brut', 10, 15], ['PAN-002|34|Bleu brut', 10, 15],
            ['CHA-001|41|Blanc', 6, 21], ['CHA-001|42|Blanc', 6, 21],
        ], [['transport', 'Livraison par camionnette', 70]], 'Réassort des meilleures ventes.');
        $payer($id, 250, 'Banque USD', $jour, 'VIR-DEMO-0002');
        return $id;
    });
    demo_le(2, '08:30', function () use ($ctx, $a4) {
        demo_comme($ctx, 'magasinier');
        Appro::acheminer($a4);
    });

    // ---------------------------------------------------------------- A5 : brouillon (rien n'est engagé)
    demo_le(1, '17:00', fn(string $jour) => $acheter($jour, 'Atelier Exemple Couture', null, 'CDF', 2850, [
        ['ACC-002||Noir', 6, 40000], ['ROB-001|M|Wax bleu', 6, 45000],
    ], [], 'À confirmer avec l\'atelier avant validation.', 'brouillon'));

    demo_comme($ctx, 'admin');
};

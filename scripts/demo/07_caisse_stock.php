<?php
// Démonstration — caisse (dépôt en banque, retrait de la propriétaire, clôtures quotidiennes dont deux avec un écart
// justifié) et stock (un article endommagé en rayon, un inventaire validé avec un manquant, un inventaire en brouillon).
// Ce fichier passe en DERNIER : une clôture interdit ensuite tout mouvement de cette caisse à cette date ou avant.

return function (array $ctx): void {
    // ---------------------------------------------------------------- Stock : dommage constaté, inventaires
    demo_le(14, '17:30', function () use ($ctx) {
        demo_comme($ctx, 'gerant');
        $v = Stock::variante(demo_variante('CHM-003', 'XL', 'Wax jaune'));
        $motif = 'Chemise tachée en rayon, invendable';
        Stock::ajuster((int) $v['id'], -1, 'dommage', ['cle' => 'ajustement:' . demo_jeton(), 'origine' => 'manuel', 'motif' => $motif]);
        Journal::noter('stock.ajuster', 'variante', (int) $v['id'], ['article' => designation_variante($v), 'type' => 'dommage', 'ecart' => -1, 'motif' => $motif,
                                                                      'stock_avant' => (int) $v['stock_physique'], 'stock_apres' => (int) $v['stock_physique'] - 1]);
    });

    // Inventaire des accessoires : le magasinier compte, le gérant valide. Un foulard vert manque à l'appel.
    $categorie = fn(string $nom) => (int) demo_valeur('SELECT id FROM categories WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]);
    $inventaire = demo_le(2, '18:00', function (string $jour) use ($ctx, $categorie) {
        demo_comme($ctx, 'magasinier');
        $id = Inventaire::creer($categorie('Accessoires'), $jour);
        $manquant = demo_variante('ACC-003', '', 'Vert');
        $comptes = [];
        foreach (Inventaire::lignes($id) as $l) {
            $comptes[(int) $l['id']] = (int) $l['stock_actuel'] - ((int) $l['variante_id'] === $manquant ? 1 : 0);
        }
        Inventaire::saisir($id, $comptes);
        return $id;
    });
    demo_le(2, '18:40', function () use ($ctx, $inventaire) {
        demo_comme($ctx, 'gerant');
        Inventaire::valider($inventaire, 'Inventaire mensuel des accessoires : un foulard vert introuvable');
    });
    // Inventaire des chaussures commencé ce matin : deux lignes comptées, le reste à faire (brouillon, aucun effet sur le stock).
    demo_le(0, '08:15', function (string $jour) use ($ctx, $categorie) {
        demo_comme($ctx, 'magasinier');
        $id = Inventaire::creer($categorie('Chaussures'), $jour);
        $lignes = Inventaire::lignes($id);
        Inventaire::saisir($id, [(int) $lignes[0]['id'] => (int) $lignes[0]['stock_actuel'], (int) $lignes[1]['id'] => (int) $lignes[1]['stock_actuel']]);
    });

    // ---------------------------------------------------------------- Caisse : dépôt en banque et retrait de la propriétaire
    demo_le(7, '12:00', function (string $jour) use ($ctx) {
        demo_comme($ctx, 'gerant');
        Caisse::transferer(demo_caisse('Caisse USD'), demo_caisse('Banque USD'), 300, 'Dépôt des recettes à la banque', ['date' => $jour, 'jeton' => demo_jeton()]);
    });
    demo_le(6, '12:00', function (string $jour) use ($ctx) {
        demo_comme($ctx, 'admin');
        Caisse::operation('retrait', demo_caisse('Caisse USD'), 100, 'Prélèvement personnel de la propriétaire', ['date' => $jour, 'jeton' => demo_jeton()]);
    });

    // ---------------------------------------------------------------- Clôtures quotidiennes (gérant), dans l'ordre des dates
    // [jours, caisse, écart constaté au comptage, justification] : le montant compté = solde théorique + écart.
    foreach ([
        [3, 'Caisse USD', 0, ''],
        [2, 'Caisse USD', -1, 'Erreur de rendu de monnaie sur une vente de l\'après-midi'],
        [2, 'Caisse CDF', 500, 'Arrondi laissé par un client sur un paiement en francs'],
        [1, 'Caisse USD', 0, ''],
        [1, 'Caisse CDF', 0, ''],
    ] as [$jours, $caisse, $ecart, $justification]) {
        demo_le($jours, '19:00', function (string $jour) use ($ctx, $caisse, $ecart, $justification) {
            demo_comme($ctx, 'gerant');
            $caisse_id = demo_caisse($caisse);
            Caisse::cloturer($caisse_id, $jour, Tresorerie::solde($caisse_id, $jour) + $ecart, $justification);
        });
    }

    demo_comme($ctx, 'admin');
};

<?php
// Démonstration — catalogue : catégories, articles et variantes, fournisseurs, clients. Tout est FICTIF.
// Les articles naissent sans stock : il viendra des réceptions (03_appros.php).

return function (array $ctx): void {
    $b = $ctx['boutique_id'];
    // La boutique « existe » depuis six semaines et demie : seules les dates de création de la boutique, de ses comptes,
    // de ses caisses et de ses catégories de dépenses sont reculées (elles viennent d'être créées par l'installation).
    $ouverture = demo_moment(46, '08:00');
    bdd()->prepare('UPDATE boutiques SET cree_le = ? WHERE id = ?')->execute([$ouverture, $b]);
    bdd()->prepare('UPDATE utilisateurs SET cree_le = ? WHERE boutique_id = ?')->execute([$ouverture, $b]);
    bdd()->prepare('UPDATE caisses SET cree_le = ? WHERE boutique_id = ?')->execute([$ouverture, $b]);

    demo_comme($ctx, 'gerant');
    demo_le(46, '09:00', function () {
        // ---------------------------------------------------------------- Catégories et articles
        // [référence, désignation, catégorie, modèle, prix d'achat, prix de vente, seuil d'alerte, [[taille, couleur, code-barres], …]]
        $catalogue = [
            ['CHM-001', 'Chemise Oxford blanche', 'Chemises', 'Coupe droite', 9, 18, 3,
                [['S', 'Blanc', '6090000100018'], ['M', 'Blanc', '6090000100025'], ['L', 'Blanc', '6090000100032'], ['XL', 'Blanc', '']]],
            ['CHM-002', 'Chemise en lin bleu ciel', 'Chemises', 'Col mao', 11, 22, 3, [['M', 'Bleu ciel', ''], ['L', 'Bleu ciel', ''], ['XL', 'Bleu ciel', '']]],
            ['CHM-003', 'Chemise en wax manches courtes', 'Chemises', 'Atelier local', 10, 20, 3, [['M', 'Wax jaune', ''], ['L', 'Wax jaune', ''], ['XL', 'Wax jaune', '']]],
            ['POL-001', 'Polo piqué', 'Chemises', 'Manches courtes', 7, 15, 3,
                [['M', 'Noir', '6090000200015'], ['L', 'Noir', '6090000200022'], ['M', 'Bordeaux', ''], ['L', 'Bordeaux', '']]],
            ['PAN-001', 'Pantalon chino beige', 'Pantalons', 'Coupe ajustée', 13, 25, 3, [['38', 'Beige', ''], ['40', 'Beige', ''], ['42', 'Beige', ''], ['44', 'Beige', '']]],
            ['PAN-002', 'Jean slim brut', 'Pantalons', 'Denim stretch', 15, 28, 3,
                [['30', 'Bleu brut', ''], ['32', 'Bleu brut', '6090000300019'], ['34', 'Bleu brut', '6090000300026'], ['36', 'Bleu brut', '']]],
            ['PAN-003', 'Pantalon de costume noir', 'Pantalons', 'Laine mélangée', 19, 35, 2, [['40', 'Noir', ''], ['42', 'Noir', ''], ['44', 'Noir', '']]],
            ['ROB-001', 'Robe en wax « Kivu »', 'Robes et jupes', 'Atelier local', 16, 32, 3, [['S', 'Wax bleu', ''], ['M', 'Wax bleu', ''], ['L', 'Wax bleu', '']]],
            ['ROB-002', 'Robe de soirée noire', 'Robes et jupes', 'Longue, dos nu', 24, 45, 3, [['S', 'Noir', ''], ['M', 'Noir', ''], ['L', 'Noir', '']]],
            ['ROB-003', 'Jupe plissée', 'Robes et jupes', 'Mi-longue', 9, 18, 3, [['S', 'Vert sapin', ''], ['M', 'Vert sapin', '']]],
            ['CHA-001', 'Baskets blanches', 'Chaussures', 'Semelle gomme', 21, 38, 2,
                [['39', 'Blanc', ''], ['40', 'Blanc', '6090000400013'], ['41', 'Blanc', '6090000400020'], ['42', 'Blanc', '6090000400037'], ['43', 'Blanc', '']]],
            ['CHA-002', 'Sandales en cuir', 'Chaussures', 'Fabrication artisanale', 10, 20, 2, [['38', 'Marron', ''], ['39', 'Marron', ''], ['40', 'Marron', '']]],
            ['CHA-003', 'Escarpins noirs', 'Chaussures', 'Talon 7 cm', 16, 30, 2, [['37', 'Noir', ''], ['38', 'Noir', ''], ['39', 'Noir', '']]],
            ['ACC-001', 'Ceinture en cuir', 'Accessoires', 'Boucle argentée', 4, 10, 3, [['', 'Noir', '6090000500017'], ['', 'Marron', '6090000500024']]],
            ['ACC-002', 'Sac à main', 'Accessoires', 'Simili cuir', 14, 27, 3, [['', 'Noir', ''], ['', 'Camel', '']]],
            ['ACC-003', 'Foulard en soie', 'Accessoires', 'Carré 90 cm', 3, 8, 3, [['', 'Rouge', ''], ['', 'Bleu', ''], ['', 'Vert', '']]],
        ];
        $categories = [];
        foreach (['Chemises', 'Pantalons', 'Robes et jupes', 'Chaussures', 'Accessoires'] as $nom) {
            $categories[$nom] = Categorie::enregistrer($nom);
        }
        foreach ($catalogue as [$reference, $designation, $categorie, $modele, $achat, $vente, $seuil, $variantes]) {
            $lignes = [];
            foreach ($variantes as [$taille, $couleur, $code]) {
                $lignes[] = ['taille' => $taille, 'couleur' => $couleur, 'code_barres' => $code, 'prix_achat' => (string) $achat,
                             'prix_vente' => (string) $vente, 'seuil_alerte' => (string) $seuil];
            }
            Article::enregistrer(['reference' => $reference, 'designation' => $designation, 'categorie_id' => $categories[$categorie],
                                  'modele' => $modele, 'description' => 'Article fictif de démonstration.'], $lignes);
        }

        // ---------------------------------------------------------------- Fournisseurs (entreprises inventées)
        foreach ([
            ['Comptoir Modèle Import', '099 000 12 01', 'commandes@comptoir-modele.example', 'Avenue de démonstration 12, Ibanda, Bukavu',
             'Prêt-à-porter et chaussures importés. Paiement en dollars, livraison par camion.'],
            ['Atelier Exemple Couture', '099 000 12 02', '', 'Marché de démonstration, Kadutu, Bukavu',
             'Confection locale en wax et maroquinerie. Facture en francs congolais.'],
            ['Maison Fictive Mode', '099 000 12 03', 'vente@maison-fictive.example', 'Quartier de démonstration, Goma',
             'Robes de soirée et escarpins. Envoi par bateau depuis Goma.'],
            ['Grossiste Démo Textiles', '099 000 12 04', '', 'Avenue de démonstration 3, Bagira, Bukavu', 'Réassort de chemises, jeans et baskets.'],
        ] as [$nom, $telephone, $email, $adresse, $notes]) {
            Fournisseur::enregistrer(['nom' => $nom, 'telephone' => $telephone, 'email' => $email, 'adresse' => $adresse, 'notes' => $notes]);
        }

        // ---------------------------------------------------------------- Clients de Bukavu (personnes inventées, numéros 099 000 11 xx)
        foreach ([
            ['Grâce Nabintu', '099 000 11 01', 'Avenue du Lac 14', 'Ibanda', 'Nyalukemba', 'Portail vert en face de la pharmacie'],
            ['Patrick Mulume', '099 000 11 02', 'Avenue des Orchidées 7', 'Ibanda', 'Ndendere', 'Maison à étage, portail noir'],
            ['Esther Bisimwa', '099 000 11 03', 'Avenue Mbaki 22', 'Ibanda', 'Panzi', 'Derrière l\'école primaire'],
            ['Jean-Claude Cirhuza', '099 000 11 04', 'Avenue de la Poste 5', 'Ibanda', 'Ndendere', 'Immeuble blanc, 2e niveau'],
            ['Solange Mukenge', '099 000 11 05', 'Avenue Kibombo 31', 'Kadutu', 'Nyamugo', 'Près du marché, kiosque bleu'],
            ['Dieudonné Balagizi', '099 000 11 06', 'Avenue Industrielle 9', 'Kadutu', 'Kasali', 'À côté de l\'atelier de menuiserie'],
            ['Nadine Zawadi', '099 000 11 07', 'Avenue de la Mission 18', 'Kadutu', 'Nyamugo', 'Portail rouge, sonner deux fois'],
            ['Olivier Bashige', '099 000 11 08', 'Avenue Kasongo 4', 'Kadutu', 'Mosala', 'Après le terrain de football'],
            ['Furaha Chibalonza', '099 000 11 09', 'Avenue de l\'Hôpital 11', 'Bagira', 'Nyakavogo', 'Face au dispensaire'],
            ['Christian Murhula', '099 000 11 10', 'Avenue des Écoles 2', 'Kadutu', 'Kasali', 'Maison jaune au coin'],
            ['Rachel Ntakwinja', '099 000 11 11', 'Avenue du Stade 27', 'Bagira', 'Lumumba', 'Derrière la paroisse'],
            ['Bénédicte Kahindo', '099 000 11 12', 'Avenue de la Brasserie 6', 'Bagira', 'Lumumba', 'Barrière bleue, demander au gardien'],
        ] as [$nom, $telephone, $adresse, $commune, $quartier, $repere]) {
            Client::enregistrer(['nom' => $nom, 'telephone' => $telephone, 'adresse' => $adresse, 'commune' => $commune,
                                 'quartier' => $quartier, 'repere' => $repere, 'notes' => 'Client fictif de démonstration.']);
        }
    });
    demo_comme($ctx, 'admin');
};

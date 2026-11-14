<?php
// Stock : état, stocks faibles, valeur, journal des mouvements, inventaires (saisie, validation, écarts), pertes.

function physique_test(int $variante_id): int {
    return (int) Stock::variante($variante_id)['stock_physique'];
}

/** Identifiant de la ligne d'un inventaire pour une variante. */
function ligne_inventaire_test(int $inventaire_id, int $variante_id): int {
    return (int) valeur_sql('SELECT id FROM inventaire_lignes WHERE inventaire_id = ? AND variante_id = ?', [$inventaire_id, $variante_id]);
}

section('État du stock, niveaux et valeur');
$a = variante_test('Chemise blanche', 10, 20, 8);      // seuil d'alerte des variantes d'essai : 2
$b = variante_test('Pantalon noir', 2, 30, 12);
$c = variante_test('Cravate', 0, 10, 0);
$etat = array_column(StockEtat::etat(), null, 'id');
egal(3, count($etat), 'Trois variantes dans l\'état du stock');
verifier($etat[$a]['niveau'] === 'normal' && $etat[$b]['niveau'] === 'faible' && $etat[$c]['niveau'] === 'rupture',
         'Niveaux : 10 normal, 2 faible (seuil 2), 0 rupture');
egal(['tous' => 3, 'faible' => 2, 'rupture' => 1], StockEtat::comptes(), 'Comptes des filtres : 3 variantes, 2 faibles (rupture comprise), 1 rupture');
egal(1, StockEtat::compter(['niveau' => 'rupture']), 'Filtre « Rupture »');
egal(1, StockEtat::compter(['q' => 'pantalon']), 'Recherche par nom');
$valeur = StockEtat::valeur();
egal(12, $valeur['pieces'], '12 pièces en stock');
egal(104, $valeur['valeur'], 'Valeur au coût de revient : 10 × 8 + 2 × 12 = 104 $');
egal(260, $valeur['valeur_vente'], 'Valeur au prix de vente : 10 × 20 + 2 × 30 = 260 $');
Stock::reserver($a, 9, ['cle' => 'vente-ligne:1:reservation', 'origine' => 'vente', 'origine_id' => 1]);
$etat = array_column(StockEtat::etat(), null, 'id');
verifier($etat[$a]['disponible'] === 1 && (int) $etat[$a]['stock_physique'] === 10 && $etat[$a]['niveau'] === 'faible',
         'Réservation de 9 : physique 10, disponible 1, donc stock faible');
egal([$c, $a, $b], array_column(StockEtat::stocksFaibles(), 'id'), 'Stocks faibles triés du plus bas au plus haut par rapport au seuil');
Stock::liberer($a, 9, ['cle' => 'vente-ligne:1:liberation', 'origine' => 'vente', 'origine_id' => 1]);

bdd()->prepare('INSERT INTO categories (boutique_id, nom) VALUES (?, ?)')->execute([boutique_id(), 'Accessoires']);
$categorie = (int) bdd()->lastInsertId();
bdd()->prepare('UPDATE articles SET categorie_id = ? WHERE id = ?')->execute([$categorie, Stock::variante($c)['article_id']]);
egal(1, StockEtat::compter(['categorie_id' => $categorie]), 'Filtre par catégorie');
egal('Accessoires', StockEtat::etat(['categorie_id' => $categorie])[0]['categorie'], 'Nom de la catégorie dans l\'état');
bdd()->prepare('UPDATE variantes SET archive = 1 WHERE id IN (?, ?)')->execute([$b, $c]);
egal([$a, $b], array_column(StockEtat::etat(), 'id'), 'Variante archivée : gardée tant qu\'il lui reste du stock, retirée sinon');
bdd()->prepare('UPDATE variantes SET archive = 0 WHERE id IN (?, ?)')->execute([$b, $c]);

section('Journal des mouvements et opération liée');
connecter_comme('magasinier');
$achat = Appro::creer(['date_achat' => date('Y-m-d'), 'devise' => 'USD', 'taux' => 2800, 'statut' => 'achete'],
                      [['variante_id' => $c, 'quantite' => 4, 'prix_unitaire' => 3]]);
Appro::recevoir($achat, [(int) valeur_sql('SELECT id FROM appro_lignes WHERE appro_id = ?', [$achat]) => ['acceptee' => 4]]);
connecter_comme('admin');
$mouvements = StockEtat::mouvements(['variante_id' => $c]);
egal(1, count($mouvements), 'Un mouvement pour la cravate');
$m = $mouvements[0];
verifier($m['type'] === 'entree' && (int) $m['quantite'] === 4 && (int) $m['physique_apres'] === 4, 'Entrée de 4, stock après = 4');
verifier($m['operation']['page'] === 'appro' && $m['operation']['id'] === $achat && str_starts_with($m['operation']['libelle'], 'Réception A-'),
         'Opération liée : la réception, avec le lien vers la fiche de l\'achat');
egal('Magasinier Test', $m['auteur'], 'Auteur du mouvement');
egal(StockEtat::compterMouvements(), count(StockEtat::mouvements([], 0)), 'Le compte correspond à la liste complète');
egal(3, StockEtat::compterMouvements(['type' => 'entree']), 'Filtre par type : 3 entrées (2 stocks de départ, 1 réception)');
egal(1, StockEtat::compterMouvements(['type' => 'reservation']), 'Filtre par type : 1 réservation');
egal(0, StockEtat::compterMouvements(['du' => date('Y-m-d', strtotime('+1 day'))]), 'Filtre par période : rien demain');
egal(StockEtat::compterMouvements(), StockEtat::compterMouvements(['du' => date('Y-m-d'), 'au' => date('Y-m-d')]), 'Filtre par période : tout aujourd\'hui');
egal('Saisie manuelle', StockEtat::mouvements(['variante_id' => $b])[0]['operation']['libelle'], 'Mouvement manuel : pas de fiche liée');

section('Inventaire saisi par le magasinier');
connecter_comme('magasinier');
$inventaire = Inventaire::creer();
$i = Inventaire::trouver($inventaire);
verifier(preg_match('/^I-\d{4}-00001$/', $i['numero']) === 1 && $i['statut'] === 'brouillon', 'Inventaire ' . $i['numero'] . ' ouvert en brouillon');
egal(3, $i['lignes'], 'Une ligne par variante');
egal('Tout le stock', $i['perimetre'], 'Périmètre : tout le stock');
$la = ligne_inventaire_test($inventaire, $a);
$lb = ligne_inventaire_test($inventaire, $b);
$lc = ligne_inventaire_test($inventaire, $c);
egal(10, valeur_sql('SELECT stock_theorique FROM inventaire_lignes WHERE id = ?', [$la]), 'Stock théorique de la chemise : 10');
egal(1, Inventaire::saisir($inventaire, [$la => 8]), 'Première saisie : chemise comptée à 8');
egal(1, Inventaire::trouver($inventaire)['comptees'], 'Brouillon enregistré : 1 ligne comptée sur 3');
egal(2, Inventaire::saisir($inventaire, [$la => '8', $lb => '2', $lc => '5']), 'Seconde saisie : pantalon 2, cravate 5 (la chemise, inchangée, n\'est pas réécrite)');
$i = Inventaire::trouver($inventaire);
verifier($i['comptees'] === 3 && $i['ecarts'] === 2 && $i['surplus'] === 1 && $i['manquants'] === 2,
         'Écarts affichés : 2 lignes en écart, 1 pièce en plus (cravate 5 pour 4), 2 en moins (chemise 8 pour 10)');
egal(-2 * 8 + 1 * 3, $i['valeur_ecart'], 'Valeur de l\'écart au coût de revient : −2 × 8 $ + 1 × 3 $ = −13 $');
egal([$la => -2, $lc => 1], array_column(Inventaire::lignes($inventaire, ['vue' => 'ecarts']), 'ecart', 'id'), 'Vue « Écarts » : chemise −2, cravate +1');
egal(0, Inventaire::compterLignes($inventaire, ['vue' => 'a_compter']), 'Plus rien à compter');
leve(fn() => Inventaire::saisir($inventaire, [$la => -1]), 'entier', 'Quantité négative refusée');
leve(fn() => Inventaire::saisir($inventaire, [$la => '2,5']), 'entier', 'Quantité décimale refusée');
leve(fn() => Inventaire::saisir($inventaire, [999999 => 1]), 'ne fait pas partie', 'Ligne étrangère à l\'inventaire refusée');
verifier(physique_test($a) === 10 && physique_test($c) === 4, 'Tant que l\'inventaire est en brouillon, le stock ne bouge pas');
leve(fn() => Inventaire::creer(), 'encore en brouillon', 'Pas de second inventaire sur les mêmes articles tant que le premier est ouvert');

section('Validation : refusée au magasinier, acceptée au gérant');
leve(fn() => Inventaire::valider($inventaire, 'Inventaire de novembre'), 'réservée', 'Le magasinier ne peut pas valider');
verifier(physique_test($a) === 10 && Inventaire::trouver($inventaire)['statut'] === 'brouillon', 'Rien n\'a changé après le refus');
// Une chemise sort du stock entre le comptage et la validation : l'écart de −2 doit s'appliquer au stock du moment (9 → 7).
connecter_comme('admin');
Stock::sortir($a, 1, ['cle' => 'vente-ligne:50:sortie', 'origine' => 'vente', 'origine_id' => 50], false);
connecter_comme('gerant');
leve(fn() => Inventaire::valider($inventaire, '  '), 'motif', 'Le gérant doit donner un motif');
$jeton = jeton();
[$deja, $ajustees] = Operation::unique('inventaire-validation', fn() => Inventaire::valider($inventaire, 'Inventaire de novembre'), $jeton);
verifier(!$deja && $ajustees === '2', 'Validation par le gérant : 2 lignes ajustées');
egal(7, physique_test($a), 'Chemise : écart de −2 appliqué en delta, la vente faite entre-temps reste juste (9 → 7)');
egal(5, physique_test($c), 'Cravate : +1 (4 → 5)');
egal(2, physique_test($b), 'Pantalon : compté juste, pas de mouvement');
$i = Inventaire::trouver($inventaire);
verifier($i['statut'] === 'valide' && $i['motif'] === 'Inventaire de novembre' && $i['valideur'] === 'Gerant Test' && $i['auteur'] === 'Magasinier Test',
         'Inventaire validé : motif, valideur et auteur conservés');
$m = StockEtat::mouvements(['variante_id' => $a, 'type' => 'inventaire']);
verifier(count($m) === 1 && (int) $m[0]['quantite'] === -2 && $m[0]['cle'] === 'inventaire-ligne:' . $la && str_contains($m[0]['motif'], 'Inventaire de novembre')
         && $m[0]['operation']['page'] === 'inventaire' && $m[0]['operation']['id'] === $inventaire,
         'Mouvement d\'inventaire : −2, clé inventaire-ligne:<id>, motif, lien vers l\'inventaire');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE action = 'inventaire.valider' AND objet_id = ?", [$inventaire]), 'Validation journalisée');

section('Écarts appliqués une seule fois');
[$deja] = Operation::unique('inventaire-validation', fn() => Inventaire::valider($inventaire, 'Inventaire de novembre'), $jeton);
verifier($deja, 'Même jeton rejoué : validation non refaite');
leve(fn() => Inventaire::valider($inventaire, 'Encore'), 'déjà validé', 'Valider une seconde fois est refusé');
leve(fn() => Inventaire::saisir($inventaire, [$la => 3]), 'déjà validé', 'Un inventaire validé ne se modifie plus');
verifier(physique_test($a) === 7 && physique_test($c) === 5, 'Stocks inchangés après les rejeux');
egal(2, StockEtat::compterMouvements(['type' => 'inventaire']), 'Deux mouvements d\'inventaire en tout, pas un de plus');

section('Stock théorique relevé à la saisie, catégorie, annulation');
connecter_comme('magasinier');
$par_categorie = Inventaire::creer($categorie);
$i = Inventaire::trouver($par_categorie);
verifier($i['lignes'] === 1 && $i['perimetre'] === 'Catégorie « Accessoires »', 'Inventaire d\'une catégorie : seulement ses articles');
$ligne = ligne_inventaire_test($par_categorie, $c);
connecter_comme('admin');
Stock::entrer($c, 3, 3, ['motif' => 'Arrivage pendant l\'inventaire']);     // 5 → 8 après l'ouverture, avant le comptage
connecter_comme('magasinier');
Inventaire::saisir($par_categorie, [$ligne => 8]);
egal(0, Inventaire::lignes($par_categorie)[0]['ecart'], 'Compté 8 après un arrivage de 3 : théorique relevé à la saisie (8), pas d\'écart fantôme');
Inventaire::saisir($par_categorie, [$ligne => '']);
egal(null, Inventaire::lignes($par_categorie)[0]['stock_compte'], 'Une quantité effacée redevient « non comptée »');
connecter_comme('gerant');
leve(fn() => Inventaire::valider($par_categorie, 'Contrôle'), 'rien à valider', 'Un inventaire sans aucun comptage ne se valide pas');
connecter_comme('magasinier');
Inventaire::annuler($par_categorie);
egal('annule', Inventaire::trouver($par_categorie)['statut'], 'Inventaire en brouillon annulé');
leve(fn() => Inventaire::annuler($inventaire), 'déjà validé', 'Un inventaire validé ne s\'annule pas');
leve(fn() => Inventaire::creer(999999), 'Catégorie introuvable', 'Catégorie inconnue refusée');
verifier(Inventaire::creer() > 0, 'L\'inventaire annulé ne bloque plus l\'ouverture d\'un nouveau');
egal(['annule' => 1, 'brouillon' => 1, 'valide' => 1], (function () { $n = Inventaire::comptes(); ksort($n); return $n; })(), 'Comptes par statut');
egal(3, count(Inventaire::lister()), 'Trois inventaires dans la liste');

section('Perte, dommage, ajustement');
connecter_comme('gerant');
leve(fn() => Stock::ajuster($a, -1, 'perte', ['motif' => '']), 'motif', 'Une perte sans motif est refusée');
leve(fn() => Stock::ajuster($a, -1, 'dommage', ['motif' => '   ']), 'motif', 'Un dommage au motif vide est refusé');
egal(7, physique_test($a), 'Le stock n\'a pas bougé');
$jeton = jeton();
$perte = fn() => Stock::ajuster($a, -1, 'perte', ['motif' => 'Vol à l\'étalage', 'cle' => 'ajustement:' . $jeton, 'origine' => 'manuel']);
[$deja] = Operation::unique('stock-ajustement', $perte, $jeton);
[$rejoue] = Operation::unique('stock-ajustement', $perte, $jeton);
verifier(!$deja && $rejoue && physique_test($a) === 6, 'Perte d\'une pièce avec motif : stock 6, et le rejeu ne retire rien de plus');
leve(fn() => Stock::ajuster($a, 1, 'perte', ['motif' => 'Erreur']), 'diminue', 'Une perte ne peut pas augmenter le stock');

section('Permissions');
connecter_comme('vendeur');
verifier(peut('stock.voir') && !peut('stock.inventorier') && !peut('stock.ajuster') && !peut('couts.voir'), 'Vendeur : consulte le stock, sans inventaire, ajustement ni coûts');
leve(fn() => Inventaire::creer($categorie), 'rôle', 'Vendeur : ouvrir un inventaire est refusé');
leve(fn() => Inventaire::annuler((int) valeur_sql("SELECT id FROM inventaires WHERE statut = 'brouillon'")), 'rôle', 'Vendeur : annuler un inventaire est refusé');
connecter_comme('magasinier');
verifier(peut('stock.inventorier') && !peut('stock.ajuster'), 'Magasinier : saisit l\'inventaire, ne corrige pas le stock');
connecter_comme('livreur');
verifier(!peut('stock.voir'), 'Livreur : aucun accès au stock');

section('Étanchéité entre boutiques');
connecter_autre_boutique();
egal(0, count(StockEtat::etat()), 'Une autre boutique ne voit aucun stock');
egal(0, StockEtat::compterMouvements(), 'Ni aucun mouvement');
egal(0.0, StockEtat::valeur()['valeur'], 'Ni aucune valeur');
verifier(Inventaire::trouver($inventaire) === null, 'Ni l\'inventaire');
egal([], Inventaire::lignes($inventaire), 'Ni ses lignes');
egal(0, count(Inventaire::lister()), 'Sa liste d\'inventaires est vide');
leve(fn() => Inventaire::saisir($inventaire, [$la => 1]), 'introuvable', 'Elle ne peut pas saisir dans l\'inventaire d\'une autre boutique');
leve(fn() => Inventaire::valider($inventaire, 'Test'), 'introuvable', 'Ni le valider');
leve(fn() => Inventaire::creer(), 'aucun article', 'Sans article, pas d\'inventaire');
leve(fn() => Inventaire::creer($categorie), 'Catégorie introuvable', 'Ni ouvrir un inventaire sur la catégorie d\'une autre boutique');

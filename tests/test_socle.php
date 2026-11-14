<?php
// Socle : stock, caisse, opérations uniques, permissions, étanchéité entre boutiques.

section('Stock : entrée, réservation, sortie, retour');
$v = variante_test('Chemise blanche', 0, 20, 10);
verifier(Stock::entrer($v, 8, 10, ['cle' => 'reception:1:ligne:1', 'origine' => 'reception', 'origine_id' => 1]), 'Entrée de 8 unités');
verifier(!Stock::entrer($v, 8, 10, ['cle' => 'reception:1:ligne:1']), 'La même entrée rejouée ne fait rien');
egal(8, Stock::variante($v)['stock_physique'], 'Stock physique = 8');

verifier(Stock::reserver($v, 3, ['cle' => 'vente-ligne:1:reservation']), 'Réservation de 3');
verifier(!Stock::reserver($v, 3, ['cle' => 'vente-ligne:1:reservation']), 'Réservation rejouée : aucune double déduction');
$etat = Stock::variante($v);
egal(8, $etat['stock_physique'], 'Le physique ne bouge pas à la réservation');
egal(3, $etat['stock_reserve'], 'Réservé = 3');
egal(5, $etat['disponible'], 'Disponible = 5');
leve(fn() => Stock::reserver($v, 6, ['cle' => 'vente-ligne:2:reservation']), 'Stock insuffisant', 'Réserver 6 quand 5 sont disponibles est refusé');

egal(10, Stock::sortir($v, 3, ['cle' => 'vente-ligne:1:sortie']), 'Sortie des 3 réservés : coût unitaire renvoyé');
verifier(Stock::sortir($v, 3, ['cle' => 'vente-ligne:1:sortie']) === null, 'Sortie rejouée : rien');
$etat = Stock::variante($v);
egal(5, $etat['stock_physique'], 'Physique = 5 après la sortie');
egal(0, $etat['stock_reserve'], 'Réservation soldée par la sortie');
egal(5, $etat['disponible'], 'Disponible inchangé par la sortie d\'une réservation (pas de double déduction)');

verifier(Stock::reserver($v, 2, ['cle' => 'vente-ligne:3:reservation']), 'Nouvelle réservation de 2');
verifier(Stock::liberer($v, 2, ['cle' => 'vente-ligne:3:liberation']), 'Annulation avant sortie : réservation libérée');
egal(5, Stock::variante($v)['disponible'], 'Disponible revenu à 5');

verifier(Stock::retourner($v, 1, 10, ['cle' => 'retour-ligne:1']), 'Retour contrôlé d\'une unité');
egal(6, Stock::variante($v)['stock_physique'], 'Physique = 6 après le retour');
leve(fn() => Stock::sortir($v, 7, ['cle' => 'vente-ligne:9:sortie'], false), 'Stock insuffisant', 'Vente directe au-delà du disponible refusée');

section('Stock : coût moyen pondéré et ajustements');
$w = variante_test('Pantalon', 0, 30, 0);
Stock::entrer($w, 10, 10, ['cle' => 'r:a']);
Stock::entrer($w, 10, 14, ['cle' => 'r:b']);
egal(12, Stock::variante($w)['cout_revient'], 'Coût moyen pondéré : (10×10 + 10×14) / 20 = 12');
leve(fn() => Stock::ajuster($w, -1, 'perte', []), 'motif', 'Une perte sans motif est refusée');
verifier(Stock::ajuster($w, -2, 'perte', ['motif' => 'Vol constaté', 'cle' => 'perte:1']), 'Perte de 2 avec motif');
egal(18, Stock::variante($w)['stock_physique'], 'Physique = 18');
Stock::reserver($w, 18, ['cle' => 'vente-ligne:20:reservation']);
leve(fn() => Stock::ajuster($w, -1, 'dommage', ['motif' => 'Tache']), 'réservées', 'On ne descend pas sous la quantité réservée');
egal(10, (int) valeur_sql('SELECT COUNT(*) FROM stock_mouvements WHERE variante_id IN (?, ?) AND boutique_id = ?', [$v, $w, boutique_id()]),
     'Chaque écriture réussie a laissé exactement un mouvement (6 + 4), les rejeux et refus aucun');

section('Caisse : mouvements, solde, idempotence');
$caisse = caisse_test('USD');
egal(0, Tresorerie::solde($caisse), 'Caisse vide au départ');
leve(fn() => Tresorerie::mouvement($caisse, 'sortie', 5, 'depense', ['motif' => 'Test']), 'Solde insuffisant', 'Décaisser d\'une caisse vide est refusé');
verifier(Tresorerie::mouvement($caisse, 'entree', 100, 'apport', ['cle' => 'apport:1', 'motif' => 'Fonds de départ']) > 0, 'Apport de 100 $');
verifier(Tresorerie::mouvement($caisse, 'entree', 100, 'apport', ['cle' => 'apport:1']) === null, 'Même clé : pas de second mouvement');
verifier(Tresorerie::mouvement($caisse, 'sortie', 30, 'avance_agent', ['cle' => 'avance:1']) > 0, 'Avance de 30 $');
verifier(Tresorerie::mouvement($caisse, 'sortie', 30, 'avance_agent', ['cle' => 'avance:1']) === null, 'Avance rejouée : aucun double décaissement');
egal(70, Tresorerie::solde($caisse), 'Solde = 70 $');
leve(fn() => Tresorerie::mouvement($caisse, 'entree', 0, 'apport'), 'supérieur à zéro', 'Montant nul refusé');

bdd()->prepare('INSERT INTO caisse_clotures (boutique_id, caisse_id, date_cloture, solde_theorique, montant_compte, ecart, utilisateur_id) VALUES (?, ?, CURDATE(), 70, 70, 0, ?)')
     ->execute([boutique_id(), $caisse, utilisateur_id()]);
leve(fn() => Tresorerie::mouvement($caisse, 'entree', 10, 'vente'), 'clôturée', 'Après la clôture du jour, plus de mouvement à cette date');
verifier(Tresorerie::mouvement($caisse, 'entree', 10, 'vente', ['date_operation' => date('Y-m-d 08:00:00', strtotime('+1 day'))]) > 0, 'Le lendemain, la caisse accepte de nouveau');

section('Opérations uniques (double clic, nouvelle tentative réseau)');
$jeton = jeton();
$compteur = 0;
[$deja, $ref] = Operation::unique('essai', function () use (&$compteur) { $compteur++; return 42; }, $jeton);
verifier(!$deja && $ref === '42', 'Premier envoi : exécuté');
[$deja, $ref] = Operation::unique('essai', function () use (&$compteur) { $compteur++; return 43; }, $jeton);
verifier($deja && $ref === '42' && $compteur === 1, 'Second envoi du même jeton : non exécuté, référence d\'origine renvoyée');
$jeton2 = jeton();
try {
    Operation::unique('essai', function () { throw new ErreurMetier('Refus'); }, $jeton2);
} catch (ErreurMetier $e) {
}
[$deja] = Operation::unique('essai', fn() => 1, $jeton2);
verifier(!$deja, 'Après une erreur, le jeton reste utilisable (rien n\'a été enregistré)');
leve(fn() => Operation::unique('essai', fn() => 1, 'pas-un-jeton'), 'Formulaire incomplet', 'Jeton absent ou mal formé refusé');

section('Permissions par rôle');
connecter_comme('vendeur');
verifier(peut('ventes.creer') && peut('paiements.encaisser'), 'Vendeur : ventes et encaissements');
verifier(!peut('stock.ajuster') && !peut('prix.modifier') && !peut('rapports.voir') && !peut('couts.voir'), 'Vendeur : ni ajustement, ni prix, ni rapports, ni coûts');
connecter_comme('livreur');
verifier(peut('livraisons.miennes') && !peut('livraisons.voir') && !peut('ventes.voir') && !peut('tableau.voir'), 'Livreur : uniquement ses livraisons');
egal(['mes-livraisons'], array_column(menu_application(), 'page'), 'Menu du livreur : une seule entrée');
connecter_comme('magasinier');
verifier(peut('appros.recevoir') && peut('stock.inventorier') && !peut('stock.ajuster') && !peut('ventes.creer'), 'Magasinier : réceptions et inventaires, sans validation');
connecter_comme('gerant');
verifier(peut('stock.ajuster') && peut('caisse.cloturer') && !peut('utilisateurs.gerer') && !peut('apports.gerer'), 'Gérant : gestion quotidienne, sans comptes ni apports');
connecter_comme('admin');
verifier(peut('utilisateurs.gerer') && peut('prix.modifier') && peut('rapports.voir'), 'Administrateur : tout');
egal(13, count(menu_application()), 'Menu de l\'administrateur : les 13 entrées du cahier des charges');

section('Étanchéité entre boutiques');
connecter_autre_boutique();
verifier(Stock::variante($v) === null, 'Une autre boutique ne voit pas la variante');
leve(fn() => Stock::entrer($v, 1, 1), 'introuvable', 'Ni ne peut y écrire un mouvement');
leve(fn() => Tresorerie::mouvement($caisse, 'entree', 5, 'apport'), 'introuvable', 'Ni toucher à la caisse d\'une autre boutique');
egal(0, count(Stock::rechercher('Chemise')), 'La recherche d\'articles ne traverse pas les boutiques');
connecter_comme('admin');
egal(1, count(Stock::rechercher('Chemise')), 'La boutique d\'origine retrouve son article');

section('Devises et saisies');
egal(28000, convertir(10, 'USD', 'CDF', 2800), '10 $ = 28 000 FC au taux 2 800');
egal(10, convertir(28000, 'CDF', 'USD', 2800), '28 000 FC = 10 $');
egal(1250.5, montant_saisi('1 250,50'), 'Montant « 1 250,50 » compris');
verifier(montant_saisi('-5') === null && montant_saisi('abc') === null, 'Montant négatif ou non numérique refusé');
verifier(entier_saisi('3') === 3 && entier_saisi('3,5') === null && entier_saisi('-1') === null, 'Quantités entières positives seulement');
egal('243976526633', normaliser_telephone('097 65 26 633'), 'Numéro congolais normalisé');

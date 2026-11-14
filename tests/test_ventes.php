<?php
// Ventes : scénarios de recette n° 2 (réserver, vendre, annuler, retourner : aucune double déduction, retour contrôlé)
// et n° 3 (acompte : solde exact, une nouvelle tentative ne duplique pas le paiement) du cahier des charges, puis
// remises, prix, devises, clôture, étanchéité, rôles — et enfin les mêmes parcours par HTTP sur le site local.

/** [physique, réservé, disponible] d'une variante. */
function etat_stock(int $variante_id): array {
    $v = Stock::variante($variante_id);
    return [(int) $v['stock_physique'], (int) $v['stock_reserve'], (int) $v['disponible']];
}

/** Vente d'essai « en attente » : $articles = [[variante_id, quantité, prix posté facultatif], …]. */
function vente_test(array $articles, array $entete = []): int {
    $lignes = [];
    foreach ($articles as $a) {
        $lignes[] = ['variante_id' => $a[0], 'quantite' => $a[1], 'prix' => $a[2] ?? ''];
    }
    return Vente::creer($entete + ['canal' => 'boutique', 'mode_remise' => 'boutique', 'devise' => 'USD'], $lignes);
}

function mouvements_stock(int $vente_id, string $type): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM stock_mouvements WHERE boutique_id = ? AND origine = ? AND origine_id = ? AND type = ?',
                            [boutique_id(), 'vente', $vente_id, $type]);
}

$caisse_usd = caisse_test('USD');
$caisse_cdf = caisse_test('CDF');

// ------------------------------------------------------------------------------------------------ Recette n° 2
section('Réserver puis vendre : aucune double déduction');
$chemise = variante_test('Chemise blanche', 10, 20, 8);
connecter_comme('vendeur');
$v1 = vente_test([[$chemise, 3]]);
$vente = Vente::trouver($v1);
verifier((bool) preg_match('/^V-\d{4}-\d{5}$/', $vente['numero']), 'Numéro de vente de la série V (' . $vente['numero'] . ')');
egal('en_attente', $vente['statut'], 'Enregistrer crée une commande en attente');
egal(60, $vente['total'], 'Total = 3 × 20 $');
egal([10, 0, 10], etat_stock($chemise), 'En attente : rien n\'est réservé (physique 10, réservé 0)');
egal('Chemise blanche — M', Vente::lignes($v1)[0]['designation'], 'La désignation de la variante est copiée sur la ligne');

Vente::confirmer($v1);
egal('confirmee', Vente::trouver($v1)['statut'], 'Confirmer passe la commande à « confirmée »');
egal([10, 3, 7], etat_stock($chemise), 'Confirmée : physique 10, réservé 3, disponible 7');
Vente::confirmer($v1);
egal([10, 3, 7], etat_stock($chemise), 'Confirmation rejouée : toujours 3 réservés');
egal(1, mouvements_stock($v1, 'reservation'), 'Une seule réservation dans le journal du stock');

Vente::remettre($v1);
$vente = Vente::trouver($v1);
egal([7, 0, 7], etat_stock($chemise), 'Remise : physique 7, réservé 0, disponible toujours 7 (pas de double déduction)');
verifier($vente['sortie_le'] !== null && $vente['statut_livraison'] === 'livree', 'La remise en boutique date la sortie et passe la vente à « remise »');
$ligne = Vente::lignes($v1)[0];
egal(8, $ligne['cout_unitaire'], 'Le coût de revient est figé sur la ligne à la sortie');
verifier((int) $ligne['quantite_sortie'] === 3 && (int) $ligne['quantite_reservee'] === 0, 'Quantité sortie 3, plus rien de réservé sur la ligne');

section('sortirStock() rejouée : sans effet');
Vente::sortirStock($v1);
Vente::remettre($v1);
egal([7, 0, 7], etat_stock($chemise), 'Stock inchangé après deux rejeux');
egal(1, mouvements_stock($v1, 'sortie'), 'Une seule sortie dans le journal du stock');
$en_attente = vente_test([[$chemise, 1]]);
leve(fn() => Vente::sortirStock($en_attente), 'Confirmez', 'Sortir le stock d\'une commande non confirmée est refusé');
egal([7, 0, 7], etat_stock($chemise), 'Et le stock n\'a pas bougé');

section('Annuler avant la sortie : réservation libérée');
connecter_comme('gerant');
$v2 = vente_test([[$chemise, 2]]);
Vente::confirmer($v2);
egal([7, 2, 5], etat_stock($chemise), 'Deux unités réservées');
leve(fn() => Vente::annuler($v2, '   '), 'motif', 'Annuler sans motif est refusé');
Vente::annuler($v2, 'Le client a changé d\'avis');
$vente = Vente::trouver($v2);
egal([7, 0, 7], etat_stock($chemise), 'Réservation libérée : disponible revenu à 7');
verifier($vente['statut'] === 'annulee' && $vente['motif_annulation'] === 'Le client a changé d\'avis' && $vente['annule_le'] !== null, 'Vente annulée, motif et date gardés');
egal(1, mouvements_stock($v2, 'liberation'), 'Une libération dans le journal du stock');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'vente.annuler' AND objet_id = ?", [boutique_id(), $v2]), 'L\'annulation est journalisée');
leve(fn() => Vente::annuler($v2, 'Encore'), 'déjà annulée', 'Annuler deux fois est refusé');
leve(fn() => Vente::confirmer($v2), 'annulée', 'Une vente annulée ne se confirme plus');
leve(fn() => Vente::encaisser($v2, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'annulée', 'Ni ne s\'encaisse');
Vente::annuler($en_attente, 'Essai terminé');
egal([7, 0, 7], etat_stock($chemise), 'Annuler une commande en attente ne touche pas au stock');

section('Annuler après la sortie : refusé');
leve(fn() => Vente::annuler($v1, 'Trop tard'), 'retour', 'Après la sortie, il faut un retour');
egal('confirmee', Vente::trouver($v1)['statut'], 'La vente reste confirmée');
egal([7, 0, 7], etat_stock($chemise), 'Le stock n\'a pas bougé');

section('Vente au-delà du disponible : refusée');
$pantalon = variante_test('Pantalon', 5, 30, 12);
$v3 = vente_test([[$chemise, 2], [$pantalon, 9]]);
leve(fn() => Vente::confirmer($v3), 'Stock insuffisant', 'Confirmer 9 pantalons quand 5 sont disponibles est refusé');
egal('en_attente', Vente::trouver($v3)['statut'], 'Rien n\'est confirmé');
egal([7, 0, 7], etat_stock($chemise), 'La première ligne n\'est pas restée réservée (tout ou rien)');
egal([5, 0, 5], etat_stock($pantalon), 'Le stock du pantalon est intact');
egal(0, (int) valeur_sql('SELECT COALESCE(SUM(quantite_reservee), 0) FROM vente_lignes WHERE vente_id = ?', [$v3]), 'Aucune quantité réservée sur les lignes');
Vente::annuler($v3, 'Stock insuffisant');

// ------------------------------------------------------------------------------------------------ Recette n° 3
section('Acompte : solde exact, même jeton rejoué → un seul paiement');
connecter_comme('vendeur');
$robe = variante_test('Robe wax', 6, 25, 10);
$v4 = vente_test([[$robe, 2]]);
Vente::confirmer($v4);
egal(50, Vente::reste(Vente::trouver($v4)), 'Reste à payer = 50 $ avant tout paiement');
egal('non_paye', Vente::trouver($v4)['statut_paiement'], 'Statut « non payé »');
$solde_avant = Tresorerie::solde($caisse_usd);
$jeton = jeton();
$encaisser = fn() => Vente::encaisser($v4, 20, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'jeton' => $jeton]);
[$deja, $paiement] = Operation::unique('paiement', $encaisser, $jeton);
verifier(!$deja && (int) $paiement > 0, 'Acompte de 20 $ encaissé');
$vente = Vente::trouver($v4);
egal(30, Vente::reste($vente), 'Reste à payer = 30 $');
egal('partiel', $vente['statut_paiement'], 'Statut « partiellement payé »');
[$deja, $rejoue] = Operation::unique('paiement', $encaisser, $jeton);
verifier($deja && $rejoue === $paiement, 'Même jeton renvoyé (double clic) : non exécuté, même paiement renvoyé');
egal((int) $paiement, Vente::encaisser($v4, 20, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'jeton' => $jeton]),
     'Même jeton passé directement au modèle (seconde ligne de défense) : le paiement d\'origine est renvoyé');
egal(30, Vente::reste(Vente::trouver($v4)), 'Reste à payer toujours 30 $');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$v4]), 'Un seul paiement en base');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?', [boutique_id(), "paiement:$paiement"]), 'Un seul mouvement de caisse (clé paiement:<id>)');
egal($solde_avant + 20, Tresorerie::solde($caisse_usd), 'La caisse a reçu 20 $, une seule fois');
$p = Vente::paiements($v4)[0];
verifier($p['auteur'] === 'Vendeur Test' && $p['caisse'] === 'Caisse USD' && $p['recu_par'] === 'caisse', 'Le paiement garde son auteur et sa caisse');

section('Montants refusés');
leve(fn() => Vente::encaisser($v4, 30.01, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'dépasse le reste', 'Un paiement supérieur au reste à payer (au centime) est refusé');
leve(fn() => Vente::encaisser($v4, 0, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'supérieur à zéro', 'Un montant nul est refusé');
leve(fn() => Vente::encaisser($v4, 10, 'USD', 'cheque', ['caisse_id' => $caisse_usd]), 'moyen', 'Un moyen de paiement inconnu est refusé');
leve(fn() => Vente::encaisser($v4, 10, 'USD', 'especes', []), 'caisse', 'Un encaissement sans caisse est refusé');
leve(fn() => Vente::encaisser($v4, 28000, 'CDF', 'especes', ['caisse_id' => $caisse_usd, 'taux' => 2800]), 'USD', 'Des francs ne s\'encaissent pas dans une caisse en dollars');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$v4]), 'Aucun de ces refus n\'a laissé de paiement');

section('Paiement en francs d\'une vente en dollars');
$paiement_cdf = Vente::encaisser($v4, 28000, 'CDF', 'especes', ['caisse_id' => $caisse_cdf, 'taux' => 2800]);
egal(10, valeur_sql('SELECT montant_vente FROM paiements WHERE id = ?', [$paiement_cdf]), '28 000 FC au taux de 2 800 comptent pour 10 $');
egal(20, Vente::reste(Vente::trouver($v4)), 'Reste à payer = 20 $');
egal(28000, Tresorerie::solde($caisse_cdf), 'La caisse en francs a reçu 28 000 FC');
egal('CDF', valeur_sql('SELECT devise FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?', [boutique_id(), "paiement:$paiement_cdf"]), 'Le mouvement de caisse est en francs');

section('Clôture automatique : seulement remise ET payée');
Vente::encaisser($v4, 20, 'USD', 'mobile_money', ['caisse_id' => $caisse_usd, 'reference' => 'MM-123']);
$vente = Vente::trouver($v4);
verifier($vente['statut_paiement'] === 'paye' && Vente::reste($vente) == 0.0, 'Vente entièrement payée');
egal('confirmee', $vente['statut'], 'Payée mais pas encore remise : pas clôturée');
leve(fn() => Vente::cloturer($v4), 'pas encore été remise', 'La clôture à la main dit pourquoi elle est impossible');
leve(fn() => Vente::encaisser($v4, 1, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'déjà entièrement payée', 'Plus rien à encaisser sur une vente soldée');
Vente::remettre($v4);
$vente = Vente::trouver($v4);
verifier($vente['statut'] === 'cloturee' && $vente['cloture_le'] !== null, 'Remise et payée : clôturée automatiquement');

$vente = Vente::trouver($v1);
verifier($vente['statut'] === 'confirmee' && $vente['statut_livraison'] === 'livree' && $vente['statut_paiement'] === 'non_paye',
         'Vente remise mais non payée : reste ouverte (une vente remise n\'est pas réglée pour autant)');
leve(fn() => Vente::cloturer($v1), 'reste', 'Clôture à la main refusée tant qu\'il reste à payer');
Vente::encaisser($v1, 60, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
egal('cloturee', Vente::trouver($v1)['statut'], 'Dès le dernier paiement, elle se clôture');

// ------------------------------------------------------------------------------------------------ Retours
section('Retour déclaré puis contrôlé (1 bon état, 1 endommagé)');
$ligne_v1 = (int) Vente::lignes($v1)[0]['id'];
$stock_avant = etat_stock($chemise);
$retour = Retour::declarer($v1, [$ligne_v1 => 2], 'Taille trop petite');
egal('declare', Retour::trouver($retour)['statut'], 'Retour déclaré');
egal($stock_avant, etat_stock($chemise), 'La déclaration ne remet rien en stock');
egal(0, Vente::trouver($v1)['total_retours'], 'Ni ne change la vente');
leve(fn() => Retour::declarer($v1, [$ligne_v1 => 2], 'Encore'), 'au plus 1', 'On ne déclare pas plus que sorti − retourné − déjà déclaré');
leve(fn() => Retour::declarer($v1, [], 'Rien'), 'au moins une quantité', 'Un retour vide est refusé');
leve(fn() => Retour::declarer($v2, [1 => 1], 'Vente annulée'), 'annulée', 'Pas de retour sur une vente annulée');
$ligne_retour = (int) Retour::lignes($retour)[0]['id'];
connecter_comme('vendeur');
verifier(!peut('ventes.annuler') && !peut('remboursements.faire'), 'Le vendeur ne peut ni contrôler un retour ni rembourser');
connecter_comme('gerant');
leve(fn() => Retour::controler($retour, [$ligne_retour => ['reintegree' => 1, 'endommagee' => 0]]), 'doit faire 2', 'Bon état + endommagé doit égaler la quantité déclarée');
egal($stock_avant, etat_stock($chemise), 'Contrôle refusé : stock inchangé');
Retour::controler($retour, [$ligne_retour => ['reintegree' => 1, 'endommagee' => 1]]);
egal([$stock_avant[0] + 1, $stock_avant[1], $stock_avant[2] + 1], etat_stock($chemise), 'Seule l\'unité en bon état revient en stock');
$m = bdd()->query("SELECT quantite, cout_unitaire FROM stock_mouvements WHERE cle = 'retour-ligne:$ligne_retour'")->fetch();
verifier($m && (int) $m['quantite'] === 1 && abs((float) $m['cout_unitaire'] - 8) < 0.001, 'Un mouvement « retour » d\'une unité, au coût figé à la sortie (8 $)');
$vente = Vente::trouver($v1);
egal(40, $vente['total_retours'], 'Total des retours = 2 × 20 $');
egal(2, Vente::lignes($v1)[0]['quantite_retournee'], 'Deux unités retournées sur la ligne (réintégrée + endommagée)');
egal(-40, Vente::reste($vente), 'Le client a payé 60 $ pour 20 $ dus : reste = −40 $');
egal(40, Vente::aRembourser($vente), 'Somme à rembourser : 40 $');
verifier($vente['statut_paiement'] === 'paye' && $vente['statut'] === 'confirmee', 'Statuts : payée, et rouverte tant que le remboursement n\'est pas fait');
leve(fn() => Retour::controler($retour, [$ligne_retour => ['reintegree' => 1, 'endommagee' => 1]]), 'déjà été contrôlé', 'Contrôler deux fois est refusé');
egal([$stock_avant[0] + 1, $stock_avant[1], $stock_avant[2] + 1], etat_stock($chemise), 'Aucune seconde réintégration');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'retour.controler' AND objet_id = ?", [boutique_id(), $retour]), 'Le contrôle est journalisé');

section('Remboursement après retour, plafonné');
leve(fn() => Vente::rembourser($v1, 40.01, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'dépasse', 'Rembourser plus que la somme due au client est refusé');
$solde_avant = Tresorerie::solde($caisse_usd);
$jeton = jeton();
$rembourser = fn() => Vente::rembourser($v1, 40, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'jeton' => $jeton]);
[$deja, $remboursement] = Operation::unique('remboursement', $rembourser, $jeton);
[$deja2] = Operation::unique('remboursement', $rembourser, $jeton);
verifier(!$deja && $deja2, 'Remboursement de 40 $ ; rejoué avec le même jeton : non exécuté');
egal($solde_avant - 40, Tresorerie::solde($caisse_usd), 'La caisse a rendu 40 $, une seule fois');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM paiements WHERE vente_id = ? AND sens = 'remboursement'", [$v1]), 'Un seul remboursement en base');
egal('remboursement_client', valeur_sql('SELECT nature FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?', [boutique_id(), "paiement:$remboursement"]), 'Mouvement de caisse « remboursement client »');
$vente = Vente::trouver($v1);
egal(40, $vente['montant_rembourse'], 'Montant remboursé = 40 $');
verifier($vente['statut_paiement'] === 'rembourse_partiel' && Vente::reste($vente) == 0.0, 'Statut « partiellement remboursé », plus rien à rendre');
egal('cloturee', $vente['statut'], 'La vente, soldée, est de nouveau clôturée');
leve(fn() => Vente::rembourser($v1, 1, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'rien à rembourser', 'Plus rien à rembourser ensuite');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'vente.rembourser' AND objet_id = ?", [boutique_id(), $v1]), 'Le remboursement est journalisé');

section('Annulation après un acompte : tout l\'encaissé est à rendre');
$v5 = vente_test([[$pantalon, 1]]);
Vente::encaisser($v5, 10, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
egal('partiel', Vente::trouver($v5)['statut_paiement'], 'Acompte sur une commande en attente');
Vente::annuler($v5, 'Commande abandonnée');
$vente = Vente::trouver($v5);
egal(10, Vente::aRembourser($vente), 'Vente annulée : 10 $ à rembourser');
Vente::rembourser($v5, 10, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
egal('rembourse', Vente::trouver($v5)['statut_paiement'], 'Tout l\'encaissé est rendu : « remboursé »');

// ------------------------------------------------------------------------------------------------ Remises, prix, taux
section('Remise : plafond du vendeur, libre pour le gérant');
$veste = variante_test('Veste', 20, 50, 20);
connecter_comme('vendeur');
leve(fn() => vente_test([[$veste, 2]], ['remise' => '6']), 'Remise trop élevée', 'Vendeur : 6 $ de remise sur 100 $ (plafond 5 %) refusés');
$v6 = vente_test([[$veste, 2]], ['remise' => '5']);
egal(95, Vente::trouver($v6)['total'], 'Vendeur : 5 $ de remise acceptés, total 95 $');
connecter_comme('gerant');
$v7 = vente_test([[$veste, 2]], ['remise' => '20']);
egal(80, Vente::trouver($v7)['total'], 'Gérant : 20 $ de remise acceptés, total 80 $');
leve(fn() => vente_test([[$veste, 1]], ['remise' => '60']), 'sous-total', 'Une remise supérieure au sous-total est refusée, même au gérant');
egal(2, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'vente.remise' AND objet_id IN (?, ?)", [boutique_id(), $v6, $v7]), 'Chaque remise est journalisée');

section('Prix et taux postés par le navigateur');
connecter_comme('vendeur');
$v8 = vente_test([[$veste, 1, '1']]);
egal(50, Vente::lignes($v8)[0]['prix_unitaire'], 'Vendeur : le prix posté (1 $) est ignoré, le prix du catalogue (50 $) est retenu');
$v9 = vente_test([[$veste, 1, '1']], ['devise' => 'CDF', 'taux' => '1']);
$vente = Vente::trouver($v9);
egal(2800, $vente['taux'], 'Vendeur : le taux posté (1) est ignoré, le taux du jour est retenu');
egal(140000, $vente['total'], 'Vente en francs : 50 $ × 2 800 = 140 000 FC');
connecter_comme('admin');
$v10 = vente_test([[$veste, 1, '45,50']]);
egal(45.5, Vente::lignes($v10)[0]['prix_unitaire'], 'Propriétaire (prix.modifier) : le prix saisi est retenu');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'vente.prix' AND objet_id = ?", [boutique_id(), $v10]), 'Le prix modifié est journalisé');
leve(fn() => vente_test([]), 'au moins un article', 'Une vente sans article est refusée');
leve(fn() => vente_test([[$veste, '0']]), 'quantité', 'Une quantité nulle est refusée');

section('Modifier : seulement une commande en attente');
connecter_comme('vendeur');
Vente::modifier($v8, ['canal' => 'whatsapp', 'mode_remise' => 'boutique', 'devise' => 'USD', 'notes' => 'Passe demain'], [['variante_id' => $veste, 'quantite' => 3]]);
$vente = Vente::trouver($v8);
verifier((float) $vente['total'] === 150.0 && $vente['canal'] === 'whatsapp' && count(Vente::lignes($v8)) === 1, 'Commande en attente modifiée : 3 vestes, 150 $');
Vente::confirmer($v8);
leve(fn() => Vente::modifier($v8, ['devise' => 'USD'], [['variante_id' => $veste, 'quantite' => 1]]), 'en attente', 'Une commande confirmée ne se modifie plus');
foreach ([$v6, $v7, $v8, $v9, $v10] as $id) {
    connecter_comme('gerant');
    Vente::annuler($id, 'Fin de l\'essai');
}
egal([20, 0, 20], etat_stock($veste), 'Après ces essais, le stock des vestes est intact');

// ------------------------------------------------------------------------------------------------ Vente comptoir
section('Vente comptoir : confirmer, remettre et encaisser en une seule transaction');
connecter_comme('vendeur');
$solde_avant = Tresorerie::solde($caisse_usd);
$jeton = jeton();
$v11 = Vente::comptoir(['devise' => 'USD'], [['variante_id' => $veste, 'quantite' => 2]], ['moyen' => 'especes', 'caisse_id' => $caisse_usd, 'jeton' => $jeton]);
$vente = Vente::trouver($v11);
verifier($vente['statut'] === 'cloturee' && $vente['statut_paiement'] === 'paye' && $vente['statut_livraison'] === 'livree', 'Vente remise, payée et clôturée d\'un geste');
egal([18, 0, 18], etat_stock($veste), 'Stock : 2 vestes sorties, rien de réservé');
egal($solde_avant + 100, Tresorerie::solde($caisse_usd), 'Caisse : + 100 $');
$nombre = (int) valeur_sql('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [boutique_id()]);
leve(fn() => Vente::comptoir(['devise' => 'USD'], [['variante_id' => $veste, 'quantite' => 2]], ['moyen' => 'especes', 'caisse_id' => $caisse_cdf]),
     'CDF', 'Caisse dans la mauvaise devise : la vente comptoir est refusée');
egal($nombre, (int) valeur_sql('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [boutique_id()]), 'Aucune vente enregistrée (tout ou rien)');
egal([18, 0, 18], etat_stock($veste), 'Le stock sorti puis annulé dans la transaction est revenu');
leve(fn() => Vente::comptoir(['devise' => 'USD'], [['variante_id' => $veste, 'quantite' => 19]], ['moyen' => 'especes', 'caisse_id' => $caisse_usd]),
     'Stock insuffisant', 'Vente comptoir au-delà du disponible refusée');
egal($solde_avant + 100, Tresorerie::solde($caisse_usd), 'La caisse n\'a rien reçu de ces ventes refusées');
$v12 = Vente::comptoir(['devise' => 'USD'], [['variante_id' => $veste, 'quantite' => 1]], ['moyen' => 'especes', 'caisse_id' => $caisse_usd, 'montant' => 20.0]);
$vente = Vente::trouver($v12);
verifier($vente['statut'] === 'confirmee' && $vente['statut_paiement'] === 'partiel' && Vente::reste($vente) == 30.0, 'Vente comptoir avec acompte : remise, 30 $ restent dus, pas clôturée');

// ------------------------------------------------------------------------------------------------ Clients et livraisons
section('Client de la vente');
if (class_exists('Client')) {
    $v13 = vente_test([[$veste, 1]], ['client_nom' => 'Aline Bahati', 'client_telephone' => '097 65 26 633']);
    $vente = Vente::trouver($v13);
    verifier((int) $vente['client_id'] > 0 && $vente['client_nom'] === 'Aline Bahati' && $vente['client_telephone'] === '243976526633', 'Nom et téléphone saisis : le client est créé et copié sur la vente');
    $v14 = vente_test([[$veste, 1]], ['client_nom' => 'Aline B.', 'client_telephone' => '+243 976 526 633']);
    egal((int) $vente['client_id'], (int) Vente::trouver($v14)['client_id'], 'Même numéro : le client existant est repris, pas de doublon');
    $v15 = vente_test([[$veste, 1]], ['client_id' => $vente['client_id']]);
    egal('Aline Bahati', Vente::trouver($v15)['client_nom'], 'Client choisi dans la recherche : son nom est copié');
    leve(fn() => vente_test([[$veste, 1]], ['client_nom' => 'Sans numéro', 'client_telephone' => '12']), 'téléphone', 'Un numéro de téléphone invalide est refusé');
    egal('', Vente::trouver($v8)['client_nom'], 'Le client reste facultatif au comptoir');
    egal(3, Vente::compter(['q' => 'Aline']), 'Recherche de la liste par nom de client');
    egal(3, Vente::compter(['q' => '097 65 26 633']), 'Recherche de la liste par téléphone');
    foreach ([$v13, $v14, $v15] as $id) {
        Vente::annuler($id, 'Fin de l\'essai');
    }
} else {
    echo "    IGNORÉ  le module Clients (classe Client) n'est pas encore livré : création du client non testée\n";
}

section('Vente à livrer');
if (class_exists('Livraison') && class_exists('Client')) {
    $coordonnees = ['mode_remise' => 'livraison', 'client_nom' => 'Bruno Kalume', 'client_telephone' => '0990001234', 'adresse' => 'Avenue du Lac 12',
                    'commune' => 'Ibanda', 'quartier' => 'Nyalukemba', 'repere' => 'Portail bleu', 'frais_livraison' => '3'];
    $nombre = (int) valeur_sql('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [boutique_id()]);
    leve(fn() => vente_test([[$veste, 1]], ['mode_remise' => 'livraison']), 'obligatoires', 'Livraison sans nom ni téléphone refusée');
    leve(fn() => vente_test([[$veste, 1]], ['adresse' => ''] + $coordonnees), 'adresse', 'Livraison sans adresse refusée');
    egal($nombre, (int) valeur_sql('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [boutique_id()]), 'Aucune vente enregistrée par ces refus');
    $v16 = vente_test([[$veste, 1]], $coordonnees);
    $vente = Vente::trouver($v16);
    egal(53, $vente['total'], 'Total = 50 $ + 3 $ de frais de livraison');
    $livraison = Livraison::deVente($v16);
    verifier($livraison !== null && $livraison['commune'] === 'Ibanda' && strlen($livraison['code_remise']) === 6, 'La livraison est créée dans la même transaction, avec son code de remise');
    Vente::confirmer($v16);
    leve(fn() => Vente::remettre($v16), 'livr', 'Une vente à livrer ne se remet pas au comptoir');
    leve(fn() => Vente::changerStatutLivraison($v16, 'livree'), 'pas encore sortie', '« Livrée » exige que la marchandise soit sortie du stock');
    connecter_comme('gerant');
    Vente::sortirStock($v16);
    Vente::changerStatutLivraison($v16, 'en_cours');
    egal([16, 0, 16], etat_stock($veste), 'Départ en livraison : sortie du stock, une seule fois');
    $livreur_id = $GLOBALS['comptes_test']['livreur']['id'];
    $solde_avant = Tresorerie::solde($caisse_usd);
    $paiement_livreur = Vente::encaisser($v16, 53, 'USD', 'especes', ['recu_par' => 'livreur', 'livreur_id' => $livreur_id, 'livraison_id' => (int) $livraison['id']]);
    egal(0, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?', [boutique_id(), "paiement:$paiement_livreur"]), 'Argent reçu par le livreur : aucun mouvement de caisse (il entrera au reversement)');
    egal($solde_avant, Tresorerie::solde($caisse_usd), 'Le solde de la caisse n\'a pas bougé');
    $vente = Vente::trouver($v16);
    verifier($vente['statut_paiement'] === 'paye' && $vente['statut'] === 'confirmee', 'Payée mais encore en cours de livraison : pas clôturée');
    Vente::changerStatutLivraison($v16, 'livree');
    egal('cloturee', Vente::trouver($v16)['statut'], 'changerStatutLivraison() refait le contrôle : livrée et payée, donc clôturée');

    connecter_comme('vendeur');
    $v17 = vente_test([[$veste, 1]], $coordonnees);
    Vente::confirmer($v17);
    connecter_comme('gerant');
    Vente::annuler($v17, 'Client injoignable');
    verifier(Livraison::deVente($v17) === null, 'Vente à livrer annulée avant le départ : sa livraison est supprimée');
    egal([16, 0, 16], etat_stock($veste), 'Et sa réservation libérée');
} else {
    echo "    IGNORÉ  le module Livraisons (classe Livraison) n'est pas encore livré : vente à livrer non testée\n";
}

// ------------------------------------------------------------------------------------------------ Frais de livraison et retours
section('Livraison jamais aboutie, tout revient : les frais de livraison ne sont pas dus');
if (class_exists('Livraison') && class_exists('Client')) {
    require_once __DIR__ . '/invariants.php';
    connecter_comme('gerant');
    $frais_annules = fn(int $id) => (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'vente.frais_livraison_annules' AND objet_id = ?", [boutique_id(), $id]);
    // 2 vestes à 50 $ + 3 $ de frais = 103 $ ; acompte de 10 $ en caisse ; la livraison échoue.
    $v18 = vente_test([[$veste, 2]], $coordonnees);
    Vente::confirmer($v18);
    Vente::sortirStock($v18);
    Vente::changerStatutLivraison($v18, 'en_cours');
    Vente::encaisser($v18, 10, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
    Vente::changerStatutLivraison($v18, 'echec');
    $ligne18 = (int) Vente::lignes($v18)[0]['id'];
    $r18 = Retour::declarer($v18, [$ligne18 => 1], 'Une veste rapportée par le livreur');
    Retour::controler($r18, [(int) Retour::lignes($r18)[0]['id'] => ['reintegree' => 1, 'endommagee' => 0]]);
    $vente = Vente::trouver($v18);
    egal([50.0, 0.0, 43.0], [(float) $vente['total_retours'], Vente::fraisLivraisonAnnules($vente), Vente::reste($vente)],
         'Une veste sur deux revenue : 50 $ de retours, les frais restent dus (reste 103 − 50 − 10 = 43 $)');
    egal(0, $frais_annules($v18), 'Tant que tout n\'est pas revenu, rien n\'est annulé');
    $jour = date('Y-m-d');
    $rapport_avant = ['ventes' => Rapport::ventes($jour, $jour), 'marge' => Rapport::marge($jour, $jour)];
    $r18b = Retour::declarer($v18, [$ligne18 => 1], 'La seconde veste, abîmée');
    Vente::changerStatutLivraison($v18, 'retour');
    Retour::controler($r18b, [(int) Retour::lignes($r18b)[0]['id'] => ['reintegree' => 0, 'endommagee' => 1]]);
    $vente = Vente::trouver($v18);
    egal([103.0, 100.0, 3.0], [(float) $vente['total_retours'], Vente::retoursMarchandises($vente), Vente::fraisLivraisonAnnules($vente)],
         'Tout est revenu et contrôlé (même endommagé) : 100 $ de marchandises + 3 $ de frais de livraison annulés');
    egal(0, Vente::du($vente), 'Le client ne doit plus rien');
    egal(10, Vente::aRembourser($vente), 'L\'acompte de 10 $ devient remboursable');
    verifier($vente['statut'] === 'confirmee' && $vente['statut_paiement'] === 'paye', 'La vente reste ouverte le temps de rendre l\'acompte');
    egal(1, $frais_annules($v18), 'L\'annulation des frais est journalisée une fois (vente.frais_livraison_annules)');
    // Rapports : la seconde veste (50 $) et les 3 $ de frais sortent du montant vendu ; les frais « à part » ne comptent plus
    // ceux qui sont annulés ; la veste revenue ENDOMMAGÉE sort du chiffre mais son coût (20 $) reste dans le coût des ventes.
    $rapport = ['ventes' => Rapport::ventes($jour, $jour), 'marge' => Rapport::marge($jour, $jour)];
    egal([-53.0, -3.0], [round($rapport['ventes']['montant'] - $rapport_avant['ventes']['montant'], 2), round($rapport['ventes']['frais_livraison'] - $rapport_avant['ventes']['frais_livraison'], 2)],
         'Rapport des ventes : montant vendu − 53 $ (veste + frais annulés), « dont frais de livraison » − 3 $');
    egal([-50.0, 0.0, -3.0], [round($rapport['marge']['ca'] - $rapport_avant['marge']['ca'], 2), round($rapport['marge']['cout'] - $rapport_avant['marge']['cout'], 2),
                              round($rapport['marge']['frais_livraison'] - $rapport_avant['marge']['frais_livraison'], 2)],
         'Rapport de marge : chiffre − 50 $, coût inchangé (la veste endommagée reste un coût), frais de livraison à part − 3 $');
    egal([1, 20.0], [$rapport['marge']['pertes_retours']['quantite'] - $rapport_avant['marge']['pertes_retours']['quantite'],
                     round($rapport['marge']['pertes_retours']['cout'] - $rapport_avant['marge']['pertes_retours']['cout'], 2)],
         'Rapport de marge : « Pertes sur retours endommagés » + 1 pièce, + 20 $');
    leve(fn() => Retour::controler($r18b, [(int) Retour::lignes($r18b)[0]['id'] => ['reintegree' => 0, 'endommagee' => 1]]), 'déjà été contrôlé', 'Contrôle rejoué : refusé');
    egal(103, Vente::trouver($v18)['total_retours'], 'Les frais ne sont comptés qu\'une fois : les retours ne dépassent pas le total de la vente');
    leve(fn() => Retour::declarer($v18, [$ligne18 => 1], 'Encore'), 'au plus 0', 'Plus rien à retourner sur cette vente');
    Vente::rembourser($v18, 10, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
    $vente = Vente::trouver($v18);
    verifier($vente['statut'] === 'cloturee' && $vente['statut_paiement'] === 'rembourse', 'Acompte rendu : la vente se clôture (« clôturée / remboursé »)');
    egal(texte_pdf('- ' . argent(3, 'USD')), texte_pdf(array_column(Recu::totaux($vente), 1, 0)['Frais de livraison annulés'] ?? ''), 'Le reçu montre « Frais de livraison annulés : − 3 $ »');

    // Livrée, payée, puis la veste est retournée : la course a eu lieu, les 3 $ de frais restent acquis.
    $r16 = Retour::declarer($v16, [(int) Vente::lignes($v16)[0]['id'] => 1], 'Trop grande');
    Retour::controler($r16, [(int) Retour::lignes($r16)[0]['id'] => ['reintegree' => 1, 'endommagee' => 0]]);
    $vente = Vente::trouver($v16);
    egal([50.0, 0.0, 50.0], [(float) $vente['total_retours'], Vente::fraisLivraisonAnnules($vente), Vente::aRembourser($vente)],
         'Livraison aboutie puis tout retourné : 50 $ à rendre, les 3 $ de frais de livraison restent dus et payés');
    egal(0, $frais_annules($v16), 'Aucun frais annulé pour une livraison qui a eu lieu');
    Vente::rembourser($v16, 50, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
    egal('cloturee', Vente::trouver($v16)['statut'], 'Les 50 $ rendus : la vente se clôture, 3 $ de frais encaissés');

    $violes = array_column(array_filter(invariants_globaux(bdd()), fn($r) => str_starts_with($r['nom'], 'Ventes') && $r['violations']), 'violations', 'nom');
    egal([], $violes, 'Les invariants des ventes tiennent (retours ≤ marchandises, ou + frais d\'une livraison jamais aboutie)');
    // Contre-épreuve : des « retours » au-delà des marchandises sur une vente LIVRÉE sont une anomalie que l'invariant voit.
    bdd()->prepare('UPDATE ventes SET total_retours = total WHERE id = ?')->execute([$v16]);
    $violes = array_filter(invariants_globaux(bdd()), fn($r) => str_starts_with($r['nom'], 'Ventes : sous-total') && $r['violations']);
    egal(1, count($violes), 'Contre-épreuve : des frais « annulés » sur une vente livrée sont signalés par l\'invariant');
    bdd()->prepare('UPDATE ventes SET total_retours = 50 WHERE id = ?')->execute([$v16]);
} else {
    echo "    IGNORÉ  modules Livraisons ou Clients absents : frais de livraison annulés non testés\n";
}

// ------------------------------------------------------------------------------------------------ Antidatage
section('Antidatage d\'un paiement : ' . Vente::ANTIDATAGE_JOURS . ' jours au plus sans caisse.gerer');
$il_y_a = fn(int $jours) => date('Y-m-d', strtotime("-$jours days")) . ' 10:00';
connecter_comme('vendeur');
verifier(!peut('caisse.gerer') && Vente::ANTIDATAGE_JOURS === 2, 'Le vendeur n\'a pas caisse.gerer ; la limite est de 2 jours');
$v_date = vente_test([[$veste, 1]]);
$solde_avant = Tresorerie::solde($caisse_usd);
leve(fn() => Vente::encaisser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => $il_y_a(3)]), 'remonter',
     'Vendeur : paiement daté d\'il y a 3 jours refusé');
leve(fn() => Vente::encaisser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => date('Y-m-d', strtotime('-30 days'))]), 'remonter',
     'Vendeur : paiement daté d\'il y a 30 jours refusé');
verifier((int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$v_date]) === 0 && abs(Tresorerie::solde($caisse_usd) - $solde_avant) < 0.005,
         'Refus : ni paiement ni mouvement de caisse');
$p = Vente::encaisser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => $il_y_a(2)]);
egal($il_y_a(2) . ':00', valeur_sql('SELECT date_paiement FROM paiements WHERE id = ?', [$p]), 'Vendeur : paiement daté d\'il y a 2 jours accepté, à cette date');
verifier(Vente::encaisser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => date('Y-m-d', strtotime('+1 day'))]) > 0,
         'Vendeur : la date au lendemain reste permise (après une clôture)');
connecter_comme('gerant');
verifier(peut('caisse.gerer') && Vente::dateLaPlusAncienne() === null, 'Le gérant a caisse.gerer : pas de limite');
$p = Vente::encaisser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => $il_y_a(10)]);
egal($il_y_a(10) . ':00', valeur_sql('SELECT date_paiement FROM paiements WHERE id = ?', [$p]), 'Gérant : paiement daté d\'il y a 10 jours accepté (inchangé)');
Vente::annuler($v_date, 'Fin de l\'essai d\'antidatage');
egal(15, Vente::aRembourser(Vente::trouver($v_date)), 'Vente annulée : les 15 $ encaissés sont à rembourser');
connecter_comme('vendeur');
leve(fn() => Vente::rembourser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => $il_y_a(3)]), 'remonter',
     'Sans caisse.gerer : remboursement daté d\'il y a 3 jours refusé');
egal(0, (int) valeur_sql("SELECT COUNT(*) FROM paiements WHERE vente_id = ? AND sens = 'remboursement'", [$v_date]), 'Refus : aucun remboursement écrit');
connecter_comme('gerant');
// Il y a 3 jours, la caisse ne contenait que les 5 $ encaissés à la date d'il y a 10 jours : le remboursement antidaté ne peut pas dépasser cette somme.
$p = Vente::rembourser($v_date, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd, 'date_paiement' => $il_y_a(3)]);
egal($il_y_a(3) . ':00', valeur_sql('SELECT date_paiement FROM paiements WHERE id = ?', [$p]), 'Gérant : remboursement daté d\'il y a 3 jours accepté');
Vente::rembourser($v_date, 10, 'USD', 'especes', ['caisse_id' => $caisse_usd]);
egal('rembourse', Vente::trouver($v_date)['statut_paiement'], 'Tout est rendu : la vente d\'essai est « remboursée »');

// ------------------------------------------------------------------------------------------------ Liste, reçu
section('Liste et reçu');
$comptes = Vente::comptesParStatut();
egal((int) valeur_sql('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [boutique_id()]), array_sum($comptes), 'Les onglets par statut couvrent toutes les ventes');
egal($comptes['annulee'] ?? 0, Vente::compter(['statut' => 'annulee']), 'Filtre par statut de commande');
egal(1, Vente::compter(['q' => Vente::trouver($v4)['numero']]), 'Recherche par numéro');
egal(1, count(Vente::lister(['paiement' => 'partiel'])), 'Filtre par statut de paiement (la vente comptoir avec acompte)');
egal(array_sum($comptes), Vente::compter(['du' => date('Y-m-d'), 'au' => date('Y-m-d')]), 'Filtre par période : toutes sont d\'aujourd\'hui');
egal(0, Vente::compter(['du' => '2020-01-01', 'au' => '2020-01-31']), 'Aucune en janvier 2020');
$pdf = Recu::pdf(Vente::trouver($v4));
verifier(str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, '/MediaBox [0 0 420.00 595.00]') && str_ends_with(trim($pdf), '%%EOF'), 'Le reçu est un PDF d\'une page A5 portrait (420 × 595 points)');
verifier(str_starts_with(Recu::pdf(Vente::trouver($v2)), '%PDF') && str_starts_with(Recu::pdf(Vente::trouver($v9)), '%PDF'), 'Reçu d\'une vente annulée et d\'une vente en francs : produits sans erreur');
$totaux = array_column(Recu::totaux(Vente::trouver($v12)), 1, 0);
egal(texte_pdf(argent(30, 'USD')), texte_pdf($totaux['Reste à payer'] ?? ''), 'Le reçu affiche le reste à payer (30 $ sur la vente avec acompte)');

// ------------------------------------------------------------------------------------------------ Étanchéité, rôles
section('Étanchéité avec une autre boutique');
$autre = connecter_autre_boutique();
verifier(Vente::trouver($v1) === null, 'Une autre boutique ne trouve pas la vente');
egal([], Vente::lignes($v1), 'Ni ses lignes');
egal([], Vente::paiements($v1), 'Ni ses paiements');
egal(0, Vente::compter(), 'Sa liste des ventes est vide');
verifier(Retour::trouver($retour) === null && Retour::compter() === 0, 'Elle ne voit aucun retour');
leve(fn() => Vente::encaisser($v12, 5, 'USD', 'especes', ['caisse_id' => $caisse_usd]), 'introuvable', 'Elle ne peut pas encaisser sur la vente');
leve(fn() => Vente::sortirStock($v12), 'introuvable', 'Ni sortir son stock');
leve(fn() => Vente::annuler($v12, 'Intrusion'), 'introuvable', 'Ni l\'annuler');
leve(fn() => Vente::changerStatutLivraison($v12, 'retour'), 'introuvable', 'Ni changer son statut de livraison');
leve(fn() => Retour::declarer($v12, [1 => 1], 'Intrusion'), 'introuvable', 'Ni déclarer un retour');
leve(fn() => Retour::controler($retour, []), 'introuvable', 'Ni contrôler un retour');
leve(fn() => vente_test([[$veste, 1]]), 'introuvable', 'Ni vendre un article de la première boutique');
connecter_comme('admin');
egal(30, Vente::reste(Vente::trouver($v12)), 'La vente visée est intacte');

section('Rôles');
connecter_comme('livreur');
verifier(!peut('ventes.voir') && !peut('ventes.creer') && !peut('paiements.encaisser') && !peut('ventes.annuler') && !peut('remboursements.faire'), 'Le livreur n\'a aucune permission du module Ventes');
connecter_comme('magasinier');
verifier(!peut('ventes.voir') && !peut('ventes.creer'), 'Le magasinier non plus');
connecter_comme('vendeur');
verifier(peut('ventes.voir') && peut('ventes.creer') && peut('paiements.encaisser') && !peut('ventes.annuler') && !peut('remises.accorder') && !peut('prix.modifier'), 'Vendeur : vend et encaisse, sans annuler ni dépasser le plafond de remise');
connecter_comme('gerant');
verifier(peut('ventes.annuler') && peut('remises.accorder') && peut('remboursements.faire') && !peut('prix.modifier'), 'Gérant : annule, accorde les remises, rembourse');
connecter_comme('admin');

// ------------------------------------------------------------------------------------------------ Par HTTP (site local, boutique de démonstration)
require_once __DIR__ . '/http.php';

/**
 * Exécute du code PHP sur la base RÉELLE du site (et non la base jetable du test), en tant que propriétaire de la
 * boutique de démonstration : sert à préparer un article d'essai et à compter ce que les requêtes HTTP ont écrit.
 */
function sur_la_base_du_site(string $code): string {
    $racine = var_export(dirname(__DIR__), true);
    $script = tempnam(sys_get_temp_dir(), 'dkn') . '.php';
    file_put_contents($script, "<?php\nrequire $racine . '/core/fonctions.php';\nrequire $racine . '/config/Connexion.php';\n"
        . "spl_autoload_register(function (\$c) { foreach (['models', 'core'] as \$d) { \$f = $racine . \"/\$d/\$c.php\"; if (is_file(\$f)) { require \$f; return; } } });\n"
        . "\$_SESSION = []; \$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
        . "\$b = bdd()->query('SELECT id FROM boutiques WHERE demo = 1 ORDER BY id LIMIT 1')->fetchColumn();\nif (!\$b) { exit(3); }\n"
        . "\$st = bdd()->prepare(\"SELECT id, nom_complet, telephone FROM utilisateurs WHERE boutique_id = ? AND FIND_IN_SET('admin', roles) ORDER BY id LIMIT 1\");\n"
        . "\$st->execute([\$b]); \$u = \$st->fetch();\n"
        . "\$_SESSION['utilisateur'] = ['id' => \$u['id'], 'nom' => \$u['nom_complet'], 'telephone' => \$u['telephone'], 'roles' => ['admin'], 'boutique_id' => (int) \$b, 'plateforme' => false];\n"
        . $code . "\n");
    $base_test = getenv('DUKANI_BDD');
    putenv('DUKANI_BDD');   // le processus enfant doit lire la base du site
    $sortie = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script));
    putenv('DUKANI_BDD=' . $base_test);
    @unlink($script);
    return trim($sortie);
}

section('Par HTTP : pages, droits, reçu PDF, double envoi d\'un paiement');
$comptes_demo = ClientHttp::comptesDemo();
$essai = (new ClientHttp())->get('connexion');
if ($essai['code'] !== 200 || !isset($comptes_demo['admin'], $comptes_demo['vendeur'], $comptes_demo['livreur'])) {
    echo "    IGNORÉ  site local injoignable (HTTP {$essai['code']}) ou comptes de démonstration absents : essais HTTP NON exécutés\n";
    return;
}
// Article d'essai de la boutique de démonstration (référence TEST-VENTES, 10 $), avec assez de stock pour ces essais.
$variante_demo = (int) sur_la_base_du_site(<<<'PHP'
$st = bdd()->prepare("SELECT v.id FROM variantes v JOIN articles a ON a.id = v.article_id WHERE v.boutique_id = ? AND a.reference = 'TEST-VENTES' ORDER BY v.id LIMIT 1");
$st->execute([$b]);
$id = (int) $st->fetchColumn();
if (!$id) {
    bdd()->prepare("INSERT INTO articles (boutique_id, reference, designation) VALUES (?, 'TEST-VENTES', 'Article d''essai (tests du module Ventes)')")->execute([$b]);
    bdd()->prepare("INSERT INTO variantes (boutique_id, article_id, taille, prix_achat, prix_vente) VALUES (?, ?, 'U', 4, 10)")->execute([$b, bdd()->lastInsertId()]);
    $id = (int) bdd()->lastInsertId();
}
bdd()->prepare('UPDATE variantes SET prix_vente = 10, archive = 0 WHERE id = ?')->execute([$id]);
if ((int) Stock::variante($id)['disponible'] < 10) {
    Stock::entrer($id, 20, 4, ['motif' => 'Stock des essais HTTP du module Ventes', 'origine' => 'manuel']);
}
echo $id;
PHP);
verifier($variante_demo > 0, 'Article d\'essai TEST-VENTES prêt dans la boutique de démonstration');
if ($variante_demo <= 0) {
    return;
}
$sans_erreur = function (array $r, string $quoi, int $code = 200): void {
    $erreurs = ClientHttp::erreursPhp($r['corps']);
    verifier($r['code'] === $code && !$erreurs, "$quoi : HTTP $code, aucune erreur PHP" . ($r['code'] !== $code ? " (obtenu : {$r['code']})" : '') . ($erreurs ? ' (' . $erreurs[0] . ')' : ''));
};
$identifiant = fn(array $r): int => preg_match('/[?&]id=(\d+)/', $r['adresse'], $m) ? (int) $m[1] : 0;

// Vendeur : pages, vente confirmée avec un prix falsifié, acompte envoyé deux fois avec le même jeton.
$vendeur = new ClientHttp();
$vendeur->connecter(...$comptes_demo['vendeur']);
$sans_erreur($vendeur->get('ventes'), 'Vendeur, liste des ventes');
$sans_erreur($vendeur->get('ventes', ['statut' => 'confirmee', 'paiement' => 'partiel', 'periode' => 'mois', 'q' => 'V-']), 'Vendeur, liste filtrée');
$sans_erreur($vendeur->get('retours'), 'Vendeur, liste des retours');
$formulaire = $vendeur->get('vente-nouvelle');
$sans_erreur($formulaire, 'Vendeur, formulaire de vente');
verifier(str_contains($formulaire['corps'], 'data-brouillon="vente-nouvelle"') && str_contains($formulaire['corps'], 'data-controle-stock') && !preg_match('/\sstyle="|<style|onclick=/', $formulaire['corps']),
         'Formulaire : brouillon local, contrôle du stock, aucun style ni script en ligne');
$r = $vendeur->post('vente-nouvelle', ['canal' => 'boutique', 'mode_remise' => 'boutique', 'devise' => 'USD', 'suite' => 'confirmer',
                                       'lignes' => [['variante_id' => $variante_demo, 'libelle' => 'essai', 'quantite' => '1', 'prix' => '0,01']],
                                       'jeton' => $vendeur->jeton($formulaire['corps'])]);
$vente_http = $identifiant($r);
$sans_erreur($r, 'Vendeur, vente enregistrée et confirmée (fiche affichée)');
verifier($vente_http > 0 && str_contains($r['adresse'], 'page=vente&'), 'Après l\'envoi, redirection vers la fiche de la vente');
verifier(str_contains($r['corps'], argent(10, 'USD')) && !str_contains($r['corps'], '0,01'), 'Prix posté falsifié (0,01 $) ignoré par HTTP : la vente vaut 10 $');
verifier(!str_contains($r['corps'], 'Coût unitaire') && !str_contains($r['corps'], 'titre-marge'), 'Le vendeur ne voit ni coût ni marge');
$caisse_demo = preg_match('/<option value="(\d+)" data-devise="USD" data-type="caisse"/', $r['corps'], $m) ? (int) $m[1] : 0;
$jeton_paiement = $vendeur->jeton($r['corps'], 'fenetre-paiement');
verifier($caisse_demo > 0 && $jeton_paiement !== '', 'La fiche propose la fenêtre d\'encaissement (caisse en dollars, jeton d\'opération)');
$paiement_http = ['vente_id' => $vente_http, 'formulaire' => 'paiement', 'montant' => '4', 'devise' => 'USD', 'moyen' => 'especes',
                  'caisse_id' => $caisse_demo, 'jeton' => $jeton_paiement];
$r1 = $vendeur->post('vente-paiement', $paiement_http);
$r2 = $vendeur->post('vente-paiement', $paiement_http);
verifier(in_array('succes', array_column(ClientHttp::flashs($r1['corps']), 'type'), true), 'Premier envoi : paiement de 4 $ encaissé');
verifier(in_array('info', array_column(ClientHttp::flashs($r2['corps']), 'type'), true) && str_contains($r2['corps'], 'déjà enregistré'), 'Second envoi du même jeton : « déjà enregistré »');
egal('1|1', sur_la_base_du_site("\$st = bdd()->prepare('SELECT COUNT(*), MIN(id) FROM paiements WHERE vente_id = ? AND boutique_id = ?'); \$st->execute([$vente_http, \$b]); [\$n, \$p] = \$st->fetch(PDO::FETCH_NUM);\n"
    . "\$st = bdd()->prepare('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?'); \$st->execute([\$b, 'paiement:' . \$p]); echo \$n . '|' . \$st->fetchColumn();"),
     'En base : une seule ligne de paiement et un seul mouvement de caisse');
verifier(substr_count($r2['corps'], 'data-libelle="Enregistré par"') === 1 && str_contains($r2['corps'], argent(6, 'USD')), 'La fiche montre un seul paiement et 6 $ de reste à payer');
$r = $vendeur->post('vente-paiement', ['montant' => '7', 'jeton' => $vendeur->jeton($r2['corps'], 'fenetre-paiement')] + $paiement_http);
verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && str_contains($r['corps'], 'dépasse le reste'), 'Paiement de 7 $ pour 6 $ dus : refusé avec son message');
// Antidatage : sans caisse.gerer, pas de paiement daté de plus de 2 jours — refusé par le serveur, rien n'est écrit.
verifier(str_contains($r['corps'], 'min="' . date('Y-m-d', strtotime('-' . Vente::ANTIDATAGE_JOURS . ' days')) . 'T00:00"') && str_contains($r['corps'], 'Au plus tôt le'),
         'Vendeur : le champ de date du paiement annonce la limite (attribut min et aide)');
$r = $vendeur->post('vente-paiement', ['montant' => '1', 'date_paiement' => date('Y-m-d', strtotime('-5 days')) . 'T10:00',
                                        'jeton' => $vendeur->jeton($r['corps'], 'fenetre-paiement')] + $paiement_http);
verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && str_contains($r['corps'], 'remonter à plus de'),
         'Vendeur : paiement daté d\'il y a 5 jours refusé avec son message');
egal('1', sur_la_base_du_site("\$st = bdd()->prepare('SELECT COUNT(*) FROM paiements WHERE vente_id = ? AND boutique_id = ?'); \$st->execute([$vente_http, \$b]); echo \$st->fetchColumn();"),
     'En base : toujours un seul paiement sur cette vente');
$r = $vendeur->post('vente-action', ['id' => $vente_http, 'action' => 'annuler', 'motif' => 'Essai']);
verifier($r['code'] === 403, 'Le vendeur ne peut pas annuler une vente (403)');
$r = $vendeur->post('vente-rembourser', $paiement_http);
verifier($r['code'] === 403, 'Ni rembourser (403)');

// Reçu PDF.
$recu = $vendeur->get('vente-recu', ['id' => $vente_http]);
verifier($recu['code'] === 200 && str_starts_with($recu['type'], 'application/pdf') && str_starts_with($recu['corps'], '%PDF'), 'Le reçu répond en application/pdf');
$recu = $vendeur->get('vente-recu', ['id' => $vente_http, 'telecharger' => 1]);
verifier($recu['code'] === 200 && str_starts_with($recu['type'], 'application/pdf'), 'Le reçu se télécharge aussi (&telecharger=1)');
verifier($vendeur->get('vente', ['id' => 99999999])['code'] === 404 && $vendeur->get('vente-recu', ['id' => 99999999])['code'] === 404, 'Vente inconnue : 404 (fiche et reçu)');

// Livreur : aucune page du module.
$livreur = new ClientHttp();
$livreur->connecter(...$comptes_demo['livreur']);
$refus = [];
foreach (['ventes' => [], 'vente' => ['id' => $vente_http], 'vente-nouvelle' => [], 'vente-modifier' => ['id' => $vente_http], 'vente-recu' => ['id' => $vente_http],
          'retours' => [], 'retour' => ['vente' => $vente_http]] as $page => $params) {
    $refus[$page] = $livreur->get($page, $params)['code'];
}
verifier(array_unique(array_values($refus)) === [403], 'Livreur : 403 sur les sept pages du module (' . implode(', ', array_keys($refus)) . ')');
verifier($livreur->post('vente-paiement', $paiement_http)['code'] === 403 && $livreur->post('vente-action', ['id' => $vente_http, 'action' => 'remettre'])['code'] === 403
         && $livreur->post('vente-nouvelle', ['suite' => 'comptoir'])['code'] === 403, 'Livreur : 403 aussi sur les envois (paiement, remise, nouvelle vente)');

// Propriétaire : remise, retour déclaré puis contrôlé, remboursement ; commande en attente modifiée puis annulée.
$admin = new ClientHttp();
$admin->connecter(...$comptes_demo['admin']);
$sans_erreur($admin->get('ventes'), 'Propriétaire, liste des ventes');
$fiche = $admin->get('vente', ['id' => $vente_http]);
$sans_erreur($fiche, 'Propriétaire, fiche de la vente');
verifier(str_contains($fiche['corps'], 'Coût unitaire') && str_contains($fiche['corps'], 'titre-marge'), 'Le propriétaire voit le coût et la marge');
$r = $admin->post('vente-action', ['id' => $vente_http, 'action' => 'remettre']);
$sans_erreur($r, 'Propriétaire, remise au client');
verifier(str_contains($r['corps'], 'Il reste') && str_contains($r['corps'], 'Mouvements de stock'), 'Articles remis : la fiche rappelle le reste à payer');
$formulaire = $admin->get('retour', ['vente' => $vente_http]);
$sans_erreur($formulaire, 'Propriétaire, formulaire de retour');
$ligne_http = preg_match('/name="quantites\[(\d+)\]"/', $formulaire['corps'], $m) ? (int) $m[1] : 0;
$r = $admin->post('retour', ['action' => 'declarer', 'vente_id' => $vente_http, 'motif' => 'Essai automatique', 'quantites' => [$ligne_http => '1'],
                             'jeton' => $admin->jeton($formulaire['corps'])], ['vente' => $vente_http]);
$retour_http = $identifiant($r);
$sans_erreur($r, 'Propriétaire, retour déclaré (fiche du retour, à contrôler)');
$ligne_retour_http = preg_match('/name="controle\[(\d+)\]\[reintegree\]"/', $r['corps'], $m) ? (int) $m[1] : 0;
verifier($retour_http > 0 && $ligne_retour_http > 0, 'La fiche du retour propose son contrôle');
$sans_erreur($admin->get('retours'), 'Propriétaire, retours à contrôler');
$r = $admin->post('retour', ['action' => 'controler', 'id' => $retour_http, 'controle' => [$ligne_retour_http => ['reintegree' => '1', 'endommagee' => '0']],
                             'jeton' => $admin->jeton($r['corps'])], ['id' => $retour_http]);
$sans_erreur($r, 'Propriétaire, retour contrôlé (retour à la fiche de la vente)');
verifier(str_contains($r['corps'], 'à rembourser au client') && str_contains($r['corps'], 'fenetre-remboursement'), 'Retour contrôlé : la fiche affiche la somme à rembourser (4 $ payés, plus rien de dû)');
$sans_erreur($admin->get('retour', ['id' => $retour_http]), 'Propriétaire, fiche du retour contrôlé');
$r = $admin->post('vente-rembourser', ['vente_id' => $vente_http, 'formulaire' => 'remboursement', 'montant' => '4', 'devise' => 'USD', 'moyen' => 'especes',
                                       'caisse_id' => $caisse_demo, 'jeton' => $admin->jeton($r['corps'], 'fenetre-remboursement')]);
$sans_erreur($r, 'Propriétaire, remboursement de 4 $');
verifier(str_contains($r['corps'], 'Clôturée') && str_contains($r['corps'], 'Partiellement remboursé') === false && str_contains($r['corps'], 'Remboursé'), 'Vente retournée et remboursée : « remboursé » et clôturée');

$formulaire = $admin->get('vente-nouvelle');
$r = $admin->post('vente-nouvelle', ['canal' => 'telephone', 'mode_remise' => 'boutique', 'devise' => 'USD', 'suite' => 'enregistrer', 'remise' => '2',
                                     'lignes' => [['variante_id' => $variante_demo, 'quantite' => '2', 'prix' => '9']], 'jeton' => $admin->jeton($formulaire['corps'])]);
$attente_http = $identifiant($r);
$sans_erreur($r, 'Propriétaire, commande enregistrée en attente');
verifier(str_contains($r['corps'], argent(16, 'USD')), 'Propriétaire : prix saisi (9 $) et remise (2 $) retenus, total 16 $');
$formulaire = $admin->get('vente-modifier', ['id' => $attente_http]);
$sans_erreur($formulaire, 'Propriétaire, formulaire de modification');
$r = $admin->post('vente-modifier', ['id' => $attente_http, 'canal' => 'whatsapp', 'mode_remise' => 'boutique', 'devise' => 'USD', 'suite' => 'enregistrer',
                                     'lignes' => [['variante_id' => $variante_demo, 'quantite' => '1', 'prix' => '']], 'jeton' => $admin->jeton($formulaire['corps'])],
                  ['id' => $attente_http]);
$sans_erreur($r, 'Propriétaire, commande modifiée');
verifier(str_contains($r['corps'], 'Commande modifiée') && str_contains($r['corps'], 'WhatsApp'), 'La fiche reflète la modification');
$r = $admin->post('vente-nouvelle', ['canal' => 'boutique', 'mode_remise' => 'boutique', 'devise' => 'USD', 'suite' => 'confirmer',
                                     'lignes' => [['variante_id' => $variante_demo, 'quantite' => '100000']], 'jeton' => $admin->jeton($admin->get('vente-nouvelle')['corps'])]);
verifier(str_contains($r['adresse'], 'page=vente-nouvelle') && str_contains($r['corps'], 'Stock insuffisant') && str_contains($r['corps'], 'value="100000"'),
         'Stock insuffisant par HTTP : retour au formulaire, message affiché, saisie conservée');
$r = $admin->post('vente-action', ['id' => $attente_http, 'action' => 'annuler', 'motif' => '', 'formulaire' => 'annulation']);
verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && !str_contains($r['corps'], 'Vente annulée le'), 'Annulation sans motif refusée par HTTP');
$r = $admin->post('vente-action', ['id' => $attente_http, 'action' => 'annuler', 'motif' => 'Fin des essais automatiques', 'formulaire' => 'annulation']);
$sans_erreur($r, 'Propriétaire, commande annulée');
verifier(str_contains($r['corps'], 'Vente annulée'), 'La fiche affiche l\'annulation et son motif');
$sans_erreur($admin->get('ventes', ['statut' => 'annulee']), 'Propriétaire, onglet des ventes annulées');

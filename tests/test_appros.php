<?php
// Approvisionnements : achat, réception contrôlée, coût de revient, règlements, annulation, permissions, étanchéité.

/** Achat validé (statut « acheté ») du jour, en tant que compte connecté. $lignes : [[variante_id, quantité, prix], …]. */
function achat_test(array $lignes, array $frais = [], array $plus = []): int {
    return Appro::creer($plus + ['date_achat' => date('Y-m-d'), 'devise' => 'USD', 'taux' => 2800, 'statut' => 'achete'],
        array_map(fn($l) => ['variante_id' => $l[0], 'quantite' => $l[1], 'prix_unitaire' => $l[2]], $lignes),
        array_map(fn($f) => ['type' => $f[0], 'libelle' => $f[1], 'montant' => $f[2]], $frais));
}

/** Identifiant de la ligne d'un achat pour une variante. */
function ligne_test(int $appro_id, int $variante_id): int {
    return (int) valeur_sql('SELECT id FROM appro_lignes WHERE appro_id = ? AND variante_id = ?', [$appro_id, $variante_id]);
}

function stock_test(int $variante_id): int {
    return (int) Stock::variante($variante_id)['stock_physique'];
}

bdd()->prepare('INSERT INTO fournisseurs (boutique_id, nom) VALUES (?, ?)')->execute([boutique_id(), 'Grossiste Kivu']);
$fournisseur = (int) bdd()->lastInsertId();
bdd()->prepare('INSERT INTO agents (boutique_id, nom, fonction) VALUES (?, ?, ?)')->execute([boutique_id(), 'Patient Acheteur', 'Acheteur']);
$acheteur = (int) bdd()->lastInsertId();

section('Recette n° 1 : acheter 10, recevoir 8, puis 2');
connecter_comme('magasinier');
$chemise = variante_test('Chemise recette', 0, 20, 0);
$achat = achat_test([[$chemise, 10, 10]], [], ['fournisseur_id' => $fournisseur, 'acheteur_id' => $acheteur]);
$a = Appro::trouver($achat);
verifier(preg_match('/^A-\d{4}-00001$/', $a['numero']) === 1, 'Numéro continu A-AAAA-00001 (' . $a['numero'] . ')');
egal('Grossiste Kivu', $a['fournisseur'], 'Fournisseur rattaché');
egal('Patient Acheteur', $a['acheteur'], 'Agent acheteur rattaché');
egal('achete', $a['statut'], 'Statut « acheté »');
egal(100, $a['total_articles'], 'Total des articles : 10 × 10 $ = 100 $');
egal(0, stock_test($chemise), 'Un achat n\'augmente pas le stock');
egal(10, $a['reste_a_recevoir'], '10 pièces à recevoir');

$ligne = ligne_test($achat, $chemise);
$jeton = jeton();
[$deja, $reception] = Operation::unique('reception', fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 8]]), $jeton);
verifier(!$deja && (int) $reception > 0, 'Réception de 8 pièces enregistrée');
egal(8, stock_test($chemise), 'Stock augmenté de 8');
$a = Appro::trouver($achat);
egal('recu_partiel', $a['statut'], 'Statut « reçu partiellement »');
egal(2, $a['reste_a_recevoir'], 'Reliquat de 2 visible sur l\'achat');
egal(2, Appro::lignes($achat)[0]['reste'], 'Reliquat de 2 visible sur la ligne');
egal(2, Appro::lister(['statut' => 'recu_partiel'])[0]['reste_a_recevoir'], 'Reliquat de 2 visible dans la liste');
egal('reception-ligne:' . valeur_sql('SELECT id FROM reception_lignes WHERE reception_id = ?', [$reception]),
     valeur_sql("SELECT cle FROM stock_mouvements WHERE origine = 'reception' AND origine_id = ? AND boutique_id = ?", [$reception, boutique_id()]),
     'Le mouvement de stock porte la clé reception-ligne:<id> et renvoie à la réception');

section('Réception rejouée, dépassement, fin de réception');
[$deja, $ref] = Operation::unique('reception', fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 8]]), $jeton);
verifier($deja && $ref === (string) $reception, 'Même jeton : la réception n\'est pas refaite');
egal(8, stock_test($chemise), 'Stock toujours à 8 après le rejeu');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM receptions WHERE appro_id = ?', [$achat]), 'Une seule réception en base');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM stock_mouvements WHERE variante_id = ?', [$chemise]), 'Un seul mouvement de stock');
leve(fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 3]]), 'il reste 2', 'Recevoir 3 quand il en reste 2 est refusé');
leve(fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 1, 'refusee' => 2, 'observation' => 'Tachées']]), 'il reste 2', 'Accepté + refusé au-delà du reste : refusé');
leve(fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 0]]), 'au moins une quantité', 'Réception vide refusée');
egal(8, stock_test($chemise), 'Les refus n\'ont rien écrit');
Appro::recevoir($achat, [$ligne => ['acceptee' => 2]]);
egal(10, stock_test($chemise), 'Seconde réception de 2 : stock = 10');
$a = Appro::trouver($achat);
egal('recu_total', $a['statut'], 'Statut « reçu totalement »');
egal(0, $a['reste_a_recevoir'], 'Plus rien à recevoir');
leve(fn() => Appro::recevoir($achat, [$ligne => ['acceptee' => 1]]), 'déjà reçu totalement', 'Plus de réception après la réception totale');
egal(10, Stock::variante($chemise)['prix_achat'], 'Dernier prix d\'achat de la variante mis à jour (10 $)');
egal(10, Stock::variante($chemise)['cout_revient'], 'Coût de revient sans frais = prix d\'achat');

section('Quantité refusée au contrôle');
$robe = variante_test('Robe wax', 0, 45, 0);
$achat_robes = achat_test([[$robe, 5, 30]]);
$ligne_robe = ligne_test($achat_robes, $robe);
leve(fn() => Appro::recevoir($achat_robes, [$ligne_robe => ['acceptee' => 3, 'refusee' => 2]]), 'pourquoi', 'Un refus sans observation est rejeté');
Appro::recevoir($achat_robes, [$ligne_robe => ['acceptee' => 3, 'refusee' => 2, 'observation' => 'Deux robes déchirées']]);
egal(3, stock_test($robe), 'Seules les 3 pièces acceptées entrent en stock');
$l = Appro::lignes($achat_robes)[0];
verifier((int) $l['quantite'] === 5 && (int) $l['quantite_recue'] === 3 && (int) $l['quantite_refusee'] === 2 && $l['reste'] === 0,
         'Écarts de la ligne : acheté 5, accepté 3, refusé 2, restant 0');
egal('recu_total', Appro::trouver($achat_robes)['statut'], 'Tout est traité : reçu totalement');
egal('Deux robes déchirées', Appro::receptions($achat_robes)[0]['lignes'][0]['observation'], 'Observation du contrôle conservée');
// Ce qui est refusé au contrôle n'est pas dû au fournisseur : 5 × 30 = 150 $ achetés, 2 refusées (60 $) → 90 $ dus.
$a = Appro::trouver($achat_robes);
egal(60, $a['total_refuse'], 'Valeur refusée au contrôle tenue à jour sur l\'achat : 2 × 30 $ = 60 $');
egal(150, $a['total'], 'Le total de l\'achat (ce qui a été commandé) reste 150 $');
egal(90, $a['total_du'], 'Total dû = 150 − 60 refusés = 90 $');
egal(90, $a['reste_du'], 'Le reste dû BAISSE : 150 − 60 = 90 $ (les robes refusées ne sont pas dues)');
egal(90, Appro::reste(['statut' => 'recu_total', 'total_articles' => 150, 'total_refuse' => 60, 'total_frais' => 0, 'montant_paye' => 0]),
     'Appro::reste() = articles − refusé + frais − payé');

section('Frais répartis à la valeur : coût de revient et CMUP');
connecter_comme('admin');
$va = variante_test('Jean brut', 10, 25, 8);       // 10 en stock à 8 $
$vb = variante_test('Veste lin', 0, 60, 0);
connecter_comme('magasinier');
// Articles : 10 × 10 $ = 100 $ et 5 × 20 $ = 100 $ (total 200 $). Frais : 20 $ + 10 $ = 30 $.
$achat_v = achat_test([[$va, 10, 10], [$vb, 5, 20]], [['transport', 'Camion Goma', 20], ['douane', '', 10]], ['methode_repartition' => 'valeur']);
$a = Appro::trouver($achat_v);
egal(200, $a['total_articles'], 'Total des articles = 200 $');
egal(30, $a['total_frais'], 'Total des frais = 30 $');
egal(230, $a['reste_du'], 'Reste dû = articles + frais = 230 $');
[$la, $lb] = Appro::lignes($achat_v);
egal(1.5, $la['frais_unitaire'], 'Valeur : 30 × (100 / 200) / 10 = 1,50 $ par jean');
egal(3, $lb['frais_unitaire'], 'Valeur : 30 × (100 / 200) / 5 = 3,00 $ par veste');
egal(30, 10 * $la['frais_unitaire'] + 5 * $lb['frais_unitaire'], 'Les parts de frais redonnent le total des frais');
egal(11.5, $la['cout_unitaire'], 'Coût de revient du jean = 10 + 1,50 = 11,50 $');
egal(23, $lb['cout_unitaire'], 'Coût de revient de la veste = 20 + 3 = 23 $');
Appro::recevoir($achat_v, [$la['id'] => ['acceptee' => 10], $lb['id'] => ['acceptee' => 5]]);
egal(9.75, Stock::variante($va)['cout_revient'], 'CMUP du jean : (10 × 8 + 10 × 11,50) / 20 = 9,75 $');
egal(23, Stock::variante($vb)['cout_revient'], 'CMUP de la veste (stock vide avant) = 23 $');
egal(11.5, valeur_sql('SELECT cout_unitaire FROM reception_lignes WHERE appro_ligne_id = ?', [$la['id']]), 'Coût conservé sur la ligne de réception');
egal(11.5, valeur_sql("SELECT cout_unitaire FROM stock_mouvements WHERE variante_id = ? AND origine = 'reception'", [$va]), 'Coût conservé sur le mouvement de stock');

section('Frais répartis à la quantité : coût de revient et CMUP');
connecter_comme('admin');
$vc = variante_test('Polo marine', 5, 25, 10);     // 5 en stock à 10 $
$vd = variante_test('Blazer', 0, 60, 0);
connecter_comme('magasinier');
$achat_q = achat_test([[$vc, 10, 10], [$vd, 5, 20]], [['transport', '', 30]], ['methode_repartition' => 'quantite']);
[$lc, $ld] = Appro::lignes($achat_q);
egal(2, $lc['frais_unitaire'], 'Quantité : 30 / 15 pièces = 2 $ par polo');
egal(2, $ld['frais_unitaire'], 'Quantité : 2 $ par blazer aussi');
egal(12, $lc['cout_unitaire'], 'Coût de revient du polo = 10 + 2 = 12 $');
egal(22, $ld['cout_unitaire'], 'Coût de revient du blazer = 20 + 2 = 22 $');
Appro::recevoir($achat_q, [$lc['id'] => ['acceptee' => 10], $ld['id'] => ['acceptee' => 5]]);
egal(11.3333, Stock::variante($vc)['cout_revient'], 'CMUP du polo : (5 × 10 + 10 × 12) / 15 = 11,3333 $');
egal(22, Stock::variante($vd)['cout_revient'], 'CMUP du blazer = 22 $');
egal('quantite', Appro::trouver($achat_q)['methode_repartition'], 'La méthode de répartition est conservée sur l\'achat');
$sans_methode = achat_test([[$vd, 1, 20]]);
egal(boutique()['repartition_frais'], Appro::trouver($sans_methode)['methode_repartition'], 'Sans choix : méthode par défaut de la boutique');

section('Achat en francs : coût converti au taux de l\'achat');
$ve = variante_test('Pagne', 0, 30, 0);
// 4 pagnes à 50 000 FC + 20 000 FC de transport, au taux de 2 500 (le taux du jour de la boutique est 2 800).
// 2 500 s'écarte de plus de 10 % du taux du jour : seul le propriétaire (prix.modifier) peut enregistrer l'achat à ce taux.
leve(fn() => achat_test([[$ve, 4, 50000]], [], ['devise' => 'CDF', 'taux' => 2500]), 's\'écarte', 'Magasinier : un achat au taux de 2 500 (−10,7 %) est refusé');
connecter_comme('admin');
$achat_cdf = achat_test([[$ve, 4, 50000]], [['transport', 'Moto', 20000]], ['devise' => 'CDF', 'taux' => 2500]);
connecter_comme('magasinier');
$le = Appro::lignes($achat_cdf)[0];
egal(5000, $le['frais_unitaire'], 'Part des frais : 20 000 FC / 4 = 5 000 FC par pagne');
egal(22, $le['cout_unitaire'], 'Coût de revient : 55 000 FC / 2 500 = 22 $ (et non 19,64 $ au taux du jour)');
Appro::recevoir($achat_cdf, [$le['id'] => ['acceptee' => 4]]);
egal(22, Stock::variante($ve)['cout_revient'], 'Coût de revient en stock = 22 $');
egal(20, Stock::variante($ve)['prix_achat'], 'Dernier prix d\'achat converti : 50 000 FC / 2 500 = 20 $');
egal(220000, Appro::trouver($achat_cdf)['reste_du'], 'Le reste dû reste en francs : 220 000 FC');
egal(0.1754, Appro::coutRevient(['devise' => 'CDF', 'taux' => 2850], 500, 0), 'Petit prix : 500 FC / 2 850 = 0,1754 $ (4 décimales gardées)');
egal("11,50 $", Appro::montantPrecis(11.5, 'USD'), 'Affichage d\'un coût unitaire : 11,50 $');
egal("0,1754 $", Appro::montantPrecis(0.1754, 'USD'), 'Affichage : les 4 décimales restent quand elles comptent (0,1754 $)');
egal("55 000 FC", Appro::montantPrecis(55000, 'CDF'), 'Affichage en francs : 55 000 FC');
verifier(Appro::tauxAffiche('2850.0000') === "2 850" && Appro::tauxAffiche(2850.5) === "2 850,50", 'Affichage du taux sans décimales inutiles');

section('Frais ajoutés après une réception');
$vf = variante_test('Écharpe', 0, 15, 0);
$achat_f = achat_test([[$vf, 10, 10]]);
$lf = ligne_test($achat_f, $vf);
Appro::recevoir($achat_f, [$lf => ['acceptee' => 4]]);
Appro::ajouterFrais($achat_f, 'manutention', 'Déchargement', 20);
$l = Appro::lignes($achat_f)[0];
egal(2, $l['frais_unitaire'], 'Le frais est réparti sur les 10 pièces achetées : 2 $ chacune');
egal(12, $l['cout_unitaire'], 'Coût des prochaines unités : 12 $');
egal(10, $l['cout_entre'], 'Les 4 unités déjà entrées gardent leur coût de 10 $');
egal(10, Stock::variante($vf)['cout_revient'], 'Le coût en stock n\'est pas recalculé rétroactivement');
Appro::recevoir($achat_f, [$lf => ['acceptee' => 6]]);
egal(11.2, Stock::variante($vf)['cout_revient'], 'CMUP après la suite : (4 × 10 + 6 × 12) / 10 = 11,20 $');
leve(fn() => Appro::ajouterFrais($achat_f, 'douane', '', 5), 'reçu totalement', 'Plus de frais après la réception totale');
leve(fn() => Appro::retirerFrais((int) valeur_sql('SELECT id FROM appro_frais WHERE appro_id = ?', [$achat_f])), 'déjà entrées en stock', 'Un frais entré dans un coût ne se retire plus');

section('Règlements du fournisseur');
connecter_comme('admin');
$caisse = caisse_test('USD', 500);
$caisse_cdf = caisse_test('CDF', 100000);
connecter_comme('magasinier');
leve(fn() => Appro::payer($achat_v, 50, $caisse, ['jeton' => jeton()]), 'rôle', 'Le magasinier ne règle pas les fournisseurs');
connecter_comme('gerant');
$jeton = jeton();
$mouvement = Appro::payer($achat_v, 100, $caisse, ['jeton' => $jeton, 'reference' => 'Reçu 0457']);
verifier($mouvement > 0, 'Règlement partiel de 100 $');
$a = Appro::trouver($achat_v);
egal(100, $a['montant_paye'], 'Montant payé = 100 $');
egal(130, $a['reste_du'], 'Reste dû = 130 $');
egal(400, Tresorerie::solde($caisse), 'La caisse a décaissé 100 $');
verifier(Appro::payer($achat_v, 100, $caisse, ['jeton' => $jeton]) === null, 'Même jeton rejoué : aucun nouveau règlement');
[$deja] = Operation::unique('appro-paiement', fn() => Appro::payer($achat_v, 100, $caisse, ['jeton' => $jeton]), $jeton);
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM caisse_mouvements WHERE origine = 'appro' AND origine_id = ? AND boutique_id = ?", [$achat_v, boutique_id()]),
     'Un seul décaissement en caisse après les rejeux');
egal(100, Appro::trouver($achat_v)['montant_paye'], 'Montant payé toujours à 100 $');
egal(400, Tresorerie::solde($caisse), 'Solde de caisse inchangé par les rejeux');
leve(fn() => Appro::payer($achat_v, 130.01, $caisse, ['jeton' => jeton()]), 'dépasse le reste dû', 'Un règlement supérieur au reste dû est refusé');
leve(fn() => Appro::payer($achat_v, 0, $caisse, ['jeton' => jeton()]), 'supérieur à zéro', 'Un règlement nul est refusé');
leve(fn() => Appro::payer($achat_v, 10, $caisse, []), 'Formulaire incomplet', 'Un règlement sans jeton est refusé');
$jeton_solde = jeton();
Appro::payer($achat_v, 130, $caisse, ['jeton' => $jeton_solde]);
$a = Appro::trouver($achat_v);
egal(0, $a['reste_du'], 'Solde réglé : reste dû = 0');
egal(270, Tresorerie::solde($caisse), 'Caisse : 500 − 230 = 270 $');
verifier(Appro::payer($achat_v, 130, $caisse, ['jeton' => $jeton_solde]) === null, 'Solde rejoué après coup : reconnu comme déjà enregistré, pas d\'erreur');
leve(fn() => Appro::payer($achat_v, 1, $caisse, ['jeton' => jeton()]), 'dépasse le reste dû', 'Plus rien à régler une fois soldé');
$reglements = Appro::reglements($a);
verifier(count($reglements) === 2 && $reglements[0]['nature'] === 'achat' && str_contains($reglements[0]['motif'], 'Reçu 0457'),
         'Deux règlements listés (nature « achat »), référence gardée dans le motif');

// Achat en dollars réglé depuis la caisse en francs : le mouvement est en francs, l'achat reste en dollars.
Appro::payer($achat, 10, $caisse_cdf, ['jeton' => jeton(), 'taux' => 2850]);
egal(28500, valeur_sql("SELECT montant FROM caisse_mouvements WHERE origine = 'appro' AND origine_id = ? AND boutique_id = ?", [$achat, boutique_id()]),
     '10 $ réglés depuis la caisse en francs au taux saisi de 2 850 : 28 500 FC décaissés');
$a = Appro::trouver($achat);
egal(90, $a['reste_du'], 'L\'achat garde son montant en dollars : reste 90 $');
egal(10, Appro::reglements($a)[0]['montant_document'], 'Le règlement est restitué en dollars sur la fiche : 10 $');
leve(fn() => Appro::payer($achat, 90, $caisse_cdf, ['jeton' => jeton(), 'taux' => 2850]), 'Solde insuffisant', 'La caisse refuse de décaisser plus que son solde');
egal(10, Appro::trouver($achat)['montant_paye'], 'Règlement refusé par la caisse : rien d\'imputé sur l\'achat');
leve(fn() => Appro::payer($achat, 10, $caisse_cdf, ['jeton' => jeton(), 'taux' => 28]), 's\'écarte', 'Gérant : régler au taux de 28 (hors tolérance) est refusé');
egal(10, Appro::trouver($achat)['montant_paye'], 'Règlement au taux refusé : rien d\'imputé sur l\'achat');

section('Refus au contrôle : la dette baisse, un paiement d\'avance devient un avoir');
// Les robes : 90 $ dus après le refus de 2 pièces. Régler les 150 $ d'origine est refusé, régler 90 $ solde l'achat.
leve(fn() => Appro::payer($achat_robes, 150, $caisse, ['jeton' => jeton()]), 'dépasse le reste dû', 'Régler le total d\'origine (150 $) quand 90 $ sont dus : refusé');
Appro::payer($achat_robes, 90, $caisse, ['jeton' => jeton()]);
egal(0, Appro::trouver($achat_robes)['reste_du'], 'Robes : 90 $ réglés, l\'achat est soldé (les 60 $ refusés ne restent pas dus)');
// Cas de la recette : 10 × 12 $ = 120 $ payés d'avance, puis 6 acceptées et 4 refusées au contrôle.
bdd()->prepare('INSERT INTO fournisseurs (boutique_id, nom) VALUES (?, ?)')->execute([boutique_id(), 'Atelier Sandales']);
$atelier = (int) bdd()->lastInsertId();
connecter_comme('magasinier');
$sandale = variante_test('Sandale', 0, 20, 0);
$achat_avance = achat_test([[$sandale, 10, 12]], [], ['fournisseur_id' => $atelier]);
connecter_comme('gerant');
Appro::payer($achat_avance, 120, $caisse, ['jeton' => jeton()]);
egal(0, Appro::trouver($achat_avance)['reste_du'], 'Achat de 120 $ payé d\'avance en entier : reste dû 0');
connecter_comme('magasinier');
Appro::recevoir($achat_avance, [ligne_test($achat_avance, $sandale) => ['acceptee' => 6, 'refusee' => 4, 'observation' => 'Semelles décollées']]);
$a = Appro::trouver($achat_avance);
egal(48, $a['total_refuse'], 'Refusé au contrôle : 4 × 12 $ = 48 $');
egal(-48, $a['reste_du'], 'Payé 120 $ pour 72 $ dus : reste dû = −48 $, un avoir chez le fournisseur');
egal('recu_total', $a['statut'], 'Rien n\'est bloqué : l\'achat est reçu totalement');
egal(6, stock_test($sandale), 'Seules les 6 sandales acceptées sont en stock');
connecter_comme('gerant');
leve(fn() => Appro::payer($achat_avance, 1, $caisse, ['jeton' => jeton()]), 'avoir', 'Régler encore un achat en avoir : refusé, le message annonce l\'avoir');
egal(0, count(Appro::lister(['a_payer' => true, 'fournisseur_id' => $atelier])), 'Un achat en avoir n\'est pas « à payer »');
egal(['USD' => -48.0], Fournisseur::dettes([$atelier])[$atelier] ?? null, 'Fiche du fournisseur : dette de −48 $ (avoir chez lui)');
$resume = Fournisseur::resume($atelier)['USD'];
egal([72.0, 120.0, -48.0], [$resume['total'], $resume['paye'], $resume['reste']], 'Résumé du fournisseur : 72 $ dus (refus déduits), 120 $ payés, reste −48 $');
egal([72.0, -48.0], [(float) Fournisseur::appros($atelier)[0]['total'], (float) Fournisseur::appros($atelier)[0]['reste']], 'Liste de ses achats : total 72 $, reste −48 $');
// Un second refus sur le même achat cumule : la valeur refusée se recalcule des lignes, elle ne s'additionne pas à l'aveugle.
connecter_comme('magasinier');
$achat_deux_temps = achat_test([[$sandale, 4, 12]]);
$ligne_deux_temps = ligne_test($achat_deux_temps, $sandale);
Appro::recevoir($achat_deux_temps, [$ligne_deux_temps => ['acceptee' => 1, 'refusee' => 1, 'observation' => 'Bride cassée']]);
egal(12, Appro::trouver($achat_deux_temps)['total_refuse'], 'Première réception : 1 refusée = 12 $');
Appro::recevoir($achat_deux_temps, [$ligne_deux_temps => ['acceptee' => 0, 'refusee' => 2, 'observation' => 'Deux pointures fausses']]);
$a = Appro::trouver($achat_deux_temps);
egal([36.0, 12.0], [(float) $a['total_refuse'], $a['reste_du']], 'Seconde réception : 3 refusées en tout = 36 $, reste dû 48 − 36 = 12 $');
connecter_comme('gerant');
Appro::payer($achat_deux_temps, 12, $caisse, ['jeton' => jeton()]);

section('Brouillon, validation, annulation');
connecter_comme('magasinier');
$vg = variante_test('Ceinture', 0, 12, 0);
$brouillon = Appro::creer(['date_achat' => date('Y-m-d'), 'devise' => 'USD', 'taux' => 2800],
                          [['variante_id' => $vg, 'quantite' => 3, 'prix_unitaire' => 5]]);
egal('brouillon', Appro::trouver($brouillon)['statut'], 'Sans précision, l\'achat est un brouillon');
leve(fn() => Appro::recevoir($brouillon, [ligne_test($brouillon, $vg) => ['acceptee' => 1]]), 'brouillon', 'Un brouillon ne se réceptionne pas');
connecter_comme('gerant');
leve(fn() => Appro::payer($brouillon, 5, $caisse, ['jeton' => jeton()]), 'brouillon', 'Un brouillon ne se règle pas');
connecter_comme('magasinier');
Appro::modifier($brouillon, ['date_achat' => date('Y-m-d'), 'devise' => 'USD', 'taux' => 2800],
                [['variante_id' => $vg, 'quantite' => 6, 'prix_unitaire' => 4]], [['type' => 'autre', 'libelle' => 'Emballage', 'montant' => 6]]);
$a = Appro::trouver($brouillon);
verifier((float) $a['total_articles'] === 24.0 && (float) $a['total_frais'] === 6.0, 'Brouillon modifié : 6 × 4 $ + 6 $ de frais');
Appro::valider($brouillon);
egal('achete', Appro::trouver($brouillon)['statut'], 'Brouillon validé : « acheté »');
leve(fn() => Appro::modifier($brouillon, ['date_achat' => date('Y-m-d'), 'devise' => 'USD', 'taux' => 2800],
                             [['variante_id' => $vg, 'quantite' => 1, 'prix_unitaire' => 1]]), 'plus un brouillon', 'Les lignes ne sont plus modifiables après la validation');
Appro::acheminer($brouillon);
egal('en_acheminement', Appro::trouver($brouillon)['statut'], '« En acheminement »');
leve(fn() => Appro::annuler($brouillon, ''), 'motif', 'Annuler exige un motif');
Appro::annuler($brouillon, 'Commande doublée');
$a = Appro::trouver($brouillon);
verifier($a['statut'] === 'annule' && (float) $a['reste_du'] === 0.0 && $a['reste_a_recevoir'] === 0, 'Achat annulé : plus rien à recevoir ni à payer');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE action = 'appro.annuler' AND objet_id = ?", [$brouillon]), 'Annulation journalisée');
leve(fn() => Appro::recevoir($brouillon, [ligne_test($brouillon, $vg) => ['acceptee' => 1]]), 'annulé', 'Un achat annulé ne se réceptionne pas');
egal(0, stock_test($vg), 'Aucune entrée en stock pour l\'achat annulé');
leve(fn() => Appro::annuler($achat_robes, 'Erreur'), 'déjà été réceptionnées', 'Annulation refusée après une réception');
$paye = achat_test([[$vg, 2, 5]]);
connecter_comme('gerant');
Appro::payer($paye, 4, $caisse, ['jeton' => jeton()]);
leve(fn() => Appro::annuler($paye, 'Erreur'), 'règlement', 'Annulation refusée après un règlement');

section('Saisies refusées');
connecter_comme('magasinier');
leve(fn() => achat_test([]), 'au moins un article', 'Achat sans article refusé');
leve(fn() => achat_test([[$vg, 0, 5]]), 'quantité', 'Quantité nulle refusée');
leve(fn() => achat_test([[$vg, 2, -1]]), 'prix', 'Prix négatif refusé');
leve(fn() => achat_test([[999999, 1, 5]]), 'choisissez l\'article', 'Article inconnu refusé');
leve(fn() => achat_test([[$vg, 1, 5]], [['voyage', '', 5]]), 'type', 'Type de frais inconnu refusé');
leve(fn() => achat_test([[$vg, 1, 5]], [], ['date_achat' => date('Y-m-d', strtotime('+2 days'))]), 'futur', 'Date d\'achat future refusée');
leve(fn() => achat_test([[$vg, 1, 5]], [], ['devise' => 'EUR']), 'devise', 'Devise inconnue refusée');

section('Liste et synthèse');
egal(1, Appro::compter(['q' => 'Grossiste']), 'Recherche par fournisseur');
egal(1, Appro::compter(['q' => Appro::trouver($achat_cdf)['numero']]), 'Recherche par numéro');
egal(Appro::compter(), array_sum(Appro::comptes()), 'Les comptes par statut couvrent toute la liste');
egal(0, Appro::compter(['du' => date('Y-m-d', strtotime('+1 day'))]), 'Filtre de période');
$synthese = Appro::synthese();
verifier($synthese['pieces_a_recevoir'] === 3 && $synthese['achats_a_recevoir'] === 2, 'Synthèse : 3 pièces attendues sur 2 achats (1 blazer, 2 ceintures)');
// Avant la règle « ce qui est refusé n'est pas dû », les robes comptaient pour 150 $ : 90 + 150 + 230 + 20 + 120 + 6 = 616 $.
// Maintenant : robes soldées (90 $ dus, payés), sandales en avoir (−48 $, pas une dette), achat en deux temps soldé.
verifier(abs($synthese['reste_du']['USD'] - (90 + 230 + 20 + 120 + 6)) < 0.005 && abs($synthese['reste_du']['CDF'] - 220000) < 0.005,
         'Synthèse : reste dû par devise (90 + 230 + 20 + 120 + 6 = 466 $, et 220 000 FC) — ni les articles refusés ni l\'avoir n\'y sont');
egal(6, $synthese['achats_a_payer'], 'Synthèse : 6 achats à régler (5 en dollars, 1 en francs) : ni les robes soldées, ni l\'achat en avoir');
connecter_comme('admin');
$dettes = Rapport::creances()['fournisseurs'];
egal(['USD' => 466.0, 'CDF' => 220000.0], $dettes['par_devise'], 'Rapport des dettes fournisseurs : les mêmes 466 $ et 220 000 FC (même formule)');
connecter_comme('magasinier');

section('Permissions');
connecter_comme('vendeur');
verifier(!peut('appros.voir') && !peut('appros.gerer') && !peut('appros.recevoir') && !peut('appros.payer'), 'Vendeur : aucun accès aux approvisionnements');
leve(fn() => achat_test([[$vg, 1, 5]]), 'rôle', 'Vendeur : enregistrer un achat est refusé');
leve(fn() => Appro::recevoir($paye, [ligne_test($paye, $vg) => ['acceptee' => 1]]), 'rôle', 'Vendeur : réceptionner est refusé');
leve(fn() => Appro::payer($paye, 1, $caisse, ['jeton' => jeton()]), 'rôle', 'Vendeur : régler un fournisseur est refusé');
leve(fn() => Appro::annuler($paye, 'Test'), 'rôle', 'Vendeur : annuler est refusé');
connecter_comme('livreur');
verifier(!peut('appros.voir'), 'Livreur : aucun accès aux approvisionnements');
egal(0, stock_test($vg), 'Les refus n\'ont rien fait entrer en stock');

section('Étanchéité entre boutiques');
connecter_autre_boutique();
verifier(Appro::trouver($achat) === null, 'Une autre boutique ne voit pas l\'achat');
egal(0, count(Appro::lister()), 'Sa liste est vide');
egal([], Appro::lignes($achat), 'Elle ne lit pas les lignes');
egal([], Appro::receptions($achat), 'Ni les réceptions');
leve(fn() => Appro::recevoir($achat_robes, [$ligne_robe => ['acceptee' => 1]]), 'introuvable', 'Elle ne peut pas réceptionner');
leve(fn() => Appro::payer($achat, 1, $caisse, ['jeton' => jeton()]), 'introuvable', 'Ni régler');
leve(fn() => Appro::annuler($paye, 'Test'), 'introuvable', 'Ni annuler');
leve(fn() => Appro::ajouterFrais($paye, 'autre', '', 1), 'introuvable', 'Ni ajouter un frais');
leve(fn() => achat_test([[$vg, 1, 5]]), 'choisissez l\'article', 'Ni acheter un article d\'une autre boutique');
bdd()->prepare('INSERT INTO articles (boutique_id, reference, designation) VALUES (?, ?, ?)')->execute([boutique_id(), 'AUTRE-1', 'Article d\'ailleurs']);
bdd()->prepare('INSERT INTO variantes (boutique_id, article_id) VALUES (?, ?)')->execute([boutique_id(), (int) bdd()->lastInsertId()]);
$variante_autre = (int) bdd()->lastInsertId();
leve(fn() => achat_test([[$variante_autre, 1, 5]], [], ['fournisseur_id' => $fournisseur]), 'Fournisseur introuvable', 'Ni utiliser le fournisseur d\'une autre boutique');
$achat_autre = achat_test([[$variante_autre, 1, 5]]);
verifier(preg_match('/-00001$/', Appro::trouver($achat_autre)['numero']) === 1, 'Chaque boutique a sa propre numérotation');
connecter_comme('admin');
verifier(Appro::trouver($achat_autre) === null, 'Et la boutique d\'origine ne voit pas l\'achat de l\'autre');

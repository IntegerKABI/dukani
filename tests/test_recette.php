<?php
// Recette de bout en bout : les sept scénarios du § 12 du cahier des charges déroulés À TRAVERS les vrais modules
// enchaînés (catalogue → achat → réception → vente → paiement → livraison → reversement → rémunération → dépense),
// en changeant de rôle comme dans la vraie vie, puis :
//   8. concordance des rapports avec des valeurs calculées à la main à partir de ce que ce test vient de faire ;
//   9. invariants globaux (tests/invariants.php) sur la base jetable ;
//  10. parcours par HTTP : chaque rôle sur la boutique de démonstration (200 / 403, CSP, un seul <h1>) et fiches d'une
//      autre boutique (404) sur un serveur local branché sur la base jetable.
//
// Chaque étape vérifie le stock (physique, réservé, disponible), la caisse (solde et NOMBRE de mouvements) et les statuts.
// Boutique d'essai : devise principale USD, taux 2 800 FC pour 1 $, remise maximale d'un vendeur 5 %.
//   php tests/lancer.php recette

require_once __DIR__ . '/invariants.php';
require_once __DIR__ . '/http.php';

/** [physique, réservé, disponible] d'une variante. */
function rec_stock(int $variante_id): array {
    $v = Stock::variante($variante_id);
    return [(int) $v['stock_physique'], (int) $v['stock_reserve'], (int) $v['disponible']];
}

/** [solde, nombre de mouvements] d'une caisse. */
function rec_caisse(int $caisse_id): array {
    return [Tresorerie::solde($caisse_id), (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ?', [$caisse_id])];
}

/** Nombre de mouvements de stock d'une variante, d'un type donné (ou de tous). */
function rec_mouvements(int $variante_id, ?string $type = null): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM stock_mouvements WHERE variante_id = ?' . ($type ? ' AND type = ?' : ''), $type ? [$variante_id, $type] : [$variante_id]);
}

/** Statuts d'une vente : « commande / paiement / livraison ». */
function rec_statuts(int $vente_id): string {
    $v = Vente::trouver($vente_id);
    return $v['statut'] . ' / ' . $v['statut_paiement'] . ' / ' . $v['statut_livraison'];
}

/** Envoi d'un formulaire à écriture : comme le contrôleur, l'action passe par Operation::unique avec le jeton du formulaire. */
function rec_formulaire(string $action, string $jeton, callable $f): array {
    return Operation::unique($action, fn() => $f($jeton), $jeton);
}

/** Constat qui n'est pas un échec du test mais doit figurer au rapport de recette (écart de définition, limite connue). */
function rec_constat(string $message): void {
    $GLOBALS['rec_constats'][] = $message;
    echo "    NOTE  $message\n";
}

/** Contrôles communs d'une page HTML : erreurs PHP, CSP (ni style ni script en ligne, ni gestionnaire on…=), un seul <h1>. */
function rec_defauts_html(string $html, bool $un_seul_h1 = true): array {
    $defauts = ClientHttp::erreursPhp($html);
    if (preg_match('/<[a-z][^<>]*\sstyle\s*=/i', $html)) {
        $defauts[] = 'attribut style=""';
    }
    if (preg_match('/<style[\s>]/i', $html)) {
        $defauts[] = 'balise <style>';
    }
    if (preg_match('/<script(?![^>]*\ssrc\s*=)[^>]*>/i', $html)) {
        $defauts[] = '<script> en ligne';
    }
    if (preg_match('/<[a-z][^<>]*\son[a-z]+\s*=/i', $html, $m)) {
        $defauts[] = 'gestionnaire on…= (' . substr($m[0], -40) . ')';
    }
    $h1 = preg_match_all('/<h1[\s>]/i', $html);
    if ($un_seul_h1 ? $h1 !== 1 : $h1 < 1) {
        $defauts[] = "$h1 balise(s) <h1>";
    }
    return $defauts;
}

$GLOBALS['rec_constats'] = [];
$aujourdhui = date('Y-m-d');
$admin = connecter_comme('admin');
$usd = caisse_test('USD');
$cdf = caisse_test('CDF');
$gerant = $GLOBALS['comptes_test']['gerant']['id'];
$livreur = $GLOBALS['comptes_test']['livreur']['id'];
// Un second livreur : il ne doit rien voir des missions du premier.
$livreur2 = Utilisateur::creer($GLOBALS['boutique_test'], 'Livreur Deux', '243990000106', null, 'mot-de-passe-test', ['livreur']);

// ====================================================================================================== Mise en place
section('Mise en place par les modules : fonds de départ, catalogue, fournisseur, client');
Caisse::operation('apport', $usd, 500, 'Fonds de départ de la recette', ['jeton' => jeton()]);
egal([500.0, 1], rec_caisse($usd), 'Apport du propriétaire : Caisse USD = 500 $, 1 mouvement');
$acheteur = Agent::enregistrer(['nom' => 'Acheteur Recette', 'fonction' => 'Acheteur', 'remuneration_convenue' => '0', 'devise' => 'USD']);

connecter_comme('magasinier');
$chemise_article = Article::enregistrer(['reference' => 'REC-CHE', 'designation' => 'Chemise recette'], [
    ['taille' => 'M', 'couleur' => 'Blanc', 'prix_achat' => '8', 'prix_vente' => '20', 'seuil_alerte' => '3'],
    ['taille' => 'L', 'couleur' => 'Blanc', 'prix_achat' => '8', 'prix_vente' => '20', 'seuil_alerte' => '3'],
]);
$pantalon_article = Article::enregistrer(['reference' => 'REC-PAN', 'designation' => 'Pantalon recette'], [
    ['taille' => '40', 'couleur' => 'Noir', 'prix_achat' => '16', 'prix_vente' => '30', 'seuil_alerte' => '3'],
]);
[$chemise, $chemise_l] = array_map('intval', array_column(Article::variantes($chemise_article), 'id'));
$pantalon = (int) Article::variantes($pantalon_article)[0]['id'];
$fournisseur = Fournisseur::enregistrer(['nom' => 'Fournisseur Recette', 'telephone' => '099 000 14 01']);
egal([0, 0, 0], rec_stock($chemise), 'Un article naît sans stock : chemise M = 0 / 0 / 0');
connecter_comme('vendeur');
$client = Client::enregistrer(['nom' => 'Cliente Recette', 'telephone' => '099 000 14 02', 'adresse' => '3 avenue du Lac', 'commune' => 'Ibanda', 'quartier' => 'Nyalukemba']);

// ====================================================================================================== Scénario 1
section('§ 12.1 — Magasinier : acheter 10, recevoir 8 → stock +8, reliquat de 2 visible ; puis les 2 restants');
connecter_comme('magasinier');
// 10 chemises à 8 $ (80 $) + 5 pantalons à 16 $ (80 $) ; frais de transport 16 $ répartis à la valeur :
//   part d'une chemise = 16 × 8 / 160 = 0,80 $ → coût de revient 8,80 $ ; part d'un pantalon = 16 × 16 / 160 = 1,60 $ → 17,60 $.
$appro = Appro::creer(['date_achat' => $aujourdhui, 'fournisseur_id' => $fournisseur, 'acheteur_id' => $acheteur, 'devise' => 'USD', 'taux' => 2800,
                       'methode_repartition' => 'valeur', 'statut' => 'achete'],
                      [['variante_id' => $chemise, 'quantite' => 10, 'prix_unitaire' => 8], ['variante_id' => $pantalon, 'quantite' => 5, 'prix_unitaire' => 16]],
                      [['type' => 'transport', 'libelle' => 'Camion', 'montant' => 16]]);
$a = Appro::trouver($appro);
egal(['achete', 176.0, 15], [$a['statut'], (float) $a['total'], (int) $a['reste_a_recevoir']], 'Achat validé : 160 $ d\'articles + 16 $ de frais = 176 $, 15 pièces à recevoir');
egal([0, 0, 0], rec_stock($chemise), 'Acheter n\'augmente PAS le stock : chemise 0 / 0 / 0');
egal([500.0, 1], rec_caisse($usd), 'Acheter ne décaisse rien : Caisse USD toujours 500 $, 1 mouvement');
[$ligne_chemise, $ligne_pantalon] = array_map('intval', array_column(Appro::lignes($appro), 'id'));

connecter_comme('vendeur');
leve(fn() => Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 8]]), 'rôle', 'Une vendeuse ne réceptionne pas (rôle refusé par le modèle)');
connecter_comme('magasinier');
leve(fn() => Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 11]]), 'reste 10', 'Recevoir 11 pour 10 achetées : refusé');
$reception1 = Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 8], $ligne_pantalon => ['acceptee' => 5]]);
egal([8, 0, 8], rec_stock($chemise), 'Réception de 8 : chemise 8 / 0 / 8 (stock augmenté de 8, pas de 10)');
egal([5, 0, 5], rec_stock($pantalon), 'Pantalon reçu en entier : 5 / 0 / 5');
$a = Appro::trouver($appro);
egal(['recu_partiel', 2], [$a['statut'], (int) $a['reste_a_recevoir']], 'Achat « reçu partiellement », reliquat de 2 sur la fiche');
egal(2, (int) Appro::lignes($appro)[0]['reste'], 'Reliquat de 2 sur la ligne des chemises');
egal(2, Appro::synthese()['pieces_a_recevoir'], 'Reliquat de 2 dans la synthèse des achats (pièces encore attendues)');
$attendus = Rapport::approsEnAttente();
egal([1, 2], [count($attendus), (int) ($attendus[0]['reliquat'] ?? -1)], 'Reliquat de 2 visible dans le rapport « réceptions attendues »');
egal(8.80, Stock::variante($chemise)['cout_revient'], 'Coût de revient de la chemise = 8 + 0,80 de frais = 8,80 $');
egal(17.60, Stock::variante($pantalon)['cout_revient'], 'Coût de revient du pantalon = 16 + 1,60 de frais = 17,60 $');
egal(1, rec_mouvements($chemise, 'entree'), 'Une seule entrée de stock pour la chemise');
egal([500.0, 1], rec_caisse($usd), 'Recevoir ne décaisse rien : Caisse USD 500 $, 1 mouvement');

$reception2 = Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 2]]);
egal([10, 0, 10], rec_stock($chemise), 'Réception des 2 restantes : chemise 10 / 0 / 10');
$a = Appro::trouver($appro);
egal(['recu_total', 0], [$a['statut'], (int) $a['reste_a_recevoir']], 'Achat « reçu totalement », plus de reliquat');
egal(0, count(Rapport::approsEnAttente()), 'Plus aucune réception attendue dans le rapport');
egal(2, rec_mouvements($chemise, 'entree'), 'Deux entrées de stock (8 puis 2), pas une de plus');
leve(fn() => Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 1]]), 'déjà reçu', 'Recevoir encore après la réception totale : refusé');
leve(fn() => Appro::payer($appro, 100, $usd, ['jeton' => jeton()]), 'rôle', 'Le magasinier ne règle pas le fournisseur (rôle refusé)');

connecter_comme('gerant');
$jeton_achat = jeton();
verifier(Appro::payer($appro, 100, $usd, ['jeton' => $jeton_achat]) > 0, 'Gérant : règlement de 100 $ au fournisseur');
verifier(Appro::payer($appro, 100, $usd, ['jeton' => $jeton_achat]) === null, 'Même jeton rejoué : aucun second règlement');
egal([400.0, 2], rec_caisse($usd), 'Caisse USD = 400 $, 2 mouvements (un seul décaissement pour l\'achat)');
egal(76.0, Appro::trouver($appro)['reste_du'], 'Reste dû au fournisseur = 176 − 100 = 76 $');
leve(fn() => Appro::payer($appro, 77, $usd, ['jeton' => jeton()]), 'dépasse', 'Régler plus que le reste dû : refusé');

// ====================================================================================================== Scénario 2
section('§ 12.2 — Vendeur : réserver, remettre, annuler une autre commande, retour contrôlé par le gérant');
connecter_comme('vendeur');
$v1 = Vente::creer(['canal' => 'boutique', 'mode_remise' => 'boutique', 'client_id' => $client, 'devise' => 'USD'], [['variante_id' => $chemise, 'quantite' => 3]]);
egal([10, 0, 10], rec_stock($chemise), 'V1 en attente (3 chemises, 60 $) : rien n\'est réservé');
Vente::confirmer($v1);
egal([10, 3, 7], rec_stock($chemise), 'V1 confirmée : 10 / 3 / 7 (réservé, le physique ne bouge pas)');
Vente::confirmer($v1);
egal([10, 3, 7], rec_stock($chemise), 'Confirmation rejouée : toujours 10 / 3 / 7');
Vente::remettre($v1);
egal([7, 0, 7], rec_stock($chemise), 'V1 remise : 7 / 0 / 7 — le disponible reste 7, aucune double déduction');
Vente::remettre($v1);
Vente::sortirStock($v1);
egal([7, 0, 7], rec_stock($chemise), 'Remise et sortie rejouées : toujours 7 / 0 / 7');
egal([1, 1], [rec_mouvements($chemise, 'reservation'), rec_mouvements($chemise, 'sortie')], 'Journal du stock : 1 réservation, 1 sortie');
egal(8.80, Vente::lignes($v1)[0]['cout_unitaire'], 'Coût de revient figé sur la ligne à la sortie : 8,80 $');
egal('confirmee / non_paye / livree', rec_statuts($v1), 'V1 remise mais non payée : « confirmée / non payé / remise » (pas clôturée)');
Vente::encaisser($v1, 60, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => jeton()]);
egal('cloturee / paye / livree', rec_statuts($v1), 'V1 payée 60 $ : clôturée');
egal([460.0, 3], rec_caisse($usd), 'Caisse USD = 460 $, 3 mouvements');

$v2 = Vente::creer(['canal' => 'telephone', 'mode_remise' => 'boutique', 'client_id' => $client, 'devise' => 'USD'], [['variante_id' => $chemise, 'quantite' => 2]]);
Vente::confirmer($v2);
egal([7, 2, 5], rec_stock($chemise), 'V2 confirmée (2 chemises) : 7 / 2 / 5');
$trop = Vente::creer(['canal' => 'boutique', 'mode_remise' => 'boutique', 'devise' => 'USD'], [['variante_id' => $chemise, 'quantite' => 6]]);
leve(fn() => Vente::confirmer($trop), 'Stock insuffisant', 'Vendre 6 quand 5 sont disponibles (7 − 2 réservées) : refusé');
egal([7, 2, 5], rec_stock($chemise), 'Refus sans effet : toujours 7 / 2 / 5');
connecter_comme('gerant');
Vente::annuler($trop, 'Stock insuffisant, la cliente renonce');
Vente::annuler($v2, 'Le client a changé d\'avis');
egal([7, 0, 7], rec_stock($chemise), 'V2 annulée avant la sortie : réservation libérée, 7 / 0 / 7');
egal(1, rec_mouvements($chemise, 'liberation'), 'Une seule libération dans le journal (la commande jamais confirmée n\'en produit pas)');
leve(fn() => Vente::annuler($v2, 'Encore'), 'déjà annulée', 'Annulation rejouée : refusée');
egal([7, 0, 7], rec_stock($chemise), 'Aucune double libération : 7 / 0 / 7');
leve(fn() => Vente::annuler($v1, 'Trop tard'), 'déjà sortie', 'Annuler V1 après la sortie : refusé (il faut un retour)');
leve(fn() => Retour::declarer($v2, [(int) Vente::lignes($v2)[0]['id'] => 1], 'Retour impossible'), 'annulée', 'Retour sur une vente annulée : refusé');

connecter_comme('vendeur');
$ligne_v1 = (int) Vente::lignes($v1)[0]['id'];
leve(fn() => Retour::declarer($v1, [$ligne_v1 => 4], 'Trop'), 'au plus 3', 'Déclarer 4 retours pour 3 chemises sorties : refusé');
$retour = Retour::declarer($v1, [$ligne_v1 => 2], 'Deux chemises rapportées, dont une tachée');
egal([7, 0, 7], rec_stock($chemise), 'Retour DÉCLARÉ : le stock ne bouge pas encore (7 / 0 / 7)');
egal('cloturee / paye / livree', rec_statuts($v1), 'Retour déclaré : la vente ne change pas tant qu\'il n\'est pas contrôlé');
connecter_comme('gerant');
$ligne_retour = (int) Retour::lignes($retour)[0]['id'];
leve(fn() => Retour::controler($retour, [$ligne_retour => ['reintegree' => 2, 'endommagee' => 1]]), 'doit faire 2', 'Contrôler 3 pour 2 déclarées : refusé');
Retour::controler($retour, [$ligne_retour => ['reintegree' => 1, 'endommagee' => 1]]);
egal([8, 0, 8], rec_stock($chemise), 'Retour CONTRÔLÉ (1 bon état, 1 endommagée) : seul le bon état revient → 8 / 0 / 8');
egal(1, rec_mouvements($chemise, 'retour'), 'Un seul mouvement « retour » dans le journal');
leve(fn() => Retour::controler($retour, [$ligne_retour => ['reintegree' => 1, 'endommagee' => 1]]), 'déjà été contrôlé', 'Contrôle rejoué : refusé');
egal([8, 0, 8], rec_stock($chemise), 'Aucune double réintégration : 8 / 0 / 8');
$vente = Vente::trouver($v1);
egal([40.0, -40.0], [(float) $vente['total_retours'], Vente::reste($vente)], 'V1 : 40 $ de retours pour 60 $ payés et 20 $ encore dus : 40 $ à rendre au client (reste = −40)');
egal('confirmee / paye / livree', rec_statuts($v1), 'V1 rouverte tant que les 40 $ ne sont pas rendus');
leve(fn() => Vente::rembourser($v1, 41, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => jeton()]), 'dépasse', 'Rembourser 41 $ pour 40 $ dus : refusé');
$jeton_rembt = jeton();
$rembt = Vente::rembourser($v1, 40, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => $jeton_rembt]);
egal($rembt, Vente::rembourser($v1, 40, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => $jeton_rembt]), 'Remboursement rejoué (même jeton) : le même, pas un second');
egal([420.0, 4], rec_caisse($usd), 'Caisse USD = 420 $, 4 mouvements (un seul remboursement de 40 $)');
egal('cloturee / rembourse_partiel / livree', rec_statuts($v1), 'V1 soldée : clôturée, « partiellement remboursé »');
// Bilan des chemises : +8 +2 (réceptions) −3 (V1) +1 (retour en bon état) = 8 ; V2 n'a laissé qu'une réservation puis sa libération.
egal(7, rec_mouvements($chemise), 'Journal de la chemise : 7 mouvements (2 entrées, 2 réservations, 1 sortie, 1 libération, 1 retour)');

// ====================================================================================================== Scénario 3
section('§ 12.3 — Vendeur : acompte, solde exact, même jeton rejoué → un seul paiement, un seul mouvement de caisse');
connecter_comme('vendeur');
// 1 pantalon (30 $) + 1 chemise (20 $) = 50 $, remise de 2 $ (4 % : sous le plafond de 5 % d'une vendeuse) → 48 $.
leve(fn() => Vente::creer(['mode_remise' => 'boutique', 'devise' => 'USD', 'remise' => '3'], [['variante_id' => $pantalon, 'quantite' => 1], ['variante_id' => $chemise, 'quantite' => 1]]),
     'Remise trop élevée', 'Remise de 3 $ (6 %) par une vendeuse : refusée');
$v3 = Vente::creer(['canal' => 'boutique', 'mode_remise' => 'boutique', 'client_id' => $client, 'devise' => 'USD', 'remise' => '2'],
                   [['variante_id' => $pantalon, 'quantite' => 1], ['variante_id' => $chemise, 'quantite' => 1]]);
Vente::confirmer($v3);
egal(48.0, Vente::trouver($v3)['total'], 'V3 : 50 $ − 2 $ de remise = 48 $');
egal([[8, 1, 7], [5, 1, 4]], [rec_stock($chemise), rec_stock($pantalon)], 'V3 confirmée : chemise 8 / 1 / 7, pantalon 5 / 1 / 4');
$jeton_acompte = jeton();
[$deja, $paiement] = rec_formulaire('paiement', $jeton_acompte, fn($j) => Vente::encaisser($v3, 20, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => $j]));
verifier(!$deja && (int) $paiement > 0, 'Acompte de 20 $ encaissé');
$vente = Vente::trouver($v3);
egal([28.0, 'partiel'], [Vente::reste($vente), $vente['statut_paiement']], 'Solde exact après l\'acompte : 48 − 20 = 28 $, « partiellement payé »');
egal([440.0, 5], rec_caisse($usd), 'Caisse USD = 440 $, 5 mouvements');
[$deja, $rejoue] = rec_formulaire('paiement', $jeton_acompte, fn($j) => Vente::encaisser($v3, 20, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => $j]));
verifier($deja && (string) $rejoue === (string) $paiement, 'Double clic (même jeton de formulaire) : reconnu, renvoie le paiement déjà enregistré');
egal((int) $paiement, Vente::encaisser($v3, 20, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => $jeton_acompte]), 'Nouvelle tentative réseau droit au modèle : le même paiement');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$v3]), 'Un seul paiement enregistré pour V3');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE cle = ?', ["paiement:$paiement"]), 'Un seul mouvement de caisse « paiement:<id> »');
egal([440.0, 5], rec_caisse($usd), 'Caisse USD inchangée après les rejeux : 440 $, 5 mouvements');
egal(28.0, Vente::reste(Vente::trouver($v3)), 'Reste à payer toujours 28 $ (pas 8)');
leve(fn() => Vente::encaisser($v3, 28.01, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => jeton()]), 'dépasse', 'Encaisser 28,01 $ pour 28 $ dus : refusé');
leve(fn() => Vente::encaisser($v3, 28, 'USD', 'especes', ['caisse_id' => $cdf, 'jeton' => jeton()]), 'CDF', 'Des dollars dans la caisse en francs : refusé');
// Le solde est payé en francs : 28 $ × 2 800 = 78 400 FC, dans la caisse en francs.
Vente::encaisser($v3, 78400, 'CDF', 'especes', ['caisse_id' => $cdf, 'taux' => 2800, 'jeton' => jeton()]);
$vente = Vente::trouver($v3);
egal([0.0, 48.0], [Vente::reste($vente), (float) $vente['montant_encaisse']], 'Solde payé en francs (78 400 FC = 28 $) : reste 0, encaissé 48 $');
egal([[440.0, 5], [78400.0, 1]], [rec_caisse($usd), rec_caisse($cdf)], 'Caisse USD 440 $ (5 mouvements) ; Caisse CDF 78 400 FC (1 mouvement)');
egal('confirmee / paye / a_preparer', rec_statuts($v3), 'V3 payée mais pas encore remise : pas clôturée');
leve(fn() => Vente::encaisser($v3, 1, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => jeton()]), 'entièrement payée', 'Encaisser sur une vente soldée : refusé');
Vente::remettre($v3);
egal('cloturee / paye / livree', rec_statuts($v3), 'V3 remise : clôturée');
egal([[7, 0, 7], [4, 0, 4]], [rec_stock($chemise), rec_stock($pantalon)], 'Après la remise : chemise 7 / 0 / 7, pantalon 4 / 0 / 4');

// ====================================================================================================== Scénario 4
section('§ 12.4 — Gérant + livreur : livrer, prouver, encaisser, reverser — trois suivis séparés');
connecter_comme('gerant');
$coordonnees = ['canal' => 'whatsapp', 'mode_remise' => 'livraison', 'client_id' => $client, 'devise' => 'USD', 'adresse' => '3 avenue du Lac',
                'commune' => 'Ibanda', 'quartier' => 'Nyalukemba', 'repere' => 'Portail vert'];
$v4 = Vente::creer($coordonnees + ['frais_livraison' => '3'], [['variante_id' => $chemise, 'quantite' => 2]]);
Vente::confirmer($v4);
$l4 = (int) Livraison::deVente($v4)['id'];
egal(43.0, Vente::trouver($v4)['total'], 'V4 à livrer : 2 chemises (40 $) + 3 $ de frais = 43 $');
egal([7, 2, 5], rec_stock($chemise), 'V4 confirmée : 7 / 2 / 5');
Livraison::preparer($l4);
connecter_comme('livreur');
leve(fn() => Livraison::partir($l4), 'introuvable', 'Livreur non affecté : la livraison lui est « introuvable »');
connecter_comme('gerant');
Livraison::affecter($l4, $livreur);
egal('prete', Livraison::trouver($l4)['statut'], 'Livraison prête et affectée par le gérant');
egal([7, 2, 5], rec_stock($chemise), 'Préparer et affecter ne sortent rien du stock : 7 / 2 / 5');

connecter_comme('livreur');
verifier(Livraison::partir($l4), 'Le livreur démarre la livraison');
verifier(!Livraison::partir($l4), 'Départ rejoué : sans effet');
egal([5, 0, 5], rec_stock($chemise), 'Départ : sortie physique unique, 5 / 0 / 5');
egal(3, rec_mouvements($chemise, 'sortie'), 'Trois sorties en tout pour la chemise (V1, V3 et V4), pas une de plus');
egal('confirmee / non_paye / en_cours', rec_statuts($v4), 'V4 : « confirmée / non payé / en cours »');
leve(fn() => Livraison::remettre($l4, 'code', '000000'), 'pas le bon', 'Mauvais code de remise : refusé');
$code = (string) valeur_sql('SELECT code_remise FROM livraisons WHERE id = ?', [$l4]);
verifier(Livraison::remettre($l4, 'code', $code), 'Remise au client avec le bon code');
$livraison = Livraison::trouver($l4);
verifier($livraison['statut'] === 'livree' && $livraison['preuve_type'] === 'code' && $livraison['date_remise'] !== null, 'PREUVE de remise enregistrée (type « code », date de remise)');
egal('confirmee / non_paye / livree', rec_statuts($v4), 'Livrée mais NON réglée : la vente reste ouverte, « non payé »');
egal([440.0, 5], rec_caisse($usd), 'La remise ne touche pas la caisse : 440 $, 5 mouvements');

$jeton_livreur = jeton();
[$deja, $p1] = rec_formulaire('paiement-livreur', $jeton_livreur, fn($j) => Livraison::encaisser($l4, 30, 'USD', 'especes', ['jeton' => $j]));
[$deja2, $p1b] = rec_formulaire('paiement-livreur', $jeton_livreur, fn($j) => Livraison::encaisser($l4, 30, 'USD', 'especes', ['jeton' => $j]));
verifier(!$deja && $deja2 && (string) $p1 === (string) $p1b, 'Le livreur encaisse 30 $ ; le même envoi rejoué n\'ajoute rien');
egal([440.0, 5], rec_caisse($usd), 'ENCAISSEMENT par le livreur : rien n\'entre en caisse (440 $, 5 mouvements)');
egal(30.0, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser du livreur : 30 $');
egal('confirmee / partiel / livree', rec_statuts($v4), 'Livrée, payée en partie : toujours ouverte (une commande livrée n\'est pas réglée)');
leve(fn() => Livraison::encaisser($l4, 14, 'USD', 'especes', ['jeton' => jeton()]), 'dépasse', 'Encaisser 14 $ pour 13 $ dus : refusé');
Livraison::encaisser($l4, 13, 'USD', 'especes', ['jeton' => jeton()]);
egal('cloturee / paye / livree', rec_statuts($v4), 'Paiement complet (30 + 13) : la vente est réglée et clôturée');
egal(43.0, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser : 43 $');
egal(0, (int) valeur_sql("SELECT COUNT(*) FROM caisse_mouvements m JOIN paiements p ON m.cle = CONCAT('paiement:', p.id) WHERE p.vente_id = ?", [$v4]),
     'Aucun mouvement de caisse pour les deux paiements reçus par le livreur');

connecter_comme('gerant');
leve(fn() => Livraison::encaisser($l4, 1, 'USD', 'especes'), 'introuvable', 'Le gérant n\'encaisse pas « comme livreur »');
leve(fn() => Reversement::enregistrer($livreur, 44, 'USD', $usd), 'dépasse', 'Reverser 44 $ pour 43 $ reçus : refusé');
leve(fn() => Reversement::enregistrer($livreur, 10, 'USD', $cdf), 'CDF', 'Reverser des dollars dans la caisse en francs : refusé');
$jeton_rev = jeton();
[$deja, $rev1] = rec_formulaire('reversement', $jeton_rev, fn() => Reversement::enregistrer($livreur, 25, 'USD', $usd, null, 'Reversement partiel'));
[$deja2] = rec_formulaire('reversement', $jeton_rev, fn() => Reversement::enregistrer($livreur, 25, 'USD', $usd, null, 'Reversement partiel'));
verifier(!$deja && $deja2, 'REVERSEMENT partiel de 25 $ ; le même envoi rejoué n\'ajoute rien');
egal([465.0, 6], rec_caisse($usd), 'L\'argent entre en caisse au reversement : 465 $, 6 mouvements');
egal(18.0, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser : 43 − 25 = 18 $');
egal('cloturee / paye / livree', rec_statuts($v4), 'Le reversement ne change rien à la vente (déjà réglée par le client)');
rec_formulaire('reversement', jeton(), fn() => Reversement::enregistrer($livreur, 18, 'USD', $usd, null, 'Solde de la tournée'));
egal([483.0, 7], rec_caisse($usd), 'Reversement total : Caisse USD = 483 $, 7 mouvements');
egal(0.0, Reversement::resteAReverser($livreur)['USD'], 'Plus rien à reverser');
leve(fn() => Reversement::enregistrer($livreur, 1, 'USD', $usd), 'rien à reverser', 'Reverser sans rien devoir : refusé');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM livraisons WHERE id = ? AND statut = 'livree' AND preuve_type = 'code'", [$l4]), 'Suivi 1 — remise : 1 livraison livrée avec preuve');
egal(43.0, (float) valeur_sql("SELECT SUM(montant) FROM paiements WHERE livraison_id = ? AND recu_par = 'livreur'", [$l4]), 'Suivi 2 — encaissé par le livreur : 43 $');
egal(43.0, (float) valeur_sql('SELECT SUM(montant) FROM reversements WHERE livreur_id = ?', [$livreur]), 'Suivi 3 — reversé à la caisse : 43 $ (25 + 18)');

// Seconde livraison, laissée en suspens pour les rapports : livrée contre signature, 20 $ reçus sur 32 $, rien reversé.
$v5 = Vente::creer($coordonnees + ['frais_livraison' => '2'], [['variante_id' => $pantalon, 'quantite' => 1]]);
Vente::confirmer($v5);
$l5 = (int) Livraison::deVente($v5)['id'];
Livraison::preparer($l5);
Livraison::affecter($l5, $livreur);
connecter_comme('livreur');
Livraison::partir($l5);
Livraison::remettre($l5, 'signature', 'Cliente Recette');
Livraison::encaisser($l5, 20, 'USD', 'especes', ['jeton' => jeton()]);
egal('confirmee / partiel / livree', rec_statuts($v5), 'V5 livrée (32 $), 20 $ reçus par le livreur : ouverte, il reste 12 $ à payer');
egal([3, 0, 3], rec_stock($pantalon), 'Pantalon : 3 / 0 / 3');
egal([483.0, 7], rec_caisse($usd), 'Caisse USD inchangée : 483 $, 7 mouvements');

// ====================================================================================================== Scénario 5
section('§ 12.5 — Admin : avance puis salaire → reste correct, total décaissé = salaire, aucun double décaissement');
connecter_comme('gerant');
leve(fn() => Agent::enregistrer(['nom' => 'Agent du gérant']), 'rôle', 'Le gérant ne gère pas les agents (réservé au propriétaire)');
connecter_comme('admin');
$agent = Agent::enregistrer(['nom' => 'Vendeuse Recette', 'fonction' => 'Vendeuse', 'remuneration_convenue' => '100', 'devise' => 'USD']);
$jeton_avance = jeton();
[$deja, $avance] = rec_formulaire('avance', $jeton_avance, fn() => Agent::avancer($agent, 30, 'USD', $usd, ['motif' => 'Avance de mi-mois']));
[$deja2] = rec_formulaire('avance', $jeton_avance, fn() => Agent::avancer($agent, 30, 'USD', $usd, ['motif' => 'Avance de mi-mois']));
verifier(!$deja && $deja2, 'Avance de 30 $ ; le même envoi rejoué n\'en crée pas une seconde');
egal([453.0, 8], rec_caisse($usd), 'L\'avance est décaissée une fois : Caisse USD = 453 $, 8 mouvements');
$remuneration = Remuneration::creer($agent, ['periode' => date('Y-m'), 'base' => '100']);
$r = Remuneration::trouver($remuneration);
egal([100.0, 30.0, 70.0], [(float) $r['total_du'], (float) $r['avances_deduites'], Remuneration::reste($r)], 'Salaire de 100 $ : avance de 30 $ imputée, reste à payer 70 $');
egal([453.0, 8], rec_caisse($usd), 'Imputer l\'avance ne décaisse rien : toujours 453 $, 8 mouvements');
leve(fn() => Remuneration::payer($remuneration, 100, $usd, ['jeton' => jeton()]), 'reste à payer', 'Payer le salaire entier (100 $) par-dessus l\'avance : refusé');
$jeton_paie = jeton();
verifier(Remuneration::payer($remuneration, 70, $usd, ['jeton' => $jeton_paie]) > 0, 'Règlement du reste : 70 $');
verifier(Remuneration::payer($remuneration, 70, $usd, ['jeton' => $jeton_paie]) === null, 'Règlement rejoué (même jeton) : aucun second décaissement');
egal([383.0, 9], rec_caisse($usd), 'Caisse USD = 383 $, 9 mouvements');
$r = Remuneration::trouver($remuneration);
egal([0.0, 'payee'], [Remuneration::reste($r), $r['statut']], 'Rémunération soldée');
$sorties = array_values(array_filter(Agent::decaissements($agent), fn($m) => $m['sens'] === 'sortie'));
egal([2, 100.0], [count($sorties), round(array_sum(array_column($sorties, 'montant')), 2)], 'Total décaissé pour l\'agent = 100 $ = le salaire, en 2 mouvements (avance + règlement)');
leve(fn() => Remuneration::payer($remuneration, 1, $usd, ['jeton' => jeton()]), 'soldée', 'Payer encore une rémunération soldée : refusé');

// Charges laissées en suspens pour les rapports : une rémunération payée en partie, deux dépenses dont une en francs à moitié payée.
$agent2 = Agent::enregistrer(['nom' => 'Magasinier Recette', 'fonction' => 'Magasinier', 'remuneration_convenue' => '80', 'devise' => 'USD']);
$remuneration2 = Remuneration::creer($agent2, ['periode' => date('Y-m'), 'base' => '80']);
Remuneration::payer($remuneration2, 50, $usd, ['jeton' => jeton()]);
egal([333.0, 10], rec_caisse($usd), 'Seconde rémunération (80 $) payée 50 $ : Caisse USD = 333 $, 10 mouvements');
connecter_comme('gerant');
$categories_depense = array_column(Depense::categories(), 'id', 'nom');
$loyer = Depense::creer(['beneficiaire' => 'Bailleur', 'categorie_id' => $categories_depense['Loyer'], 'motif' => 'Loyer du mois', 'montant' => 50.0, 'devise' => 'USD', 'taux' => 2800]);
$jeton_loyer = jeton();
verifier(Depense::payer($loyer, 50, $usd, ['jeton' => $jeton_loyer]) > 0 && Depense::payer($loyer, 50, $usd, ['jeton' => $jeton_loyer]) === null,
         'Loyer de 50 $ payé ; règlement rejoué : aucun second décaissement');
$electricite = Depense::creer(['beneficiaire' => 'Compagnie', 'categorie_id' => $categories_depense['Électricité'], 'motif' => 'Facture d\'électricité',
                               'montant' => 28000.0, 'devise' => 'CDF', 'taux' => 2800]);
Depense::payer($electricite, 14000, $cdf, ['jeton' => jeton()]);
egal([[283.0, 11], [64400.0, 2]], [rec_caisse($usd), rec_caisse($cdf)], 'Caisse USD 283 $ (11 mouvements) ; Caisse CDF 64 400 FC (2 mouvements)');
egal('partiel', Depense::trouver($electricite)['statut'], 'Électricité (28 000 FC) payée à moitié');

// ====================================================================================================== Scénario 6
section('§ 12.6 — Livreur : accès limité aux missions (côté modèles)');
connecter_comme('livreur');
egal(['livraisons.miennes'], Permission::de(['livreur']), 'Le rôle livreur n\'a qu\'une permission : ses propres livraisons');
egal(['mes-livraisons'], array_column(menu_application(), 'page'), 'Son menu ne contient que « Mes livraisons »');
verifier(Livraison::mienne($l4) !== null && Livraison::mienne($l5) !== null, 'Il voit les livraisons qui lui sont affectées');
egal(2, count(Livraison::duLivreur($livreur)), 'Ses missions : les 2 livraisons qui lui ont été confiées');
verifier(!peut('ventes.voir', 'stock.voir', 'caisse.voir', 'clients.voir', 'articles.voir', 'rapports.voir', 'couts.voir', 'livraisons.voir', 'reversements.recevoir'),
         'Aucune permission sur les ventes, le stock, la caisse, les clients, les articles, les rapports, les coûts');
$refus = [
    'enregistrer un achat' => fn() => Appro::creer(['date_achat' => $aujourdhui, 'devise' => 'USD', 'taux' => 2800, 'statut' => 'achete'], [['variante_id' => $chemise, 'quantite' => 1, 'prix_unitaire' => 1]]),
    'réceptionner un achat' => fn() => Appro::recevoir($appro, [$ligne_chemise => ['acceptee' => 1]]),
    'régler un fournisseur' => fn() => Appro::payer($appro, 1, $usd, ['jeton' => jeton()]),
    'constater une dépense' => fn() => Depense::creer(['categorie_id' => $categories_depense['Loyer'], 'motif' => 'Faux loyer', 'montant' => 1.0, 'devise' => 'USD']),
    'payer une dépense' => fn() => Depense::payer($electricite, 1, $cdf, ['jeton' => jeton()]),
    'faire un apport ou un retrait' => fn() => Caisse::operation('retrait', $usd, 1, 'Retrait indu', ['jeton' => jeton()]),
    'transférer entre caisses' => fn() => Caisse::transferer($usd, $cdf, 1, 'Transfert indu', ['taux' => 2800, 'jeton' => jeton()]),
    'clôturer la caisse' => fn() => Caisse::cloturer($usd, $aujourdhui, 0),
    'remettre une avance' => fn() => Agent::avancer($agent, 1, 'USD', $usd),
    'payer une rémunération' => fn() => Remuneration::payer($remuneration2, 1, $usd, ['jeton' => jeton()]),
    'ouvrir un inventaire' => fn() => Inventaire::creer(),
    'préparer une livraison' => fn() => Livraison::preparer($l5),
    's\'affecter une livraison' => fn() => Livraison::affecter($l5, $livreur),
];
foreach ($refus as $geste => $f) {
    leve($f, '', 'Refusé au livreur par le modèle : ' . $geste);
}
egal([[283.0, 11], [64400.0, 2]], [rec_caisse($usd), rec_caisse($cdf)], 'Après ces tentatives : caisses inchangées');
// Ces modèles-là ne revérifient pas le rôle : le contrôle repose sur exiger_permission() dans le contrôleur (vérifié par HTTP plus bas).
rec_constat('Vente, Retour et Reversement ne vérifient pas eux-mêmes le rôle (contrairement à Appro, Caisse, Dépense, Agent, Inventaire) : '
          . 'pour un livreur, le refus de créer une vente, d\'annuler, de rembourser ou de recevoir un reversement n\'existe que dans les contrôleurs.');

$_SESSION['utilisateur'] = ['id' => $livreur2, 'nom' => 'Livreur Deux', 'telephone' => '243990000106', 'roles' => ['livreur'],
                            'boutique_id' => $GLOBALS['boutique_test'], 'plateforme' => false];
verifier(Livraison::mienne($l4) === null && Livraison::mienne($l5) === null, 'Un autre livreur ne voit pas ces livraisons');
egal(0, count(Livraison::duLivreur($livreur2)), 'Il n\'a aucune mission');
leve(fn() => Livraison::encaisser($l5, 12, 'USD', 'especes', ['jeton' => jeton()]), 'introuvable', 'Il ne peut pas encaisser sur la livraison d\'un collègue');
leve(fn() => Livraison::echouer($l4, 'Je tente ma chance'), 'introuvable', 'Ni en changer le statut');

connecter_autre_boutique();
verifier(Vente::trouver($v1) === null && Livraison::trouver($l4) === null && Stock::variante($chemise) === null && Appro::trouver($appro) === null
         && Tresorerie::trouver($usd) === null && Client::trouver($client) === null && Agent::trouver($agent) === null && Depense::trouver($loyer) === null
         && Retour::trouver($retour) === null && Remuneration::trouver($remuneration) === null,
         'Autre boutique (propriétaire) : vente, livraison, article, achat, caisse, client, agent, dépense, retour, rémunération — tout est introuvable');
leve(fn() => Vente::encaisser($v5, 12, 'USD', 'especes', ['caisse_id' => $usd, 'jeton' => jeton()]), 'introuvable', 'Autre boutique : encaisser sur une vente d\'ici est refusé');
egal(0.0, Reversement::resteAReverser($livreur)['USD'] + Reversement::resteAReverser($livreur)['CDF'], 'Autre boutique : le reste à reverser d\'un livreur d\'ici vaut zéro');

// Un inventaire en brouillon (aucun effet sur le stock) : sa fiche servira au parcours HTTP.
connecter_comme('magasinier');
$inventaire = Inventaire::creer();

// ====================================================================================================== Scénario 8
section('Concordance des rapports avec les valeurs calculées à la main');
connecter_comme('admin');
$du = date('Y-m-01');
$au = date('Y-m-t');
// Ce que le test a fait (tout au taux de 2 800 FC pour 1 $) :
//   V1  3 chemises = 60 $, payée 60 $ en caisse ; retour contrôlé de 2 (1 bon état, 1 endommagée) = 40 $ ; 40 $ remboursés.
//   V2  2 chemises, annulée avant la sortie ; une commande de 6 chemises jamais confirmée, annulée.
//   V3  1 pantalon + 1 chemise = 50 $ − 2 $ de remise = 48 $ ; acompte 20 $ en caisse, solde 78 400 FC (28 $) en caisse CDF.
//   V4  2 chemises 40 $ + 3 $ de frais = 43 $, livrée ; 30 $ + 13 $ reçus par le livreur ; 25 $ + 18 $ reversés.
//   V5  1 pantalon 30 $ + 2 $ de frais = 32 $, livrée ; 20 $ reçus par le livreur, rien reversé ; reste dû 12 $.
$s = Rapport::synthese($du, $au, true);

// 1. Ventes : commandes confirmées ou clôturées = V1, V3, V4, V5. Brut = 60 + 48 + 43 + 32 = 183 ; retours 40 ; montant 143.
$r = $s['ventes'];
egal([4, 183.0, 40.0, 143.0], [$r['nombre'], $r['brut'], $r['retours'], $r['montant']], 'Ventes : 4 ventes, brut 183 $, retours 40 $, montant vendu 143 $');
egal([5.0, 35.75], [$r['frais_livraison'], $r['panier_moyen']], 'Ventes : dont 5 $ de frais de livraison ; panier moyen 143 / 4 = 35,75 $');

// 2. Encaissements : 60 + 20 + 28 (78 400 FC) en caisse, 30 + 13 + 20 chez le livreur = 171 ; remboursé 40 ; net 131.
$r = $s['encaissements'];
egal([171.0, 40.0, 131.0, 7], [$r['encaisse'], $r['rembourse'], $r['net'], $r['nombre']], 'Encaissements : 171 $ encaissés, 40 $ remboursés, net 131 $, 7 écritures');
egal(['caisse' => 68.0, 'livreur' => 63.0], $r['par_recepteur'], 'Encaissements : 68 $ nets reçus en caisse (60 + 20 + 28 − 40), 63 $ reçus par le livreur');
egal(['USD' => ['encaisse' => 143.0, 'rembourse' => 40.0], 'CDF' => ['encaisse' => 78400.0, 'rembourse' => 0.0]], $r['par_devise'],
     'Encaissements par devise d\'origine : 143 $ (40 $ remboursés) et 78 400 FC');
verifier(abs($s['ventes']['montant'] - $r['net']) > 1, 'Montant vendu (143 $) et montant encaissé (131 $) sont bien deux chiffres distincts');

// 3. Marge : articles sortis nets de retours et de remise.
//   CA   V1 : 1 chemise × 20 = 20 ; V3 : 50 × 48/50 = 48 ; V4 : 40 ; V5 : 30 → 138 $ (frais de livraison exclus).
//   Coût V1 : 3 chemises sorties, 2 retournées dont 1 seule REMISE EN STOCK → (3 − 1) × 8,80 = 17,60 (la chemise endommagée
//           ne revient pas en stock : son coût de 8,80 $ reste dans le coût des ventes) ;
//        V3 : 17,60 + 8,80 ; V4 : 2 × 8,80 ; V5 : 17,60 → 79,20 $. Marge = 138 − 79,20 = 58,80 $, soit 58,80 / 138 = 42,6 %.
//   Avant cette règle, le retour retirait le coût des DEUX chemises : coût 70,40 $, marge 67,60 $ (49,0 %) — la perte n'apparaissait nulle part.
$r = $s['marge'];
egal([138.0, 79.20, 58.80, 6, 4], [$r['ca'], $r['cout'], $r['marge'], $r['quantite'], $r['ventes']], 'Marge : CA 138 $, coût 79,20 $, marge 58,80 $ sur 6 pièces et 4 ventes');
egal(42.6, $r['taux'], 'Taux de marge : 42,6 %');
egal(['quantite' => 1, 'cout' => 8.80], $r['pertes_retours'], 'Pertes sur retours endommagés : 1 chemise, 8,80 $ (comprises dans le coût des ventes)');
// La perte est maintenant quelque part : coût des ventes 79,20 = coût des 6 pièces restées vendues (70,40) + la chemise endommagée (8,80).
egal(70.40, round($r['cout'] - $r['pertes_retours']['cout'], 2), 'Coût des 6 pièces restées chez les clients : 70,40 $ ; le reste du coût est la perte');

// 4. Résultat : charges = dépenses 50 $ + 28 000 FC (10 $) = 60 $ ; rémunérations dues 100 + 80 = 180 $ → 240 $.
//    Résultat = 58,80 − 240 = −181,20 $ (−172,40 $ quand la perte de 8,80 $ n'était pas comptée).
$r = $s['resultat'];
egal([60.0, 180.0, 240.0, -181.20], [$r['depenses'], $r['remunerations'], $r['charges'], $r['resultat']], 'Résultat : dépenses 60 $, rémunérations 180 $, charges 240 $, résultat −181,20 $');
$memoire = array_column($r['pour_memoire'], 'montant', 'nature');
egal(['avance_agent' => 30.0, 'achat' => 100.0, 'remboursement_client' => 40.0], $memoire, 'Pour mémoire, hors charges : avance 30 $, règlement fournisseur 100 $, remboursement client 40 $');

// 5. Trésorerie : Caisse USD 283 $, Caisse CDF 64 400 FC (= 23 $ au taux du jour) → 306 $.
$r = $s['tresorerie'];
egal(['USD' => 283.0, 'CDF' => 64400.0], $r['par_devise'], 'Trésorerie par devise : 283 $ et 64 400 FC');
egal(306.0, $r['total_jour'], 'Trésorerie réunie au taux du jour : 283 + 64 400 / 2 800 = 306 $');
$n = $r['mouvements']['par_nature'];
egal([500.0, 108.0, 43.0], [$n['apport']['entrees'], $n['vente']['entrees'], $n['reversement_livreur']['entrees']], 'Entrées : apport 500 $, ventes 108 $ (60 + 20 + 28), reversements 43 $');
egal([100.0, 40.0, 30.0, 120.0, 55.0], [$n['achat']['sorties'], $n['remboursement_client']['sorties'], $n['avance_agent']['sorties'], $n['remuneration']['sorties'], $n['depense']['sorties']],
     'Sorties : achat 100 $, remboursement 40 $, avance 30 $, rémunérations 120 $, dépenses 55 $ (50 + 14 000 FC)');
egal([151.0, 345.0, 500.0], [$r['mouvements']['entrees'], $r['mouvements']['sorties'], $r['mouvements']['apports']], 'Activité : 151 $ d\'entrées, 345 $ de sorties, 500 $ d\'apport');
egal($r['total_jour'], round($r['mouvements']['apports'] + $r['mouvements']['entrees'] - $r['mouvements']['sorties'], 2), 'Apport + entrées − sorties = trésorerie (500 + 151 − 345 = 306)');
egal(13, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ?', [$GLOBALS['boutique_test']]), '13 mouvements de caisse en tout (11 en dollars, 2 en francs)');

// 6. Créances et dettes, à ce jour.
$r = $s['creances'];
egal([1, ['USD' => 12.0], 12.0], [$r['clients']['nombre'], $r['clients']['par_devise'], $r['clients']['principal']], 'Créances clients : 1 vente, 12 $ (V5)');
egal(0, $r['a_rembourser']['nombre'], 'Rien à rembourser aux clients (V1 a été remboursée, les ventes annulées n\'avaient rien encaissé)');
egal([1, ['USD' => 76.0]], [$r['fournisseurs']['nombre'], $r['fournisseurs']['par_devise']], 'Dette fournisseur : 76 $');
egal([1, ['USD' => 30.0]], [$r['remunerations']['nombre'], $r['remunerations']['par_devise']], 'Rémunération restant à payer : 30 $');
egal([1, ['CDF' => 14000.0], 5.0], [$r['depenses']['nombre'], $r['depenses']['par_devise'], $r['depenses']['principal']], 'Dépense restant à payer : 14 000 FC, soit 5 $');
egal([1, ['USD' => 20.0]], [$r['livreurs']['nombre'], $r['livreurs']['par_devise']], 'Argent chez les livreurs : 20 $');

// 7. Livreurs : reçu 30 + 13 + 20 = 63 $, reversé 43 $, reste 20 $ ; 2 livraisons livrées.
egal(['par_devise' => ['USD' => 20.0], 'livreurs' => 1], Rapport::resteAReverser(), 'Reste à reverser : 20 $, 1 livreur');
$r = $s['livreurs'];
egal([2, 0, ['USD' => 20.0], ['USD' => 63.0], ['USD' => 43.0]], [$r['livrees'], $r['echecs'], $r['reste_par_devise'], $r['encaisse_par_devise'], $r['reverse_par_devise']],
     'Livreurs : 2 livraisons livrées, 63 $ reçus, 43 $ reversés, 20 $ à reverser');

// 8. Stocks : chemise M 5 (seuil 3), pantalon 3 (seuil 3 : faible), chemise L jamais reçue (rupture).
$r = $s['stocks'];
egal([[5, 0, 5], [3, 0, 3], [0, 0, 0]], [rec_stock($chemise), rec_stock($pantalon), rec_stock($chemise_l)], 'Stock final : chemise M 5, pantalon 3, chemise L 0');
egal([$chemise_l, $pantalon], array_map('intval', array_column($r['a_reappro'], 'id')), 'Stocks faibles : la chemise L (rupture) puis le pantalon (au seuil) ; la chemise M (5 > 3) n\'y est pas');
egal([2, 1], [$r['faibles'], $r['ruptures']], 'Soit 2 variantes au seuil ou en dessous, dont 1 rupture');
egal([8, 96.80], [$r['valeur']['pieces'], $r['valeur']['valeur']], 'Valeur du stock : 5 × 8,80 + 3 × 17,60 = 96,80 $ pour 8 pièces');
$meilleures = array_column($r['meilleures_ventes'], null, 'variante_id');
egal([4, 79.20], [(int) $meilleures[$chemise]['quantite'], (float) $meilleures[$chemise]['chiffre']], 'Meilleures ventes : chemise M, 4 pièces nettes (1 + 1 + 2), 79,20 $ (20 + 19,20 + 40)');
egal([2, 58.80], [(int) $meilleures[$pantalon]['quantite'], (float) $meilleures[$pantalon]['chiffre']], 'Meilleures ventes : pantalon, 2 pièces, 58,80 $ (28,80 + 30)');
egal(0, count($r['livraisons']) + count($r['appros']), 'Aucune livraison ni réception en attente');

// Les rapports détaillés et leurs totaux reprennent les mêmes chiffres (une ligne par opération).
$totaux = fn(string $type, string $cle) => Rapport::totaux(array_column(Rapport::detail($type, $du, $au, true), null, 'cle')[$cle]);
$lignes = fn(string $type, string $cle) => count(array_column(Rapport::detail($type, $du, $au, true), null, 'cle')[$cle]['lignes']);
egal([4, 7, 5, 1], [$lignes('ventes', 'ventes'), $lignes('encaissements', 'encaissements'), $lignes('marge', 'marge'), $lignes('marge', 'pertes_retours')],
     'Rapports détaillés : 4 ventes, 7 paiements, 5 lignes d\'articles sortis, 1 ligne de perte sur retour endommagé');
egal(['quantite_endommagee' => 1.0, 'perte' => 8.80], $totaux('marge', 'pertes_retours'), 'Détail « Pertes sur retours endommagés » : 1 pièce, 8,80 $');
verifier(in_array(143.0, array_map(fn($x) => is_array($x) ? null : round((float) $x, 2), $totaux('ventes', 'ventes')), true),
         'Le total du rapport détaillé des ventes est aussi 143 $');
foreach (array_keys(Rapport::TYPES) as $type) {
    $tableaux = Rapport::detail($type, $du, $au, true);
    $ok = count($tableaux) > 0;
    foreach ($tableaux as $tableau) {
        [$entetes, $corps] = Rapport::csv($tableau);
        $ok = $ok && count($entetes) > 0 && count($corps) === count($tableau['lignes']);
    }
    verifier($ok, "Rapport détaillé « $type » : ses tableaux s'exportent en CSV, autant de lignes qu'à l'écran");
}
verifier(str_starts_with(Synthese::pdf(['du' => $du, 'au' => $au, 'cle' => 'libre', 'libelle' => 'Recette'], true, $s), '%PDF-'), 'La synthèse PDF se génère sur ces données');
connecter_comme('gerant');
verifier(!peut('rapports.voir'), 'Le gérant n\'a pas la permission rapports.voir (matrice des rôles) : les rapports sont réservés au propriétaire');

// ====================================================================================================== Scénario 9
section('Invariants globaux sur la base jetable');
$resultats = invariants_globaux(bdd());
foreach ($resultats as $r) {
    verifier(!$r['violations'], $r['nom'] . ' (' . $r['controles'] . ')' . ($r['violations'] ? ' — ' . implode(' ; ', array_slice($r['violations'], 0, 3)) : ''));
}

// Les gestes sensibles du parcours ont laissé leur trace au journal des modifications (qui, quoi, quand).
$journal = array_map('intval', array_column(bdd()->query('SELECT action, COUNT(*) AS n FROM journal WHERE boutique_id = ' . (int) $GLOBALS['boutique_test'] . ' GROUP BY action')->fetchAll(), 'n', 'action'));
$attendues = ['caisse.apport' => 1, 'remuneration.creer' => 2, 'retour.controler' => 1, 'reversement.recevoir' => 2, 'vente.annuler' => 2, 'vente.rembourser' => 1, 'vente.remise' => 1];
$trouvees = array_intersect_key($journal, $attendues);
ksort($trouvees);
egal($attendues, $trouvees, 'Journal : 1 apport, 2 rémunérations constatées, 1 retour contrôlé, 2 reversements, 2 annulations, 1 remboursement, 1 remise accordée');
// ====================================================================================================== Scénario 7
section('§ 12.7 — Sauvegarde → restauration dans une base jetable distincte → mêmes chiffres clés');
connecter_comme('admin');
$base = (string) config('db')['nom'];
$copie = $base . '_restauree';
// Le nom de la base réelle, lu sans la variable d'environnement des tests : la restauration ne doit jamais la viser.
$env = getenv('DUKANI_BDD');
putenv('DUKANI_BDD');
$base_reelle = (string) (require dirname(__DIR__) . '/config/config.php')['db']['nom'];
putenv('DUKANI_BDD=' . $env);
verifier(str_starts_with($base, 'dukani_test_') && $copie !== $base_reelle && $base !== $base_reelle, "Sauvegarde de « $base », restauration vers « $copie » : jamais « $base_reelle »");
$db = config('db');
$serveur = new PDO("mysql:host={$db['hote']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dossier = sys_get_temp_dir() . '/dukani_recette_' . bin2hex(random_bytes(4));
/** Chiffres clés d'une base : stock d'une variante, solde d'une caisse, reste à payer d'une vente, et volumes des deux journaux. */
$chiffres = function (string $nom) use ($serveur, $chemise, $usd, $v5): array {
    $un = fn(string $sql) => $serveur->query(str_replace('{b}', "`$nom`", $sql))->fetch(PDO::FETCH_NUM);
    return [
        'stock chemise (physique, réservé)' => array_map('intval', $un("SELECT stock_physique, stock_reserve FROM {b}.variantes WHERE id = $chemise")),
        'solde Caisse USD' => (float) $un("SELECT SUM(CASE WHEN sens = 'entree' THEN montant ELSE -montant END) FROM {b}.caisse_mouvements WHERE caisse_id = $usd")[0],
        'reste à payer V5' => (float) $un("SELECT (total - total_retours) - (montant_encaisse - montant_rembourse) FROM {b}.ventes WHERE id = $v5")[0],
        'mouvements de stock' => (int) $un('SELECT COUNT(*) FROM {b}.stock_mouvements')[0],
        'mouvements de caisse' => (int) $un('SELECT COUNT(*) FROM {b}.caisse_mouvements')[0],
        'paiements' => (int) $un('SELECT COUNT(*) FROM {b}.paiements')[0],
    ];
};
try {
    $serveur->exec("DROP DATABASE IF EXISTS `$copie`");
    $sauvegarde = Sauvegarde::creer(['dossier' => $dossier, 'sans_fichiers' => true, 'garder' => 0]);
    verifier(is_file($sauvegarde['base']) && filesize($sauvegarde['base']) > 500, 'Sauvegarde écrite (' . $sauvegarde['methode'] . ', ' . basename($sauvegarde['base']) . ')');
    $compte_rendu = Sauvegarde::restaurer($sauvegarde['base'], $copie);
    verifier($compte_rendu['conforme'] === true && !$compte_rendu['ecarts'], 'Restauration conforme : chaque table retrouve son nombre de lignes');
    $avant = $chiffres($base);
    egal(['stock chemise (physique, réservé)' => [5, 0], 'solde Caisse USD' => 283.0, 'reste à payer V5' => 12.0, 'mouvements de stock' => 16, 'mouvements de caisse' => 13, 'paiements' => 7],
         $avant, 'Chiffres clés de la base d\'origine : chemise 5 / 0, Caisse USD 283 $, reste V5 12 $, 16 mouvements de stock, 13 de caisse, 7 paiements');
    egal($avant, $chiffres($copie), 'Base restaurée : exactement les mêmes chiffres clés');
    $restauree = new PDO("mysql:host={$db['hote']};dbname=$copie;charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $violes = array_filter(invariants_globaux($restauree), fn($r) => (bool) $r['violations']);
    egal(0, count($violes), 'Les invariants globaux tiennent aussi dans la base restaurée');
    // Contre-épreuve : le contrôle d'invariants n'est pas complaisant. Trois anomalies glissées dans la COPIE doivent être vues.
    $restauree->exec("UPDATE variantes SET stock_physique = stock_physique + 1 WHERE id = $chemise");
    $restauree->exec("UPDATE ventes SET montant_encaisse = montant_encaisse + 5 WHERE id = $v5");
    $restauree->exec("INSERT INTO caisse_mouvements (boutique_id, caisse_id, sens, montant, devise, taux, nature, origine, origine_id, date_operation)
                      SELECT boutique_id, caisse_id, sens, montant, devise, taux, nature, origine, origine_id, date_operation FROM caisse_mouvements WHERE origine = 'paiement' LIMIT 1");
    $violes = array_column(array_filter(invariants_globaux($restauree), fn($r) => (bool) $r['violations']), 'nom');
    verifier(count($violes) >= 3 && (bool) preg_grep('/^Stock : pour chaque variante/', $violes) && (bool) preg_grep('/^Ventes : montant encaissé/', $violes),
             'Contre-épreuve : un stock faussé, un encaissé faussé et un mouvement de caisse en double sont détectés (' . count($violes) . ' invariants violés dans la copie)');
    $restauree = null;
} catch (Throwable $e) {
    verifier(false, 'Sauvegarde / restauration : ' . get_class($e) . ' — ' . $e->getMessage());
} finally {
    $serveur->exec("DROP DATABASE IF EXISTS `$copie`");
    foreach (glob($dossier . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $fichier) {
        @unlink($fichier);
    }
    @rmdir($dossier);
}
rec_constat('§ 12.7 : seule la restauration de la base est vérifiée ici. Les parcours « mobile » (PWA installée) et « Windows » (.exe) ne sont pas automatisés.');

// ====================================================================================================== Scénario 10
if (!function_exists('curl_init')) {
    section('Parcours par HTTP');
    verifier(false, 'Extension curl absente : le parcours par HTTP n\'a PAS été fait');
} else {
    // ------------------------------------------------------------------ 10 a. Fiches d'une autre boutique → 404 (serveur local sur la base jetable)
    section('HTTP sur la base jetable : chaque fiche répond 200 à son propriétaire, 404 à une autre boutique');
    $port = null;
    foreach (range(18761, 18790) as $essai) {
        if ($prise = @stream_socket_server("tcp://127.0.0.1:$essai")) {
            fclose($prise);
            $port = $essai;
            break;
        }
    }
    $nul = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $processus = $port ? proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__)], [['file', $nul, 'r'], ['file', $nul, 'w'], ['file', $nul, 'w']], $tubes, dirname(__DIR__)) : false;
    $pret = false;
    for ($i = 0; $processus && $i < 50 && !$pret; $i++) {
        usleep(100000);
        if ($prise = @fsockopen('127.0.0.1', $port, $n_erreur, $t_erreur, 0.2)) {
            fclose($prise);
            $pret = true;
        }
    }
    if (!$pret) {
        verifier(false, 'Serveur PHP local indisponible : le contrôle « fiche d\'une autre boutique → 404 » n\'a PAS été fait');
    } else {
        try {
            $ici = new ClientHttp("http://127.0.0.1:$port/");
            $ici->connecter('243990000101', 'mot-de-passe-test');
            $ailleurs = new ClientHttp("http://127.0.0.1:$port/");
            $ailleurs->connecter('243990001000', 'mot-de-passe-test');
            verifier($ici->get('tableau')['code'] === 200 && $ailleurs->get('tableau')['code'] === 200, 'Les deux propriétaires sont connectés (tableau de bord : 200)');
            $fiches = [
                ['vente', ['id' => $v1]], ['vente', ['id' => $v4]], ['vente-recu', ['id' => $v3]], ['retour', ['id' => $retour]], ['retour', ['vente' => $v5]],
                ['appro', ['id' => $appro]], ['livraison', ['id' => $l4]], ['article', ['id' => $chemise_article]], ['article-modifier', ['id' => $chemise_article]],
                ['stock-variante', ['id' => $chemise]], ['client', ['id' => $client]], ['client-modifier', ['id' => $client]],
                ['fournisseur', ['id' => $fournisseur]], ['agent', ['id' => $agent]], ['agent-modifier', ['id' => $agent]], ['remuneration', ['id' => $remuneration]],
                ['depense', ['id' => $electricite]], ['inventaire', ['id' => $inventaire]], ['caisse-journal', ['caisse_id' => $usd]],
                ['caisse-cloture', ['caisse_id' => $usd]], ['utilisateur', ['id' => $livreur]],
            ];
            foreach ($fiches as [$page, $params]) {
                $adresse = $page . '&' . http_build_query($params);
                $chez_soi = $ici->get($page, $params);
                $defauts = str_starts_with($chez_soi['type'], 'text/html') ? rec_defauts_html($chez_soi['corps']) : [];
                $autre = $ailleurs->get($page, $params);
                verifier($chez_soi['code'] === 200 && !$defauts && $autre['code'] === 404,
                         "$adresse : 200 pour le propriétaire, 404 pour l'autre boutique"
                         . ($chez_soi['code'] !== 200 || $autre['code'] !== 404 ? " (obtenu {$chez_soi['code']} et {$autre['code']})" : '') . ($defauts ? ' — ' . implode(' ; ', $defauts) : ''));
            }
            // Le formulaire de correction du stock n'est pas une fiche : pour une variante d'ailleurs il s'ouvre vide, sans rien montrer d'elle.
            $chez_soi = $ici->get('stock-ajuster', ['id' => $chemise]);
            $autre = $ailleurs->get('stock-ajuster', ['id' => $chemise]);
            verifier($chez_soi['code'] === 200 && str_contains($chez_soi['corps'], 'Chemise recette') && $autre['code'] === 200 && !str_contains($autre['corps'], 'Chemise recette'),
                     'stock-ajuster : l\'article est proposé à son propriétaire ; l\'autre boutique reçoit un formulaire vide, sans le nom de l\'article');
            $recherche = json_decode($ailleurs->get('articles-recherche', ['q' => 'recette'])['corps'], true);
            $chez_soi = json_decode($ici->get('articles-recherche', ['q' => 'recette'])['corps'], true);
            verifier(is_array($recherche) && count($recherche['resultats'] ?? [1]) === 0 && count($chez_soi['resultats'] ?? []) === 3,
                     'Recherche d\'articles : 3 variantes « recette » pour le propriétaire, aucune pour l\'autre boutique');
            $recherche = json_decode($ailleurs->get('clients-recherche', ['q' => 'Recette'])['corps'], true);
            verifier(is_array($recherche) && !str_contains(json_encode($recherche), 'Cliente Recette'), 'Recherche de clients : la cliente d\'ici n\'apparaît pas dans l\'autre boutique');
            $mission = new ClientHttp("http://127.0.0.1:$port/");
            $mission->connecter('243990000105', 'mot-de-passe-test');
            $collegue = new ClientHttp("http://127.0.0.1:$port/");
            $collegue->connecter('243990000106', 'mot-de-passe-test');
            verifier($mission->get('ma-livraison', ['id' => $l5])['code'] === 200 && $collegue->get('ma-livraison', ['id' => $l5])['code'] === 404,
                     'ma-livraison : 200 pour le livreur affecté, 404 pour son collègue');

            // Les ÉCRITURES aussi sont refusées côté serveur : chaque rôle envoie (POST, jeton CSRF valide) les formulaires
            // qui ne sont pas les siens → 403, et rien n'est écrit. Page d'écriture → permission exigée par son contrôleur.
            $ecritures = [
                'article-nouveau' => ['articles.gerer'], 'article-action' => ['articles.gerer'], 'categories' => ['articles.gerer'],
                'appro-nouveau' => ['appros.gerer'], 'appro-action' => ['appros.gerer', 'appros.payer'], 'appro-reception' => ['appros.recevoir'],
                'stock-ajuster' => ['stock.ajuster'], 'inventaire' => ['stock.voir'],
                'vente-nouvelle' => ['ventes.creer'], 'vente-action' => ['ventes.creer', 'ventes.annuler'], 'vente-paiement' => ['paiements.encaisser'],
                'vente-rembourser' => ['remboursements.faire'], 'retour' => ['ventes.voir'],
                'client-nouveau' => ['clients.gerer'], 'client-action' => ['clients.gerer'],
                'livraison-action' => ['livraisons.gerer'], 'reversements' => ['reversements.recevoir'], 'ma-livraison-action' => ['livraisons.miennes'],
                'caisse-operation' => ['apports.gerer'], 'caisse-cloture' => ['caisse.cloturer'],
                'depense-nouvelle' => ['depenses.gerer'], 'depense-action' => ['depenses.gerer'], 'depense-categories' => ['depenses.gerer'],
                'agent-nouveau' => ['agents.gerer'], 'agent-action' => ['agents.gerer'],
                'fournisseur-nouveau' => ['fournisseurs.gerer'], 'fournisseur-action' => ['fournisseurs.gerer'],
                'parametres' => ['parametres.gerer'], 'utilisateur' => ['utilisateurs.gerer'], 'sauvegardes' => ['sauvegardes.gerer'],
            ];
            $empreinte = fn() => (string) valeur_sql("SELECT CONCAT_WS('/', (SELECT COUNT(*) FROM caisse_mouvements), (SELECT COUNT(*) FROM stock_mouvements),
                (SELECT COUNT(*) FROM ventes), (SELECT COUNT(*) FROM paiements), (SELECT COUNT(*) FROM retours), (SELECT COUNT(*) FROM reversements), (SELECT COUNT(*) FROM appros),
                (SELECT COUNT(*) FROM receptions), (SELECT COUNT(*) FROM depenses), (SELECT COUNT(*) FROM agents), (SELECT COUNT(*) FROM agent_avances), (SELECT COUNT(*) FROM remunerations),
                (SELECT COUNT(*) FROM clients), (SELECT COUNT(*) FROM articles), (SELECT COUNT(*) FROM fournisseurs), (SELECT COUNT(*) FROM utilisateurs), (SELECT COUNT(*) FROM caisses),
                (SELECT COUNT(*) FROM caisse_clotures), (SELECT COUNT(*) FROM inventaires), (SELECT COUNT(*) FROM jetons_operation))");
            foreach (['gerant' => '243990000102', 'vendeur' => '243990000103', 'magasinier' => '243990000104', 'livreur' => '243990000105'] as $role => $telephone) {
                $poste = new ClientHttp("http://127.0.0.1:$port/");
                $poste->connecter($telephone, 'mot-de-passe-test');
                $poste->get('profil');   // une page à formulaire : le jeton CSRF de la session est connu du client
                $avant = $empreinte();
                $passes = [];
                $refus = 0;
                foreach ($ecritures as $page => $permissions) {
                    if (Permission::accorde([$role], $permissions)) {
                        continue;   // geste permis à ce rôle : ses formulaires sont éprouvés par les tests de son module
                    }
                    $r = $poste->post($page, ['id' => $v5, 'vente_id' => $v5, 'action' => 'annuler', 'type' => 'apport', 'caisse_id' => $usd, 'montant' => '5',
                                              'motif' => 'Tentative sans le droit', 'jeton' => jeton()], ['id' => $v5]);
                    $refus++;
                    if ($r['code'] !== 403) {
                        $passes[] = "$page (code {$r['code']})";
                    }
                }
                verifier(!$passes && $empreinte() === $avant, "$role : $refus formulaires d'écriture hors de son rôle → 403 et rien n'est écrit"
                                                              . ($passes ? ' — NON refusés : ' . implode(', ', $passes) : ''));
            }
        } finally {
            proc_terminate($processus);
            proc_close($processus);
        }
    }

    // ------------------------------------------------------------------ 10 b. Chaque rôle sur la boutique de démonstration (site local, base réelle en lecture)
    section('HTTP sur la boutique de démonstration : chaque rôle, chaque page — 200 ou 403, CSP, un seul <h1>');
    $comptes = ClientHttp::comptesDemo();
    $demo = null;
    try {
        $demo = new PDO("mysql:host={$db['hote']};dbname=$base_reelle;charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'],
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $demo->exec('START TRANSACTION READ ONLY');   // ce test ne fait que LIRE la base de démonstration
    } catch (PDOException $e) {
        $demo = null;
    }
    $boutique_demo = $demo ? (int) $demo->query('SELECT id FROM boutiques WHERE demo = 1 ORDER BY id LIMIT 1')->fetchColumn() : 0;
    $sonde = $comptes ? (new ClientHttp())->get('connexion') : ['code' => 0];
    if (!$boutique_demo || count($comptes) < 5 || $sonde['code'] !== 200) {
        verifier(false, 'Site local ou boutique de démonstration indisponible (php scripts/installer.php --demo, Apache démarré) : le parcours des rôles n\'a PAS été fait');
    } else {
        /** Premier identifiant répondant à une requête sur la boutique de démonstration (0 si la démonstration n'en contient pas). */
        $id = function (string $sql) use ($demo, $boutique_demo): int {
            $st = $demo->prepare($sql);
            $st->execute(array_fill(0, substr_count($sql, '?'), $boutique_demo));
            return (int) $st->fetchColumn();
        };
        $ids = [
            'vente' => $id("SELECT id FROM ventes WHERE boutique_id = ? AND statut = 'cloturee' AND mode_remise = 'boutique' ORDER BY id LIMIT 1"),
            'vente_annulee' => $id("SELECT id FROM ventes WHERE boutique_id = ? AND statut = 'annulee' LIMIT 1"),
            'vente_attente' => $id("SELECT id FROM ventes WHERE boutique_id = ? AND statut = 'en_attente' LIMIT 1"),
            'vente_credit' => $id("SELECT id FROM ventes WHERE boutique_id = ? AND statut = 'confirmee' AND statut_livraison = 'livree' AND statut_paiement = 'partiel' ORDER BY id LIMIT 1"),
            'vente_livree' => $id("SELECT v.id FROM ventes v JOIN livraisons l ON l.vente_id = v.id WHERE v.boutique_id = ? AND l.statut = 'livree' ORDER BY v.id LIMIT 1"),
            'vente_retour' => $id("SELECT vente_id FROM retours WHERE boutique_id = ? AND statut = 'controle' LIMIT 1"),
            'retour_controle' => $id("SELECT id FROM retours WHERE boutique_id = ? AND statut = 'controle' LIMIT 1"),
            'retour_declare' => $id("SELECT id FROM retours WHERE boutique_id = ? AND statut = 'declare' LIMIT 1"),
            'appro_total' => $id("SELECT id FROM appros WHERE boutique_id = ? AND statut = 'recu_total' AND devise = 'CDF' LIMIT 1"),
            'appro_partiel' => $id("SELECT id FROM appros WHERE boutique_id = ? AND statut = 'recu_partiel' LIMIT 1"),
            'appro_route' => $id("SELECT id FROM appros WHERE boutique_id = ? AND statut = 'en_acheminement' LIMIT 1"),
            'appro_brouillon' => $id("SELECT id FROM appros WHERE boutique_id = ? AND statut = 'brouillon' LIMIT 1"),
            'article' => $id('SELECT id FROM articles WHERE boutique_id = ? ORDER BY id LIMIT 1'),
            'variante' => $id('SELECT variante_id FROM stock_mouvements WHERE boutique_id = ? GROUP BY variante_id ORDER BY COUNT(*) DESC LIMIT 1'),
            'client' => $id('SELECT client_id FROM ventes WHERE boutique_id = ? AND client_id IS NOT NULL GROUP BY client_id ORDER BY COUNT(*) DESC LIMIT 1'),
            'fournisseur' => $id('SELECT fournisseur_id FROM appros WHERE boutique_id = ? AND montant_paye < total_articles - total_refuse + total_frais AND fournisseur_id IS NOT NULL LIMIT 1'),
            'agent' => $id('SELECT agent_id FROM agent_avances WHERE boutique_id = ? LIMIT 1'),
            'remuneration' => $id("SELECT id FROM remunerations WHERE boutique_id = ? AND statut = 'partiel' LIMIT 1"),
            'depense' => $id("SELECT id FROM depenses WHERE boutique_id = ? AND statut = 'partiel' LIMIT 1"),
            'inventaire_valide' => $id("SELECT id FROM inventaires WHERE boutique_id = ? AND statut = 'valide' LIMIT 1"),
            'inventaire_brouillon' => $id("SELECT id FROM inventaires WHERE boutique_id = ? AND statut = 'brouillon' LIMIT 1"),
            'caisse' => $id("SELECT id FROM caisses WHERE boutique_id = ? AND nom = 'Caisse USD'"),
            'utilisateur' => $id("SELECT id FROM utilisateurs WHERE boutique_id = ? AND FIND_IN_SET('vendeur', roles) LIMIT 1"),
            'mission' => $id("SELECT l.id FROM livraisons l JOIN utilisateurs u ON u.id = l.livreur_id WHERE l.boutique_id = ? AND l.statut = 'en_cours' LIMIT 1"),
        ];
        foreach (['a_preparer', 'prete', 'en_cours', 'livree', 'echec', 'retour'] as $statut) {
            $ids["livraison_$statut"] = $id("SELECT id FROM livraisons WHERE boutique_id = ? AND statut = '$statut' ORDER BY id LIMIT 1");
        }
        $manquants = array_keys(array_filter($ids, fn($x) => $x === 0));
        verifier(!$manquants, 'La démonstration fournit une fiche de chaque sorte (' . count($ids) . ' identifiants)' . ($manquants ? ' — manquent : ' . implode(', ', $manquants) : ''));
        $demo->exec('ROLLBACK');
        $demo = null;

        // Pages à ouvrir : [page, paramètres, permissions (groupes « ET » de permissions « OU »), type attendu].
        // Les permissions sont celles que déclarent les contrôleurs ; la matrice des rôles (Permission::MATRICE) donne le code attendu.
        $V = ['ventes.voir']; $S = ['stock.voir']; $R = ['rapports.voir'];
        $pages = [
            ['tableau', [], [['tableau.voir']]], ['profil', [], []], ['guide', [], [['parametres.gerer']]],
            ['articles', [], [['articles.voir']]], ['articles', ['etat' => 'archives'], [['articles.voir']]], ['articles', ['q' => 'chemise'], [['articles.voir']]],
            ['article', ['id' => $ids['article']], [['articles.voir']]], ['article-nouveau', [], [['articles.gerer']]],
            ['article-modifier', ['id' => $ids['article']], [['articles.gerer']]], ['categories', [], [['articles.gerer']]],
            ['articles-recherche', ['q' => 'robe'], [['articles.voir', 'ventes.creer', 'appros.gerer', 'stock.voir']], 'json'],
            ['appros', [], [['appros.voir']]], ['appros', ['statut' => 'recu_partiel'], [['appros.voir']]],
            ['appro', ['id' => $ids['appro_total']], [['appros.voir']]], ['appro', ['id' => $ids['appro_partiel']], [['appros.voir']]],
            ['appro', ['id' => $ids['appro_route']], [['appros.voir']]], ['appro', ['id' => $ids['appro_brouillon']], [['appros.voir']]],
            ['appro-nouveau', [], [['appros.gerer']]], ['appro-modifier', ['id' => $ids['appro_brouillon']], [['appros.gerer']]],
            ['appro-reception', ['id' => $ids['appro_partiel']], [['appros.recevoir']]],
            ['stock', [], [$S]], ['stock', ['niveau' => 'faible'], [$S]], ['stock', ['niveau' => 'rupture'], [$S]], ['stock', ['export' => 'csv'], [$S], 'csv'],
            ['stock-variante', ['id' => $ids['variante']], [$S]], ['stock-mouvements', [], [$S]], ['stock-mouvements', ['type' => 'sortie', 'periode' => 'mois'], [$S]],
            ['stock-mouvements', ['export' => 'csv'], [$S], 'csv'], ['stock-ajuster', ['id' => $ids['variante']], [['stock.ajuster']]],
            ['inventaires', [], [$S]], ['inventaire', ['id' => $ids['inventaire_valide']], [$S]], ['inventaire', ['id' => $ids['inventaire_brouillon']], [$S]],
            ['inventaire', ['id' => $ids['inventaire_valide'], 'vue' => 'ecarts'], [$S]],
            ['ventes', [], [$V]], ['ventes', ['statut' => 'confirmee'], [$V]], ['ventes', ['paiement' => 'partiel', 'periode' => 'mois'], [$V]], ['ventes', ['q' => 'Nabintu'], [$V]],
            ['vente', ['id' => $ids['vente']], [$V]], ['vente', ['id' => $ids['vente_annulee']], [$V]], ['vente', ['id' => $ids['vente_attente']], [$V]],
            ['vente', ['id' => $ids['vente_credit']], [$V]], ['vente', ['id' => $ids['vente_livree']], [$V]], ['vente', ['id' => $ids['vente_retour']], [$V]],
            ['vente-nouvelle', [], [['ventes.creer']]], ['vente-modifier', ['id' => $ids['vente_attente']], [['ventes.creer']]],
            ['vente-recu', ['id' => $ids['vente']], [['ventes.voir', 'paiements.encaisser']], 'pdf'],
            ['vente-recu', ['id' => $ids['vente_retour'], 'telecharger' => 1], [['ventes.voir', 'paiements.encaisser']], 'pdf'],
            ['retours', [], [$V]], ['retours', ['statut' => 'controle'], [$V]], ['retour', ['id' => $ids['retour_controle']], [$V]],
            ['retour', ['id' => $ids['retour_declare']], [$V]], ['retour', ['vente' => $ids['vente_credit']], [$V, ['ventes.creer', 'ventes.annuler']]],
            ['clients', [], [['clients.voir']]], ['clients', ['q' => '0990001101'], [['clients.voir']]], ['client', ['id' => $ids['client']], [['clients.voir']]],
            ['client-nouveau', [], [['clients.gerer']]], ['client-modifier', ['id' => $ids['client']], [['clients.gerer']]],
            ['clients-recherche', ['q' => 'gr'], [['clients.voir', 'ventes.creer']], 'json'],
            ['livraisons', [], [['livraisons.voir']]], ['livraisons', ['statut' => 'livree'], [['livraisons.voir']]], ['livraisons', ['vue' => 'confies'], [['livraisons.voir']]],
            ['reversements', [], [['reversements.recevoir']]], ['mes-livraisons', [], [['livraisons.miennes']]],
            ['caisse', [], [['caisse.voir']]], ['caisse-journal', ['caisse_id' => $ids['caisse'], 'periode' => 'mois_dernier'], [['caisse.voir']]],
            ['caisse-journal', ['caisse_id' => $ids['caisse'], 'nature' => 'vente'], [['caisse.voir']]],
            ['caisse-journal', ['caisse_id' => $ids['caisse'], 'export' => 'csv'], [['caisse.voir']], 'csv'],
            ['caisse-cloture', ['caisse_id' => $ids['caisse']], [['caisse.cloturer']]], ['caisse-clotures', [], [['caisse.voir']]],
            ['depenses', [], [['depenses.voir']]], ['depenses', ['statut' => 'a_payer'], [['depenses.voir']]], ['depenses', ['export' => 'csv'], [['depenses.voir']], 'csv'],
            ['depense', ['id' => $ids['depense']], [['depenses.voir']]], ['depense-nouvelle', [], [['depenses.gerer']]], ['depense-categories', [], [['depenses.gerer']]],
            ['agents', [], [['agents.voir']]], ['agent', ['id' => $ids['agent']], [['agents.voir']]], ['agent-nouveau', [], [['agents.gerer']]],
            ['agent-modifier', ['id' => $ids['agent']], [['agents.gerer']]], ['remuneration', ['id' => $ids['remuneration']], [['agents.voir']]],
            ['fournisseurs', [], [['fournisseurs.voir']]], ['fournisseur', ['id' => $ids['fournisseur']], [['fournisseurs.voir']]],
            ['fournisseur-nouveau', [], [['fournisseurs.gerer']]], ['fournisseur-modifier', ['id' => $ids['fournisseur']], [['fournisseurs.gerer']]],
            ['rapports', [], [$R]], ['rapports', ['periode' => 'mois_dernier'], [$R]], ['rapports', ['export' => 'pdf'], [$R], 'pdf'],
            ['rapports', ['periode' => 'annee', 'export' => 'pdf'], [$R], 'pdf'],
            ['parametres', [], [['parametres.gerer']]], ['parametres', ['onglet' => 'caisses'], [['parametres.gerer']]],
            ['utilisateurs', [], [['utilisateurs.gerer']]], ['utilisateur', ['id' => $ids['utilisateur']], [['utilisateurs.gerer']]],
            ['journal', [], [['journal.voir']]], ['journal', ['periode' => 'tout'], [['journal.voir']]], ['journal', ['periode' => 'tout', 'export' => 'csv'], [['journal.voir']], 'csv'],
            ['sauvegardes', [], [['sauvegardes.gerer']]],
        ];
        foreach (['a_preparer', 'prete', 'en_cours', 'livree', 'echec', 'retour'] as $statut) {
            $pages[] = ['livraison', ['id' => $ids["livraison_$statut"]], [['livraisons.voir']]];
        }
        foreach (array_keys(Rapport::TYPES) as $type) {
            $permissions = in_array($type, Rapport::TYPES_COUTS, true) ? [$R, ['couts.voir']] : [$R];
            $pages[] = ['rapport', ['type' => $type, 'periode' => 'annee'], $permissions];
            $pages[] = ['rapport', ['type' => $type, 'periode' => 'annee', 'export' => 'csv'], $permissions, 'csv'];
        }
        $pages[] = ['rapport', ['type' => 'creances', 'export' => 'csv', 'tableau' => 'fournisseurs'], [$R], 'csv'];
        $pages[] = ['rapport', ['type' => 'stocks', 'periode' => 'annee', 'export' => 'csv', 'tableau' => 'meilleures_ventes'], [$R], 'csv'];
        $types_mime = ['html' => 'text/html', 'csv' => 'text/csv', 'pdf' => 'application/pdf', 'json' => 'application/json'];

        foreach (['admin', 'gerant', 'vendeur', 'magasinier', 'livreur'] as $role) {
            $navigateur = new ClientHttp();
            $navigateur->connecter(...$comptes[$role]);
            $accueil = $navigateur->get($role === 'livreur' ? 'mes-livraisons' : 'tableau');
            if ($accueil['code'] !== 200 || !str_contains($accueil['corps'], 'deconnexion')) {
                verifier(false, "$role : connexion impossible à la boutique de démonstration (code {$accueil['code']})");
                continue;
            }
            $ouvertes = $refusees = 0;
            $anomalies = [];
            foreach ($pages as $p) {
                [$page, $params, $permissions] = $p;
                $type = $p[3] ?? 'html';
                $autorise = true;
                foreach ($permissions as $groupe) {
                    $autorise = $autorise && Permission::accorde([$role], $groupe);
                }
                $attendu = $autorise ? 200 : 403;
                $r = $navigateur->get($page, $params);
                $adresse = $page . ($params ? '&' . http_build_query($params) : '');
                if ($r['code'] !== $attendu) {
                    $anomalies[] = "$adresse : code {$r['code']}, attendu $attendu";
                    continue;
                }
                if ($attendu === 403) {
                    $refusees++;
                    $defauts = rec_defauts_html($r['corps']);
                } else {
                    $ouvertes++;
                    $defauts = str_starts_with($r['type'], $types_mime[$type]) ? [] : ["type {$r['type']}, attendu {$types_mime[$type]}"];
                    if ($type === 'html') {
                        // Un seul <h1> par page, guide de style compris (ses exemples de titres n'en sont pas).
                        $defauts = array_merge($defauts, rec_defauts_html($r['corps']));
                    } elseif ($type === 'pdf' && !str_starts_with($r['corps'], '%PDF-')) {
                        $defauts[] = 'le contenu n\'est pas un PDF';
                    } elseif ($type === 'csv' && (!str_starts_with($r['corps'], "\xEF\xBB\xBF") || ClientHttp::erreursPhp($r['corps']) || substr_count($r['corps'], "\n") < 1)) {
                        $defauts[] = 'CSV vide, sans BOM ou contenant une erreur PHP';
                    } elseif ($type === 'json' && !is_array(json_decode($r['corps'], true))) {
                        $defauts[] = 'JSON illisible';
                    }
                }
                if ($defauts) {
                    $anomalies[] = "$adresse : " . implode(' ; ', $defauts);
                }
            }
            verifier(!$anomalies, "$role : $ouvertes page(s) ouverte(s) en 200 (HTML sain, CSV, PDF, JSON), $refusees refusée(s) en 403"
                                  . ($anomalies ? ' — ' . count($anomalies) . ' anomalie(s) : ' . implode(' | ', array_slice($anomalies, 0, 12)) : ''));

            // Cas particuliers du rôle.
            $mission = $navigateur->get('ma-livraison', ['id' => $ids['mission']]);
            $attendu = $role === 'livreur' ? 200 : ($role === 'admin' ? 404 : 403);   // le propriétaire a la permission, mais ce n'est pas SA mission
            verifier($mission['code'] === $attendu && ($attendu !== 200 || !rec_defauts_html($mission['corps'])), "$role : ma-livraison (mission du livreur) → $attendu (obtenu {$mission['code']})");
            verifier($navigateur->get('plateforme')['code'] === 403, "$role : la page de la plateforme (liste des boutiques) lui est refusée (403)");
            verifier($navigateur->get('vente', ['id' => 99999999])['code'] === (Permission::accorde([$role], ['ventes.voir']) ? 404 : 403)
                     && $navigateur->get('page-qui-n-existe-pas')['code'] === 404, "$role : fiche inexistante et page inconnue → 404 (ou 403 sans le droit)");
            if ($role === 'livreur') {
                verifier($ouvertes === 2 && $refusees === count($pages) - 2, "livreur : 403 partout sauf ses pages (mes-livraisons, profil) — $refusees pages refusées sur " . count($pages));
                verifier(preg_match_all('/[?&]page=ma-livraison&(?:amp;)?id=\d+/', $accueil['corps']) >= 1 && !preg_match('/[?&]page=(ventes|stock|caisse|clients|articles|rapports)\b/', $accueil['corps']),
                         'livreur : sa page d\'accueil liste ses missions et ne propose aucun lien vers les ventes, le stock, la caisse, les clients ou les rapports');
            }
        }
        $anonyme = new ClientHttp();
        $r = $anonyme->get('ventes');
        verifier($r['code'] === 200 && str_contains($r['adresse'], 'page=connexion'), 'Sans connexion : une page de l\'application renvoie à la connexion');
    }
}

if ($GLOBALS['rec_constats']) {
    echo "\n  Constats à porter au rapport de recette (ce ne sont pas des échecs du test) :\n";
    foreach ($GLOBALS['rec_constats'] as $constat) {
        echo "    · $constat\n";
    }
}

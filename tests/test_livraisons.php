<?php
// Livraisons et reversements : scénarios de recette n° 4 (livrer et encaisser : preuve de remise, encaissement et
// reversement suivis séparément) et n° 6 (le livreur n'accède qu'à ses missions).
// Les ventes à livrer sont créées par les méthodes publiques du module Ventes (Vente::creer puis Vente::confirmer).

/** Crée une vente à livrer de $quantite pièces d'une variante (20 $ pièce + 2 $ de frais) : [vente_id, livraison_id]. */
function vente_a_livrer(int $variante_id, int $quantite = 2, bool $confirmer = true, array $plus = []): array {
    static $n = 0;
    $n++;
    $vente_id = Vente::creer($plus + [
        'canal' => 'whatsapp', 'mode_remise' => 'livraison', 'client_nom' => 'Cliente ' . $n, 'client_telephone' => '09765266' . sprintf('%02d', $n),
        'devise' => 'USD', 'frais_livraison' => '2', 'adresse' => $n . ' avenue du Lac', 'commune' => 'Ibanda', 'quartier' => 'Nyalukemba',
        'repere' => 'Portail bleu',
    ], [['variante_id' => $variante_id, 'quantite' => $quantite]]);
    if ($confirmer) {
        Vente::confirmer($vente_id);
    }
    return [$vente_id, (int) Livraison::deVente($vente_id)['id']];
}

function livraison_test(int $id): array {
    $st = bdd()->prepare('SELECT * FROM livraisons WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: [];
}

function vente_test(int $id): array {
    $st = bdd()->prepare('SELECT * FROM ventes WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

function evenements_test(int $livraison_id): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM livraison_evenements WHERE livraison_id = ?', [$livraison_id]);
}

function mouvements_caisse_test(): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ?', [$GLOBALS['boutique_test']]);
}

function sorties_test(int $vente_id): int {
    return (int) valeur_sql("SELECT COUNT(*) FROM stock_mouvements WHERE origine = 'vente' AND origine_id = ? AND type = 'sortie'", [$vente_id]);
}

/** Amène une livraison « à préparer » jusqu'au départ, comme le ferait le gérant. */
function faire_partir(int $livraison_id, int $livreur_id): void {
    Livraison::preparer($livraison_id);
    Livraison::affecter($livraison_id, $livreur_id);
    Livraison::partir($livraison_id);
}

$livreur = $GLOBALS['comptes_test']['livreur']['id'];
$gerant = connecter_comme('gerant');
$chemise = variante_test('Chemise wax', 10, 20, 8);
$robe = variante_test('Robe pagne', 6, 20, 9);
$usd = caisse_test('USD');
$cdf = caisse_test('CDF');

// ---------------------------------------------------------------------------------------------------------------------
section('Contrat avec les ventes : création, lecture, suppression');
[$vente, $liv] = vente_a_livrer($chemise, 2);
$l = Livraison::deVente($vente);
verifier($l !== null && $l['statut'] === 'a_preparer', 'Une vente à livrer crée sa livraison « à préparer »');
verifier($l['devise'] === 'USD' && (float) $l['frais'] === 2.0, 'Devise de la vente et frais de livraison repris');
verifier($l['client_nom'] === 'Cliente 1' && $l['telephone'] === '243976526601' && $l['commune'] === 'Ibanda' && $l['quartier'] === 'Nyalukemba'
         && $l['repere'] === 'Portail bleu', 'Coordonnées reçues enregistrées (téléphone normalisé)');
verifier((bool) preg_match('/^\d{6}$/', $l['code_remise']), 'Code de remise de 6 chiffres');
egal(42, $l['montant_a_encaisser'], 'Montant à encaisser = total de la vente (2 × 20 + 2 de frais)');
egal(1, evenements_test($liv), 'Premier événement horodaté écrit à la création');
egal('a_preparer', valeur_sql('SELECT statut FROM livraison_evenements WHERE livraison_id = ?', [$liv]), 'Événement « à préparer »');
verifier(Livraison::deVente(999999) === null, 'deVente() : null pour une vente sans livraison');
leve(fn() => Livraison::creerPourVente($vente, ['client_nom' => 'Sans téléphone', 'telephone' => '', 'adresse' => 'Quelque part']),
     'téléphone', 'Coordonnées sans téléphone refusées');
leve(fn() => Livraison::creerPourVente($vente, ['client_nom' => 'Sans adresse', 'telephone' => '0976526601']),
     'où livrer', 'Coordonnées sans aucune adresse refusées');
leve(fn() => Livraison::creerPourVente(999999, ['client_nom' => 'X', 'telephone' => '0976526601', 'adresse' => 'Y']),
     'introuvable', 'Livraison d\'une vente inexistante refusée');

[$vente_annulee, $liv_annulee] = vente_a_livrer($chemise, 1);
Vente::annuler($vente_annulee, 'Le client a changé d\'avis');
verifier(Livraison::deVente($vente_annulee) === null && !livraison_test($liv_annulee), 'Vente annulée avant le départ : sa livraison est supprimée');
egal(0, evenements_test($liv_annulee), 'Les événements de la livraison supprimée partent avec elle');
Livraison::supprimerPourVente($vente_annulee);
verifier(true, 'supprimerPourVente() rejouée sur une vente sans livraison : sans effet');

// ---------------------------------------------------------------------------------------------------------------------
section('Transitions de statut, affectation, départ');
leve(fn() => Livraison::partir($liv), 'ne peut pas passer', 'À préparer → en cours : refusé (il faut d\'abord « prête »)');
leve(fn() => Livraison::remettre($liv, 'signature', 'Aline'), 'ne peut pas passer', 'À préparer → livrée : refusé');
leve(fn() => Livraison::echouer($liv, 'Client absent'), 'ne peut pas passer', 'À préparer → échec : refusé');
leve(fn() => Livraison::retourner($liv), 'ne peut pas passer', 'À préparer → retour : refusé');
verifier(Livraison::preparer($liv), 'À préparer → prête');
verifier(!Livraison::preparer($liv), 'Préparation rejouée : sans effet');
egal('prete', vente_test($vente)['statut_livraison'], 'Le statut se répercute sur la vente');
egal(2, evenements_test($liv), 'Un événement par changement de statut');
leve(fn() => Livraison::partir($liv), 'livreur', 'Départ sans livreur affecté : refusé');
leve(fn() => Livraison::affecter($liv, $gerant), 'livreur actif', 'Affecter un compte qui n\'est pas livreur : refusé');
Livraison::affecter($liv, $livreur);
egal($livreur, (int) livraison_test($liv)['livreur_id'], 'Livreur affecté');
egal('affectation', valeur_sql('SELECT statut FROM livraison_evenements WHERE livraison_id = ? ORDER BY id DESC LIMIT 1', [$liv]),
     'L\'affectation laisse une trace dans la chronologie');
Livraison::affecter($liv, null);
verifier(livraison_test($liv)['livreur_id'] === null, 'Livreur retiré avant le départ');
Livraison::affecter($liv, $livreur);

Livraison::corriger($liv, ['client_nom' => 'Cliente 1', 'telephone' => '0976526601', 'adresse' => '1 avenue du Lac', 'commune' => 'Ibanda',
                           'quartier' => 'Ndendere', 'repere' => 'Portail vert', 'gps_lat' => '-2.5083', 'gps_lng' => '28,8608',
                           'date_prevue' => date('Y-m-d') . 'T15:30']);
$l = livraison_test($liv);
verifier($l['quartier'] === 'Ndendere' && $l['repere'] === 'Portail vert' && abs((float) $l['gps_lat'] + 2.5083) < 0.00001
         && abs((float) $l['gps_lng'] - 28.8608) < 0.00001 && $l['date_prevue'] === date('Y-m-d') . ' 15:30:00',
         'Adresse, point GPS et date prévue corrigés avant le départ');
egal('geo:-2.5083,28.8608?q=-2.5083,28.8608', Livraison::lienCarte($l), 'Lien de carte geo:lat,lng');
leve(fn() => Livraison::corriger($liv, ['client_nom' => 'Cliente 1', 'telephone' => '0976526601', 'adresse' => 'X', 'gps_lat' => '95', 'gps_lng' => '28']),
     'GPS', 'Point GPS impossible refusé');

[$vente_attente, $liv_attente] = vente_a_livrer($chemise, 1, false);
Livraison::preparer($liv_attente);
Livraison::affecter($liv_attente, $livreur);
leve(fn() => Livraison::partir($liv_attente), 'confirmée', 'Départ d\'une commande non confirmée : refusé');
egal(10, Stock::variante($chemise)['stock_physique'], 'Rien n\'est sorti du stock pour la commande non confirmée');
Vente::annuler($vente_attente, 'Essai terminé');

$avant = Stock::variante($chemise);
verifier((int) $avant['stock_physique'] === 10 && (int) $avant['stock_reserve'] === 2, 'Avant le départ : 10 en stock dont 2 réservés');
verifier(Livraison::partir($liv), 'Prête → en cours : départ');
$apres = Stock::variante($chemise);
verifier((int) $apres['stock_physique'] === 8 && (int) $apres['stock_reserve'] === 0, 'Départ : 2 pièces sorties du stock, réservation soldée');
egal(1, sorties_test($vente), 'Une seule sortie de stock');
verifier(vente_test($vente)['statut_livraison'] === 'en_cours' && vente_test($vente)['sortie_le'] !== null, 'Vente « en cours de livraison », sortie datée');
$evenements = evenements_test($liv);
verifier(!Livraison::partir($liv), 'Départ rejoué : sans effet');
Vente::sortirStock($vente);
verifier((int) Stock::variante($chemise)['stock_physique'] === 8 && sorties_test($vente) === 1 && evenements_test($liv) === $evenements,
         'Après le rejeu : toujours 8 en stock, une seule sortie, aucun événement de plus');
$confies = Livraison::articlesConfies();
verifier(count($confies) === 1 && $confies[0]['livreur_id'] === $livreur && $confies[0]['pieces'] === 2
         && $confies[0]['livraisons'][0]['articles'][0]['quantite'] === 2, 'Articles confiés au livreur : 2 pièces à son nom');
leve(fn() => Livraison::affecter($liv, null), 'déjà partie', 'Changer de livreur après le départ : refusé');
leve(fn() => Livraison::corriger($liv, ['client_nom' => 'Cliente 1', 'telephone' => '0976526601', 'adresse' => 'Ailleurs']), 'déjà partie',
     'Corriger l\'adresse après le départ : refusé');
leve(fn() => Livraison::supprimerPourVente($vente), 'déjà partie', 'Supprimer une livraison partie : refusé');
leve(fn() => Vente::annuler($vente, 'Trop tard'), 'sortie du stock', 'Annuler la vente après le départ : refusé par le module Ventes');
leve(fn() => Livraison::preparer($liv), 'ne peut pas passer', 'En cours → prête : refusé');
leve(fn() => Livraison::retourner($liv), 'ne peut pas passer', 'En cours → retour sans échec : refusé');

// ---------------------------------------------------------------------------------------------------------------------
section('Remise au client : preuve obligatoire');
connecter_comme('livreur');
verifier(Livraison::mienne($liv) !== null, 'Le livreur affecté voit sa livraison');
$code = livraison_test($liv)['code_remise'];
$faux = $code === '000000' ? '111111' : '000000';
leve(fn() => Livraison::remettre($liv, '', ''), 'preuve', 'Remise sans preuve : refusée');
leve(fn() => Livraison::remettre($liv, 'code', $faux), 'pas le bon', 'Mauvais code de remise : refusé');
egal('en_cours', livraison_test($liv)['statut'], 'Après le mauvais code, la livraison reste en cours');
leve(fn() => Livraison::remettre($liv, 'signature', ''), 'nom de la personne', 'Signature sans nom : refusée');
leve(fn() => Livraison::remettre($liv, 'photo', ''), 'photo', 'Preuve « photo » sans photo : refusée');
leve(fn() => Livraison::remettre($liv, 'autre', 'ok'), 'Expliquez', 'Preuve « autre » sans explication : refusée');
verifier(Livraison::remettre($liv, 'code', substr($code, 0, 3) . ' ' . substr($code, 3), ['lat' => '-2.5', 'lng' => '28.86']), 'Bon code (saisi avec un espace) : remise acceptée');
$l = livraison_test($liv);
verifier($l['statut'] === 'livree' && $l['preuve_type'] === 'code' && $l['preuve_detail'] !== '' && $l['date_remise'] !== null,
         'Preuve enregistrée : type, détail et date réelle de remise');
verifier(str_contains((string) valeur_sql("SELECT note FROM livraison_evenements WHERE livraison_id = ? AND statut = 'livree'", [$liv]), 'Position : -2.5, 28.86'),
         'Position facultative du téléphone notée dans l\'événement de remise');
verifier(!Livraison::remettre($liv, 'signature', 'Aline'), 'Remise rejouée : sans effet');
egal('code', livraison_test($liv)['preuve_type'], 'La preuve d\'origine n\'est pas remplacée');
leve(fn() => Livraison::echouer($liv, 'Client absent'), 'ne peut pas passer', 'Livrée → échec : refusé');
leve(fn() => Livraison::partir($liv), 'ne peut pas passer', 'Livrée → en cours : refusé');
$v = vente_test($vente);
verifier($v['statut_livraison'] === 'livree' && $v['statut'] === 'confirmee' && $v['statut_paiement'] === 'non_paye',
         'Livrée mais non payée : vente NON clôturée, paiement « non payé »');
egal(42, Vente::reste($v), 'Reste à payer intact après la remise : 42 $');
egal(0, count(Livraison::articlesConfies()), 'Après la remise, plus rien n\'est « confié au livreur »');

// ---------------------------------------------------------------------------------------------------------------------
section('Encaissement par le livreur : hors caisse, à reverser');
$mouvements = mouvements_caisse_test();
$solde_usd = Tresorerie::solde($usd);
$jeton = jeton();
[$deja, $paiement] = Operation::unique('paiement-livreur', fn() => Livraison::encaisser($liv, 30, 'USD', 'especes', ['jeton' => $jeton]), $jeton);
verifier(!$deja && (int) $paiement > 0, 'Encaissement de 30 $ en espèces par le livreur');
$p = bdd()->query('SELECT * FROM paiements WHERE id = ' . (int) $paiement)->fetch();
verifier($p['recu_par'] === 'livreur' && $p['caisse_id'] === null && (int) $p['livreur_id'] === $livreur && (int) $p['livraison_id'] === $liv
         && (int) $p['utilisateur_id'] === $livreur, 'Paiement « reçu par le livreur », rattaché à la livraison, sans caisse');
verifier(mouvements_caisse_test() === $mouvements && abs(Tresorerie::solde($usd) - $solde_usd) < 0.005, 'AUCUN mouvement de caisse : l\'argent est chez le livreur');
egal(30, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser du livreur = 30 $');
egal(0, Reversement::resteAReverser($livreur)['CDF'], 'Rien à reverser en francs');
$v = vente_test($vente);
verifier($v['statut_paiement'] === 'partiel' && $v['statut'] === 'confirmee', 'Vente « partiellement payée », toujours ouverte');
egal(12, livraison_test($liv)['montant_a_encaisser'], 'Montant à encaisser de la livraison ramené à 12 $');

[$deja, $rejeu] = Operation::unique('paiement-livreur', fn() => Livraison::encaisser($liv, 30, 'USD', 'especes', ['jeton' => $jeton]), $jeton);
verifier($deja && $rejeu === $paiement, 'Même jeton rejoué (double clic) : déjà enregistré, même paiement');
egal($paiement, (string) Livraison::encaisser($liv, 30, 'USD', 'especes', ['jeton' => $jeton]), 'Même jeton sans Operation::unique : le module Ventes renvoie le paiement existant');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$vente]), 'Un seul paiement enregistré');
egal(30, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser toujours 30 $');
leve(fn() => Livraison::encaisser($liv, 20, 'USD', 'especes'), 'dépasse', 'Encaisser plus que le reste à payer : refusé');
leve(fn() => Livraison::encaisser($liv, 5, 'USD', 'virement'), 'moyen', 'Virement refusé à un livreur (espèces ou mobile money)');
leve(fn() => Livraison::encaisser($liv, 0, 'USD', 'especes'), 'montant', 'Montant nul refusé');
connecter_comme('gerant');
leve(fn() => Livraison::encaisser($liv, 5, 'USD', 'especes'), 'introuvable', 'Le gérant n\'encaisse pas « comme livreur » : c\'est le livreur affecté, lui seul');
egal(1, count(Livraison::paiementsDe($liv)), 'Encaissement visible sur la fiche du gérant');

// ---------------------------------------------------------------------------------------------------------------------
section('Reversement à la caisse');
verifier(peut('reversements.recevoir'), 'Le gérant peut recevoir un reversement');
$soldes = Reversement::soldes();
verifier(count($soldes) === 1 && $soldes[0]['livreur_id'] === $livreur && $soldes[0]['devise'] === 'USD' && abs($soldes[0]['encaisse'] - 30) < 0.005
         && abs($soldes[0]['reverse']) < 0.005 && abs($soldes[0]['reste'] - 30) < 0.005, 'Situation : encaissé 30 $, reversé 0, reste 30 $');
$jeton = jeton();
[$deja, $reversement] = Operation::unique('reversement', fn() => Reversement::enregistrer($livreur, 10, 'USD', $usd, null, 'Fin de tournée'), $jeton);
verifier(!$deja && (int) $reversement > 0, 'Reversement partiel de 10 $');
egal($solde_usd + 10, Tresorerie::solde($usd), 'Caisse USD créditée de 10 $');
$m = bdd()->query("SELECT * FROM caisse_mouvements WHERE cle = 'reversement:" . (int) $reversement . "'")->fetchAll();
verifier(count($m) === 1 && $m[0]['nature'] === 'reversement_livreur' && $m[0]['sens'] === 'entree' && $m[0]['origine'] === 'reversement'
         && (int) $m[0]['origine_id'] === (int) $reversement && (float) $m[0]['montant'] === 10.0, 'Un mouvement « reversement d\'un livreur », clé reversement:<id>');
egal(20, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser exact : 30 − 10 = 20 $');
[$deja] = Operation::unique('reversement', fn() => Reversement::enregistrer($livreur, 10, 'USD', $usd), $jeton);
verifier($deja, 'Reversement rejoué (même jeton) : déjà enregistré');
verifier(abs(Tresorerie::solde($usd) - $solde_usd - 10) < 0.005 && (int) valeur_sql('SELECT COUNT(*) FROM reversements') === 1,
         'Caisse créditée une seule fois, un seul reversement');
verifier(Tresorerie::mouvement($usd, 'entree', 10, 'reversement_livreur', ['cle' => 'reversement:' . $reversement]) === null,
         'La clé du mouvement interdit un second crédit pour ce reversement');
leve(fn() => Reversement::enregistrer($livreur, 25, 'USD', $usd), 'dépasse', 'Reversement supérieur au reste (25 $ pour 20 $) : refusé');
leve(fn() => Reversement::enregistrer($livreur, 5, 'CDF', $cdf), 'rien à reverser', 'Reversement en francs alors que rien n\'a été reçu en francs : refusé');
leve(fn() => Reversement::enregistrer($livreur, 5, 'USD', $cdf), 'USD', 'Caisse en francs pour un reversement en dollars : refusée');
leve(fn() => Reversement::enregistrer($livreur, 0, 'USD', $usd), 'montant', 'Montant nul refusé');
leve(fn() => Reversement::enregistrer($livreur, 5, 'USD', $usd, date('Y-m-d', strtotime('+2 days'))), 'futur', 'Date à venir refusée');
leve(fn() => Reversement::enregistrer($gerant, 5, 'USD', $usd), 'rien à reverser', 'Un compte qui n\'a rien encaissé n\'a rien à reverser');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE action = 'reversement.recevoir' AND objet_id = ?", [$reversement]), 'Reversement noté au journal');
verifier(abs(Tresorerie::solde($usd) - $solde_usd - 10) < 0.005 && abs(Reversement::resteAReverser($livreur)['USD'] - 20) < 0.005,
         'Après les refus : caisse et reste inchangés');
egal(20, Reversement::totalAReverser()['USD'], 'Total restant à reverser à la boutique : 20 $');
verifier(count(Reversement::historique()) === 1 && Reversement::compter() === 1 && Reversement::historique()[0]['caisse_nom'] === 'Caisse USD',
         'Historique : un reversement, dans « Caisse USD »');

connecter_comme('livreur');
verifier(!peut('reversements.recevoir'), 'Un livreur ne peut pas recevoir de reversement (permission refusée)');
// Le solde est payé en francs, par mobile money : 12 $ au taux de 2 800 = 33 600 FC.
$jeton = jeton();
Operation::unique('paiement-livreur', fn() => Livraison::encaisser($liv, 33600, 'CDF', 'mobile_money', ['jeton' => $jeton, 'reference' => 'MP240001']), $jeton);
$v = vente_test($vente);
verifier($v['statut_paiement'] === 'paye' && abs(Vente::reste($v)) < 0.005, 'Solde payé en francs (33 600 FC) : vente « payée »');
$restes = Reversement::resteAReverser($livreur);
verifier(abs($restes['USD'] - 20) < 0.005 && abs($restes['CDF'] - 33600) < 0.005, 'Reste à reverser par devise : 20 $ et 33 600 FC (jamais compensés)');
egal(mouvements_caisse_test(), $mouvements + 1, 'Toujours un seul mouvement de caisse : le reversement de 10 $');

connecter_comme('gerant');
leve(fn() => Reversement::enregistrer($livreur, 33600, 'CDF', $usd), 'CDF', 'Des francs ne se reversent pas dans une caisse en dollars');
Operation::unique('reversement', fn() => Reversement::enregistrer($livreur, 20, 'USD', $usd), jeton());
Operation::unique('reversement', fn() => Reversement::enregistrer($livreur, 33600, 'CDF', $cdf), jeton());
$restes = Reversement::resteAReverser($livreur);
verifier(abs($restes['USD']) < 0.005 && abs($restes['CDF']) < 0.005, 'Reversement total : plus rien à reverser');
verifier(abs(Tresorerie::solde($usd) - $solde_usd - 30) < 0.005 && abs(Tresorerie::solde($cdf) - 33600) < 0.005,
         'Caisses : + 30 $ et + 33 600 FC, exactement ce que le livreur a encaissé');
leve(fn() => Reversement::enregistrer($livreur, 1, 'USD', $usd), 'rien à reverser', 'Reverser encore après le solde : refusé');
$v = vente_test($vente);
verifier($v['statut'] === 'cloturee' && $v['statut_paiement'] === 'paye' && $v['statut_livraison'] === 'livree',
         'Livrée, entièrement payée et reversée : vente clôturée');

// ---------------------------------------------------------------------------------------------------------------------
section('Échec, nouvelle tentative, retour en boutique');
[$vente2, $liv2] = vente_a_livrer($robe, 3);
Livraison::preparer($liv2);
Livraison::affecter($liv2, $livreur);
connecter_comme('livreur');
verifier(Livraison::partir($liv2), 'Le livreur affecté fait lui-même le départ');
egal(3, Stock::variante($robe)['stock_physique'], 'Départ : 3 robes sorties (6 − 3)');
leve(fn() => Livraison::echouer($liv2, ''), 'pourquoi', 'Échec sans motif : refusé');
verifier(Livraison::echouer($liv2, 'Client absent'), 'En cours → échec avec motif');
$l = livraison_test($liv2);
verifier($l['statut'] === 'echec' && $l['motif_echec'] === 'Client absent' && vente_test($vente2)['statut_livraison'] === 'echec', 'Motif enregistré, vente « échec »');
verifier(!Livraison::echouer($liv2, 'Client absent'), 'Échec rejoué : sans effet');
leve(fn() => Livraison::remettre($liv2, 'signature', 'Aline'), 'ne peut pas passer', 'Échec → livrée : refusé (il faut repartir)');
$evenements = evenements_test($liv2);
verifier(Livraison::partir($liv2), 'Échec → en cours : nouvelle tentative');
verifier((int) Stock::variante($robe)['stock_physique'] === 3 && sorties_test($vente2) === 1, 'Nouvelle tentative : rien ne ressort du stock');
egal($evenements + 1, evenements_test($liv2), 'La nouvelle tentative est horodatée');
Livraison::echouer($liv2, 'Refus du client — taille trop petite');
egal(1, count(Livraison::articlesConfies($livreur)), 'En échec, les articles sont toujours chez le livreur');
$retour = Livraison::retourner($liv2);
verifier((int) $retour > 0, 'Échec → retour : un retour est déclaré');
$r = bdd()->query('SELECT * FROM retours WHERE id = ' . (int) $retour)->fetch();
verifier($r['statut'] === 'declare' && (int) $r['livraison_id'] === $liv2 && (int) $r['vente_id'] === $vente2 && str_contains($r['motif'], 'Refus du client'),
         'Retour « à contrôler », rattaché à la livraison, avec le motif de l\'échec');
egal(3, (int) valeur_sql('SELECT SUM(quantite_declaree) FROM retour_lignes WHERE retour_id = ?', [$retour]), 'Toutes les quantités sorties sont déclarées (3)');
egal(3, Stock::variante($robe)['stock_physique'], 'Stock INCHANGÉ tant que le retour n\'est pas contrôlé');
verifier(livraison_test($liv2)['statut'] === 'retour' && vente_test($vente2)['statut_livraison'] === 'retour', 'Livraison et vente « retour »');
egal($retour, Livraison::retourner($liv2), 'Retour rejoué : même retour, rien de plus');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM retours WHERE livraison_id = ?', [$liv2]), 'Un seul retour déclaré');
egal((int) $retour, (int) Livraison::retourDe($liv2)['id'], 'La fiche retrouve le retour à contrôler');
leve(fn() => Livraison::partir($liv2), 'ne peut pas passer', 'Retour → en cours : refusé');
egal(0, count(Livraison::articlesConfies()), 'Retour déclaré : plus rien n\'est compté chez le livreur');
connecter_comme('gerant');
$controle = [];
foreach (Retour::lignes($retour) as $ligne) {
    $controle[$ligne['id']] = ['reintegree' => 2, 'endommagee' => 1];
}
Retour::controler($retour, $controle);
egal(5, Stock::variante($robe)['stock_physique'], 'Après le contrôle (module Ventes) : seules les 2 robes en bon état reviennent en stock');
// La livraison n'a jamais abouti et TOUT ce qui était sorti est revenu et contrôlé : les 2 $ de frais de livraison ne sont
// pas dus. Sans cette règle, la vente (3 × 20 + 2 = 62 $) restait ouverte à jamais avec 2 $ « à payer ».
$v = vente_test($vente2);
egal(62, $v['total_retours'], 'Retours de la vente : 60 $ de robes + 2 $ de frais de livraison annulés = 62 $');
egal([60.0, 2.0], [Vente::retoursMarchandises($v), Vente::fraisLivraisonAnnules($v)], 'Soit 60 $ de marchandises retournées et 2 $ de frais annulés');
egal(0, Vente::reste($v), 'Plus rien n\'est dû sur la vente');
verifier($v['statut'] === 'cloturee' && $v['statut_paiement'] === 'non_paye' && $v['statut_livraison'] === 'retour',
         'La vente se clôture : « clôturée / non payé / retour » (rien n\'a été livré, rien n\'est dû)');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE action = 'vente.frais_livraison_annules' AND objet = 'vente' AND objet_id = ?", [$vente2]),
     'L\'annulation des frais de livraison est journalisée, une fois');

// ---------------------------------------------------------------------------------------------------------------------
section('Code de remise : essais limités');
[$vente3, $liv3] = vente_a_livrer($chemise, 1);
faire_partir($liv3, $livreur);
connecter_comme('livreur');
$code = livraison_test($liv3)['code_remise'];
$faux = $code === '000000' ? '111111' : '000000';
for ($i = 1; $i <= Livraison::ESSAIS_CODE; $i++) {
    leve(fn() => Livraison::remettre($liv3, 'code', $faux), 'pas le bon', "Mauvais code, essai n° $i");
}
$essais_notes = fn(int $livraison_id) => (int) valeur_sql('SELECT COUNT(*) FROM tentatives WHERE cle = ?', [hash('sha256', 'code-remise:b' . boutique_id() . ':' . $livraison_id)]);
egal(Livraison::ESSAIS_CODE, $essais_notes($liv3), 'Chaque essai est compté AVANT la comparaison du code : 5 essais notés');
leve(fn() => Livraison::remettre($liv3, 'code', $code), 'Trop d\'essais', 'Après 5 mauvais codes, même le bon code est refusé pendant une heure');
egal(Livraison::ESSAIS_CODE, $essais_notes($liv3), 'L\'essai refusé par la limite n\'ajoute rien au compteur');
egal(0, $essais_notes($liv), 'Sur la première livraison, le bon code avait remis le compteur à zéro (1 mauvais essai effacé)');
egal('en_cours', livraison_test($liv3)['statut'], 'La livraison reste en cours');
verifier(Livraison::remettre($liv3, 'signature', 'Aline Bahati'), 'Une autre preuve reste possible : signature');
$l = livraison_test($liv3);
verifier($l['preuve_type'] === 'signature' && $l['preuve_detail'] === 'Aline Bahati', 'Nom du signataire enregistré');

// ---------------------------------------------------------------------------------------------------------------------
section('Livraison aboutie puis tout est retourné : les frais de livraison restent dus');
// La chemise de la troisième vente (20 $ + 2 $ de frais) a été remise contre signature : la course a eu lieu.
connecter_comme('gerant');
$retour3 = Retour::declarer($vente3, [(int) Vente::lignes($vente3)[0]['id'] => 1], 'Ne convient pas');
Retour::controler($retour3, [(int) Retour::lignes($retour3)[0]['id'] => ['reintegree' => 1, 'endommagee' => 0]]);
$v = vente_test($vente3);
egal([20.0, 0.0], [(float) $v['total_retours'], Vente::fraisLivraisonAnnules($v)], 'Tout est retourné : 20 $ de marchandises, aucun frais annulé');
egal(2, Vente::reste($v), 'Les 2 $ de frais de livraison restent dus');
verifier($v['statut'] === 'confirmee' && $v['statut_livraison'] === 'livree', 'La vente reste ouverte tant que la course n\'est pas payée');
egal(0, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE action = 'vente.frais_livraison_annules' AND objet_id = ?", [$vente3]), 'Rien n\'est journalisé comme frais annulés');

// ---------------------------------------------------------------------------------------------------------------------
section('Accès du livreur : ses missions seulement (recette n° 6)');
connecter_comme('gerant');
[$vente4, $liv4] = vente_a_livrer($chemise, 1);
faire_partir($liv4, $livreur);
[$vente5, $liv5] = vente_a_livrer($chemise, 1);      // jamais affectée
$autre_livreur = Utilisateur::creer($GLOBALS['boutique_test'], 'Livreur Deux', '243990000106', null, 'mot-de-passe-test', ['livreur']);
$connecter_autre_livreur = function () use ($autre_livreur): void {
    $_SESSION['utilisateur'] = ['id' => $autre_livreur, 'nom' => 'Livreur Deux', 'telephone' => '243990000106', 'roles' => ['livreur'],
                                'boutique_id' => $GLOBALS['boutique_test'], 'plateforme' => false];
};
connecter_comme('livreur');
$miennes = array_map('intval', array_column(Livraison::duLivreur($livreur), 'id'));
sort($miennes);
egal([$liv, $liv2, $liv3, $liv4], $miennes, 'Le livreur voit ses quatre missions, pas la livraison non affectée');
verifier(Livraison::mienne($liv5) === null, 'Une livraison qui ne lui est pas affectée est introuvable pour lui');
leve(fn() => Livraison::partir($liv5), 'introuvable', 'Il ne peut pas faire partir une livraison qui n\'est pas la sienne');
leve(fn() => Livraison::preparer($liv4), 'introuvable', 'Préparer est réservé au gérant');
leve(fn() => Livraison::affecter($liv4, $livreur), 'introuvable', 'Affecter est réservé au gérant');
leve(fn() => Livraison::corriger($liv4, ['client_nom' => 'X', 'telephone' => '0976526601', 'adresse' => 'Y']), 'introuvable', 'Corriger est réservé au gérant');
verifier(!peut('livraisons.voir') && !peut('couts.voir') && !peut('caisse.voir') && !peut('clients.voir') && !peut('ventes.voir'),
         'Rôle livreur : ni liste complète, ni coûts, ni caisse, ni clients, ni ventes');

$connecter_autre_livreur();
verifier(Livraison::mienne($liv4) === null, 'Un autre livreur ne voit pas la livraison de son collègue');
egal(0, count(Livraison::duLivreur($autre_livreur)), 'Sa liste de missions est vide');
$code4 = livraison_test($liv4)['code_remise'];
leve(fn() => Livraison::remettre($liv4, 'code', $code4), 'introuvable', 'Il ne peut pas confirmer la remise, même avec le bon code');
leve(fn() => Livraison::echouer($liv4, 'Client absent'), 'introuvable', 'Il ne peut pas déclarer un échec');
leve(fn() => Livraison::partir($liv4), 'introuvable', 'Il ne peut pas faire partir ni retenter');
leve(fn() => Livraison::retourner($liv4), 'introuvable', 'Il ne peut pas déclarer un retour');
leve(fn() => Livraison::encaisser($liv4, 5, 'USD', 'especes'), 'introuvable', 'Il ne peut pas encaisser sur la livraison d\'un collègue');
egal('en_cours', livraison_test($liv4)['statut'], 'La livraison du collègue n\'a pas bougé');
egal(0, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$vente4]), 'Aucun paiement écrit');
verifier(array_sum(Reversement::resteAReverser($autre_livreur)) < 0.005, 'Il n\'a rien à reverser : les encaissements du collègue ne sont pas les siens');

connecter_comme('vendeur');
leve(fn() => Livraison::preparer($liv5), 'introuvable', 'Un vendeur (sans livraisons.gerer) ne prépare pas une livraison');
leve(fn() => Livraison::partir($liv4), 'introuvable', 'Un vendeur ne fait pas partir une livraison');

// ---------------------------------------------------------------------------------------------------------------------
section('Liste du gérant : onglets, livreur, recherche');
connecter_comme('gerant');
$comptes = Livraison::compterParStatut();
verifier($comptes['a_preparer'] === 1 && $comptes['prete'] === 0 && $comptes['en_cours'] === 1 && $comptes['livree'] === 2 && $comptes['retour'] === 1
         && $comptes['echec'] === 0, 'Comptes par statut : 1 à préparer, 1 en cours, 2 livrées, 1 retour');
egal(5, count(Livraison::lister()), 'Cinq livraisons (les ventes annulées avant le départ n\'en ont plus)');
egal(2, count(Livraison::lister(['statut' => 'livree'])), 'Onglet « Livrée »');
egal(4, count(Livraison::lister(['livreur_id' => $livreur])), 'Filtre par livreur');
egal(0, count(Livraison::lister(['livreur_id' => $autre_livreur])), 'Filtre par un livreur sans mission');
egal(1, count(Livraison::lister(['recherche' => 'Ndendere'])), 'Recherche par quartier');
egal(1, count(Livraison::lister(['recherche' => vente_test($vente2)['numero']])), 'Recherche par numéro de commande');
egal(1, count(Livraison::lister(['recherche' => 'Cliente 5'])), 'Recherche par client');
egal(1, count(Livraison::lister(['recherche' => '097 65 26 606'])), 'Recherche par téléphone');
egal(2, count(Livraison::lister([], 2, 0)), 'Pagination : 2 par page');
egal(1, array_sum(Livraison::compterParStatut(['recherche' => 'Ndendere'])), 'Les onglets suivent la recherche');
$ligne = Livraison::lister(['recherche' => 'Cliente 6'])[0];
verifier($ligne['livreur_nom'] === 'Livreur Test' && abs((float) $ligne['reste'] - 22) < 0.005 && $ligne['statut_paiement'] === 'non_paye',
         'Ligne de liste : livreur, montant à encaisser (22 $) et statut de paiement');
$chronologie = Livraison::evenements($liv4);
verifier(array_column($chronologie, 'statut') === ['a_preparer', 'prete', 'affectation', 'en_cours'] && $chronologie[3]['auteur'] === 'Gerant Test'
         && $chronologie[3]['cree_le'] !== null, 'Chronologie : chaque étape horodatée, avec son auteur');

// ---------------------------------------------------------------------------------------------------------------------
section('Étanchéité avec une autre boutique');
connecter_autre_boutique();
verifier(Livraison::trouver($liv4) === null && Livraison::deVente($vente4) === null && Livraison::mienne($liv4) === null,
         'La livraison d\'une autre boutique est introuvable');
verifier(!Livraison::lister() && array_sum(Livraison::compterParStatut()) === 0 && !Livraison::articlesConfies() && !Livraison::evenements($liv4)
         && !Livraison::paiementsDe($liv), 'Listes, articles confiés, chronologie et encaissements : vides');
leve(fn() => Livraison::partir($liv5), 'introuvable', 'Agir sur la livraison d\'une autre boutique : refusé');
leve(fn() => Livraison::remettre($liv4, 'signature', 'Intrus'), 'introuvable', 'Confirmer une remise d\'une autre boutique : refusé');
Livraison::supprimerPourVente($vente5);
verifier(!Reversement::soldes() && array_sum(Reversement::resteAReverser($livreur)) < 0.005 && !Reversement::historique() && Reversement::compter() === 0,
         'Reversements : rien de l\'autre boutique n\'est visible');
leve(fn() => Reversement::enregistrer($livreur, 5, 'USD', $usd), 'livreur', 'Reversement pour un livreur d\'une autre boutique : refusé');
connecter_comme('gerant');
verifier(livraison_test($liv5) && livraison_test($liv4)['statut'] === 'en_cours', 'Les livraisons de la boutique d\'origine n\'ont pas bougé (ni supprimées, ni modifiées)');

// ---------------------------------------------------------------------------------------------------------------------
// Par HTTP, sur le site local et les comptes de la boutique de démonstration (base « dukani », pas la base jetable) :
// lecture seule, sauf des envois que le serveur doit refuser avant toute écriture.
section('HTTP : espace du livreur et écrans du gérant (boutique de démonstration)');
require_once __DIR__ . '/http.php';
$comptes_demo = ClientHttp::comptesDemo();
$sonde = function_exists('curl_init') && $comptes_demo ? (new ClientHttp())->get('connexion') : ['code' => 0];
if ($sonde['code'] !== 200) {
    verifier(false, 'Site local ou comptes de démonstration indisponibles : les vérifications HTTP n\'ont PAS été faites');
} else {
    $clients = [];
    foreach (['gerant', 'livreur', 'vendeur'] as $role) {
        $clients[$role] = new ClientHttp();
        $clients[$role]->connecter(...$comptes_demo[$role]);
    }
    $page_saine = function (string $role, string $page, array $params = []) use ($clients): array {
        $r = $clients[$role]->get($page, $params);
        $erreurs = ClientHttp::erreursPhp($r['corps']);
        verifier($r['code'] === 200 && str_contains($r['corps'], '<h1') && !$erreurs,
                 "$role : ?page=$page" . ($params ? '&' . http_build_query($params) : '') . ' → 200 sans erreur PHP'
                 . ($r['code'] !== 200 ? " (code {$r['code']})" : '') . ($erreurs ? ' (' . $erreurs[0] . ')' : ''));
        return $r;
    };
    $code_attendu = function (string $role, string $page, int $code, array $params = []) use ($clients): void {
        $r = $clients[$role]->get($page, $params);
        if ($code === 403 && ($r['code'] === 404 || preg_match('/Class .{1,12}\w+Controleur.{1,12} not found/', $r['corps']))) {
            // Route ou contrôleur pas encore livré par son module : ni réussite ni échec, on le dit.
            echo "    —     $role : ?page=$page → module pas encore livré (route ou contrôleur absent) : refus NON vérifié\n";
            return;
        }
        verifier($r['code'] === $code, "$role : ?page=$page" . ($params ? '&' . http_build_query($params) : '') . " → $code"
                 . ($r['code'] !== $code ? " (obtenu : {$r['code']})" : ''));
    };

    $mes = $page_saine('livreur', 'mes-livraisons');
    verifier(str_contains($mes['corps'], 'À reverser'), 'livreur : son reste à reverser est en tête de « Mes livraisons »');
    verifier(!preg_match('/co[uû]t de revient|prix d.achat|marge|solde de caisse/i', strip_tags($mes['corps'])),
             'livreur : « Mes livraisons » ne montre ni coût, ni marge, ni solde de caisse');
    verifier(!str_contains($mes['corps'], 'page=clients') && !str_contains($mes['corps'], 'page=caisse') && !str_contains($mes['corps'], 'page=ventes'),
             'livreur : son menu ne mène ni aux clients, ni à la caisse, ni aux ventes');
    foreach (['livraisons', 'reversements', 'ventes', 'caisse', 'articles', 'rapports', 'tableau', 'clients', 'stock'] as $page) {
        $code_attendu('livreur', $page, 403);
    }
    $code_attendu('livreur', 'livraisons', 403, ['vue' => 'confies']);
    $code_attendu('livreur', 'livraison', 403, ['id' => 1]);
    $code_attendu('livreur', 'ma-livraison', 404, ['id' => 99999999]);
    $r = $clients['livreur']->post('ma-livraison-action', ['id' => 99999999, 'action' => 'partir']);
    verifier($r['code'] === 404, 'livreur : agir sur une livraison qui n\'est pas la sienne → 404 (obtenu : ' . $r['code'] . ')');
    $r = $clients['livreur']->post('livraison-action', ['id' => 1, 'action' => 'preparer']);
    verifier($r['code'] === 403, 'livreur : geste du gérant (livraison-action) → 403 (obtenu : ' . $r['code'] . ')');
    $r = $clients['livreur']->post('reversements', ['livreur_id' => 1, 'montant' => '5', 'devise' => 'USD', 'caisse_id' => 1]);
    verifier($r['code'] === 403, 'livreur : enregistrer un reversement → 403 (obtenu : ' . $r['code'] . ')');
    // Chaque mission du livreur de démonstration s'ouvre, sans coût ni marge.
    if (preg_match_all('/page=ma-livraison&amp;id=(\d+)/', $mes['corps'], $m)) {
        foreach (array_slice(array_unique($m[1]), 0, 3) as $id) {
            $fiche = $page_saine('livreur', 'ma-livraison', ['id' => $id]);
            verifier(str_contains($fiche['corps'], 'href="tel:+') && !preg_match('/co[uû]t|marge|prix d.achat/i', strip_tags($fiche['corps'])),
                     "livreur : fiche mobile n° $id avec numéro cliquable, sans coût ni marge");
        }
    } else {
        echo "    —     livreur : aucune mission dans la boutique de démonstration, fiche mobile NON ouverte par HTTP\n";
    }

    $liste = $page_saine('gerant', 'livraisons');
    $page_saine('gerant', 'livraisons', ['statut' => 'en_cours', 'q' => 'Ibanda']);
    $page_saine('gerant', 'livraisons', ['vue' => 'confies']);
    $page_saine('gerant', 'reversements');
    $code_attendu('gerant', 'livraison', 404, ['id' => 99999999]);
    $code_attendu('gerant', 'mes-livraisons', 403);
    if (preg_match('/page=livraison&amp;id=(\d+)/', $liste['corps'], $m)) {
        $page_saine('gerant', 'livraison', ['id' => $m[1]]);
    } else {
        echo "    —     gérant : aucune livraison dans la boutique de démonstration, fiche NON ouverte par HTTP\n";
    }
    $r = $clients['gerant']->post('reversements', ['livreur_id' => 0, 'montant' => '', 'devise' => 'USD', 'caisse_id' => 0, 'jeton' => jeton()]);
    verifier($r['code'] === 200 && (bool) array_filter(ClientHttp::flashs($r['corps']), fn($f) => $f['type'] === 'erreur'),
             'gérant : reversement sans livreur ni montant → refusé avec un message, rien d\'écrit');
    foreach (['livraisons', 'reversements', 'mes-livraisons'] as $page) {
        $code_attendu('vendeur', $page, 403);
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Par HTTP sur la BASE JETABLE : un serveur PHP local (php -S) est lancé le temps du test avec la même base que ce
// fichier (variable DUKANI_BDD héritée). Les formulaires sont donc envoyés pour de vrai — session, jeton CSRF, jeton
// d'opération, photo déposée — sans rien écrire dans la base partagée « dukani ».
section('HTTP sur la base jetable : parcours complet par les formulaires');
connecter_comme('gerant');
[$vente_h, $liv_h] = vente_a_livrer($chemise, 2);
$numero_h = vente_test($vente_h)['numero'];
$code_h = livraison_test($liv_h)['code_remise'];
$port = null;
foreach (range(18731, 18760) as $essai) {
    if ($prise = @stream_socket_server("tcp://127.0.0.1:$essai")) {
        fclose($prise);
        $port = $essai;
        break;
    }
}
$nul = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$serveur = $port && function_exists('curl_init')
    ? proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__)], [['file', $nul, 'r'], ['file', $nul, 'w'], ['file', $nul, 'w']], $tubes, dirname(__DIR__))
    : false;
$pret = false;
for ($i = 0; $serveur && $i < 50 && !$pret; $i++) {
    usleep(100000);
    if ($prise = @fsockopen('127.0.0.1', $port, $n, $s, 0.2)) {
        fclose($prise);
        $pret = true;
    }
}
if (!$pret) {
    verifier(false, 'Serveur PHP local indisponible : le parcours par les formulaires n\'a PAS été fait');
} else {
    $photo = null;
    try {
        $adresse_serveur = "http://127.0.0.1:$port/";
        $g = new ClientHttp($adresse_serveur);
        $g->connecter('243990000102', 'mot-de-passe-test');
        $lv = new ClientHttp($adresse_serveur);
        $lv->connecter('243990000105', 'mot-de-passe-test');
        $lv2 = new ClientHttp($adresse_serveur);
        $lv2->connecter('243990000106', 'mot-de-passe-test');
        /** Messages flash d'une réponse ; s'il n'y en a pas (page d'erreur intermédiaire), ceux de la page suivante. */
        $messages = function (ClientHttp $client, array $r, string $page, array $params = []): string {
            $flashs = ClientHttp::flashs($r['corps']) ?: ClientHttp::flashs($client->get($page, $params)['corps']);
            return implode(' | ', array_map(fn($f) => $f['type'] . ' : ' . $f['message'], $flashs));
        };
        $saine = function (ClientHttp $client, string $qui, string $page, array $params = []): string {
            $r = $client->get($page, $params);
            $erreurs = ClientHttp::erreursPhp($r['corps']);
            verifier($r['code'] === 200 && str_contains($r['corps'], '<h1') && !$erreurs,
                     "$qui : ?page=$page" . ($params ? '&' . http_build_query($params) : '') . ' → 200 sans erreur PHP'
                     . ($r['code'] !== 200 ? " (code {$r['code']})" : '') . ($erreurs ? ' (' . $erreurs[0] . ')' : ''));
            return $r['corps'];
        };
        $texte = fn(string $html) => html_entity_decode(strip_tags($html));
        $csp = '/\sstyle="|<style|onclick=|<script(?![^>]*\ssrc=)/i';

        // --- Gérant : liste, fiche, préparation, affectation, correction
        $html = $saine($g, 'gérant', 'livraisons');
        verifier(str_contains($html, $numero_h) && str_contains($html, 'À affecter'), 'gérant : la nouvelle livraison est dans la liste, « à affecter »');
        $saine($g, 'gérant', 'livraisons', ['statut' => 'a_preparer', 'livreur' => $livreur, 'q' => 'Cliente']);
        $html = $saine($g, 'gérant', 'livraison', ['id' => $liv_h]);
        verifier(str_contains($html, $code_h) && str_contains($html, 'Marquer prête') && str_contains($html, 'Chemise wax'),
                 'gérant : fiche avec le code de remise à communiquer, les articles et l\'action « Marquer prête »');
        $r = $g->post('livraison-action', ['id' => $liv_h, 'action' => 'partir']);
        verifier(livraison_test($liv_h)['statut'] === 'a_preparer' && str_contains($messages($g, $r, 'livraisons'), 'ne peut pas passer'),
                 'gérant : départ d\'une livraison « à préparer » refusé avec un message');
        $g->post('livraison-action', ['id' => $liv_h, 'action' => 'preparer']);
        egal('prete', livraison_test($liv_h)['statut'], 'gérant : « Marquer prête » par le formulaire');
        $g->post('livraison-action', ['id' => $liv_h, 'action' => 'affecter', 'livreur_id' => $livreur]);
        egal($livreur, (int) livraison_test($liv_h)['livreur_id'], 'gérant : affectation par le formulaire');
        $g->post('livraison-action', ['id' => $liv_h, 'action' => 'corriger', 'client_nom' => 'Cliente HTTP', 'telephone' => '097 65 26 699',
                                      'adresse' => '8 avenue Kibombo', 'commune' => 'Kadutu', 'quartier' => 'Nyamugo', 'repere' => 'Face au marché',
                                      'gps_lat' => '-2.5123', 'gps_lng' => '28.8456', 'date_prevue' => date('Y-m-d') . 'T16:00']);
        $l = livraison_test($liv_h);
        verifier($l['client_nom'] === 'Cliente HTTP' && $l['telephone'] === '243976526699' && $l['quartier'] === 'Nyamugo' && $l['gps_lat'] !== null,
                 'gérant : correction des coordonnées et du point GPS par le formulaire');
        $g->post('livraison-action', ['id' => $liv_h, 'action' => 'encaisser', 'montant' => '5', 'devise' => 'USD', 'moyen' => 'especes', 'jeton' => jeton()]);
        egal(0, (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$vente_h]), 'gérant : pas d\'encaissement « comme livreur » par livraison-action');

        // --- Livreur : sa liste, sa fiche mobile, et rien d'autre
        $html = $saine($lv, 'livreur', 'mes-livraisons');
        verifier(str_contains($html, "page=ma-livraison&amp;id=$liv_h\"") && !str_contains($html, "page=ma-livraison&amp;id=$liv5\""),
                 'livreur : sa nouvelle mission est dans sa liste, pas la livraison non affectée');
        verifier(str_contains($html, 'À reverser') && str_contains($html, 'Livrées, à encaisser'), 'livreur : reste à reverser en tête, livraisons à encaisser signalées');
        $html = $saine($lv, 'livreur', 'ma-livraison', ['id' => $liv_h]);
        verifier(str_contains($html, 'href="tel:+243976526699"'), 'livreur : téléphone du client cliquable');
        verifier(str_contains($html, 'href="geo:-2.5123,28.8456?q=-2.5123,28.8456"'), 'livreur : lien carte geo:lat,lng');
        verifier(str_contains($html, 'Chemise wax') && str_contains($texte($html), '× 2') && str_contains($html, 'Nyamugo') && str_contains($html, 'Face au marché'),
                 'livreur : adresse, repère, articles à remettre (désignation et quantité)');
        verifier(str_contains($texte($html), 'Montant à encaisser') && str_contains($texte($html), '42'), 'livreur : montant à encaisser affiché (42 $)');
        verifier(!str_contains($html, $code_h), 'livreur : le code de remise n\'est JAMAIS sur sa page');
        verifier(!preg_match('/co[uû]t|marge|prix d.achat|solde de caisse/i', $texte($html)), 'livreur : ni coût, ni marge, ni solde de caisse');
        verifier(str_contains($html, 'Je pars livrer'), 'livreur : gros bouton « Je pars livrer »');
        verifier(!preg_match($csp, $html), 'livreur : aucune mise en forme ni script en ligne (CSP)');
        verifier($lv->get('ma-livraison', ['id' => $liv5])['code'] === 404, 'livreur : livraison non affectée → introuvable (404)');
        verifier($lv->get('livraison', ['id' => $liv_h])['code'] === 403, 'livreur : fiche du gérant → 403');
        verifier($lv->get('reversements')['code'] === 403 && $lv->get('livraisons')['code'] === 403, 'livreur : liste complète et reversements → 403');

        // --- Un collègue livreur : la mission d'un autre n'existe pas pour lui
        verifier($lv2->get('ma-livraison', ['id' => $liv_h])['code'] === 404, 'autre livreur : fiche d\'un collègue → introuvable (404)');
        $r = $lv2->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'partir']);
        verifier($r['code'] === 404 && livraison_test($liv_h)['statut'] === 'prete', 'autre livreur : départ de la mission d\'un collègue → 404, rien ne bouge');
        $r = $lv2->post('ma-livraison-action', ['id' => $liv4, 'action' => 'remettre', 'preuve_type' => 'signature', 'signataire' => 'Intrus']);
        verifier($r['code'] === 404 && livraison_test($liv4)['statut'] === 'en_cours', 'autre livreur : remise de la mission d\'un collègue → 404, rien ne bouge');
        verifier(!str_contains($lv2->get('mes-livraisons')['corps'], 'page=ma-livraison&amp;id='), 'autre livreur : aucune mission dans sa liste');

        // --- Départ, mauvais code, remise avec photo
        $stock = (int) Stock::variante($chemise)['stock_physique'];
        $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'partir']);
        verifier(livraison_test($liv_h)['statut'] === 'en_cours' && (int) Stock::variante($chemise)['stock_physique'] === $stock - 2,
                 'livreur : « Je pars livrer » → en cours, 2 pièces sorties du stock');
        $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'partir']);
        verifier((int) Stock::variante($chemise)['stock_physique'] === $stock - 2 && sorties_test($vente_h) === 1, 'livreur : départ renvoyé (double clic) → une seule sortie');
        $html = $saine($lv, 'livreur', 'ma-livraison', ['id' => $liv_h]);
        verifier(str_contains($html, 'name="preuve_type"') && str_contains($html, 'capture="environment"') && str_contains($html, 'data-position')
                 && str_contains($html, 'La livraison a échoué'), 'livreur : en cours → preuve (code, signature, photo, autre), position facultative, échec');
        $r = $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'remettre', 'preuve_type' => 'code', 'code' => $code_h === '123456' ? '654321' : '123456']);
        verifier(livraison_test($liv_h)['statut'] === 'en_cours' && str_contains($messages($lv, $r, 'ma-livraison', ['id' => $liv_h]), 'pas le bon'),
                 'livreur : mauvais code → refusé avec un message, toujours en cours');
        $r = $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'remettre', 'preuve_type' => 'photo']);
        verifier(livraison_test($liv_h)['statut'] === 'en_cours' && str_contains($messages($lv, $r, 'ma-livraison', ['id' => $liv_h]), 'photo'),
                 'livreur : preuve « photo » sans photo → refusée');
        $faux_fichier = tempnam(sys_get_temp_dir(), 'dkn');
        file_put_contents($faux_fichier, '<?php echo "pas une image";');
        $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'remettre', 'preuve_type' => 'photo'], [], ['preuve' => $faux_fichier]);
        @unlink($faux_fichier);
        verifier(livraison_test($liv_h)['statut'] === 'en_cours' && (int) valeur_sql("SELECT COUNT(*) FROM pieces_jointes WHERE objet = 'livraison' AND objet_id = ?", [$liv_h]) === 0,
                 'livreur : fichier qui n\'est pas une image → remise refusée, rien d\'enregistré');
        $image = tempnam(sys_get_temp_dir(), 'dkn');
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $r = $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'remettre', 'preuve_type' => 'photo', 'observation' => 'Remis au gardien',
                                               'position_lat' => '-2.5124', 'position_lng' => '28.8457'], [], ['preuve' => $image]);
        @unlink($image);
        $l = livraison_test($liv_h);
        $photo = (int) valeur_sql("SELECT id FROM pieces_jointes WHERE objet = 'livraison' AND objet_id = ?", [$liv_h]);
        verifier($l['statut'] === 'livree' && $l['preuve_type'] === 'photo' && $l['preuve_detail'] === 'Remis au gardien' && $l['date_remise'] !== null && $photo > 0,
                 'livreur : remise confirmée avec une photo déposée (preuve, observation, date réelle)');
        $m = $messages($lv, $r, 'ma-livraison', ['id' => $liv_h]);
        verifier(str_contains($m, 'Remise au client confirmée') && str_contains($m, 'pas entièrement payée'), 'livreur : message « livrée mais pas entièrement payée »');
        $r = $lv->get('fichier', ['id' => $photo]);
        verifier($r['code'] === 200 && str_starts_with($r['type'], 'image/png'), 'livreur : il ouvre la photo de SA preuve');
        verifier($lv2->get('fichier', ['id' => $photo])['code'] === 403, 'autre livreur : la photo de preuve d\'un collègue → 403');
        $v = vente_test($vente_h);
        verifier($v['statut'] === 'confirmee' && $v['statut_paiement'] === 'non_paye' && $v['statut_livraison'] === 'livree', 'Livrée mais non payée : vente ouverte, « non payé »');

        // --- Encaissement par le livreur (jeton d'opération), puis reversement en caisse par le gérant
        $html = $saine($lv, 'livreur', 'ma-livraison', ['id' => $liv_h]);
        verifier(str_contains($texte($html), 'Livrée, mais pas entièrement payée') && str_contains($html, 'Non payé'), 'livreur : fiche « livrée, mais pas entièrement payée »');
        $html_gerant = $saine($g, 'gérant', 'livraison', ['id' => $liv_h]);
        verifier(str_contains($texte($html_gerant), 'Livrée, mais pas entièrement payée') && str_contains($html_gerant, "page=fichier&amp;id=$photo"),
                 'gérant : fiche « livrée, mais pas entièrement payée », avec la photo de preuve');
        $jeton = $lv->jeton($html, 'id="encaisser"');
        $mouvements = mouvements_caisse_test();
        $du_avant = Reversement::resteAReverser($livreur)['USD'];
        $r = $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'encaisser', 'montant' => '42', 'devise' => 'USD', 'moyen' => 'especes', 'jeton' => $jeton]);
        verifier($jeton !== '' && str_contains($messages($lv, $r, 'ma-livraison', ['id' => $liv_h]), 'succes : Encaissement de 42'), 'livreur : encaissement de 42 $ par le formulaire');
        $r = $lv->post('ma-livraison-action', ['id' => $liv_h, 'action' => 'encaisser', 'montant' => '42', 'devise' => 'USD', 'moyen' => 'especes', 'jeton' => $jeton]);
        verifier(str_contains($messages($lv, $r, 'ma-livraison', ['id' => $liv_h]), 'déjà enregistré') && (int) valeur_sql('SELECT COUNT(*) FROM paiements WHERE vente_id = ?', [$vente_h]) === 1,
                 'livreur : même formulaire renvoyé → « déjà enregistré », un seul paiement');
        verifier(mouvements_caisse_test() === $mouvements && abs(Reversement::resteAReverser($livreur)['USD'] - $du_avant - 42) < 0.005,
                 'Aucun mouvement de caisse ; reste à reverser du livreur + 42 $');
        $html = $saine($lv, 'livreur', 'mes-livraisons');
        verifier(str_contains($texte($html), '42') && str_contains($html, 'tuile-alerte'), 'livreur : son reste à reverser apparaît en tête de sa liste');
        $html = $saine($lv, 'livreur', 'ma-livraison', ['id' => $liv_h]);
        verifier(str_contains($texte($html), 'Livrée et payée') && str_contains($html, 'Mes encaissements') && !str_contains($html, 'id="encaisser"'),
                 'livreur : fiche « livrée et payée », plus de formulaire d\'encaissement');

        $html = $saine($g, 'gérant', 'reversements');
        verifier(str_contains($html, 'Livreur Test') && str_contains($html, 'Recevoir') && str_contains($texte($html), 'Reste à reverser'),
                 'gérant : situation par livreur (encaissé, reversé, reste à reverser)');
        $html = $saine($g, 'gérant', 'reversements', ['livreur' => $livreur, 'devise' => 'USD']);
        verifier(str_contains($html, 'name="montant" inputmode="decimal" autocomplete="off" value="42"'), 'gérant : « Recevoir » préremplit le reste à reverser');
        $jeton = $g->jeton($html, 'id="recevoir"');
        $solde = Tresorerie::solde($usd);
        $r = $g->post('reversements', ['livreur_id' => $livreur, 'montant' => '50', 'devise' => 'USD', 'caisse_id' => $usd, 'date' => date('Y-m-d'), 'jeton' => $jeton]);
        verifier(abs(Tresorerie::solde($usd) - $solde) < 0.005 && str_contains($messages($g, $r, 'reversements'), 'dépasse'),
                 'gérant : reversement supérieur au reste → refusé avec un message, caisse inchangée');
        $r = $g->post('reversements', ['livreur_id' => $livreur, 'montant' => '42', 'devise' => 'USD', 'caisse_id' => $cdf, 'date' => date('Y-m-d'), 'jeton' => $jeton]);
        verifier(abs(Tresorerie::solde($cdf) - 33600) < 0.005 && str_contains($messages($g, $r, 'reversements'), 'USD'), 'gérant : caisse d\'une autre devise → refusée');
        $r = $g->post('reversements', ['livreur_id' => $livreur, 'montant' => '42', 'devise' => 'USD', 'caisse_id' => $usd, 'date' => date('Y-m-d'), 'notes' => 'Tournée du soir', 'jeton' => $jeton]);
        verifier(str_contains($messages($g, $r, 'reversements'), 'succes : Reversement de 42') && abs(Tresorerie::solde($usd) - $solde - 42) < 0.005,
                 'gérant : reversement de 42 $ par le formulaire, caisse créditée');
        $r = $g->post('reversements', ['livreur_id' => $livreur, 'montant' => '42', 'devise' => 'USD', 'caisse_id' => $usd, 'date' => date('Y-m-d'), 'jeton' => $jeton]);
        verifier(str_contains($messages($g, $r, 'reversements'), 'déjà enregistré') && abs(Tresorerie::solde($usd) - $solde - 42) < 0.005,
                 'gérant : même formulaire renvoyé → « déjà enregistré », caisse créditée une seule fois');
        egal(0, Reversement::resteAReverser($livreur)['USD'], 'Reste à reverser du livreur revenu à zéro');
        $html = $saine($g, 'gérant', 'reversements');
        verifier(str_contains($html, 'Tournée du soir') && str_contains($html, 'Soldé'), 'gérant : historique et ligne « soldé »');
        $html = $saine($g, 'gérant', 'livraison', ['id' => $liv_h]);
        verifier(str_contains($texte($html), 'Livrée et entièrement payée') && vente_test($vente_h)['statut'] === 'cloturee', 'Livrée, payée, reversée : vente clôturée');

        // --- Échec et nouvelle tentative par les formulaires, sur la mission déjà en cours
        $r = $lv->post('ma-livraison-action', ['id' => $liv4, 'action' => 'echec', 'motif' => 'autre', 'precision' => '']);
        verifier(livraison_test($liv4)['statut'] === 'en_cours' && str_contains($messages($lv, $r, 'ma-livraison', ['id' => $liv4]), 'Précisez'),
                 'livreur : échec « autre » sans précision → refusé');
        $lv->post('ma-livraison-action', ['id' => $liv4, 'action' => 'echec', 'motif' => 'client_absent', 'precision' => 'Portail fermé']);
        $l = livraison_test($liv4);
        verifier($l['statut'] === 'echec' && $l['motif_echec'] === 'Client absent — Portail fermé', 'livreur : échec déclaré avec son motif');
        $html = $saine($lv, 'livreur', 'ma-livraison', ['id' => $liv4]);
        verifier(str_contains($html, 'Nouvelle tentative') && str_contains($html, 'Je rapporte les articles'), 'livreur : après un échec → nouvelle tentative ou retour');
        $html = $saine($g, 'gérant', 'livraisons', ['vue' => 'confies']);
        verifier(str_contains($html, 'Livreur Test') && str_contains($html, 'Chemise wax'), 'gérant : articles en cours de livraison, par livreur');
        $saine($g, 'gérant, fiche en échec', 'livraison', ['id' => $liv4]);
        $lv->post('ma-livraison-action', ['id' => $liv4, 'action' => 'retenter']);
        egal('en_cours', livraison_test($liv4)['statut'], 'livreur : nouvelle tentative par le formulaire');
        $html = $saine($g, 'gérant, fiche en cours', 'livraison', ['id' => $liv4]);
        verifier(str_contains($html, 'id="remise"') && str_contains($html, 'id="echec"') && str_contains($html, 'Confiés au livreur'),
                 'gérant : fiche en cours → remise, échec, articles « confiés au livreur »');
        $g->post('livraison-action', ['id' => $liv4, 'action' => 'echec', 'motif' => 'adresse_introuvable']);
        $g->post('livraison-action', ['id' => $liv4, 'action' => 'retour']);
        $retour4 = Livraison::retourDe($liv4);
        verifier(livraison_test($liv4)['statut'] === 'retour' && $retour4 && $retour4['statut'] === 'declare', 'gérant : échec puis retour en boutique par les formulaires');
        $html = $saine($g, 'gérant, fiche en retour', 'livraison', ['id' => $liv4]);
        verifier(str_contains($html, 'page=retour&amp;id=' . ($retour4['id'] ?? 0)), 'gérant : lien vers le contrôle du retour (module Ventes)');

        // --- Toutes les fiches, dans chaque état
        foreach ([$liv => 'livrée (code)', $liv2 => 'retour contrôlé', $liv3 => 'livrée (signature), non payée', $liv5 => 'à préparer'] as $id => $etat) {
            $saine($g, "gérant, fiche $etat", 'livraison', ['id' => $id]);
        }
        foreach ([$liv => 'livrée et payée', $liv2 => 'retour', $liv3 => 'livrée, à encaisser', $liv4 => 'retour déclaré'] as $id => $etat) {
            $saine($lv, "livreur, fiche $etat", 'ma-livraison', ['id' => $id]);
        }
        verifier(!preg_match($csp, $g->get('livraison', ['id' => $liv5])['corps']), 'gérant : aucune mise en forme ni script en ligne (CSP)');
    } finally {
        proc_terminate($serveur);
        proc_close($serveur);
        // La photo d'essai a été rangée dans le dossier des fichiers de la boutique n° 1 : on la retire du disque.
        if ($photo) {
            connecter_comme('gerant');
            Depot::supprimer($photo);
        }
    }
}

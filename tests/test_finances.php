<?php
// Finances : caisse (apports, retraits, transferts, clôture), dépenses, agents et rémunérations.
// Fil conducteur : chaque franc qui sort ne sort qu'une fois.

/** Ce que fait un contrôleur : l'écriture passe par Operation::unique avec le jeton du formulaire, transmis au modèle. */
function envoi_formulaire(string $action, string $jeton, callable $f): array {
    return Operation::unique($action, fn() => $f($jeton), $jeton);
}

/** Nombre de mouvements de caisse de la boutique en cours, avec une condition facultative. */
function nombre_mouvements(string $condition = '1 = 1', array $valeurs = []): int {
    return (int) valeur_sql("SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ? AND $condition", [boutique_id(), ...$valeurs]);
}

/** Total sorti des caisses pour un agent (avances et règlements de rémunérations), toutes caisses confondues. */
function decaisse_agent(int $agent_id): float {
    return array_sum(array_map(fn($m) => $m['sens'] === 'sortie' ? (float) $m['montant'] : 0.0, Agent::decaissements($agent_id)));
}

$aujourdhui = date('Y-m-d');
$hier = date('Y-m-d', strtotime('-1 day'));
$usd = caisse_test('USD', 500);
$cdf = caisse_test('CDF', 600000);
$mm_usd = (int) valeur_sql("SELECT id FROM caisses WHERE boutique_id = ? AND devise = 'USD' AND type = 'mobile_money'", [boutique_id()]);
$mm_cdf = (int) valeur_sql("SELECT id FROM caisses WHERE boutique_id = ? AND devise = 'CDF' AND type = 'mobile_money'", [boutique_id()]);

section('Agents : contrat avec les approvisionnements');
$agent = Agent::enregistrer(['nom' => 'Furaha Test', 'telephone' => '097 11 22 333', 'fonction' => 'Vendeuse', 'remuneration_convenue' => '100',
                             'devise' => 'USD', 'periodicite' => 'mensuelle']);
$inactif = Agent::enregistrer(['nom' => 'Ancien Agent', 'fonction' => 'Gardien']);
Agent::activer($inactif, false);
$actifs = Agent::actifs();
egal(1, count($actifs), 'Agent::actifs() ne renvoie que les agents actifs');
egal(['id', 'nom', 'fonction'], array_keys($actifs[0]), 'Agent::actifs() renvoie exactement id, nom, fonction');
egal('Furaha Test', Agent::trouver($agent)['nom'] ?? null, 'Agent::trouver() renvoie l\'agent');
egal('243971122333', Agent::trouver($agent)['telephone'], 'Téléphone de l\'agent normalisé');
verifier(Agent::trouver(999999) === null, 'Agent::trouver() renvoie null pour un identifiant inconnu');
leve(fn() => Agent::enregistrer(['nom' => 'X']), 'nom', 'Un agent sans nom est refusé');
leve(fn() => Agent::avancer($inactif, 5, 'USD', $usd), 'désactivé', 'Pas d\'avance à un agent désactivé');

section('Scénario n° 5 : avance de 30 puis salaire de 100');
$avant = nombre_mouvements();
$jeton_avance = jeton();
[$deja, $avance] = envoi_formulaire('avance', $jeton_avance, fn() => Agent::avancer($agent, 30, 'USD', $usd, ['motif' => 'Avance de mi-mois']));
verifier(!$deja && (int) $avance > 0, 'Avance de 30 $ enregistrée');
egal(470, Tresorerie::solde($usd), 'La caisse a décaissé 30 $ : solde 470 $');
egal(1, nombre_mouvements("cle = ? AND nature = 'avance_agent' AND sens = 'sortie' AND montant = 30", ["avance:$avance"]), 'Un mouvement « avance_agent », clé avance:<id>');

[$deja, $rejouee] = envoi_formulaire('avance', $jeton_avance, fn() => Agent::avancer($agent, 30, 'USD', $usd, ['motif' => 'Avance de mi-mois']));
verifier($deja && $rejouee === $avance, 'Avance rejouée (même jeton) : reconnue, même référence');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM agent_avances WHERE agent_id = ?', [$agent]), 'Une seule ligne d\'avance');
egal($avant + 1, nombre_mouvements(), 'Un seul décaissement pour l\'avance');
egal(470, Tresorerie::solde($usd), 'Solde inchangé par le rejeu : 470 $');

$remuneration = Remuneration::creer($agent, ['periode' => '2026-11', 'base' => '100']);
$r = Remuneration::trouver($remuneration);
egal(100, $r['total_du'], 'Salaire de 100 $ constaté');
egal(30, $r['avances_deduites'], 'L\'avance de 30 $ est imputée sur la rémunération');
egal(70, Remuneration::reste($r), 'Reste à payer = 100 − 30 = 70 $');
egal('partiel', $r['statut'], 'Statut « partiellement payée » (l\'avance compte)');
egal('2026-11-01', $r['date_debut'], 'Bornes du mois déduites de la période');
egal($remuneration, (int) valeur_sql('SELECT remuneration_id FROM agent_avances WHERE id = ?', [$avance]), 'L\'avance pointe sur la rémunération');
egal($avant + 1, nombre_mouvements(), 'L\'imputation ne crée aucun mouvement de caisse');
egal(470, Tresorerie::solde($usd), 'L\'imputation ne touche pas la caisse');
leve(fn() => Remuneration::creer($agent, ['periode' => '2026-11', 'base' => '100']), 'existe déjà', 'Une seule rémunération par agent et par période');
leve(fn() => Remuneration::payer($remuneration, 80, $usd), 'reste à payer', 'Payer 80 $ quand il reste 70 $ est refusé');
leve(fn() => Remuneration::payer($remuneration, 100, $usd), 'reste à payer', 'Payer le salaire entier (100 $) par-dessus l\'avance est refusé');

$jeton_paie = jeton();
[$deja, $mouvement] = envoi_formulaire('remuneration-paiement', $jeton_paie, fn($j) => Remuneration::payer($remuneration, 70, $usd, ['jeton' => $j]));
verifier(!$deja && (int) $mouvement > 0, 'Paiement du reste (70 $)');
$r = Remuneration::trouver($remuneration);
egal(0, Remuneration::reste($r), 'Rémunération soldée');
egal('payee', $r['statut'], 'Statut « payée »');
egal(400, Tresorerie::solde($usd), 'Solde de la caisse : 500 − 30 − 70 = 400 $');
egal(1, nombre_mouvements("cle = ? AND nature = 'remuneration' AND origine = 'remuneration' AND origine_id = ?", ["remuneration:$remuneration:reglement:$jeton_paie", $remuneration]),
     'Règlement lié à la rémunération (clé remuneration:<id>:reglement:<jeton>)');
[$deja] = envoi_formulaire('remuneration-paiement', $jeton_paie, fn($j) => Remuneration::payer($remuneration, 70, $usd, ['jeton' => $j]));
verifier($deja, 'Paiement rejoué (même jeton) : reconnu');
verifier(Remuneration::payer($remuneration, 70, $usd, ['jeton' => $jeton_paie]) === null, 'Même jeton envoyé droit au modèle : aucun second décaissement');
egal(100, decaisse_agent($agent), 'Total décaissé pour l\'agent = 100 $, pas 130');
egal(2, count(Agent::decaissements($agent)), 'Deux mouvements en tout : l\'avance et le règlement');
egal($avant + 2, nombre_mouvements(), 'Deux mouvements de caisse en tout dans la boutique');
egal(400, Tresorerie::solde($usd), 'Solde final de la caisse : 400 $');
leve(fn() => Remuneration::payer($remuneration, 1, $usd), 'soldée', 'Plus rien à payer sur une rémunération soldée');
$soldes = Agent::soldes($agent);
egal(0, $soldes['USD']['reste'], 'Fiche de l\'agent : solde restant nul');
egal(30, $soldes['USD']['avances_imputees'], 'Fiche de l\'agent : 30 $ d\'avances imputées');
egal(70, $soldes['USD']['paye'], 'Fiche de l\'agent : 70 $ payés');

section('Avances : devise, imputation sur demande, avance supérieure au dû');
$agent2 = Agent::enregistrer(['nom' => 'Bahati Test', 'fonction' => 'Livreur', 'remuneration_convenue' => '100', 'devise' => 'USD']);
$avance_cdf = Agent::avancer($agent2, 50000, 'CDF', $cdf, ['motif' => 'Transport']);
egal(550000, Tresorerie::solde($cdf), 'Avance de 50 000 FC sortie de la caisse en francs');
$rem2 = Remuneration::creer($agent2, ['periode' => '2026-11', 'base' => '100']);
$r = Remuneration::trouver($rem2);
egal(0, $r['avances_deduites'], 'Avance en CDF non imputée sur une rémunération en USD');
egal(100, Remuneration::reste($r), 'Reste à payer entier : 100 $');
egal('a_payer', $r['statut'], 'Statut « à payer »');
verifier(valeur_sql('SELECT remuneration_id FROM agent_avances WHERE id = ?', [$avance_cdf]) === null, 'L\'avance en francs reste à imputer');
egal(50000, Agent::soldes($agent2)['CDF']['avances_libres'], 'Elle apparaît comme avance non imputée, en francs');

Agent::avancer($agent2, 20, 'USD', $usd, ['motif' => 'Avance après la paie constatée']);
egal(380, Tresorerie::solde($usd), 'Avance de 20 $ décaissée');
egal(20, Remuneration::avancesImputables(Remuneration::trouver($rem2)), '20 $ d\'avances imputables sur la rémunération existante');
egal(20, Remuneration::imputerAvances($rem2), 'Imputation sur demande : 20 $');
egal(80, Remuneration::reste(Remuneration::trouver($rem2)), 'Reste à payer = 80 $');
egal(0, Remuneration::imputerAvances($rem2), 'Imputation redemandée : plus rien à imputer');
egal(380, Tresorerie::solde($usd), 'Aucun mouvement de caisse à l\'imputation');

$jeton_partiel = jeton();
verifier(Remuneration::payer($rem2, 30, $usd, ['jeton' => $jeton_partiel]) > 0, 'Règlement partiel de 30 $');
verifier(Remuneration::payer($rem2, 30, $usd, ['jeton' => $jeton_partiel]) === null, 'Règlement partiel rejoué : rien');
egal(30, Remuneration::trouver($rem2)['montant_paye'], 'Montant payé = 30 $ (pas 60)');
egal(350, Tresorerie::solde($usd), 'Un seul décaissement de 30 $');
verifier(Remuneration::payer($rem2, 10, $cdf, ['taux' => 2800]) > 0, 'Règlement de 10 $ depuis la caisse en francs');
egal(522000, Tresorerie::solde($cdf), 'La caisse en francs a décaissé 28 000 FC (10 $ au taux 2 800)');
egal(40, Remuneration::reste(Remuneration::trouver($rem2)), 'Reste à payer = 40 $');

$agent3 = Agent::enregistrer(['nom' => 'Zawadi Test', 'fonction' => 'Caissière', 'remuneration_convenue' => '100', 'devise' => 'USD']);
$grosse = Agent::avancer($agent3, 150, 'USD', $usd, ['motif' => 'Frais médicaux']);
egal(200, Tresorerie::solde($usd), 'Avance de 150 $ décaissée');
$mouvements = nombre_mouvements();
$rem3 = Remuneration::creer($agent3, ['periode' => '2026-11', 'base' => '90', 'primes' => '15', 'commissions' => '5', 'retenues' => '10']);
$r = Remuneration::trouver($rem3);
egal(100, $r['total_du'], 'Total dû = base 90 + primes 15 + commissions 5 − retenues 10 = 100 $');
egal(100, $r['avances_deduites'], 'Avance de 150 $ imputée dans la limite du total dû (100 $)');
egal('payee', $r['statut'], 'Période soldée par l\'avance, sans paiement');
egal(100, valeur_sql('SELECT montant FROM agent_avances WHERE id = ?', [$grosse]), 'L\'avance imputée est ramenée à 100 $');
egal(50, Agent::soldes($agent3)['USD']['avances_libres'], 'Reliquat de 50 $ à déduire d\'une prochaine période');
egal(150, valeur_sql('SELECT SUM(montant) FROM agent_avances WHERE agent_id = ?', [$agent3]), 'Le total des avances de l\'agent reste 150 $');
egal($mouvements, nombre_mouvements(), 'Aucun mouvement de caisse : la somme était déjà sortie');
leve(fn() => Remuneration::payer($rem3, 10, $usd), 'soldée', 'Rien à payer par-dessus une avance qui couvre le dû');
$rem3b = Remuneration::creer($agent3, ['periode' => '2026-12', 'base' => '100']);
egal(50, Remuneration::reste(Remuneration::trouver($rem3b)), 'Période suivante : le reliquat de 50 $ est déduit, reste 50 $');
egal(150, decaisse_agent($agent3), 'Total décaissé pour cet agent : 150 $, une seule fois');
leve(fn() => Remuneration::corriger($rem3b, ['base' => '40']), 'inférieur', 'Corriger le total dû sous ce qui est déjà imputé est refusé');
Remuneration::corriger($rem3b, ['base' => '100', 'primes' => '20']);
egal(70, Remuneration::reste(Remuneration::trouver($rem3b)), 'Prime ajoutée après coup : reste 120 − 50 = 70 $');
leve(fn() => Remuneration::creer($agent3, ['periode' => '2027-01', 'base' => '0']), 'supérieur à zéro', 'Une rémunération nulle est refusée');

section('Dépenses : charge, règlements, annulation');
$categories = Depense::categories();
egal(7, count($categories), 'Sept catégories créées avec la boutique');
$loyer = (int) valeur_sql("SELECT id FROM depense_categories WHERE boutique_id = ? AND nom = 'Loyer'", [boutique_id()]);
$nouvelle = Depense::enregistrerCategorie('Sécurité');
leve(fn() => Depense::enregistrerCategorie('Loyer'), 'existe déjà', 'Deux catégories du même nom refusées');
Depense::enregistrerCategorie('Gardiennage', $nouvelle);
egal('Gardiennage', Depense::trouverCategorie($nouvelle)['nom'], 'Catégorie renommée');
Depense::supprimerCategorie($nouvelle);
verifier(Depense::trouverCategorie($nouvelle) === null, 'Catégorie inutilisée supprimée');

$solde_usd = Tresorerie::solde($usd);
$mouvements = nombre_mouvements();
$depense = Depense::creer(['date_depense' => $aujourdhui, 'beneficiaire' => 'Bailleur Test', 'categorie_id' => $loyer, 'motif' => 'Loyer de novembre',
                           'montant' => '120', 'devise' => 'USD']);
$d = Depense::trouver($depense);
egal('a_payer', $d['statut'], 'Dépense de 120 $ constatée, à payer');
egal($mouvements, nombre_mouvements(), 'Constater la charge ne décaisse rien');
leve(fn() => Depense::supprimerCategorie($loyer), 'renommez', 'Une catégorie utilisée ne se supprime pas');
leve(fn() => Depense::creer(['categorie_id' => $loyer, 'motif' => 'Sans montant', 'montant' => '0', 'devise' => 'USD']), 'supérieur à zéro', 'Montant nul refusé');
leve(fn() => Depense::creer(['categorie_id' => 0, 'motif' => 'Sans catégorie', 'montant' => '5', 'devise' => 'USD']), 'catégorie', 'Catégorie obligatoire');

$jeton_dep = jeton();
[$deja, $mouvement] = envoi_formulaire('depense-paiement', $jeton_dep, fn($j) => Depense::payer($depense, 50, $usd, ['jeton' => $j]));
verifier(!$deja && (int) $mouvement > 0, 'Règlement partiel de 50 $');
$d = Depense::trouver($depense);
egal('partiel', $d['statut'], 'Statut « partiellement payée »');
egal(70, Depense::reste($d), 'Reste à payer = 70 $');
egal($solde_usd - 50, Tresorerie::solde($usd), 'La caisse a décaissé 50 $');
egal(1, nombre_mouvements("cle = ? AND nature = 'depense' AND origine = 'depense' AND origine_id = ?", ["depense:$depense:reglement:$jeton_dep", $depense]),
     'Règlement lié à la dépense (clé depense:<id>:reglement:<jeton>)');
[$deja] = envoi_formulaire('depense-paiement', $jeton_dep, fn($j) => Depense::payer($depense, 50, $usd, ['jeton' => $j]));
verifier($deja, 'Règlement rejoué (même jeton) : reconnu');
verifier(Depense::payer($depense, 50, $usd, ['jeton' => $jeton_dep]) === null, 'Même jeton envoyé droit au modèle : rien');
egal(50, Depense::trouver($depense)['montant_paye'], 'Montant payé = 50 $ (pas 100)');
egal(1, count(Tresorerie::mouvementsDe('depense', $depense)), 'Un seul décaissement pour ce règlement');
egal($solde_usd - 50, Tresorerie::solde($usd), 'Solde inchangé par le rejeu');
leve(fn() => Depense::payer($depense, 80, $usd), 'reste à payer', 'Payer 80 $ quand il reste 70 $ est refusé');
leve(fn() => Depense::annuler($depense, 'Erreur de saisie'), 'déjà été payée', 'Annulation refusée après un paiement');
verifier(Depense::payer($depense, 70, $usd) > 0, 'Solde de 70 $ réglé');
egal('payee', Depense::trouver($depense)['statut'], 'Statut « payée »');
leve(fn() => Depense::payer($depense, 1, $usd), 'entièrement payée', 'Plus rien à payer sur une dépense soldée');
egal(2, count(Tresorerie::mouvementsDe('depense', $depense)), 'La charge et ses deux règlements restent liés');

$transport = (int) valeur_sql("SELECT id FROM depense_categories WHERE boutique_id = ? AND nom = 'Transport'", [boutique_id()]);
$solde_cdf = Tresorerie::solde($cdf);
$solde_usd = Tresorerie::solde($usd);
$depense_usd = Depense::creer(['categorie_id' => $transport, 'motif' => 'Course en ville', 'montant' => '10', 'devise' => 'USD', 'taux' => '2800']);
verifier(Depense::payer($depense_usd, 10, $cdf, ['taux' => 2900]) > 0, 'Dépense de 10 $ payée depuis la caisse en francs, au taux saisi de 2 900');
egal($solde_cdf - 29000, Tresorerie::solde($cdf), 'La caisse en francs a décaissé 29 000 FC');
egal($solde_usd, Tresorerie::solde($usd), 'La caisse en dollars n\'a pas bougé');
$d = Depense::trouver($depense_usd);
egal(10, $d['montant_paye'], 'La dépense garde son montant payé dans sa devise : 10 $');
egal('payee', $d['statut'], 'Dépense soldée');
$m = Tresorerie::mouvementsDe('depense', $depense_usd)[0];
verifier($m['devise'] === 'CDF' && abs((float) $m['taux'] - 2900) < 0.001, 'Le mouvement est en francs et garde le taux de l\'opération');

$erreur = Depense::creer(['categorie_id' => $transport, 'motif' => 'Saisie en double', 'montant' => '15', 'devise' => 'USD']);
leve(fn() => Depense::annuler($erreur, ''), 'motif', 'Annulation sans motif refusée');
Depense::annuler($erreur, 'Saisie en double');
egal('annulee', Depense::trouver($erreur)['statut'], 'Dépense non payée annulée avec un motif');
egal('Saisie en double', Depense::annulation($erreur)['motif'] ?? null, 'Le motif d\'annulation est gardé au journal');
leve(fn() => Depense::payer($erreur, 15, $usd), 'annulée', 'Une dépense annulée ne se paie plus');
leve(fn() => Depense::annuler($erreur, 'Encore'), 'déjà annulée', 'Annuler deux fois est refusé');
$totaux = Depense::totaux(['du' => $aujourdhui, 'au' => $aujourdhui]);
egal(130, $totaux['USD']['montant'], 'Total des dépenses du jour : 130 $ (l\'annulée est exclue)');
egal(0, $totaux['USD']['reste'], 'Reste à payer du jour : 0 $');
egal(3, Depense::compter(['du' => $aujourdhui, 'au' => $aujourdhui]), 'Trois dépenses listées (annulée comprise)');
egal(1, Depense::compter(['statut' => 'annulee']), 'Filtre par statut');
egal(2, Depense::compter(['categorie_id' => $transport]), 'Filtre par catégorie');

section('Transfert entre caisses');
Tresorerie::mouvement($usd, 'entree', 300, 'apport', ['motif' => 'Complément de fonds du test']);
connecter_comme('gerant');
$solde_usd = Tresorerie::solde($usd);
$solde_cdf = Tresorerie::solde($cdf);
$mouvements = nombre_mouvements();
leve(fn() => Caisse::transferer($usd, $usd, 10, 'Même caisse'), 'différentes', 'Transfert d\'une caisse vers elle-même refusé');
leve(fn() => Caisse::transferer($usd, $cdf, 10, 'Sans taux'), 'taux', 'Devises différentes : le taux est exigé');
leve(fn() => Caisse::transferer($usd, $cdf, 10, '', ['taux' => 2800]), 'motif', 'Motif obligatoire');
$jeton_transfert = jeton();
[$deja] = envoi_formulaire('caisse-transfert', $jeton_transfert, fn($j) => Caisse::transferer($usd, $cdf, 100, 'Change pour la monnaie', ['taux' => 2800, 'jeton' => $j])['sortie']);
verifier(!$deja, 'Transfert de 100 $ vers la caisse en francs (le gérant y est autorisé)');
egal($solde_usd - 100, Tresorerie::solde($usd), 'Sortie de 100 $ de la caisse de départ');
egal($solde_cdf + 280000, Tresorerie::solde($cdf), 'Entrée de 280 000 FC dans la caisse d\'arrivée (taux 2 800)');
egal($mouvements + 2, nombre_mouvements(), 'Deux mouvements exactement');
egal(1, nombre_mouvements("cle = ? AND nature = 'transfert' AND sens = 'sortie' AND caisse_id = ? AND montant = 100", ["transfert:$jeton_transfert:sortie", $usd]), 'Sortie : clé transfert:<jeton>:sortie');
egal(1, nombre_mouvements("cle = ? AND nature = 'transfert' AND sens = 'entree' AND caisse_id = ? AND montant = 280000", ["transfert:$jeton_transfert:entree", $cdf]), 'Entrée : clé transfert:<jeton>:entree');
[$deja] = envoi_formulaire('caisse-transfert', $jeton_transfert, fn($j) => Caisse::transferer($usd, $cdf, 100, 'Change pour la monnaie', ['taux' => 2800, 'jeton' => $j])['sortie']);
verifier($deja, 'Transfert rejoué (même jeton) : reconnu');
verifier(Caisse::transferer($usd, $cdf, 100, 'Change pour la monnaie', ['taux' => 2800, 'jeton' => $jeton_transfert]) === null, 'Même jeton envoyé droit au modèle : rien');
egal($mouvements + 2, nombre_mouvements(), 'Toujours deux mouvements : aucun doublon');
leve(fn() => Caisse::transferer($usd, $mm_usd, 100000, 'Trop'), 'Solde insuffisant', 'Transférer plus que le solde est refusé');
egal($mouvements + 2, nombre_mouvements(), 'Un transfert refusé ne laisse aucun mouvement (ni sortie orpheline)');
$recu = Caisse::transferer($usd, $mm_usd, 40, 'Dépôt sur le compte mobile');
egal(40, $recu['montant_recu'], 'Même devise : le montant reçu est le montant envoyé, sans taux à saisir');

section('Taux de change borné autour du taux du jour (2 800)');
// Sans la borne, 2 800 000 FC transférés au taux de 28 000 000 deviennent 0,10 $ : l'argent disparaît sans écart de clôture.
$solde_usd = Tresorerie::solde($usd);
$solde_cdf = Tresorerie::solde($cdf);
$mouvements = nombre_mouvements();
$journal_transferts = (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'caisse.transfert'", [boutique_id()]);
leve(fn() => Caisse::transferer($cdf, $usd, 280000, 'Change au taux fantaisiste', ['taux' => 28000000, 'jeton' => jeton()]), 's\'écarte',
     'Gérant : transfert au taux de 28 000 000 refusé');
leve(fn() => Caisse::transferer($usd, $cdf, 10, 'Change au-delà de la tolérance', ['taux' => 3100, 'jeton' => jeton()]), 's\'écarte',
     'Gérant : transfert au taux de 3 100 (+10,7 %) refusé');
leve(fn() => Caisse::transferer($usd, $cdf, 10, 'Change en deçà de la tolérance', ['taux' => 2500, 'jeton' => jeton()]), 's\'écarte',
     'Gérant : transfert au taux de 2 500 (−10,7 %) refusé');
egal($mouvements, nombre_mouvements(), 'Transferts refusés : aucun mouvement écrit');
verifier(abs(Tresorerie::solde($usd) - $solde_usd) < 0.005 && abs(Tresorerie::solde($cdf) - $solde_cdf) < 0.005, 'Transferts refusés : les deux soldes n\'ont pas bougé');
egal($journal_transferts, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'caisse.transfert'", [boutique_id()]),
     'Transferts refusés : rien au journal');
$recu = Caisse::transferer($usd, $cdf, 10, 'Change au taux du marché', ['taux' => 3000, 'jeton' => jeton()]);
egal(30000, $recu['montant_recu'] ?? 0, 'Gérant : transfert au taux de 3 000 (+7,1 %, dans la tolérance) accepté : 30 000 FC reçus');
egal($mouvements + 2, nombre_mouvements(), 'Transfert accepté : ses deux mouvements');
$depense_taux = Depense::creer(['categorie_id' => $transport, 'motif' => 'Course du gérant', 'montant' => '2', 'devise' => 'USD']);
leve(fn() => Depense::payer($depense_taux, 2, $cdf, ['taux' => 28, 'jeton' => jeton()]), 's\'écarte', 'Gérant : régler une dépense au taux de 28 refusé');
egal(0, Depense::trouver($depense_taux)['montant_paye'], 'Règlement refusé : rien d\'imputé sur la dépense');
leve(fn() => Depense::creer(['categorie_id' => $transport, 'motif' => 'Taux fantaisiste', 'montant' => '2', 'devise' => 'USD', 'taux' => '28']), 's\'écarte',
     'Gérant : constater une dépense au taux de 28 refusé');
verifier(Depense::payer($depense_taux, 2, $cdf, ['taux' => 2900, 'jeton' => jeton()]) > 0, 'Gérant : régler la dépense au taux de 2 900 accepté');
connecter_comme('admin');
$recu = Caisse::transferer($usd, $cdf, 10, 'Change négocié par le propriétaire', ['taux' => 3500, 'jeton' => jeton()]);
egal(35000, $recu['montant_recu'] ?? 0, 'Propriétaire (prix.modifier) : transfert au taux de 3 500 (+25 %) accepté');
leve(fn() => Caisse::transferer($usd, $cdf, 10, 'Sans taux'), 'taux', 'Propriétaire : le taux reste exigé entre deux devises');
connecter_comme('gerant');

section('Apports et retraits du propriétaire');
leve(fn() => Caisse::operation('apport', $usd, 50, 'Apport du gérant'), 'rôle', 'Apport refusé au gérant (pas apports.gerer)');
leve(fn() => Caisse::operation('retrait', $usd, 5, 'Retrait du gérant'), 'rôle', 'Retrait refusé au gérant');
connecter_comme('admin');
$solde_usd = Tresorerie::solde($usd);
leve(fn() => Caisse::operation('apport', $usd, 50, ''), 'motif', 'Motif obligatoire');
leve(fn() => Caisse::operation('vente', $usd, 50, 'Encaissement libre'), 'inconnue', 'Aucune saisie libre d\'encaissement de vente ou de dépense');
$jeton_apport = jeton();
verifier(Caisse::operation('apport', $usd, 50, 'Fonds de roulement', ['jeton' => $jeton_apport]) > 0, 'Apport de 50 $ accepté à l\'administrateur');
verifier(Caisse::operation('apport', $usd, 50, 'Fonds de roulement', ['jeton' => $jeton_apport]) === null, 'Apport rejoué (même jeton) : rien');
egal($solde_usd + 50, Tresorerie::solde($usd), 'Solde augmenté de 50 $ une seule fois');
verifier(Caisse::operation('retrait', $usd, 20, 'Prélèvement personnel') > 0, 'Retrait de 20 $ accepté à l\'administrateur');
egal($solde_usd + 30, Tresorerie::solde($usd), 'Solde après le retrait');
egal(1, nombre_mouvements("nature = 'retrait' AND sens = 'sortie' AND montant = 20"), 'Le retrait a sa propre nature, distincte des charges');
egal(0, nombre_mouvements("nature = 'apport' AND sens = 'sortie'"), 'Un apport est toujours une entrée');
leve(fn() => Caisse::operation('retrait', $usd, 999999, 'Trop'), 'Solde insuffisant', 'Retrait supérieur au solde refusé');
leve(fn() => Caisse::operation('apport', $usd, 10, 'Demain', ['date' => date('Y-m-d', strtotime('+1 day'))]), 'futur', 'Date future refusée');

section('Journal de caisse');
$journal = Caisse::journal($usd, $aujourdhui, $aujourdhui);
egal(Tresorerie::solde($usd), $journal['fermeture'], 'Le solde de fermeture du journal est le solde de la caisse');
egal(Tresorerie::solde($usd), end($journal['lignes'])['solde'], 'Solde progressif : la dernière ligne porte le solde de la caisse');
egal(round($journal['ouverture'] + $journal['entrees'] - $journal['sorties'], 2), $journal['fermeture'], 'Ouverture + entrées − sorties = fermeture');
$filtre = Caisse::journal($usd, $aujourdhui, $aujourdhui, 'avance_agent', 'sortie');
egal(3, count($filtre['lignes']), 'Filtre par nature et par sens : les trois avances en dollars');
egal(200, $filtre['sorties'], 'Total des lignes filtrées : 30 + 20 + 150 = 200 $');
$lien = Caisse::lienOrigine($filtre['lignes'][0]);
verifier($lien !== null && str_contains($lien['libelle'], 'Furaha Test') && str_contains((string) $lien['url'], 'page=agent'), 'Chaque mouvement renvoie à son opération d\'origine');

section('Clôture quotidienne');
connecter_comme('gerant');
Tresorerie::mouvement($mm_usd, 'entree', 160, 'vente', ['motif' => 'Ventes du jour (test)']);
egal(200, Tresorerie::solde($mm_usd), 'Solde théorique de la caisse à clôturer : 200 $');
$recap = Caisse::recapitulatif($mm_usd, $aujourdhui);
egal(200, $recap['theorique'], 'Récapitulatif : solde théorique 200 $');
egal(160, $recap['entrees']['vente'] ?? 0, 'Récapitulatif : 160 $ d\'encaissements de ventes');
egal(40, $recap['entrees']['transfert'] ?? 0, 'Récapitulatif : 40 $ de transfert reçu');
$mouvements = nombre_mouvements();
leve(fn() => Caisse::cloturer($mm_usd, $aujourdhui, 190), 'justification', 'Clôture avec écart sans justification refusée');
egal(0, Caisse::compterClotures($mm_usd), 'Rien n\'est clôturé après le refus');
egal($mouvements, nombre_mouvements(), 'Ni mouvement d\'écart');
leve(fn() => Caisse::cloturer($mm_usd, date('Y-m-d', strtotime('+1 day')), 200), 'pas encore eu lieu', 'Clôturer demain est refusé');
$cloture = Caisse::cloturer($mm_usd, $aujourdhui, 190, 'Billet de 10 $ introuvable');
verifier($cloture > 0, 'Clôture avec écart justifié enregistrée');
egal(190, Tresorerie::solde($mm_usd), 'Le solde de la caisse est aligné sur le montant compté : 190 $');
egal(190, Tresorerie::solde($mm_usd, $aujourdhui), 'Solde à la date de clôture = montant compté');
egal(1, nombre_mouvements("cle = ? AND nature = 'ecart_cloture' AND sens = 'sortie' AND montant = 10 AND DATE(date_operation) = ?", ["cloture:$mm_usd:$aujourdhui", $aujourdhui]),
     'Mouvement « ecart_cloture » de 10 $ (sortie : manque), daté du jour clôturé');
$ligne = Caisse::clotures($mm_usd)[0];
verifier(abs($ligne['solde_theorique'] - 200) < 0.005 && abs($ligne['montant_compte'] - 190) < 0.005 && abs($ligne['ecart'] + 10) < 0.005,
         'Ligne de clôture : théorique 200, compté 190, écart −10');
egal('Billet de 10 $ introuvable', $ligne['justification'], 'Justification conservée');
leve(fn() => Tresorerie::mouvement($mm_usd, 'entree', 5, 'vente'), 'clôturée', 'Opération à la date clôturée refusée ensuite');
leve(fn() => Caisse::transferer($usd, $mm_usd, 5, 'Après clôture'), 'clôturée', 'Transfert vers une caisse clôturée refusé');
egal(1, nombre_mouvements("nature = 'transfert' AND motif LIKE '%Après clôture%'") + 1, 'Le transfert refusé n\'a rien écrit (sortie annulée avec l\'entrée)');
leve(fn() => Caisse::cloturer($mm_usd, $aujourdhui, 190), 'déjà clôturée', 'Seconde clôture du même jour refusée');
leve(fn() => Caisse::cloturer($mm_usd, $hier, 190), 'postérieure', 'Clôturer une date antérieure à la dernière clôture est refusé');
egal(1, Caisse::compterClotures($mm_usd), 'Une seule clôture pour cette caisse');

Tresorerie::mouvement($mm_cdf, 'entree', 10000, 'vente', ['motif' => 'Ventes de la veille (test)', 'date_operation' => $hier . ' 10:00:00']);
Caisse::cloturer($mm_cdf, $hier, 10500, 'Billet de 500 FC non enregistré');
egal(10500, Tresorerie::solde($mm_cdf, $hier), 'Excédent : le solde de la veille est aligné sur le compté (10 500 FC)');
egal(1, nombre_mouvements("cle = ? AND nature = 'ecart_cloture' AND sens = 'entree' AND montant = 500 AND DATE(date_operation) = ?", ["cloture:$mm_cdf:$hier", $hier]),
     'Mouvement « ecart_cloture » de 500 FC (entrée : excédent), daté de la veille');
$mouvements = nombre_mouvements();
Caisse::cloturer($mm_cdf, $aujourdhui, 10500);
egal($mouvements, nombre_mouvements(), 'Clôture sans écart : aucune justification exigée, aucun mouvement');
egal(2, Caisse::compterClotures($mm_cdf), 'Deux journées clôturées à la suite');
verifier(Tresorerie::mouvement($mm_cdf, 'entree', 100, 'vente', ['date_operation' => date('Y-m-d 08:00:00', strtotime('+1 day'))]) > 0, 'Le lendemain, la caisse accepte de nouveau');
egal('caisse.cloturer', valeur_sql("SELECT action FROM journal WHERE boutique_id = ? AND action = 'caisse.cloturer' ORDER BY id DESC LIMIT 1", [boutique_id()]), 'La clôture est journalisée');

section('Rôles sans accès');
connecter_comme('vendeur');
verifier(!peut('caisse.voir') && !peut('depenses.voir') && !peut('agents.voir'), 'Vendeur : ni caisse, ni dépenses, ni agents');
leve(fn() => Depense::creer(['categorie_id' => $loyer, 'motif' => 'Essai', 'montant' => '5', 'devise' => 'USD']), 'rôle', 'Vendeur : enregistrer une dépense refusé');
leve(fn() => Depense::payer($depense, 1, $usd), 'rôle', 'Vendeur : payer une dépense refusé');
leve(fn() => Agent::avancer($agent, 5, 'USD', $usd), 'rôle', 'Vendeur : avance refusée');
leve(fn() => Caisse::transferer($usd, $cdf, 5, 'Essai', ['taux' => 2800]), 'rôle', 'Vendeur : transfert refusé');
leve(fn() => Caisse::cloturer($usd, $aujourdhui, 0, 'Essai'), 'rôle', 'Vendeur : clôture refusée');
leve(fn() => Caisse::operation('retrait', $usd, 5, 'Essai'), 'rôle', 'Vendeur : retrait refusé');
connecter_comme('livreur');
leve(fn() => Depense::annuler($depense, 'Essai'), 'rôle', 'Livreur : annuler une dépense refusé');
leve(fn() => Remuneration::payer($rem2, 1, $usd), 'rôle', 'Livreur : payer une rémunération refusé');
connecter_comme('gerant');
verifier(peut('agents.voir') && !peut('agents.gerer'), 'Gérant : voit les agents, ne les gère pas');
leve(fn() => Agent::enregistrer(['nom' => 'Agent du gérant']), 'rôle', 'Gérant : créer un agent refusé');
leve(fn() => Agent::avancer($agent, 5, 'USD', $usd), 'rôle', 'Gérant : avance refusée');
leve(fn() => Remuneration::creer($agent, ['periode' => '2026-12', 'base' => '100']), 'rôle', 'Gérant : constater une rémunération refusé');
leve(fn() => Remuneration::payer($rem2, 1, $usd), 'rôle', 'Gérant : payer une rémunération refusé');
verifier(count(Agent::lister()) === 4, 'Gérant : la liste des agents lui reste ouverte');

section('Étanchéité avec une autre boutique');
connecter_comme('admin');
$solde_usd = Tresorerie::solde($usd);
$mouvements = nombre_mouvements();
connecter_autre_boutique();
$caisse_autre = caisse_test('USD', 100);
verifier(Agent::trouver($agent) === null && Agent::actifs() === [] && Agent::lister() === [], 'Une autre boutique ne voit aucun agent');
verifier(Remuneration::trouver($remuneration) === null, 'Ni les rémunérations');
verifier(Depense::trouver($depense) === null && Depense::compter() === 0 && Depense::totaux() === [], 'Ni les dépenses');
verifier(Caisse::journal($usd, $hier, $aujourdhui)['lignes'] === [] && Caisse::compterClotures() === 0, 'Ni le journal ni les clôtures de la caisse');
leve(fn() => Agent::avancer($agent, 5, 'USD', $caisse_autre), 'introuvable', 'Elle ne peut pas avancer d\'argent à un agent d\'une autre boutique');
leve(fn() => Remuneration::payer($rem2, 5, $caisse_autre), 'introuvable', 'Ni payer sa rémunération');
leve(fn() => Depense::payer($depense_usd, 1, $caisse_autre), 'introuvable', 'Ni régler sa dépense');
leve(fn() => Depense::annuler($depense, 'Essai'), 'introuvable', 'Ni l\'annuler');
leve(fn() => Depense::creer(['categorie_id' => $loyer, 'motif' => 'Essai', 'montant' => '5', 'devise' => 'USD']), 'catégorie', 'Ni utiliser ses catégories');
leve(fn() => Depense::payer(Depense::creer(['categorie_id' => (int) Depense::categories()[0]['id'], 'motif' => 'Dépense de l\'autre boutique', 'montant' => '5', 'devise' => 'USD']), 5, $usd),
     'caisse', 'Ni payer sa propre dépense depuis la caisse d\'une autre boutique');
leve(fn() => Caisse::transferer($caisse_autre, $usd, 5, 'Essai'), 'caisse', 'Ni transférer vers sa caisse');
leve(fn() => Caisse::cloturer($usd, $aujourdhui, 0, 'Essai'), 'caisse', 'Ni clôturer sa caisse');
leve(fn() => Caisse::operation('retrait', $usd, 5, 'Essai'), 'caisse', 'Ni en retirer de l\'argent');
connecter_comme('admin');
egal($solde_usd, Tresorerie::solde($usd), 'La caisse de la boutique d\'origine n\'a pas bougé');
egal($mouvements, nombre_mouvements(), 'Aucun mouvement écrit par l\'autre boutique');

// ---------------------------------------------------------------------------------------------------------------------
// Par HTTP, sur le site local et les comptes de la boutique de démonstration (base « dukani », pas la base jetable) :
// lecture seule, sauf deux envois que le serveur doit refuser avant toute écriture.
section('HTTP : pages et accès par rôle (boutique de démonstration)');
require_once __DIR__ . '/http.php';
$comptes = ClientHttp::comptesDemo();
$sonde = function_exists('curl_init') && $comptes ? (new ClientHttp())->get('connexion') : ['code' => 0];
if ($sonde['code'] !== 200) {
    verifier(false, 'Site local ou comptes de démonstration indisponibles : les vérifications HTTP n\'ont PAS été faites');
} else {
    $clients = [];
    foreach (['admin', 'gerant', 'vendeur', 'livreur'] as $role) {
        $clients[$role] = new ClientHttp();
        $clients[$role]->connecter(...$comptes[$role]);
    }
    /** Page ouverte sans erreur : code 200, un titre, aucun avertissement PHP. */
    $page_saine = function (string $role, string $page, array $params = []) use ($clients): array {
        $r = $clients[$role]->get($page, $params);
        $erreurs = ClientHttp::erreursPhp($r['corps']);
        verifier($r['code'] === 200 && str_contains($r['corps'], '<h1') && !$erreurs,
                 "$role : ?page=$page" . ($params ? '&' . http_build_query($params) : '') . ' → 200 sans erreur PHP'
                 . ($r['code'] !== 200 ? " (code {$r['code']})" : '') . ($erreurs ? ' (' . $erreurs[0] . ')' : ''));
        return $r;
    };
    $pages = ['caisse', 'caisse-journal', 'caisse-cloture', 'caisse-clotures', 'depenses', 'depense-nouvelle', 'depense-categories', 'agents'];
    foreach (['admin', 'gerant'] as $role) {
        $listes = [];
        foreach ($pages as $page) {
            $listes[$page] = $page_saine($role, $page)['corps'];
        }
        $page_saine($role, 'caisse-journal', ['periode' => 'annee', 'sens' => 'sortie', 'nature' => 'depense']);
        $page_saine($role, 'depenses', ['periode' => 'annee', 'statut' => 'payee']);
        // Fiches : la première de chaque liste, s'il y en a une dans la boutique de démonstration.
        if (preg_match('/page=depense&amp;id=(\d+)/', $listes['depenses'] . $clients[$role]->get('depenses', ['periode' => 'annee'])['corps'], $m)) {
            $page_saine($role, 'depense', ['id' => $m[1]]);
        }
        if (preg_match('/page=agent&amp;id=(\d+)/', $listes['agents'], $m)) {
            $fiche = $page_saine($role, 'agent', ['id' => $m[1]])['corps'];
            if (preg_match('/page=remuneration&amp;id=(\d+)/', $fiche, $n)) {
                $page_saine($role, 'remuneration', ['id' => $n[1]]);
            }
        }
        $r = $clients[$role]->get('caisse-journal', ['export' => 'csv']);
        verifier($r['code'] === 200 && str_starts_with($r['type'], 'text/csv'), "$role : export CSV du journal de caisse");
        $r = $clients[$role]->get('depenses', ['export' => 'csv', 'periode' => 'annee']);
        verifier($r['code'] === 200 && str_starts_with($r['type'], 'text/csv'), "$role : export CSV des dépenses");
    }
    $page_saine('admin', 'agent-nouveau');
    egal(404, $clients['admin']->get('depense', ['id' => 99999999])['code'], 'Dépense inconnue : 404');
    egal(404, $clients['admin']->get('agent', ['id' => 99999999])['code'], 'Agent inconnu : 404');
    egal(404, $clients['admin']->get('remuneration', ['id' => 99999999])['code'], 'Rémunération inconnue : 404');

    foreach (['vendeur', 'livreur'] as $role) {
        foreach (['caisse', 'caisse-journal', 'caisse-cloture', 'caisse-clotures', 'depenses', 'depense-nouvelle', 'depense-categories', 'agents', 'agent-nouveau'] as $page) {
            egal(403, $clients[$role]->get($page)['code'], "$role : ?page=$page → 403");
        }
    }
    verifier(str_contains($listes['agents'], '<h1') && !str_contains($listes['agents'], 'page=agent-nouveau'), 'Gérant : voit la liste des agents, sans le bouton « Nouvel agent »');
    egal(403, $clients['gerant']->get('agent-nouveau')['code'], 'Gérant : ?page=agent-nouveau → 403');
    egal(403, $clients['gerant']->get('agent-modifier', ['id' => 1])['code'], 'Gérant : ?page=agent-modifier → 403');
    // Envois refusés avant toute écriture (aucune donnée de la boutique de démonstration n'est modifiée).
    egal(403, $clients['gerant']->post('agent-action', ['action' => 'avance', 'agent_id' => 1, 'montant' => '1', 'jeton' => jeton()])['code'],
         'Gérant : envoyer une avance → 403');
    egal(403, $clients['gerant']->post('caisse-operation', ['type' => 'apport', 'caisse_id' => 1, 'montant' => '1', 'motif' => 'Essai', 'jeton' => jeton()])['code'],
         'Gérant : envoyer un apport du propriétaire → 403');
    egal(403, $clients['vendeur']->post('depense-action', ['action' => 'payer', 'id' => 1, 'montant' => '1', 'jeton' => jeton()])['code'],
         'Vendeur : envoyer un règlement de dépense → 403');
}

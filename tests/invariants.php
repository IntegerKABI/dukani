<?php
// Invariants globaux de Dukani : ce qui doit rester vrai dans TOUTE base, quelles que soient les opérations passées.
// Lecture seule (transaction READ ONLY, uniquement des SELECT) : peut être lancé sans risque sur la base réelle.
//
//   php tests/invariants.php            contrôle la base de la configuration (« dukani »)
//   php tests/invariants.php une_base   contrôle une autre base du même serveur
//
// Dans un test : require_once __DIR__ . '/invariants.php'; $r = invariants_globaux(bdd());
//   → [['nom' => …, 'controles' => n, 'violations' => ['…', …]], …]
//
// Les deux journaux (stock_mouvements, caisse_mouvements) sont la vérité ; les compteurs (variantes.stock_*, ventes.montant_*,
// appros.montant_paye…) n'en sont que des résumés : chaque invariant recalcule un résumé à partir du journal et compare.

/** Convertit comme convertir() (core/fonctions.php), sans dépendre de la session. */
function inv_convertir(float $montant, string $de, string $vers, float $taux): float {
    if ($de === $vers) {
        return round($montant, 2);
    }
    return $taux > 0 ? round($de === 'USD' ? $montant * $taux : $montant / $taux, 2) : NAN;
}

/**
 * Tolérance d'un règlement fait depuis une caisse de l'autre devise : le mouvement est arrondi au centime de la caisse,
 * si bien que reconverti dans la devise du document il peut s'écarter d'un demi-centime de dollar, soit (taux × 0,005) francs.
 */
function inv_tolerance(string $devise_document, string $devise_mouvement, float $taux): float {
    if ($devise_document === $devise_mouvement) {
        return 0.005;
    }
    return $devise_document === 'CDF' ? 0.005 * $taux + 0.01 : 0.011;
}

function invariants_globaux(PDO $pdo): array {
    $lire = function (string $sql, array $valeurs = []) use ($pdo): array {
        $st = $pdo->prepare($sql);
        $st->execute($valeurs);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    };
    $resultats = [];
    $noter = function (string $nom, int $controles, array $violations) use (&$resultats) {
        $resultats[] = ['nom' => $nom, 'controles' => $controles, 'violations' => $violations];
    };

    // ------------------------------------------------------------------ Stock
    $variantes = $lire('SELECT v.id, v.boutique_id, v.stock_physique, v.stock_reserve, COALESCE(SUM(m.quantite), 0) AS physique,
                               COALESCE(SUM(m.effet_reserve), 0) AS reserve
                        FROM variantes v LEFT JOIN stock_mouvements m ON m.variante_id = v.id GROUP BY v.id');
    $v1 = $v2 = [];
    foreach ($variantes as $v) {
        if ((int) $v['stock_physique'] !== (int) $v['physique'] || (int) $v['stock_reserve'] !== (int) $v['reserve']) {
            $v1[] = "variante {$v['id']} : compteurs {$v['stock_physique']} / {$v['stock_reserve']}, journal {$v['physique']} / {$v['reserve']}";
        }
        if ((int) $v['stock_reserve'] < 0 || (int) $v['stock_reserve'] > (int) $v['stock_physique']) {
            $v2[] = "variante {$v['id']} : physique {$v['stock_physique']}, réservé {$v['stock_reserve']}";
        }
    }
    $noter('Stock : pour chaque variante, physique = Σ quantités du journal et réservé = Σ effets de réservation', count($variantes), $v1);
    $noter('Stock : 0 ≤ réservé ≤ physique', count($variantes), $v2);

    $lignes = $lire('SELECT m.id, m.variante_id, m.quantite, m.effet_reserve, m.physique_apres, m.reserve_apres FROM stock_mouvements m ORDER BY m.variante_id, m.id');
    $v = [];
    $cumul = [];
    foreach ($lignes as $m) {
        $c = &$cumul[$m['variante_id']];
        $c = [($c[0] ?? 0) + (int) $m['quantite'], ($c[1] ?? 0) + (int) $m['effet_reserve']];
        if ($c[0] !== (int) $m['physique_apres'] || $c[1] !== (int) $m['reserve_apres'] || $c[0] < 0 || $c[1] < 0 || $c[1] > $c[0]) {
            $v[] = "mouvement {$m['id']} (variante {$m['variante_id']}) : après = {$m['physique_apres']} / {$m['reserve_apres']}, cumul = {$c[0]} / {$c[1]}";
        }
        unset($c);
    }
    $noter('Stock : chaque mouvement porte le bon stock « après », jamais négatif ni sous le réservé', count($lignes), $v);

    $v = [];
    foreach ($lire('SELECT v.id, v.stock_reserve, COALESCE(SUM(l.quantite_reservee), 0) AS lignes
                    FROM variantes v LEFT JOIN vente_lignes l ON l.variante_id = v.id GROUP BY v.id HAVING v.stock_reserve <> lignes') as $x) {
        $v[] = "variante {$x['id']} : réservé {$x['stock_reserve']}, lignes de vente réservées {$x['lignes']}";
    }
    $noter('Stock : réservé de chaque variante = Σ quantités réservées des lignes de vente', count($variantes), $v);

    $lignes = $lire("SELECT l.id, l.quantite, l.quantite_reservee, l.quantite_sortie, l.quantite_retournee, v.statut, v.sortie_le,
                            (SELECT COALESCE(SUM(-m.quantite), 0) FROM stock_mouvements m WHERE m.boutique_id = l.boutique_id AND m.cle = CONCAT('vente-ligne:', l.id, ':sortie')) AS sorties,
                            (SELECT COUNT(*) FROM stock_mouvements m WHERE m.boutique_id = l.boutique_id AND m.cle = CONCAT('vente-ligne:', l.id, ':sortie')) AS nb_sorties,
                            (SELECT COALESCE(SUM(rl.quantite_reintegree + rl.quantite_endommagee), 0) FROM retour_lignes rl JOIN retours r ON r.id = rl.retour_id
                              WHERE rl.vente_ligne_id = l.id AND r.statut = 'controle') AS retours
                     FROM vente_lignes l JOIN ventes v ON v.id = l.vente_id");
    $v = [];
    foreach ($lignes as $l) {
        if ((int) $l['sorties'] !== (int) $l['quantite_sortie'] || (int) $l['nb_sorties'] > 1 || (int) $l['quantite_sortie'] > (int) $l['quantite']
            || (int) $l['quantite_retournee'] !== (int) $l['retours'] || (int) $l['quantite_retournee'] > (int) $l['quantite_sortie']
            || ((int) $l['quantite_sortie'] > 0) !== ($l['sortie_le'] !== null) || ((int) $l['quantite_reservee'] > 0 && (int) $l['quantite_sortie'] > 0)) {
            $v[] = "ligne de vente {$l['id']} : quantité {$l['quantite']}, réservée {$l['quantite_reservee']}, sortie {$l['quantite_sortie']} (journal {$l['sorties']}, "
                 . "{$l['nb_sorties']} mouvement(s)), retournée {$l['quantite_retournee']} (retours contrôlés {$l['retours']})";
        }
    }
    $noter('Ventes : chaque ligne sort du stock une seule fois ; retournée = Σ retours contrôlés ≤ sortie ≤ vendue', count($lignes), $v);

    $v = [];
    $retours = $lire("SELECT rl.id, rl.quantite_declaree, rl.quantite_reintegree, rl.quantite_endommagee, r.statut,
                             (SELECT COALESCE(SUM(m.quantite), 0) FROM stock_mouvements m WHERE m.boutique_id = r.boutique_id AND m.cle = CONCAT('retour-ligne:', rl.id)) AS revenus
                      FROM retour_lignes rl JOIN retours r ON r.id = rl.retour_id");
    foreach ($retours as $r) {
        $controle = $r['statut'] === 'controle';
        if ((int) $r['revenus'] !== (int) $r['quantite_reintegree']
            || ($controle && (int) $r['quantite_reintegree'] + (int) $r['quantite_endommagee'] !== (int) $r['quantite_declaree'])
            || (!$controle && (int) $r['quantite_reintegree'] + (int) $r['quantite_endommagee'] !== 0)) {
            $v[] = "ligne de retour {$r['id']} ({$r['statut']}) : déclarée {$r['quantite_declaree']}, réintégrée {$r['quantite_reintegree']}, "
                 . "endommagée {$r['quantite_endommagee']}, revenue au stock {$r['revenus']}";
        }
    }
    $noter('Retours : seul le « bon état » contrôlé revient au stock (une fois) ; bon état + endommagé = déclaré', count($retours), $v);

    // ------------------------------------------------------------------ Caisse
    $mouvements = $lire('SELECT m.id, m.caisse_id, m.sens, m.montant, m.devise, c.devise AS devise_caisse, c.nom, m.date_operation
                         FROM caisse_mouvements m JOIN caisses c ON c.id = m.caisse_id ORDER BY m.caisse_id, m.date_operation, m.id');
    $v = $v_devise = [];
    $soldes = [];
    $signale = [];
    foreach ($mouvements as $m) {
        $soldes[$m['caisse_id']] = round(($soldes[$m['caisse_id']] ?? 0) + ($m['sens'] === 'entree' ? 1 : -1) * (float) $m['montant'], 2);
        if ($soldes[$m['caisse_id']] < -0.004 && empty($signale[$m['caisse_id']])) {
            $signale[$m['caisse_id']] = true;   // le premier passage sous zéro suffit à décrire le défaut
            $v[] = "caisse {$m['caisse_id']} « {$m['nom']} » : solde {$soldes[$m['caisse_id']]} {$m['devise']} après le mouvement {$m['id']} du {$m['date_operation']}";
        }
        if ($m['devise'] !== $m['devise_caisse'] || (float) $m['montant'] <= 0) {
            $v_devise[] = "mouvement {$m['id']} : {$m['montant']} {$m['devise']} dans une caisse en {$m['devise_caisse']}";
        }
    }
    $noter('Caisse : aucun solde négatif à aucun moment (mouvements dans l\'ordre de leur date)', count($mouvements), $v);
    $noter('Caisse : chaque mouvement est positif et dans la devise de sa caisse', count($mouvements), $v_devise);

    $v = [];
    $clotures = $lire("SELECT cl.id, cl.caisse_id, cl.date_cloture, cl.solde_theorique, cl.montant_compte, cl.ecart,
                              (SELECT COALESCE(SUM(CASE WHEN m.sens = 'entree' THEN m.montant ELSE -m.montant END), 0) FROM caisse_mouvements m
                                WHERE m.caisse_id = cl.caisse_id AND m.date_operation < cl.date_cloture + INTERVAL 1 DAY) AS solde
                       FROM caisse_clotures cl");
    foreach ($clotures as $c) {
        if (abs((float) $c['solde'] - (float) $c['montant_compte']) > 0.005 || abs((float) $c['montant_compte'] - (float) $c['solde_theorique'] - (float) $c['ecart']) > 0.005) {
            $v[] = "clôture {$c['id']} (caisse {$c['caisse_id']}, {$c['date_cloture']}) : compté {$c['montant_compte']}, théorique {$c['solde_theorique']}, "
                 . "écart {$c['ecart']}, solde du journal à cette date {$c['solde']}";
        }
    }
    $noter('Caisse : à chaque clôture, solde du journal à la date clôturée = montant compté (rien n\'a été écrit après coup)', count($clotures), $v);

    // ------------------------------------------------------------------ Ventes et paiements
    $ventes = $lire("SELECT v.id, v.numero, v.statut, v.statut_paiement, v.statut_livraison, v.sous_total, v.remise, v.frais_livraison, v.total, v.total_retours,
                            v.montant_encaisse, v.montant_rembourse,
                            (SELECT COALESCE(SUM(l.quantite_sortie), 0) FROM vente_lignes l WHERE l.vente_id = v.id) AS sorti,
                            (SELECT COALESCE(SUM(l.quantite_sortie - l.quantite_retournee), 0) FROM vente_lignes l WHERE l.vente_id = v.id) AS non_revenu,
                            (SELECT COALESCE(SUM(p.montant_vente), 0) FROM paiements p WHERE p.vente_id = v.id AND p.sens = 'encaissement') AS encaisse,
                            (SELECT COALESCE(SUM(p.montant_vente), 0) FROM paiements p WHERE p.vente_id = v.id AND p.sens = 'remboursement') AS rembourse,
                            (SELECT COALESCE(SUM(l.quantite * l.prix_unitaire), 0) FROM vente_lignes l WHERE l.vente_id = v.id) AS lignes
                     FROM ventes v");
    $v = $v_total = $v_statut = [];
    foreach ($ventes as $x) {
        if (abs((float) $x['montant_encaisse'] - (float) $x['encaisse']) > 0.005 || abs((float) $x['montant_rembourse'] - (float) $x['rembourse']) > 0.005) {
            $v[] = "vente {$x['numero']} : encaissé {$x['montant_encaisse']} (paiements {$x['encaisse']}), remboursé {$x['montant_rembourse']} (paiements {$x['rembourse']})";
        }
        // Les retours ne dépassent la valeur des marchandises que des frais de livraison annulés, et seulement quand la
        // livraison n'a jamais abouti (échec, retour) et que tout ce qui était sorti est revenu (Retour::controler).
        $exces = (float) $x['total_retours'] - ((float) $x['sous_total'] - (float) $x['remise']);
        $frais_annules = in_array($x['statut_livraison'], ['echec', 'retour'], true) && (int) $x['sorti'] > 0 && (int) $x['non_revenu'] === 0
                      && abs($exces - (float) $x['frais_livraison']) <= 0.005;
        if (abs((float) $x['sous_total'] - (float) $x['lignes']) > 0.005
            || abs((float) $x['total'] - ((float) $x['sous_total'] - (float) $x['remise'] + (float) $x['frais_livraison'])) > 0.005
            || ($exces > 0.005 && !$frais_annules)) {
            $v_total[] = "vente {$x['numero']} : sous-total {$x['sous_total']} (lignes {$x['lignes']}), remise {$x['remise']}, frais {$x['frais_livraison']}, total {$x['total']}, retours {$x['total_retours']}";
        }
        // Même règle que Vente::recalculer().
        $net = round((float) $x['montant_encaisse'] - (float) $x['montant_rembourse'], 2);
        $du = round((float) $x['total'] - (float) $x['total_retours'], 2);
        $attendu = (float) $x['montant_rembourse'] > 0.004 ? ($net < 0.005 ? 'rembourse' : 'rembourse_partiel')
                 : ($net < 0.005 ? 'non_paye' : ($net < $du - 0.004 ? 'partiel' : 'paye'));
        $reste = $x['statut'] === 'annulee' ? -$net : round($du - $net, 2);
        if ($attendu !== $x['statut_paiement'] || ($x['statut'] === 'cloturee' && abs($reste) > 0.005)) {
            $v_statut[] = "vente {$x['numero']} ({$x['statut']}) : statut de paiement « {$x['statut_paiement']} », attendu « $attendu » ; reste $reste";
        }
    }
    $noter('Ventes : montant encaissé = Σ encaissements, montant remboursé = Σ remboursements (devise de la vente)', count($ventes), $v);
    $noter('Ventes : sous-total = Σ lignes, total = sous-total − remise + frais, retours ≤ marchandises (+ frais de livraison si la livraison n\'a jamais abouti et que tout est revenu)', count($ventes), $v_total);
    $noter('Ventes : statut de paiement conforme aux montants ; une vente clôturée est soldée', count($ventes), $v_statut);

    $paiements = $lire("SELECT p.id, p.sens, p.montant, p.devise, p.recu_par, p.caisse_id, p.livreur_id, p.date_paiement,
                               COUNT(m.id) AS mouvements, COALESCE(SUM(m.cle = CONCAT('paiement:', p.id)), 0) AS avec_cle, MIN(m.caisse_id) AS m_caisse, MIN(m.sens) AS m_sens, COALESCE(SUM(m.montant), 0) AS m_montant,
                               MIN(m.devise) AS m_devise, MIN(m.date_operation) AS m_date
                        FROM paiements p LEFT JOIN caisse_mouvements m ON m.boutique_id = p.boutique_id AND m.origine = 'paiement' AND m.origine_id = p.id
                        GROUP BY p.id");
    $v = [];
    foreach ($paiements as $p) {
        if ($p['recu_par'] === 'livreur') {
            $ok = (int) $p['mouvements'] === 0 && $p['caisse_id'] === null && $p['livreur_id'] !== null && $p['sens'] === 'encaissement';
        } else {
            $ok = (int) $p['mouvements'] === 1 && (int) $p['avec_cle'] === 1 && (int) $p['m_caisse'] === (int) $p['caisse_id'] && abs((float) $p['m_montant'] - (float) $p['montant']) < 0.005
               && $p['m_devise'] === $p['devise'] && $p['m_sens'] === ($p['sens'] === 'encaissement' ? 'entree' : 'sortie') && $p['m_date'] === $p['date_paiement'];
        }
        if (!$ok) {
            $v[] = "paiement {$p['id']} ({$p['sens']}, reçu par {$p['recu_par']}, {$p['montant']} {$p['devise']} le {$p['date_paiement']}) : "
                 . "{$p['mouvements']} mouvement(s) de caisse" . ((int) $p['mouvements'] ? " ({$p['m_sens']} {$p['m_montant']} {$p['m_devise']} le {$p['m_date']})" : '');
        }
    }
    $noter('Paiements : reçu en caisse → exactement UN mouvement « paiement:<id> » (même caisse, montant, date) ; reçu par un livreur → aucun', count($paiements), $v);

    $v = [];
    foreach ($lire("SELECT m.id, m.cle FROM caisse_mouvements m WHERE m.origine = 'paiement'
                      AND NOT EXISTS (SELECT 1 FROM paiements p WHERE p.id = m.origine_id AND p.boutique_id = m.boutique_id)") as $m) {
        $v[] = "mouvement {$m['id']} ({$m['cle']}) sans paiement";
    }
    $noter('Paiements : aucun mouvement de caisse « paiement » orphelin', count($paiements), $v);

    // ------------------------------------------------------------------ Livreurs et reversements
    $reversements = $lire("SELECT r.id, r.montant, r.devise, r.caisse_id, COUNT(m.id) AS mouvements, COALESCE(SUM(m.montant), 0) AS m_montant, MIN(m.caisse_id) AS m_caisse
                           FROM reversements r LEFT JOIN caisse_mouvements m ON m.boutique_id = r.boutique_id AND m.cle = CONCAT('reversement:', r.id)
                           GROUP BY r.id");
    $v = [];
    foreach ($reversements as $r) {
        if ((int) $r['mouvements'] !== 1 || abs((float) $r['m_montant'] - (float) $r['montant']) > 0.005 || (int) $r['m_caisse'] !== (int) $r['caisse_id']) {
            $v[] = "reversement {$r['id']} ({$r['montant']} {$r['devise']}) : {$r['mouvements']} mouvement(s), {$r['m_montant']}";
        }
    }
    $noter('Reversements : chacun a exactement UN mouvement de caisse « reversement:<id> » du même montant', count($reversements), $v);

    $v = [];
    $restes = $lire("SELECT x.boutique_id, x.livreur_id, x.devise, SUM(x.recu) AS recu, SUM(x.reverse) AS reverse FROM (
                         SELECT boutique_id, livreur_id, devise, montant AS recu, 0 AS reverse FROM paiements WHERE recu_par = 'livreur' AND sens = 'encaissement'
                         UNION ALL SELECT boutique_id, livreur_id, devise, 0, montant FROM reversements) x
                     GROUP BY x.boutique_id, x.livreur_id, x.devise");
    foreach ($restes as $r) {
        if ((float) $r['reverse'] > (float) $r['recu'] + 0.005) {
            $v[] = "livreur {$r['livreur_id']} : reçu {$r['recu']} {$r['devise']}, reversé {$r['reverse']}";
        }
    }
    $noter('Livreurs : jamais plus de reversé que de reçu (reste à reverser ≥ 0), par devise', count($restes), $v);

    // ------------------------------------------------------------------ Approvisionnements
    $appros = $lire('SELECT a.id, a.numero, a.devise, a.statut, a.total_articles, a.total_frais, a.total_refuse, a.montant_paye,
                            (SELECT COALESCE(SUM(l.quantite_refusee * l.prix_unitaire), 0) FROM appro_lignes l WHERE l.appro_id = a.id) AS refuse
                     FROM appros a');
    $reglements = [];
    foreach ($lire("SELECT origine, origine_id, sens, montant, devise, taux FROM caisse_mouvements WHERE origine IN ('appro', 'depense', 'remuneration')") as $m) {
        $reglements[$m['origine']][$m['origine_id']][] = $m;
    }
    /** Somme des règlements d'un document dans SA devise, et tolérance d'arrondi cumulée. */
    $regle = function (string $origine, array $doc) use ($reglements): array {
        $total = 0.0;
        $tolerance = 0.005;
        foreach ($reglements[$origine][$doc['id']] ?? [] as $m) {
            $total += ($m['sens'] === 'sortie' ? 1 : -1) * inv_convertir((float) $m['montant'], $m['devise'], $doc['devise'], (float) $m['taux']);
            $tolerance += inv_tolerance($doc['devise'], $m['devise'], (float) $m['taux']);
        }
        return [round($total, 2), $tolerance];
    };
    $v = [];
    foreach ($appros as $a) {
        [$paye, $tolerance] = $regle('appro', $a);
        $total = round((float) $a['total_articles'] + (float) $a['total_frais'], 2);
        if (abs($paye - (float) $a['montant_paye']) > $tolerance || (float) $a['montant_paye'] > $total + 0.005
            || (in_array($a['statut'], ['brouillon', 'annule'], true) && (float) $a['montant_paye'] > 0.004)) {
            $v[] = "achat {$a['numero']} ({$a['statut']}) : payé {$a['montant_paye']} {$a['devise']}, règlements en caisse $paye, total $total";
        }
    }
    $noter('Achats : montant payé = Σ règlements en caisse (convertis au taux du règlement) ≤ total', count($appros), $v);

    // Ce qui est refusé au contrôle n'est pas dû : reste dû = articles − refusé + frais − payé (négatif : avoir chez le fournisseur).
    $v = [];
    foreach ($appros as $a) {
        if (abs((float) $a['total_refuse'] - round((float) $a['refuse'], 2)) > 0.005 || (float) $a['total_refuse'] > (float) $a['total_articles'] + 0.005) {
            $v[] = "achat {$a['numero']} ({$a['statut']}) : refusé au contrôle {$a['total_refuse']} {$a['devise']}, lignes {$a['refuse']}, articles {$a['total_articles']}";
        }
    }
    $noter('Achats : valeur refusée au contrôle = Σ quantités refusées × prix unitaire ≤ total des articles', count($appros), $v);

    $v = [];
    $lignes = $lire("SELECT l.id, l.appro_id, l.quantite, l.quantite_recue, l.quantite_refusee,
                            (SELECT COALESCE(SUM(rl.quantite_acceptee), 0) FROM reception_lignes rl WHERE rl.appro_ligne_id = l.id) AS acceptee,
                            (SELECT COALESCE(SUM(rl.quantite_refusee), 0) FROM reception_lignes rl WHERE rl.appro_ligne_id = l.id) AS refusee,
                            (SELECT COALESCE(SUM(m.quantite), 0) FROM reception_lignes rl JOIN stock_mouvements m ON m.boutique_id = l.boutique_id
                                    AND m.cle = CONCAT('reception-ligne:', rl.id) WHERE rl.appro_ligne_id = l.id) AS entree
                     FROM appro_lignes l");
    foreach ($lignes as $l) {
        if ((int) $l['quantite_recue'] !== (int) $l['acceptee'] || (int) $l['quantite_refusee'] !== (int) $l['refusee'] || (int) $l['entree'] !== (int) $l['acceptee']
            || (int) $l['quantite_recue'] + (int) $l['quantite_refusee'] > (int) $l['quantite']) {
            $v[] = "ligne d'achat {$l['id']} (achat {$l['appro_id']}) : achetée {$l['quantite']}, reçue {$l['quantite_recue']} (réceptions {$l['acceptee']}, "
                 . "entrée en stock {$l['entree']}), refusée {$l['quantite_refusee']} (réceptions {$l['refusee']})";
        }
    }
    $noter('Achats : quantité reçue = Σ réceptions acceptées = entrées en stock ; reçue + refusée ≤ achetée', count($lignes), $v);

    $v = [];
    $etats = $lire("SELECT a.id, a.numero, a.statut, COALESCE(SUM(l.quantite), 0) AS achete, COALESCE(SUM(l.quantite_recue + l.quantite_refusee), 0) AS traite,
                           (SELECT COUNT(*) FROM receptions r WHERE r.appro_id = a.id) AS receptions
                    FROM appros a LEFT JOIN appro_lignes l ON l.appro_id = a.id GROUP BY a.id");
    foreach ($etats as $a) {
        $attendu = (int) $a['receptions'] === 0 ? null : ((int) $a['traite'] >= (int) $a['achete'] ? 'recu_total' : 'recu_partiel');
        if (($attendu !== null && $a['statut'] !== $attendu) || ($attendu === null && in_array($a['statut'], ['recu_partiel', 'recu_total'], true))) {
            $v[] = "achat {$a['numero']} : statut « {$a['statut']} », {$a['traite']} traitée(s) sur {$a['achete']}, {$a['receptions']} réception(s)";
        }
    }
    $noter('Achats : le statut de réception correspond aux quantités traitées', count($etats), $v);

    // ------------------------------------------------------------------ Agents, rémunérations, dépenses
    $v = [];
    $remunerations = $lire('SELECT r.id, r.devise, r.total_du, r.avances_deduites, r.montant_paye, r.statut, r.base, r.primes, r.commissions, r.retenues,
                                   (SELECT COALESCE(SUM(a.montant), 0) FROM agent_avances a WHERE a.remuneration_id = r.id) AS avances,
                                   (SELECT COUNT(*) FROM agent_avances a WHERE a.remuneration_id = r.id AND (a.devise <> r.devise OR a.agent_id <> r.agent_id)) AS etrangeres
                            FROM remunerations r');
    foreach ($remunerations as $r) {
        [$paye, $tolerance] = $regle('remuneration', $r);
        $reste = round((float) $r['total_du'] - (float) $r['avances_deduites'] - (float) $r['montant_paye'], 2);
        $statut = $reste <= 0.004 ? 'payee' : (((float) $r['avances_deduites'] + (float) $r['montant_paye']) > 0.004 ? 'partiel' : 'a_payer');
        if (abs((float) $r['avances_deduites'] - (float) $r['avances']) > 0.005 || (int) $r['etrangeres'] > 0 || abs($paye - (float) $r['montant_paye']) > $tolerance
            || $reste < -0.005 || $statut !== $r['statut']
            || abs((float) $r['total_du'] - ((float) $r['base'] + (float) $r['primes'] + (float) $r['commissions'] - (float) $r['retenues'])) > 0.005) {
            $v[] = "rémunération {$r['id']} ({$r['statut']}) : dû {$r['total_du']}, avances déduites {$r['avances_deduites']} (imputées {$r['avances']}), "
                 . "payé {$r['montant_paye']} (règlements $paye), reste $reste";
        }
    }
    $noter('Rémunérations : avances déduites = Σ avances imputées ; payé = Σ règlements ; reste ≥ 0 ; statut conforme', count($remunerations), $v);

    $v = [];
    $avances = $lire("SELECT a.id, a.agent_id, a.date_avance FROM agent_avances a");
    $decaisse = $lire("SELECT g.id AS agent_id, av.devise,
                              (SELECT COALESCE(SUM(a.montant), 0) FROM agent_avances a WHERE a.agent_id = g.id AND a.devise = av.devise) AS avances
                       FROM agents g JOIN (SELECT DISTINCT agent_id, devise FROM agent_avances) av ON av.agent_id = g.id");
    foreach ($decaisse as $d) {
        // Une avance scindée (part imputée + reliquat) ne garde qu'UN décaissement : la comparaison se fait par agent et par devise.
        $sorti = 0.0;
        foreach ($lire("SELECT m.montant, m.devise, m.taux FROM caisse_mouvements m JOIN agent_avances a ON a.id = m.origine_id AND a.boutique_id = m.boutique_id
                        WHERE m.origine = 'avance' AND m.sens = 'sortie' AND a.agent_id = ? AND a.devise = ?", [$d['agent_id'], $d['devise']]) as $m) {
            $sorti += inv_convertir((float) $m['montant'], $m['devise'], $d['devise'], (float) $m['taux']);
        }
        if (abs($sorti - (float) $d['avances']) > 0.05) {
            $v[] = "agent {$d['agent_id']} : avances {$d['avances']} {$d['devise']}, décaissé " . round($sorti, 2);
        }
    }
    foreach ($lire("SELECT cle, COUNT(*) AS n FROM caisse_mouvements WHERE origine = 'avance' GROUP BY boutique_id, cle HAVING n > 1") as $x) {
        $v[] = "avance {$x['cle']} : {$x['n']} décaissements";
    }
    $noter('Avances : Σ avances d\'un agent = Σ décaissements « avance:<id> », un seul par avance', count($avances), $v);

    $v = [];
    $depenses = $lire('SELECT id, devise, montant, montant_paye, statut FROM depenses');
    foreach ($depenses as $d) {
        [$paye, $tolerance] = $regle('depense', $d);
        $reste = round((float) $d['montant'] - (float) $d['montant_paye'], 2);
        $statut = $d['statut'] === 'annulee' ? 'annulee' : ($reste <= 0.004 ? 'payee' : ((float) $d['montant_paye'] > 0.004 ? 'partiel' : 'a_payer'));
        if (abs($paye - (float) $d['montant_paye']) > $tolerance || $reste < -0.005 || $statut !== $d['statut'] || ($d['statut'] === 'annulee' && (float) $d['montant_paye'] > 0.004)) {
            $v[] = "dépense {$d['id']} ({$d['statut']}) : montant {$d['montant']} {$d['devise']}, payé {$d['montant_paye']}, règlements en caisse $paye";
        }
    }
    $noter('Dépenses : montant payé = Σ règlements en caisse ≤ montant ; statut conforme', count($depenses), $v);

    $v = [];
    foreach (['appro' => 'appros', 'depense' => 'depenses', 'remuneration' => 'remunerations', 'avance' => 'agent_avances', 'reversement' => 'reversements'] as $origine => $table) {
        foreach ($lire("SELECT m.id, m.origine_id FROM caisse_mouvements m WHERE m.origine = ?
                          AND NOT EXISTS (SELECT 1 FROM $table t WHERE t.id = m.origine_id AND t.boutique_id = m.boutique_id)", [$origine]) as $m) {
            $v[] = "mouvement {$m['id']} : origine $origine n° {$m['origine_id']} introuvable dans la même boutique";
        }
    }
    $noter('Caisse : chaque décaissement de charge reste lié à son document d\'origine, dans la même boutique', count($mouvements), $v);

    // ------------------------------------------------------------------ Étanchéité : boutique_id valide partout
    $base = $pdo->query('SELECT DATABASE()')->fetchColumn();
    $v = [];
    $tables = $lire("SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'boutique_id' ORDER BY TABLE_NAME", [$base]);
    $total = 0;
    foreach ($tables as ['t' => $table]) {
        // Exceptions prévues par le schéma : l'administrateur de la plateforme n'a pas de boutique ; le journal note aussi les actes
        // hors boutique ; une visite du site public n'a pas de boutique.
        $exception = match ($table) { 'utilisateurs' => 'AND NOT (x.boutique_id IS NULL AND x.plateforme = 1)', 'journal', 'visites' => 'AND x.boutique_id IS NOT NULL', default => '' };
        $total += (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $n = (int) $pdo->query("SELECT COUNT(*) FROM `$table` x LEFT JOIN boutiques b ON b.id = x.boutique_id WHERE b.id IS NULL $exception")->fetchColumn();
        if ($n > 0) {
            $v[] = "$table : $n ligne(s) sans boutique valide";
        }
    }
    $noter('Étanchéité : aucune ligne d\'une table métier sans boutique_id valide (' . count($tables) . ' tables)', $total, $v);

    $v = [];
    $liens = [
        ['variantes', 'article_id', 'articles'], ['articles', 'categorie_id', 'categories'], ['appros', 'fournisseur_id', 'fournisseurs'],
        ['appros', 'acheteur_id', 'agents'], ['appro_lignes', 'appro_id', 'appros'], ['appro_lignes', 'variante_id', 'variantes'],
        ['appro_frais', 'appro_id', 'appros'], ['receptions', 'appro_id', 'appros'], ['stock_mouvements', 'variante_id', 'variantes'],
        ['ventes', 'client_id', 'clients'], ['ventes', 'vendeur_id', 'utilisateurs'], ['vente_lignes', 'vente_id', 'ventes'],
        ['vente_lignes', 'variante_id', 'variantes'], ['paiements', 'vente_id', 'ventes'], ['paiements', 'caisse_id', 'caisses'],
        ['paiements', 'livreur_id', 'utilisateurs'], ['paiements', 'livraison_id', 'livraisons'], ['retours', 'vente_id', 'ventes'],
        ['livraisons', 'vente_id', 'ventes'], ['livraisons', 'livreur_id', 'utilisateurs'], ['reversements', 'livreur_id', 'utilisateurs'],
        ['reversements', 'caisse_id', 'caisses'], ['caisse_mouvements', 'caisse_id', 'caisses'], ['caisse_clotures', 'caisse_id', 'caisses'],
        ['depenses', 'categorie_id', 'depense_categories'], ['remunerations', 'agent_id', 'agents'], ['agent_avances', 'agent_id', 'agents'],
        ['agent_avances', 'remuneration_id', 'remunerations'], ['agents', 'utilisateur_id', 'utilisateurs'],
    ];
    foreach ($liens as [$table, $colonne, $parent]) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM `$table` x JOIN `$parent` p ON p.id = x.`$colonne` WHERE p.boutique_id <> x.boutique_id OR p.boutique_id IS NULL")->fetchColumn();
        if ($n > 0) {
            $v[] = "$table.$colonne : $n ligne(s) rattachée(s) à un(e) $parent d'une autre boutique";
        }
    }
    // Tables filles sans boutique_id : rattachées par leurs deux parents, qui doivent être de la même boutique.
    foreach ([
        ['reception_lignes', 'reception_id', 'receptions', 'appro_ligne_id', 'appro_lignes'], ['retour_lignes', 'retour_id', 'retours', 'vente_ligne_id', 'vente_lignes'],
        ['inventaire_lignes', 'inventaire_id', 'inventaires', 'variante_id', 'variantes'],
    ] as [$table, $c1, $p1, $c2, $p2]) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM `$table` x JOIN `$p1` a ON a.id = x.`$c1` JOIN `$p2` b ON b.id = x.`$c2` WHERE a.boutique_id <> b.boutique_id")->fetchColumn();
        if ($n > 0) {
            $v[] = "$table : $n ligne(s) à cheval sur deux boutiques";
        }
    }
    $noter('Étanchéité : aucune ligne rattachée à un objet d\'une autre boutique (' . (count($liens) + 3) . ' liens)', count($liens) + 3, $v);

    // ------------------------------------------------------------------ Idempotence : aucune clé en double
    $v = [];
    $n = 0;
    foreach ([['stock_mouvements', 'boutique_id, cle', 'cle IS NOT NULL'], ['caisse_mouvements', 'boutique_id, cle', 'cle IS NOT NULL'],
              ['paiements', 'jeton', 'jeton IS NOT NULL'], ['jetons_operation', 'jeton', '1 = 1'], ['ventes', 'boutique_id, numero', '1 = 1'],
              ['appros', 'boutique_id, numero', '1 = 1'], ['inventaires', 'boutique_id, numero', '1 = 1']] as [$table, $cle, $condition]) {
        $n += (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE $condition")->fetchColumn();
        foreach ($lire("SELECT CONCAT_WS(' / ', $cle) AS cle, COUNT(*) AS n FROM `$table` WHERE $condition GROUP BY $cle HAVING COUNT(*) > 1") as $x) {
            $v[] = "$table : « {$x['cle']} » présent {$x['n']} fois";
        }
    }
    $noter('Idempotence : aucune clé, aucun jeton ni aucun numéro de pièce en double', $n, $v);

    return $resultats;
}

/** Affiche le compte rendu et renvoie le nombre d'invariants violés. */
function afficher_invariants(array $resultats): int {
    $echecs = 0;
    foreach ($resultats as $r) {
        if (!$r['violations']) {
            echo '    ok    ' . $r['nom'] . ' (' . $r['controles'] . " contrôlé(s))\n";
            continue;
        }
        $echecs++;
        echo '    ÉCHEC ' . $r['nom'] . ' — ' . count($r['violations']) . " violation(s)\n";
        foreach (array_slice($r['violations'], 0, 15) as $violation) {
            echo "            · $violation\n";
        }
        if (count($r['violations']) > 15) {
            echo '            · … et ' . (count($r['violations']) - 15) . " autre(s)\n";
        }
    }
    return $echecs;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    require dirname(__DIR__) . '/core/fonctions.php';
    $db = config('db');
    $base = isset($argv[1]) ? preg_replace('/[^A-Za-z0-9_]/', '', $argv[1]) : $db['nom'];
    try {
        $pdo = new PDO("mysql:host={$db['hote']};dbname=$base;charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        fwrite(STDERR, "Connexion à la base « $base » impossible : " . $e->getMessage() . "\n");
        exit(2);
    }
    // Lecture seule garantie par le serveur : toute écriture lèverait une erreur.
    $pdo->exec('START TRANSACTION READ ONLY');
    echo "\n=== Invariants globaux — base « $base » (lecture seule) ===\n\n";
    $resultats = invariants_globaux($pdo);
    $echecs = afficher_invariants($resultats);
    $pdo->exec('ROLLBACK');
    $boutiques = (int) $pdo->query('SELECT COUNT(*) FROM boutiques')->fetchColumn();
    echo "\n  " . count($resultats) . ' invariant(s) contrôlé(s) sur ' . $boutiques . ' boutique(s) : '
       . ($echecs ? "$echecs VIOLÉ(S)." : 'tous respectés.') . "\n";
    exit($echecs ? 1 : 0);
}

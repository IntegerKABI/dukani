<?php
// Tableau de bord et rapports : chaque indicateur est recalculé À LA MAIN ci-dessous (commentaires) puis comparé.
// Le jeu de données est inséré directement en SQL (ce module ne dépend pas des modèles des autres), sauf les
// mouvements de caisse (Tresorerie::mouvement, seul à écrire dans caisse_mouvements) et le stock (Stock, idem).
//
// Boutique d'essai : devise principale USD, taux 2 800 au moment des opérations. Le taux du jour passe ENSUITE à 3 000 :
// si un rapport convertissait au taux du jour, ses totaux seraient faux et les vérifications échoueraient.

require_once __DIR__ . '/http.php';

/** Insère une ligne et renvoie son identifiant. $boutique = false pour les tables sans colonne boutique_id. */
function rap_inserer(string $table, array $valeurs, bool $boutique = true): int {
    if ($boutique) {
        $valeurs = ['boutique_id' => boutique_id()] + $valeurs;
    }
    bdd()->prepare("INSERT INTO $table (" . implode(', ', array_keys($valeurs)) . ') VALUES (' . implode(', ', array_fill(0, count($valeurs), '?')) . ')')
         ->execute(array_values($valeurs));
    return (int) bdd()->lastInsertId();
}

/** Date d'il y a $n jours ; avec une heure : date et heure. */
function rap_jour(int $n, ?string $heure = null): string {
    return date('Y-m-d', strtotime("-$n days")) . ($heure !== null ? ' ' . $heure : '');
}

/** Affiche une page dans ce processus (base jetable) comme le ferait index.php, et renvoie son HTML. */
function rap_page(callable $action, array $get): string {
    $_GET = $get;
    ob_start();
    try {
        $action();
    } finally {
        $html = (string) ob_get_clean();
    }
    $_GET = [];
    return $html;
}

/** Texte d'un PDF produit par core/Pdf.php (flux décompressé), pour y retrouver les chiffres. */
function rap_texte_pdf(string $pdf): string {
    if (!preg_match('/stream\n(.*?)\nendstream/s', $pdf, $m)) {
        return '';
    }
    $flux = @gzuncompress($m[1]);
    return mb_convert_encoding($flux === false ? $m[1] : $flux, 'UTF-8', 'Windows-1252');
}

$admin = connecter_comme('admin');
$livreur = (int) $GLOBALS['comptes_test']['livreur']['id'];
$du = rap_jour(10);                 // période des rapports : les 10 derniers jours
$au = rap_jour(0);

// ====================================================================== Jeu de données
section('Jeu de données (insertions directes)');

// ---- Stock. variante_test() pose un seuil d'alerte de 2 sur chaque variante.
$chemise = variante_test('Chemise', 20, 20, 10);       // 20 pièces à 10 $ : rien à signaler
$robe = variante_test('Robe', 10, 20, 6);              // 10 pièces à 6 $
$pantalon = variante_test('Pantalon', 2, 30, 10);      // disponible 2 ≤ seuil 2 : FAIBLE
$veste = variante_test('Veste', 0, 40, 10);            // disponible 0 : FAIBLE et RUPTURE
$costume = variante_test('Costume', 10, 100, 60);      // 10 pièces à 60 $
$jupe = variante_test('Jupe', 5, 15, 10);              // physique 5, réservé 3 → disponible 2 : FAIBLE (le disponible compte, pas le physique)
Stock::reserver($jupe, 3, ['cle' => 'test-rapports:jupe']);
$ancien = variante_test('Ancien modèle', 1, 10, 10);   // disponible 1 ≤ 2 mais ARCHIVÉE : pas dans les alertes, mais 1 pièce reste en stock
bdd()->prepare('UPDATE variantes SET archive = 1 WHERE id = ?')->execute([$ancien]);
$echarpe = variante_test('Écharpe', 0, 8, 4);          // sans seuil d'alerte, rien de disponible : RUPTURE sans être « faible »
bdd()->prepare('UPDATE variantes SET seuil_alerte = 0 WHERE id = ?')->execute([$echarpe]);

// ---- Tiers
$cliente = rap_inserer('clients', ['nom' => 'Aline Bahati', 'telephone' => '243970000001']);
$fournisseur = rap_inserer('fournisseurs', ['nom' => 'Grossiste Kivu']);
$agent = rap_inserer('agents', ['nom' => 'Patrick Mugisho', 'fonction' => 'Vendeur', 'remuneration_convenue' => 100, 'devise' => 'USD']);
$caisse_usd = caisse_test('USD');
$mobile_cdf = (int) valeur_sql("SELECT id FROM caisses WHERE boutique_id = ? AND devise = 'CDF' AND type = 'mobile_money'", [boutique_id()]);
$loyer = (int) valeur_sql("SELECT id FROM depense_categories WHERE boutique_id = ? AND nom = 'Loyer'", [boutique_id()]);

// ---- Ventes
// V1 (USD, il y a 5 jours, livrée) : 5 chemises à 20 = 100, remise 10, livraison 5 → total 95.
//     1 chemise retournée : 20 × (100 − 10) / 100 = 18 de retours. Vendu net = 95 − 18 = 77.
//     Ce retour a été contrôlé : la chemise est ENDOMMAGÉE, elle ne revient pas en stock (son coût de 10 $ est une perte).
//     Payé 30 (caisse) + 40 (livreur), remboursé 5 → reste = 77 − (70 − 5) = 12.
$v1 = rap_inserer('ventes', ['numero' => 'V-T-0001', 'canal' => 'whatsapp', 'mode_remise' => 'livraison', 'client_id' => $cliente, 'client_nom' => 'Aline Bahati',
    'devise' => 'USD', 'taux' => 2800, 'sous_total' => 100, 'remise' => 10, 'frais_livraison' => 5, 'total' => 95, 'total_retours' => 18,
    'montant_encaisse' => 70, 'montant_rembourse' => 5, 'statut' => 'confirmee', 'statut_paiement' => 'partiel', 'statut_livraison' => 'livree',
    'sortie_le' => rap_jour(5, '11:00:00'), 'vendeur_id' => $admin, 'cree_le' => rap_jour(5, '10:00:00'), 'confirme_le' => rap_jour(5, '10:05:00')]);
$ligne_v1 = rap_inserer('vente_lignes', ['vente_id' => $v1, 'variante_id' => $chemise, 'designation' => 'Chemise — M', 'quantite' => 5, 'prix_unitaire' => 20,
    'cout_unitaire' => 10, 'quantite_sortie' => 5, 'quantite_retournee' => 1]);
$retour_controle = rap_inserer('retours', ['vente_id' => $v1, 'motif' => 'Chemise rapportée tachée', 'statut' => 'controle', 'declare_par' => $admin,
    'controle_par' => $admin, 'controle_le' => rap_jour(3, '11:00:00')]);
rap_inserer('retour_lignes', ['retour_id' => $retour_controle, 'vente_ligne_id' => $ligne_v1, 'quantite_declaree' => 1, 'quantite_reintegree' => 0, 'quantite_endommagee' => 1], false);
// V2 (CDF au taux 2 800, il y a 2 jours) : 2 robes à 56 000 FC = 112 000 FC = 40 $. Payé 56 000 FC → reste 56 000 FC.
$v2 = rap_inserer('ventes', ['numero' => 'V-T-0002', 'mode_remise' => 'livraison', 'client_nom' => 'Jean Kalume', 'devise' => 'CDF', 'taux' => 2800,
    'sous_total' => 112000, 'total' => 112000, 'montant_encaisse' => 56000, 'statut' => 'confirmee', 'statut_paiement' => 'partiel', 'statut_livraison' => 'echec',
    'sortie_le' => rap_jour(2, '09:30:00'), 'vendeur_id' => $admin, 'cree_le' => rap_jour(2, '09:00:00'), 'confirme_le' => rap_jour(2, '09:10:00')]);
rap_inserer('vente_lignes', ['vente_id' => $v2, 'variante_id' => $robe, 'designation' => 'Robe — M', 'quantite' => 2, 'prix_unitaire' => 56000,
    'cout_unitaire' => 6, 'quantite_sortie' => 2]);
// V3 ANNULÉE (500 $) : exclue des ventes. Son acompte de 20 $ n'a pas été rendu : il est dû au client.
$v3 = rap_inserer('ventes', ['numero' => 'V-T-0003', 'client_nom' => 'Client parti', 'devise' => 'USD', 'taux' => 2800, 'sous_total' => 500, 'total' => 500,
    'montant_encaisse' => 20, 'statut' => 'annulee', 'statut_paiement' => 'partiel', 'cree_le' => rap_jour(4, '08:00:00'), 'confirme_le' => rap_jour(4, '08:05:00'),
    'annule_le' => rap_jour(3, '08:00:00'), 'motif_annulation' => 'Client parti']);
rap_inserer('vente_lignes', ['vente_id' => $v3, 'variante_id' => $costume, 'designation' => 'Costume — M', 'quantite' => 5, 'prix_unitaire' => 100]);
// V4 EN ATTENTE (300 $) : exclue des ventes ; comprise dans les restes à payer (vente non annulée), signalée à part.
$v4 = rap_inserer('ventes', ['numero' => 'V-T-0004', 'client_nom' => 'Commande WhatsApp', 'devise' => 'USD', 'taux' => 2800, 'sous_total' => 300, 'total' => 300,
    'statut' => 'en_attente', 'cree_le' => rap_jour(1, '15:00:00')]);
rap_inserer('vente_lignes', ['vente_id' => $v4, 'variante_id' => $costume, 'designation' => 'Costume — M', 'quantite' => 3, 'prix_unitaire' => 100]);
// V5 HORS PÉRIODE (il y a 40 jours) : 10 costumes à 100 = 1 000 $, coût 600, entièrement payée.
$v5 = rap_inserer('ventes', ['numero' => 'V-T-0005', 'client_nom' => 'Ancien client', 'devise' => 'USD', 'taux' => 2800, 'sous_total' => 1000, 'total' => 1000,
    'montant_encaisse' => 1000, 'statut' => 'cloturee', 'statut_paiement' => 'paye', 'statut_livraison' => 'livree', 'sortie_le' => rap_jour(40, '10:00:00'),
    'cree_le' => rap_jour(40, '09:00:00'), 'confirme_le' => rap_jour(40, '09:05:00'), 'cloture_le' => rap_jour(40, '10:00:00')]);
rap_inserer('vente_lignes', ['vente_id' => $v5, 'variante_id' => $costume, 'designation' => 'Costume — M', 'quantite' => 10, 'prix_unitaire' => 100,
    'cout_unitaire' => 60, 'quantite_sortie' => 10]);

// ---- Livraisons : V1 livrée il y a 4 jours, V2 en échec il y a 2 jours (toujours en attente d'une suite).
$lv1 = rap_inserer('livraisons', ['vente_id' => $v1, 'client_nom' => 'Aline Bahati', 'telephone' => '243970000001', 'commune' => 'Ibanda', 'livreur_id' => $livreur,
    'frais' => 5, 'devise' => 'USD', 'date_remise' => rap_jour(4, '16:00:00'), 'statut' => 'livree']);
$lv2 = rap_inserer('livraisons', ['vente_id' => $v2, 'client_nom' => 'Jean Kalume', 'telephone' => '243970000002', 'commune' => 'Kadutu', 'livreur_id' => $livreur,
    'montant_a_encaisser' => 56000, 'devise' => 'CDF', 'statut' => 'echec', 'motif_echec' => 'Client absent']);
rap_inserer('livraison_evenements', ['livraison_id' => $lv1, 'statut' => 'livree', 'cree_le' => rap_jour(4, '16:00:00')], false);
rap_inserer('livraison_evenements', ['livraison_id' => $lv2, 'statut' => 'echec', 'cree_le' => rap_jour(2, '17:00:00')], false);

// ---- Paiements
$p1 = rap_inserer('paiements', ['vente_id' => $v1, 'montant' => 30, 'devise' => 'USD', 'taux' => 2800, 'montant_vente' => 30, 'moyen' => 'especes',
    'caisse_id' => $caisse_usd, 'utilisateur_id' => $admin, 'date_paiement' => rap_jour(5, '10:10:00')]);
$p2 = rap_inserer('paiements', ['vente_id' => $v1, 'montant' => 40, 'devise' => 'USD', 'taux' => 2800, 'montant_vente' => 40, 'moyen' => 'especes',
    'recu_par' => 'livreur', 'livreur_id' => $livreur, 'livraison_id' => $lv1, 'utilisateur_id' => $livreur, 'date_paiement' => rap_jour(4, '16:00:00')]);
$p3 = rap_inserer('paiements', ['vente_id' => $v1, 'sens' => 'remboursement', 'montant' => 5, 'devise' => 'USD', 'taux' => 2800, 'montant_vente' => 5,
    'moyen' => 'especes', 'caisse_id' => $caisse_usd, 'utilisateur_id' => $admin, 'date_paiement' => rap_jour(3, '12:00:00')]);
$p4 = rap_inserer('paiements', ['vente_id' => $v2, 'montant' => 56000, 'devise' => 'CDF', 'taux' => 2800, 'montant_vente' => 56000, 'moyen' => 'mobile_money',
    'caisse_id' => $mobile_cdf, 'utilisateur_id' => $admin, 'date_paiement' => rap_jour(2, '09:15:00')]);
$p5 = rap_inserer('paiements', ['vente_id' => $v3, 'montant' => 20, 'devise' => 'USD', 'taux' => 2800, 'montant_vente' => 20, 'moyen' => 'especes',
    'caisse_id' => $caisse_usd, 'utilisateur_id' => $admin, 'date_paiement' => rap_jour(4, '08:10:00')]);
$p6 = rap_inserer('paiements', ['vente_id' => $v5, 'montant' => 1000, 'devise' => 'USD', 'taux' => 2800, 'montant_vente' => 1000, 'moyen' => 'especes',
    'caisse_id' => $caisse_usd, 'utilisateur_id' => $admin, 'date_paiement' => rap_jour(40, '09:10:00')]);

// ---- Charges
// D1 payée 30 $, D2 à payer 28 000 FC (= 10 $ à 2 800), D3 ANNULÉE 999 $ (exclue), D4 hors période 50 $.
$d1 = rap_inserer('depenses', ['date_depense' => rap_jour(3), 'beneficiaire' => 'Bailleur', 'categorie_id' => $loyer, 'motif' => 'Loyer', 'montant' => 30,
    'devise' => 'USD', 'taux' => 2800, 'montant_paye' => 30, 'statut' => 'payee']);
$d2 = rap_inserer('depenses', ['date_depense' => rap_jour(2), 'beneficiaire' => 'SNEL', 'motif' => 'Électricité', 'montant' => 28000, 'devise' => 'CDF', 'taux' => 2800]);
rap_inserer('depenses', ['date_depense' => rap_jour(2), 'motif' => 'Saisie par erreur', 'montant' => 999, 'devise' => 'USD', 'taux' => 2800, 'statut' => 'annulee']);
rap_inserer('depenses', ['date_depense' => rap_jour(40), 'motif' => 'Publicité du mois dernier', 'montant' => 50, 'devise' => 'USD', 'taux' => 2800, 'montant_paye' => 50, 'statut' => 'payee']);
// R1 : rémunération de 100 $ finissant hier, avance de 30 imputée, 50 payés → reste 100 − 30 − 50 = 20.
$r1 = rap_inserer('remunerations', ['agent_id' => $agent, 'periode' => 'T-courante', 'date_debut' => rap_jour(9), 'date_fin' => rap_jour(1), 'devise' => 'USD', 'taux' => 2800,
    'base' => 100, 'total_du' => 100, 'avances_deduites' => 30, 'montant_paye' => 50, 'statut' => 'partiel']);
$avance = rap_inserer('agent_avances', ['agent_id' => $agent, 'date_avance' => rap_jour(6), 'montant' => 30, 'devise' => 'USD', 'taux' => 2800, 'remuneration_id' => $r1]);
// R2 hors période (finie il y a 40 jours), 80 $ entièrement payés. R3 sans date de fin : rattachée à sa date de saisie
// (aujourd'hui), 28 000 FC = 10 $, rien de payé.
rap_inserer('remunerations', ['agent_id' => $agent, 'periode' => 'T-ancienne', 'date_fin' => rap_jour(40), 'devise' => 'USD', 'taux' => 2800,
    'base' => 80, 'total_du' => 80, 'montant_paye' => 80, 'statut' => 'payee']);
rap_inserer('remunerations', ['agent_id' => $agent, 'periode' => 'T-prime', 'devise' => 'CDF', 'taux' => 2800, 'primes' => 28000, 'total_du' => 28000]);

// ---- Approvisionnements : A1 reçu en partie (40 achetés, 30 reçus, 2 refusés → 8 à recevoir), 400 + 50 de frais, 200 payés.
//      Les 2 pièces refusées au contrôle (2 × 10 = 20 $) ne sont pas dues : reste dû = 400 − 20 + 50 − 200 = 230 $.
//      A2 brouillon et A3 annulé : ni dette, ni réception attendue.
$a1 = rap_inserer('appros', ['numero' => 'A-T-0001', 'date_achat' => rap_jour(7), 'fournisseur_id' => $fournisseur, 'devise' => 'USD', 'taux' => 2800,
    'statut' => 'recu_partiel', 'total_articles' => 400, 'total_frais' => 50, 'total_refuse' => 20, 'montant_paye' => 200]);
rap_inserer('appro_lignes', ['appro_id' => $a1, 'variante_id' => $chemise, 'quantite' => 40, 'prix_unitaire' => 10, 'quantite_recue' => 30, 'quantite_refusee' => 2]);
rap_inserer('appros', ['numero' => 'A-T-0002', 'date_achat' => rap_jour(1), 'fournisseur_id' => $fournisseur, 'devise' => 'USD', 'taux' => 2800, 'total_articles' => 999]);
rap_inserer('appros', ['numero' => 'A-T-0003', 'date_achat' => rap_jour(3), 'fournisseur_id' => $fournisseur, 'devise' => 'USD', 'taux' => 2800, 'statut' => 'annule', 'total_articles' => 500]);

// ---- Reversement : le livreur a reçu 40 $ et en remet 25 → reste à reverser 15 $.
$reversement = rap_inserer('reversements', ['livreur_id' => $livreur, 'montant' => 25, 'devise' => 'USD', 'taux' => 2800, 'caisse_id' => $caisse_usd,
    'date_reversement' => rap_jour(3, '18:00:00'), 'utilisateur_id' => $admin]);

// ---- Retour déclaré (à contrôler) et inventaire en brouillon (à valider) : compteurs du tableau de bord.
rap_inserer('retours', ['vente_id' => $v1, 'motif' => 'Taille trop petite', 'declare_par' => $admin]);
rap_inserer('inventaires', ['numero' => 'I-T-0001', 'date_inventaire' => rap_jour(0), 'cree_par' => $admin]);

// ---- Caisse (Tresorerie::mouvement). Caisse USD :
//   + 1 000 vente V5 (il y a 40 j)   + 1 000 apport        − 200 fournisseur   − 30 avance      + 30 vente V1
//   + 20 acompte V3                  − 5 remboursement     − 30 dépense D1     + 25 reversement − 50 rémunération   − 100 retrait
//   = 1 660 $.   Mobile money CDF : + 56 000 FC (V2).
$m = fn(int $caisse, string $sens, float $montant, string $nature, int $jours, string $cle, string $origine, int $id) =>
    Tresorerie::mouvement($caisse, $sens, $montant, $nature, ['cle' => $cle, 'origine' => $origine, 'origine_id' => $id, 'taux' => 2800,
                                                              'date_operation' => rap_jour($jours, '12:00:00'), 'motif' => 'Test rapports']);
$m($caisse_usd, 'entree', 1000, 'vente', 40, "paiement:$p6", 'paiement', $p6);
$m($caisse_usd, 'entree', 1000, 'apport', 9, 'test-apport', 'manuel', 0);
$m($caisse_usd, 'sortie', 200, 'achat', 7, "appro:$a1:reglement", 'appro', $a1);
$m($caisse_usd, 'sortie', 30, 'avance_agent', 6, "avance:$avance", 'avance', $avance);
$m($caisse_usd, 'entree', 30, 'vente', 5, "paiement:$p1", 'paiement', $p1);
$m($caisse_usd, 'entree', 20, 'vente', 4, "paiement:$p5", 'paiement', $p5);
$m($caisse_usd, 'sortie', 5, 'remboursement_client', 3, "paiement:$p3", 'paiement', $p3);
$m($caisse_usd, 'sortie', 30, 'depense', 3, "depense:$d1:reglement", 'depense', $d1);
$m($caisse_usd, 'entree', 25, 'reversement_livreur', 3, "reversement:$reversement", 'reversement', $reversement);
$m($caisse_usd, 'sortie', 50, 'remuneration', 1, "remuneration:$r1:reglement", 'remuneration', $r1);
$m($caisse_usd, 'sortie', 100, 'retrait', 1, 'test-retrait', 'manuel', 0);
$m($mobile_cdf, 'entree', 56000, 'vente', 2, "paiement:$p4", 'paiement', $p4);
egal(12, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE boutique_id = ?', [boutique_id()]), '12 mouvements de caisse enregistrés par Tresorerie');

// Le taux du jour change APRÈS les opérations : 3 000 au lieu de 2 800.
bdd()->prepare('UPDATE boutiques SET taux_usd_cdf = 3000 WHERE id = ?')->execute([boutique_id()]);
boutique(true);
egal(3000, taux_du_jour(), 'Le taux du jour est maintenant de 3 000 (les opérations sont à 2 800)');

// ====================================================================== 1 et 2. Ventes et encaissements
section('Ventes (montant vendu) et encaissements : deux totaux distincts');
$ventes = Rapport::ventes($du, $au);
// V1 : 95 − 18 = 77 $.  V2 : 112 000 FC / 2 800 = 40 $.  V3 annulée, V4 en attente, V5 hors période : exclues.  Total 117 $.
egal(2, $ventes['nombre'], 'Deux ventes comptées : l\'annulée, celle en attente et celle hors période sont exclues');
egal(117, $ventes['montant'], 'Montant vendu = 77 + 40 = 117 $');
egal(18, $ventes['retours'], 'Retours déduits : 18 $ (1 chemise à 20 $ moins sa part de remise)');
egal(58.5, $ventes['panier_moyen'], 'Panier moyen = 117 / 2 = 58,50 $');
verifier(abs($ventes['montant'] - 114.33) > 1, 'Conversion au taux de la vente (2 800), pas au taux du jour (3 000) : sinon la vente en francs ferait 37,33 $ et le total 114,33 $');
egal(112000, $ventes['par_devise']['CDF']['montant'], 'Détail par devise d\'origine : 112 000 FC');
egal(77, $ventes['par_devise']['USD']['montant'], 'Détail par devise d\'origine : 77 $');
egal('USD', $ventes['devise'], 'La devise du total est indiquée');

$enc = Rapport::encaissements($du, $au);
// Encaissements : 30 + 40 + 20 (acompte V3) + 56 000 FC / 2 800 = 20 → 110 $.  Remboursement : 5 $.  Net 105 $.
egal(110, $enc['encaisse'], 'Encaissements = 30 + 40 + 20 + 20 = 110 $');
egal(5, $enc['rembourse'], 'Remboursements = 5 $');
egal(105, $enc['net'], 'Encaissé net = 110 − 5 = 105 $');
verifier(abs($ventes['montant'] - $enc['net']) > 1, 'Montant vendu (117 $) ≠ montant encaissé (105 $)');
// Espèces : 30 + 40 + 20 − 5 = 85.  Mobile money : 20.
egal(85, $enc['par_moyen']['especes'], 'Par moyen : espèces 85 $');
egal(20, $enc['par_moyen']['mobile_money'], 'Par moyen : mobile money 20 $ (56 000 FC à 2 800)');
egal(0, $enc['par_moyen']['virement'], 'Par moyen : virement 0');
// Reçu en caisse : 30 + 20 + 20 − 5 = 65.  Reçu par un livreur : 40.
egal(65, $enc['par_recepteur']['caisse'], 'Reçu en caisse : 65 $');
egal(40, $enc['par_recepteur']['livreur'], 'Reçu par un livreur : 40 $');
egal(56000, $enc['par_devise']['CDF']['encaisse'], 'Détail par devise : 56 000 FC reçus');

section('Période : une opération hors période n\'apparaît pas');
$large = Rapport::ventes(rap_jour(60), $au);
egal(3, $large['nombre'], 'Sur 60 jours, la vente d\'il y a 40 jours est comptée');
egal(1117, $large['montant'], 'Sur 60 jours : 117 + 1 000 = 1 117 $');
egal(1105, Rapport::encaissements(rap_jour(60), $au)['net'], 'Encaissé sur 60 jours : 105 + 1 000 = 1 105 $');
$hier = Rapport::ventes(rap_jour(1), $au);
egal(0, $hier['nombre'], 'Depuis hier : aucune vente confirmée (la commande en attente ne compte pas)');
egal(0, $hier['montant'], 'Depuis hier : montant vendu nul');
egal(0, Rapport::encaissements(rap_jour(1), $au)['net'], 'Depuis hier : aucun encaissement');
$jours = Rapport::ventesParJour(rap_jour(13), $au);
egal(14, count($jours), 'Graphique : 14 jours, jours sans vente compris');
egal(117, array_sum(array_column($jours, 'montant')), 'Graphique : la somme des 14 jours = 117 $');
egal(77, $jours[13 - 5]['montant'], 'Graphique : 77 $ il y a 5 jours');

// ====================================================================== 3. Marge
section('Marge commerciale, nette de retours');
$marge = Rapport::marge($du, $au);
// V1 : (5 − 1) chemises × 20 × (100 − 10) / 100 = 72 $.   V2 : 112 000 FC / 2 800 = 40 $ ; coût 2 × 6 = 12.
// Coût de V1 : la chemise retournée est revenue ENDOMMAGÉE, elle n'est pas rentrée en stock : son coût reste dans le coût
// des ventes (5 − 0 réintégrée) × 10 = 50 $, et non 4 × 10 = 40 $. Avant cette règle : coût 52 $, marge 60 $, taux 53,6 %.
egal(112, $marge['ca'], 'Chiffre net des articles sortis = 72 + 40 = 112 $ (remise au prorata, retour déduit)');
egal(62, $marge['cout'], 'Coût des articles vendus = 50 + 12 = 62 $ (la chemise retournée endommagée reste un coût)');
egal(['quantite' => 1, 'cout' => 10.0], $marge['pertes_retours'], 'Pertes sur retours endommagés : 1 pièce, 10 $ (comprises dans le coût)');
egal(50, $marge['marge'], 'Marge commerciale = 112 − 62 = 50 $');
egal(44.6, $marge['taux'], 'Taux de marge = 50 / 112 = 44,6 %');
egal(6, $marge['quantite'], '6 pièces vendues nettes (4 chemises + 2 robes)');
egal(5, $marge['frais_livraison'], 'Frais de livraison indiqués à part : 5 $, hors marge');
$marge_large = Rapport::marge(rap_jour(60), $au);
egal(1112, $marge_large['ca'], 'Sur 60 jours : chiffre 112 + 1 000');
egal(662, $marge_large['cout'], 'Sur 60 jours : coût 62 + 600');
// Même vente, mais la chemise revenue en BON ÉTAT (réintégrée au stock) : son coût sort du coût des ventes, aucune perte.
bdd()->prepare('UPDATE retour_lignes SET quantite_reintegree = 1, quantite_endommagee = 0 WHERE retour_id = ?')->execute([$retour_controle]);
$marge_bon_etat = Rapport::marge($du, $au);
egal([52.0, 60.0, 0], [$marge_bon_etat['cout'], $marge_bon_etat['marge'], $marge_bon_etat['pertes_retours']['quantite']],
     'Si la chemise était revenue en bon état : coût 40 + 12 = 52 $, marge 60 $, aucune perte');
// Un retour seulement DÉCLARÉ (pas encore contrôlé) ne change rien : ni la quantité retournée, ni le coût.
bdd()->prepare("UPDATE retours SET statut = 'declare' WHERE id = ?")->execute([$retour_controle]);
egal(62, Rapport::marge($du, $au)['cout'], 'Retour non contrôlé : rien n\'est réintégré, le coût des 5 chemises sorties reste compté (50 + 12)');
bdd()->prepare("UPDATE retours SET statut = 'controle' WHERE id = ?")->execute([$retour_controle]);
bdd()->prepare('UPDATE retour_lignes SET quantite_reintegree = 0, quantite_endommagee = 1 WHERE retour_id = ?')->execute([$retour_controle]);

// ====================================================================== 4. Résultat
section('Résultat de gestion estimé, sans double comptage');
$resultat = Rapport::resultat($du, $au);
// Dépenses : 30 (payée) + 10 (28 000 FC à payer) = 40 ; l'annulée (999) et celle d'il y a 40 jours (50) sont exclues.
egal(40, $resultat['depenses'], 'Dépenses = 30 + 10 = 40 $ (payée ou non ; annulée et hors période exclues)');
// Rémunérations : 100 (R1) + 10 (R3, 28 000 FC, sans date de fin → date de saisie) = 110 ; R2 est hors période.
egal(110, $resultat['remunerations'], 'Rémunérations = 100 + 10 = 110 $');
egal(150, $resultat['charges'], 'Charges = 40 + 110 = 150 $');
// Marge 50 $ (la perte de 10 $ sur la chemise endommagée y est) ; avant cette règle : 60 − 150 = −90 $.
egal(-100, $resultat['resultat'], 'Résultat estimé = 50 − 150 = −100 $');
verifier(abs($resultat['resultat'] - (-130)) > 1, 'L\'avance de 30 $ n\'est PAS comptée une seconde fois (sinon −130 $)');
verifier(abs($resultat['resultat'] - (-300)) > 1, 'Le règlement de 200 $ au fournisseur n\'est PAS une charge (sinon −300 $)');
$memoire = array_column($resultat['pour_memoire'], 'montant', 'nature');
egal(30, $memoire['avance_agent'] ?? null, 'Pour mémoire : avance de 30 $ affichée à part');
egal(200, $memoire['achat'] ?? null, 'Pour mémoire : règlement fournisseur de 200 $ affiché à part');
egal(100, $memoire['retrait'] ?? null, 'Pour mémoire : retrait du propriétaire de 100 $ affiché à part');
egal(5, $memoire['remboursement_client'] ?? null, 'Pour mémoire : remboursement client de 5 $ affiché à part');
egal(280, Rapport::resultat(rap_jour(60), $au)['charges'], 'Sur 60 jours : charges = 150 + 50 + 80 = 280 $');

// ====================================================================== 5. Trésorerie
section('Trésorerie');
$treso = Rapport::tresorerie($du, $au);
egal(1660, $treso['par_devise']['USD'], 'Total des caisses en dollars : 1 660 $');
egal(56000, $treso['par_devise']['CDF'], 'Total des caisses en francs : 56 000 FC');
// Photographie au taux du jour : 1 660 + 56 000 / 3 000 = 1 660 + 18,67 = 1 678,67 $.
egal(1678.67, $treso['total_jour'], 'Total réuni au taux du jour (3 000) : 1 678,67 $');
$mv = $treso['mouvements'];
// Activité : entrées 30 + 20 + 20 (56 000 FC à 2 800) + 25 = 95 ; sorties 200 + 30 + 5 + 30 + 50 = 315.
egal(95, $mv['entrees'], 'Entrées de l\'activité = 95 $ (apport exclu, francs au taux du mouvement)');
egal(315, $mv['sorties'], 'Sorties de l\'activité = 315 $ (retrait exclu)');
egal(1000, $mv['apports'], 'Apport du propriétaire à part : 1 000 $');
egal(100, $mv['retraits'], 'Retrait du propriétaire à part : 100 $');
egal(70, $mv['par_nature']['vente']['entrees'], 'Par nature : encaissements de ventes 70 $');

// ====================================================================== 6. Créances et dettes
section('Créances et dettes à ce jour, par devise');
$c = Rapport::creances();
// Clients : V1 12 $, V4 300 $ (en attente), V2 56 000 FC.  En dollars au taux de chaque vente : 312 + 20 = 332.
egal(3, $c['clients']['nombre'], 'Trois ventes avec un reste à payer');
egal(312, $c['clients']['par_devise']['USD'], 'Clients, en dollars : 12 + 300 = 312 $');
egal(56000, $c['clients']['par_devise']['CDF'], 'Clients, en francs : 56 000 FC');
egal(332, $c['clients']['principal'], 'Clients, tout en dollars au taux de chaque vente : 332 $');
egal(300, $c['clients']['en_attente']['par_devise']['USD'], 'dont commande en attente de confirmation : 300 $');
egal(12, array_column($c['clients']['lignes'], 'reste', 'numero')['V-T-0001'], 'V1 : reste = (95 − 18) − (70 − 5) = 12 $');
egal(['Commande WhatsApp', 'Jean Kalume', 'Aline Bahati'], array_column($c['clients']['par_client'], 'client'),
     'Regroupement par client, du plus gros reste (300 $) au plus petit (12 $), la fiche client donnant le nom');
egal(1, $c['a_rembourser']['nombre'], 'Une somme à rembourser : l\'acompte de la vente annulée');
egal(20, $c['a_rembourser']['par_devise']['USD'], 'À rembourser au client : 20 $');
egal(1, $c['fournisseurs']['nombre'], 'Un achat avec un reste dû (le brouillon et l\'annulé ne comptent pas)');
egal(230, $c['fournisseurs']['par_devise']['USD'], 'Fournisseur : 400 − 20 refusés au contrôle + 50 − 200 = 230 $ (250 $ avant que les refus ne soient déduits)');
egal(430, $c['fournisseurs']['lignes'][0]['total'], 'Fournisseur : total dû de l\'achat = 400 − 20 + 50 = 430 $');
egal(20, $c['remunerations']['par_devise']['USD'], 'Rémunération restant due : 100 − 30 (avance) − 50 (payé) = 20 $');
egal(28000, $c['remunerations']['par_devise']['CDF'], 'Rémunération en francs restant due : 28 000 FC');
egal(28000, $c['depenses']['par_devise']['CDF'], 'Dépense restant à payer : 28 000 FC');
egal(1, $c['depenses']['nombre'], 'Une seule dépense à payer (la payée et l\'annulée ne comptent pas)');
egal(15, $c['livreurs']['par_devise']['USD'], 'Argent chez le livreur : 40 − 25 = 15 $');
egal(3, Rapport::restesClients()['nombre'], 'Tableau de bord : 3 ventes avec un reste à payer');

// ====================================================================== 7. Activité et stocks
section('Activité et stocks');
$stocks = Rapport::stocks($du, $au, true);
egal(3, $stocks['faibles'], 'Stocks faibles : pantalon (2 ≤ 2), veste (0), jupe (5 − 3 réservés = 2) ; l\'archivée n\'y est pas');
egal(2, $stocks['ruptures'], 'Ruptures : veste et écharpe (sans seuil d\'alerte)');
egal(4, count($stocks['a_reappro']), 'Quatre variantes à réapprovisionner en tout');
egal(1, count($stocks['livraisons']), 'Une livraison en attente (celle en échec) ; la livrée n\'y est pas');
egal(1, count($stocks['appros']), 'Une réception attendue (ni le brouillon ni l\'annulé)');
egal(8, $stocks['appros'][0]['reliquat'], 'Reste à recevoir : 40 − 30 reçus − 2 refusés = 8');
// Valeur : 20×10 + 10×6 + 2×10 + 10×60 + 5×10 + 1×10 (archivée) = 940 $ ; 48 pièces.
egal(940, $stocks['valeur']['valeur'], 'Valeur du stock = 940 $');
egal(48, $stocks['valeur']['pieces'], '48 pièces en stock');
egal('Chemise', $stocks['meilleures_ventes'][0]['designation'], 'Meilleure vente de la période : la chemise');
egal(4, $stocks['meilleures_ventes'][0]['quantite'], 'Chemise : 5 vendues − 1 retournée = 4');
egal(72, $stocks['meilleures_ventes'][0]['chiffre'], 'Chemise : 72 $ nets de remise et de retour');
egal(40, $stocks['meilleures_ventes'][1]['chiffre'], 'Robe : 40 $ (112 000 FC au taux de la vente)');
verifier(Rapport::stocks($du, $au, false)['valeur'] === null, 'Sans couts.voir, la valeur du stock n\'est pas calculée');

// ====================================================================== 8. Livreurs
section('Livreurs');
$liv = Rapport::livreurs($du, $au);
$ligne = array_values(array_filter($liv['lignes'], fn($l) => $l['livreur_id'] === $livreur))[0] ?? null;
verifier($ligne !== null && $ligne['devise'] === 'USD', 'Le livreur apparaît, en dollars');
egal(40, $ligne['encaisse_periode'] ?? null, 'Encaissé par le livreur sur la période : 40 $');
egal(25, $ligne['reverse_periode'] ?? null, 'Reversé sur la période : 25 $');
egal(15, $ligne['reste'] ?? null, 'Reste à reverser = 40 − 25 = 15 $');
egal(1, $ligne['livrees'] ?? null, 'Une livraison livrée dans la période');
egal(1, $ligne['echecs'] ?? null, 'Une livraison en échec dans la période');
$hier_livreur = array_values(array_filter(Rapport::livreurs(rap_jour(1), $au)['lignes'], fn($l) => $l['livreur_id'] === $livreur))[0];
egal(0, $hier_livreur['encaisse_periode'], 'Depuis hier : rien encaissé par le livreur…');
egal(15, $hier_livreur['reste'], '… mais le reste à reverser (cumul) est toujours de 15 $');
egal(15, Rapport::resteAReverser()['par_devise']['USD'], 'Tableau de bord : 15 $ à reverser');

// ====================================================================== Détails, totaux, CSV, PDF
section('Rapports détaillés : les totaux sont la somme des lignes');
$detail = fn(string $type, int $i = 0) => Rapport::detail($type, $du, $au, true)[$i];
egal(117, Rapport::totaux($detail('ventes'))['net_principal'], 'Détail des ventes : somme des lignes = 117 $');
egal(2, count($detail('ventes')['lignes']), 'Détail des ventes : une ligne par vente');
egal(105, Rapport::totaux($detail('encaissements'))['principal'], 'Détail des encaissements : somme des lignes = 105 $ (remboursement en négatif)');
egal(5, count($detail('encaissements')['lignes']), 'Détail des encaissements : une ligne par paiement de la période');
egal(50, Rapport::totaux($detail('marge'))['marge'], 'Détail de la marge : somme des lignes = 50 $');
$pertes = $detail('marge', 1);
egal(['pertes_retours', 'Pertes sur retours endommagés', 1], [$pertes['cle'], $pertes['titre'], count($pertes['lignes'])], 'Détail de la marge : tableau « Pertes sur retours endommagés », une ligne');
egal(['quantite_endommagee' => 1.0, 'perte' => 10.0], array_intersect_key(Rapport::totaux($pertes), ['quantite_endommagee' => 1, 'perte' => 1]), 'Pertes : 1 pièce, 10 $');
verifier(str_contains(Rapport::DEFINITIONS['cout'], 'endommagées') && str_contains(Rapport::DEFINITIONS['marge'], 'pertes sur retours endommagés')
         && isset(Rapport::DEFINITIONS['pertes_retours']), 'Les définitions du coût, de la marge et des pertes disent la règle');
egal(150, Rapport::totaux($detail('resultat'))['principal'], 'Détail des charges : somme des lignes = 150 $');
egal(11, count($detail('tresorerie', 1)['lignes']), 'Détail de la trésorerie : 11 mouvements dans la période (celui d\'il y a 40 jours n\'y est pas)');
egal(6, count(Rapport::detail('creances', $du, $au, true)), 'Créances : six tableaux (clients, à rembourser, fournisseurs, agents, dépenses, livreurs)');
verifier(Rapport::detail('marge', $du, $au, false) === [] && Rapport::detail('resultat', $du, $au, false) === [], 'Sans couts.voir : ni détail de marge ni détail du résultat');
$sans_couts = Rapport::synthese($du, $au, false);
verifier($sans_couts['marge'] === null && $sans_couts['resultat'] === null && $sans_couts['stocks']['valeur'] === null, 'Sans couts.voir : la synthèse ne calcule ni marge, ni résultat, ni valeur du stock');
[$entetes, $lignes_csv] = Rapport::csv($detail('ventes'));
verifier(in_array('Devise', $entetes, true) && in_array('Taux', $entetes, true), 'Export CSV des ventes : colonnes Devise et Taux d\'origine présentes');
$cdf = array_values(array_filter($lignes_csv, fn($l) => in_array('CDF', $l, true)))[0] ?? [];
verifier(in_array(2800.0, $cdf, true) && in_array(112000.0, $cdf, true) && in_array(40.0, $cdf, true), 'Export CSV : la vente en francs garde 112 000, son taux 2 800 et sa valeur de 40 $');

section('Synthèse PDF');
$periode = ['du' => $du, 'au' => $au, 'cle' => 'libre', 'libelle' => 'Du ' . date_courte($du) . ' au ' . date_courte($au)];
$pdf = Synthese::pdf($periode, true);
verifier(str_starts_with($pdf, '%PDF-1.4') && str_ends_with(trim($pdf), '%%EOF'), 'Le PDF est bien formé (%PDF … %%EOF)');
verifier(str_contains($pdf, '/MediaBox [0 0 595.00 842.00]') && substr_count($pdf, '/Type /Page ') === 1, 'Une seule page A4 portrait (595 × 842 points)');
$texte = rap_texte_pdf($pdf);
verifier(str_contains($texte, '(Boutique Test)') && str_contains($texte, '(117 $)') && str_contains($texte, '(105 $)'), 'Le PDF porte le nom de la boutique, le montant vendu (117 $) et l\'encaissé net (105 $)');
verifier(str_contains($texte, '(50 $)') && str_contains($texte, '(-100 $)'), 'Le PDF porte la marge (50 $) et le résultat estimé (−100 $)');
verifier(str_contains($texte, 'dont pertes sur retours endommag'), 'Le PDF montre la ligne des pertes sur retours endommagés');
verifier(str_contains($texte, 'Totaux en USD') && str_contains($texte, date('d/m/Y')), 'Le PDF indique la devise des totaux et la date d\'édition');
$sans = rap_texte_pdf(Synthese::pdf($periode, false));
verifier(!str_contains($sans, 'MARGE COMMERCIALE') && !str_contains($sans, 'Valeur du stock') && str_contains($sans, '(117 $)'), 'Sans couts.voir : le PDF ne montre ni marge, ni résultat, ni valeur du stock');

// ====================================================================== Tableau de bord
section('Tableau de bord : chaque bloc selon les permissions');
$d = TableauControleur::donnees();
verifier($d['ventes_mois'] !== null && $d['marge_mois'] !== null && $d['caisses'] !== null && $d['a_reverser'] !== null, 'Administrateur : ventes, marge, caisses et reversements chargés');
egal(['commandes_en_attente' => 1, 'a_remettre' => 0, 'livraisons_en_attente' => 1, 'receptions_attendues' => 1, 'stocks_faibles' => 3,
      'retours_a_controler' => 1, 'inventaires_a_valider' => 1], $d['a_faire'], 'À faire : 1 commande à confirmer, 1 livraison, 1 réception, 3 stocks faibles, 1 retour, 1 inventaire');
egal(5, $d['demarrage']['ventes'], 'La boutique n\'est plus « neuve » : 5 ventes enregistrées');
$html_admin = rap_page(fn() => (new TableauControleur())->index(), ['page' => 'tableau']);
verifier(str_contains($html_admin, 'Marge commerciale du mois') && str_contains($html_admin, 'Soldes des caisses') && str_contains($html_admin, '<svg class="tableau-barres"'),
         'Administrateur : la page montre la marge, les soldes des caisses et le graphique SVG');
verifier(substr_count($html_admin, '<rect class="tableau-barre') === 14 && substr_count($html_admin, '<title>') >= 15, 'Graphique : 14 barres, chacune avec son <title>');
verifier(str_contains($html_admin, 'Voir les chiffres jour par jour'), 'Graphique : alternative textuelle (tableau des mêmes chiffres)');
verifier(!preg_match('/\sstyle\s*=|<style|\son[a-z]+\s*=|<script(?![^>]*\ssrc=)/i', $html_admin), 'Aucun style ni script en ligne dans la page (CSP)');
egal([], ClientHttp::erreursPhp($html_admin), 'Administrateur : aucune erreur PHP dans la page');

connecter_comme('vendeur');
$d = TableauControleur::donnees();
verifier($d['ventes_jour'] !== null && $d['marge_mois'] === null && $d['caisses'] === null && $d['a_reverser'] === null, 'Vendeur : ventes chargées ; marge, caisses et reversements NON chargés');
egal(['commandes_en_attente', 'a_remettre', 'stocks_faibles'], array_keys($d['a_faire']), 'Vendeur : seulement les compteurs de ses permissions');
$html_vendeur = rap_page(fn() => (new TableauControleur())->index(), ['page' => 'tableau']);
verifier(str_contains($html_vendeur, 'Vendu aujourd') && !str_contains($html_vendeur, 'Marge') && !str_contains($html_vendeur, 'Soldes des caisses'),
         'Vendeur : la page montre les ventes, ni la marge ni les soldes des caisses');
egal([], ClientHttp::erreursPhp($html_vendeur), 'Vendeur : aucune erreur PHP dans la page');

connecter_comme('magasinier');
$d = TableauControleur::donnees();
verifier($d['ventes_jour'] === null && $d['graphique'] === null && $d['caisses'] === null && $d['marge_mois'] === null, 'Magasinier : ni ventes, ni caisses, ni marge chargées');
egal(['receptions_attendues', 'stocks_faibles'], array_keys($d['a_faire']), 'Magasinier : réceptions attendues et stocks faibles seulement');
$html_magasinier = rap_page(fn() => (new TableauControleur())->index(), ['page' => 'tableau']);
verifier(!str_contains($html_magasinier, 'Vendu aujourd') && str_contains($html_magasinier, 'réception attendue'), 'Magasinier : pas de ventes, mais sa réception attendue');
egal([], ClientHttp::erreursPhp($html_magasinier), 'Magasinier : aucune erreur PHP dans la page');

connecter_comme('gerant');
$d = TableauControleur::donnees();
verifier($d['caisses'] !== null && $d['ventes_jour'] !== null && $d['marge_mois'] === null, 'Gérant : ventes et caisses, pas la marge (il n\'a pas rapports.voir)');
egal([], ClientHttp::erreursPhp(rap_page(fn() => (new TableauControleur())->index(), ['page' => 'tableau'])), 'Gérant : aucune erreur PHP dans la page');

connecter_comme('admin');
section('Écrans des rapports (rendus sur la base d\'essai)');
$html = rap_page(fn() => (new RapportControleur())->synthese(), ['page' => 'rapports', 'du' => $du, 'au' => $au]);
verifier(str_contains($html, 'Résultat de gestion estimé') && str_contains($html, 'pas un résultat comptable'), 'Synthèse : mention « estimation de gestion, pas un résultat comptable »');
verifier(str_contains($html, 'Totaux en USD') && str_contains($html, 'Total réuni au taux du jour'), 'Synthèse : devise des totaux visible, total au taux du jour libellé comme tel');
verifier(substr_count($html, 'class="rapports-definition') >= 20, 'Synthèse : une définition sous chaque indicateur');
egal([], ClientHttp::erreursPhp($html), 'Synthèse : aucune erreur PHP');
foreach (array_keys(Rapport::TYPES) as $type) {
    $html = rap_page(fn() => (new RapportControleur())->detail(), ['page' => 'rapport', 'type' => $type, 'du' => $du, 'au' => $au]);
    verifier(str_contains($html, '<h1>' . e(Rapport::TYPES[$type]) . '</h1>') && ClientHttp::erreursPhp($html) === [] && str_contains($html, 'export=csv'),
             "Rapport « $type » : affiché sans erreur PHP, avec son export CSV");
}

// ====================================================================== Étanchéité
section('Étanchéité avec une autre boutique');
connecter_autre_boutique();
$s = Rapport::synthese(rap_jour(60), $au, true);
egal(0, $s['ventes']['montant'] + $s['ventes']['nombre'], 'Autre boutique : aucune vente');
egal(0, $s['encaissements']['encaisse'] + $s['encaissements']['rembourse'], 'Autre boutique : aucun encaissement');
egal(0, abs($s['marge']['ca']) + abs($s['marge']['cout']), 'Autre boutique : aucune marge');
egal(0, abs($s['resultat']['charges']) + abs($s['resultat']['resultat']), 'Autre boutique : ni charge ni résultat');
egal(0, array_sum(array_map('abs', $s['tresorerie']['par_devise'])) + abs($s['tresorerie']['total_jour']), 'Autre boutique : caisses à zéro');
egal(0, count($s['tresorerie']['mouvements']['par_nature']), 'Autre boutique : aucun mouvement de caisse');
egal(0, $s['creances']['clients']['nombre'] + $s['creances']['a_rembourser']['nombre'] + $s['creances']['fournisseurs']['nombre']
        + $s['creances']['remunerations']['nombre'] + $s['creances']['depenses']['nombre'] + $s['creances']['livreurs']['nombre'], 'Autre boutique : ni créance ni dette');
egal(0, count($s['stocks']['a_reappro']) + count($s['stocks']['livraisons']) + count($s['stocks']['appros']) + count($s['stocks']['meilleures_ventes']), 'Autre boutique : ni stock faible, ni livraison, ni réception, ni vente');
egal(0, $s['stocks']['valeur']['valeur'], 'Autre boutique : valeur du stock nulle');
egal(0, count($s['livreurs']['lignes']), 'Autre boutique : aucun livreur');
egal(0, array_sum(Rapport::aFaire(array_keys(TableauControleur::A_FAIRE))), 'Autre boutique : rien « à faire »');
egal(0, array_sum(array_map(fn($t) => count($t['lignes']), Rapport::detail('ventes', rap_jour(60), $au, true))), 'Autre boutique : détail des ventes vide');
egal(0, array_sum(array_map(fn($t) => count($t['lignes']), Rapport::detail('creances', rap_jour(60), $au, true))), 'Autre boutique : détail des créances vide');
$html_neuve = rap_page(fn() => (new TableauControleur())->index(), ['page' => 'tableau']);
verifier(str_contains($html_neuve, 'Bienvenue dans') && str_contains($html_neuve, 'Créez vos articles') && !str_contains($html_neuve, 'Vendu aujourd'),
         'Boutique neuve : un accueil qui guide (articles → achat → vente), pas des tuiles à zéro');
egal([], ClientHttp::erreursPhp($html_neuve), 'Boutique neuve : aucune erreur PHP');
connecter_comme('admin');

// ====================================================================== Par HTTP (site local, boutique de démonstration)
section('Par HTTP : accès par rôle, export CSV, synthèse PDF (http://localhost/boutiques/, comptes de démonstration)');
$comptes = ClientHttp::comptesDemo();
$session = function (string $role) use ($comptes): ?ClientHttp {
    if (!isset($comptes[$role])) {
        return null;
    }
    $client = new ClientHttp();
    $client->connecter(...$comptes[$role]);
    return $client;
};
$sonde = (new ClientHttp())->get('connexion');
if (count($comptes) < 5 || $sonde['code'] !== 200) {
    verifier(false, 'Essais HTTP NON FAITS : site local injoignable (code ' . $sonde['code'] . ') ou comptes de démonstration absents (php scripts/installer.php --demo)');
} else {
    foreach (['admin', 'gerant', 'vendeur', 'magasinier'] as $role) {
        $r = $session($role)->get('tableau');
        verifier($r['code'] === 200 && str_contains($r['corps'], '<h1>Tableau de bord</h1>') && ClientHttp::erreursPhp($r['corps']) === [],
                 "tableau en tant que $role : 200, sans erreur PHP" . ($r['code'] === 200 ? '' : " (code {$r['code']})"));
        if ($role === 'vendeur') {
            verifier(!str_contains($r['corps'], 'Marge') && !str_contains($r['corps'], 'Soldes des caisses'), 'tableau en tant que vendeur : ni « Marge » ni « Soldes des caisses » dans le HTML');
        }
    }
    egal(403, $session('livreur')->get('tableau')['code'], 'tableau en tant que livreur : 403');
    egal(403, $session('gerant')->get('rapports')['code'], 'rapports en tant que gérant : 403');
    egal(403, $session('vendeur')->get('rapports')['code'], 'rapports en tant que vendeur : 403');
    egal(403, $session('gerant')->get('rapport', ['type' => 'ventes', 'export' => 'csv'])['code'], 'export CSV en tant que gérant : 403');
    egal(403, $session('vendeur')->get('rapports', ['export' => 'pdf'])['code'], 'synthèse PDF en tant que vendeur : 403');
    $admin_http = $session('admin');
    $r = $admin_http->get('rapports');
    verifier($r['code'] === 200 && str_contains($r['corps'], '<h1>Rapports</h1>') && ClientHttp::erreursPhp($r['corps']) === [], 'rapports en tant qu\'administrateur : 200, sans erreur PHP');
    foreach (array_keys(Rapport::TYPES) as $type) {
        $r = $admin_http->get('rapport', ['type' => $type, 'periode' => 'annee']);
        verifier($r['code'] === 200 && ClientHttp::erreursPhp($r['corps']) === [], "rapport « $type » en tant qu'administrateur : 200, sans erreur PHP" . ($r['code'] === 200 ? '' : " (code {$r['code']})"));
    }
    egal(404, $admin_http->get('rapport', ['type' => 'inconnu'])['code'], 'rapport d\'un type inconnu : 404');
    $r = $admin_http->get('rapport', ['type' => 'ventes', 'periode' => 'annee', 'export' => 'csv']);
    verifier($r['code'] === 200 && str_starts_with($r['type'], 'text/csv'), 'export CSV des ventes : 200, Content-Type text/csv (reçu : ' . $r['type'] . ')');
    verifier(str_starts_with($r['corps'], "\xEF\xBB\xBFVente;") && str_contains(strtok($r['corps'], "\n"), 'Devise;Taux'), 'export CSV : en-têtes « Vente ; … ; Devise ; Taux ; … », lisible par Excel (UTF-8 avec BOM)');
    $r = $admin_http->get('rapport', ['type' => 'tresorerie', 'export' => 'csv', 'tableau' => 'mouvements']);
    verifier(str_starts_with($r['type'], 'text/csv') && str_starts_with($r['corps'], "\xEF\xBB\xBFDate;"), 'export CSV d\'un second tableau (mouvements de trésorerie) : text/csv');
    $r = $admin_http->get('rapports', ['periode' => 'mois', 'export' => 'pdf']);
    verifier($r['code'] === 200 && $r['type'] === 'application/pdf' && str_starts_with($r['corps'], '%PDF'), 'synthèse PDF : 200, application/pdf, commence par %PDF (reçu : ' . $r['type'] . ')');
}

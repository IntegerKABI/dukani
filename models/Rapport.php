<?php
/**
 * Indicateurs du tableau de bord et des rapports. Lecture seule : ce modèle n'écrit jamais rien.
 *
 * Il lit directement les tables (le schéma est le contrat entre modules), toujours filtrées par boutique_id().
 *
 * Règles de calcul communes :
 *   - Tous les totaux sont dans la devise principale de la boutique. Chaque opération est convertie AU TAUX ENREGISTRÉ
 *     SUR ELLE (colonne taux), arrondie au centime comme convertir(), puis additionnée : un total est donc toujours la
 *     somme exacte des lignes du rapport détaillé et de l'export CSV. Seule exception, libellée comme telle : le total
 *     des soldes de caisse, photographie à l'instant, converti au taux du jour.
 *   - Une période est fermée des deux côtés : du (00 h 00) au (23 h 59) inclus.
 *   - Chaque indicateur a UNE définition (DEFINITIONS), affichée sous le chiffre dans les écrans et le PDF.
 */
class Rapport {
    const TYPES = [
        'ventes' => 'Ventes', 'encaissements' => 'Encaissements', 'marge' => 'Marge commerciale',
        'resultat' => 'Résultat de gestion estimé', 'tresorerie' => 'Trésorerie', 'creances' => 'Créances et dettes',
        'stocks' => 'Activité et stocks', 'livreurs' => 'Livreurs',
    ];

    /** Rapports qui montrent des coûts de revient ou des marges : exigent couts.voir en plus de rapports.voir. */
    const TYPES_COUTS = ['marge', 'resultat'];

    /** Rapports « à ce jour » : la période choisie ne change pas leurs soldes. */
    const TYPES_INSTANTANES = ['creances'];

    /** Définition de chaque chiffre, en une ligne, affichée telle quelle sous l'indicateur. */
    const DEFINITIONS = [
        'ventes' => 'Commandes confirmées ou clôturées dans la période (date de confirmation), retours contrôlés déduits. Les commandes en attente ou annulées ne comptent pas.',
        'panier' => 'Montant vendu divisé par le nombre de ventes de la période.',
        'encaissements' => 'Paiements reçus dans la période (date du paiement) moins les remboursements, quelle que soit la date de la vente. Ce n\'est pas le montant vendu.',
        'marge' => 'Articles sortis du stock dans la période : prix de vente net de remise et de retours, moins leur coût de revient, pertes sur retours endommagés comprises. Frais de livraison non compris.',
        'cout' => 'Coût de revient (coût moyen pondéré, frais d\'approvisionnement compris) figé à la sortie du stock. Seules les unités retournées ET remises en stock en sont déduites : celles qui reviennent endommagées restent dans le coût.',
        'pertes_retours' => 'Unités retournées par les clients et constatées endommagées au contrôle : elles ne reviennent pas en stock et ne sont plus vendues. Leur coût de revient est compris dans le coût des articles vendus ci-dessus (il réduit la marge).',
        'resultat' => 'Marge commerciale moins les charges de la période : dépenses constatées (payées ou non) et rémunérations dues. Estimation de gestion, pas un résultat comptable.',
        'charges' => 'Dépenses non annulées datées dans la période et rémunérations dont la période se termine dans l\'intervalle. Avances, règlements fournisseurs, retraits, transferts et remboursements clients ne sont pas des charges : ils sont déjà comptés ailleurs.',
        'tresorerie' => 'Solde de chaque caisse et compte à cet instant, par devise.',
        'tresorerie_total' => 'Photographie à l\'instant : les soldes en francs et en dollars sont réunis au taux du jour, pas au taux des opérations.',
        'mouvements' => 'Entrées et sorties de caisse de la période. Apports et retraits du propriétaire, transferts entre caisses et soldes initiaux sont comptés à part.',
        'creances_clients' => 'Ventes non annulées dont le reste à payer est positif : (total − retours) − (encaissé − remboursé), à ce jour.',
        'a_rembourser' => 'Ventes où le client a payé plus que ce qu\'il doit (retour après paiement) et ventes annulées dont l\'acompte n\'a pas été rendu.',
        'dettes_fournisseurs' => 'Approvisionnements ni brouillon ni annulés : articles (moins ceux refusés au contrôle) + frais − déjà payé, à ce jour.',
        'remunerations_dues' => 'Rémunérations restant à payer : total dû − avances imputées − déjà payé.',
        'depenses_dues' => 'Dépenses non annulées dont le règlement est incomplet.',
        'stocks_faibles' => 'Variantes non archivées dont le disponible (physique − réservé) est au seuil d\'alerte ou en dessous ; rupture : plus rien de disponible.',
        'meilleures_ventes' => 'Quantités et chiffre des commandes confirmées dans la période, retours et remises déduits, par variante.',
        'livraisons_attente' => 'Livraisons à préparer, prêtes, en cours ou en échec (à reprogrammer ou à retourner).',
        'receptions_attendues' => 'Achats enregistrés dont toute la marchandise n\'est pas encore reçue.',
        'valeur_stock' => 'Stock physique × coût de revient de chaque variante, à cet instant.',
        'livreurs' => 'Argent reçu des clients par chaque livreur, reversé à la caisse, et reste à reverser (cumul depuis le début, à ce jour), par devise.',
    ];

    const CANAUX = ['boutique' => 'Boutique', 'telephone' => 'Téléphone', 'whatsapp' => 'WhatsApp', 'autre' => 'Autre'];
    const MODES_REMISE = ['boutique' => 'À la boutique', 'livraison' => 'Livraison'];
    const RECEPTEURS = ['caisse' => 'Reçu en caisse', 'livreur' => 'Reçu par un livreur'];

    /** Nombre de lignes affichées à l'écran par tableau d'un rapport détaillé ; l'export CSV les contient toutes. */
    const LIGNES_ECRAN = 300;

    // ------------------------------------------------------------------ Outils de requête

    private static function lignes(string $sql, array $valeurs = []): array {
        $st = bdd()->prepare($sql);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    private static function ligne(string $sql, array $valeurs = []): array {
        return self::lignes($sql, $valeurs)[0] ?? [];
    }

    private static function compte(string $sql, array $valeurs = []): int {
        $st = bdd()->prepare($sql);
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /**
     * Expression SQL d'un montant converti dans la devise principale au taux de SA ligne, arrondi au centime :
     * le même calcul que convertir(), fait par la base. $montant, $devise, $taux sont des colonnes écrites dans le code.
     */
    private static function conv(string $montant, string $devise = 'devise', string $taux = 'taux'): string {
        return devise_principale() === 'CDF'
            ? "ROUND(CASE WHEN $devise = 'CDF' THEN $montant ELSE ($montant) * $taux END, 2)"
            : "ROUND(CASE WHEN $devise = 'USD' THEN $montant ELSE ($montant) / NULLIF($taux, 0) END, 2)";
    }

    /** Condition « colonne dans la période » ; valeurs à fournir : [$du, $au]. */
    private static function entre(string $colonne): string {
        return "$colonne >= ? AND $colonne < ? + INTERVAL 1 DAY";
    }

    /**
     * Chiffre d'affaires d'une ligne de vente (alias l, vente v), dans la devise de la vente : quantité × prix unitaire,
     * diminué de la remise de la vente au prorata. La multiplication précède la division pour ne rien perdre en précision.
     */
    private static function caLigne(string $quantite): string {
        return "CASE WHEN v.sous_total > 0 THEN ($quantite) * l.prix_unitaire * (v.sous_total - v.remise) / v.sous_total
                     ELSE ($quantite) * l.prix_unitaire END";
    }

    /**
     * Frais de livraison réellement dus d'une vente (alias facultatif) : les frais annulés par le contrôle d'un retour
     * (livraison jamais aboutie, tout est revenu) sont la part de total_retours au-delà des marchandises.
     */
    private static function fraisDus(string $alias = ''): string {
        return "({$alias}frais_livraison - GREATEST({$alias}total_retours - ({$alias}sous_total - {$alias}remise), 0))";
    }

    /** Additionne une colonne de lignes déjà lues (totaux d'un rapport = somme de ses lignes). */
    private static function somme(array $lignes, string $cle): float {
        return round(array_sum(array_map(fn($l) => (float) $l[$cle], $lignes)), 2);
    }

    /** Sommes d'une colonne par devise d'origine : ['USD' => 312.0, 'CDF' => 56000.0] (devises sans montant omises). */
    private static function parDevise(array $lignes, string $cle, string $devise = 'devise'): array {
        $totaux = [];
        foreach ($lignes as $l) {
            $totaux[$l[$devise]] = round(($totaux[$l[$devise]] ?? 0) + (float) $l[$cle], 2);
        }
        krsort($totaux);   // USD avant CDF
        return $totaux;
    }

    /** « 312 $ + 56 000 FC » ; « — » sans montant. */
    public static function texteDevises(array $par_devise): string {
        $parties = [];
        foreach ($par_devise as $devise => $montant) {
            if (abs((float) $montant) >= 0.005) {
                $parties[] = argent($montant, $devise);
            }
        }
        return $parties ? implode(' + ', $parties) : '—';
    }

    // ------------------------------------------------------------------ 1. Ventes (montant vendu)

    /**
     * Ventes confirmées ou clôturées dont la confirmation tombe dans la période : Σ (total − retours), au taux de chaque vente.
     * Renvoie nombre, montant, brut, retours, frais_livraison, panier_moyen, par_devise [devise => [nombre, montant d'origine]].
     * « retours » comprend les frais de livraison annulés (livraison jamais aboutie, tout est revenu) ; « frais_livraison »
     * ne compte que les frais restés dus : montant = brut − retours reste la somme de ce que les clients doivent.
     */
    public static function ventes(string $du, string $au): array {
        $condition = "boutique_id = ? AND statut IN ('confirmee', 'cloturee') AND " . self::entre('confirme_le');
        $valeurs = [boutique_id(), $du, $au];
        $r = self::ligne('SELECT COUNT(*) AS nombre, COALESCE(SUM(' . self::conv('total') . '), 0) AS brut,
                                 COALESCE(SUM(' . self::conv('total_retours') . '), 0) AS retours,
                                 COALESCE(SUM(' . self::conv(self::fraisDus()) . "), 0) AS frais_livraison
                          FROM ventes WHERE $condition", $valeurs);
        $par_devise = [];
        foreach (self::lignes("SELECT devise, COUNT(*) AS nombre, SUM(total - total_retours) AS montant FROM ventes
                               WHERE $condition GROUP BY devise ORDER BY devise DESC", $valeurs) as $l) {
            $par_devise[$l['devise']] = ['nombre' => (int) $l['nombre'], 'montant' => (float) $l['montant']];
        }
        krsort($par_devise);   // USD avant CDF
        $nombre = (int) $r['nombre'];
        $montant = round((float) $r['brut'] - (float) $r['retours'], 2);
        return [
            'devise' => devise_principale(), 'nombre' => $nombre, 'montant' => $montant, 'brut' => (float) $r['brut'],
            'retours' => (float) $r['retours'], 'frais_livraison' => (float) $r['frais_livraison'],
            'panier_moyen' => $nombre ? round($montant / $nombre, 2) : 0.0, 'par_devise' => $par_devise,
        ];
    }

    /**
     * Montant vendu jour par jour (même définition que ventes()), jours sans vente compris :
     * [['jour' => 'AAAA-MM-JJ', 'nombre' => n, 'montant' => x], …]. Sert au graphique du tableau de bord.
     */
    public static function ventesParJour(string $du, string $au): array {
        $lus = [];
        foreach (self::lignes('SELECT DATE(confirme_le) AS jour, COUNT(*) AS nombre,
                                      SUM(' . self::conv('total') . ') - SUM(' . self::conv('total_retours') . ") AS montant
                               FROM ventes WHERE boutique_id = ? AND statut IN ('confirmee', 'cloturee') AND " . self::entre('confirme_le') . '
                               GROUP BY DATE(confirme_le)', [boutique_id(), $du, $au]) as $l) {
            $lus[$l['jour']] = $l;
        }
        $jours = [];
        for ($d = new DateTimeImmutable($du), $fin = new DateTimeImmutable($au); $d <= $fin; $d = $d->modify('+1 day')) {
            $cle = $d->format('Y-m-d');
            $jours[] = ['jour' => $cle, 'nombre' => (int) ($lus[$cle]['nombre'] ?? 0), 'montant' => round((float) ($lus[$cle]['montant'] ?? 0), 2)];
        }
        return $jours;
    }

    // ------------------------------------------------------------------ 2. Encaissements

    /**
     * Paiements datés dans la période : encaissements − remboursements, au taux de chaque paiement.
     * Renvoie encaisse, rembourse, net, nombre, par_moyen [moyen => net], par_recepteur ['caisse' | 'livreur' => net],
     * par_devise [devise => ['encaisse' => …, 'rembourse' => …]] (montants d'origine).
     */
    public static function encaissements(string $du, string $au): array {
        $r = ['devise' => devise_principale(), 'encaisse' => 0.0, 'rembourse' => 0.0, 'net' => 0.0, 'nombre' => 0,
              'par_moyen' => array_fill_keys(array_keys(MOYENS_PAIEMENT), 0.0), 'par_recepteur' => ['caisse' => 0.0, 'livreur' => 0.0], 'par_devise' => []];
        foreach (self::lignes('SELECT sens, moyen, recu_par, devise, COUNT(*) AS nombre, SUM(montant) AS montant, SUM(' . self::conv('montant') . ') AS principal
                               FROM paiements WHERE boutique_id = ? AND ' . self::entre('date_paiement') . '
                               GROUP BY sens, moyen, recu_par, devise', [boutique_id(), $du, $au]) as $l) {
            $signe = $l['sens'] === 'remboursement' ? -1 : 1;
            $cle = $signe > 0 ? 'encaisse' : 'rembourse';
            $r[$cle] += (float) $l['principal'];
            $r['nombre'] += (int) $l['nombre'];
            $r['par_moyen'][$l['moyen']] = ($r['par_moyen'][$l['moyen']] ?? 0) + $signe * (float) $l['principal'];
            $r['par_recepteur'][$l['recu_par']] = ($r['par_recepteur'][$l['recu_par']] ?? 0) + $signe * (float) $l['principal'];
            $r['par_devise'][$l['devise']][$cle] = ($r['par_devise'][$l['devise']][$cle] ?? 0) + (float) $l['montant'];
        }
        foreach ($r['par_devise'] as $devise => $x) {
            $r['par_devise'][$devise] = ['encaisse' => round($x['encaisse'] ?? 0, 2), 'rembourse' => round($x['rembourse'] ?? 0, 2)];
        }
        krsort($r['par_devise']);
        $r['encaisse'] = round($r['encaisse'], 2);
        $r['rembourse'] = round($r['rembourse'], 2);
        $r['net'] = round($r['encaisse'] - $r['rembourse'], 2);
        $r['par_moyen'] = array_map(fn($x) => round($x, 2), $r['par_moyen']);
        $r['par_recepteur'] = array_map(fn($x) => round($x, 2), $r['par_recepteur']);
        return $r;
    }

    // ------------------------------------------------------------------ 3. Marge commerciale

    /**
     * Colonnes d'une ligne sortie du stock, en devise principale, arrondies au centime :
     * [chiffre d'affaires, coût, quantité retournée endommagée, coût de ces unités endommagées].
     * Le chiffre d'affaires exclut toutes les unités retournées. Le coût, lui, n'exclut que celles qui sont REVENUES EN
     * STOCK (retour_lignes.quantite_reintegree des retours contrôlés) : une unité retournée endommagée n'est plus vendue
     * mais ne retourne pas en stock non plus — son coût est une perte, qui reste dans le coût des articles vendus.
     */
    private static function colonnesMarge(): array {
        $quantite = 'l.quantite_sortie - l.quantite_retournee';
        $controle = fn(string $colonne) => "(SELECT COALESCE(SUM(rl.$colonne), 0) FROM retour_lignes rl JOIN retours rt ON rt.id = rl.retour_id
                                             WHERE rl.vente_ligne_id = l.id AND rt.statut = 'controle')";
        $endommagees = $controle('quantite_endommagee');
        return [self::conv(self::caLigne($quantite), 'v.devise', 'v.taux'),
                'ROUND((l.quantite_sortie - ' . $controle('quantite_reintegree') . ') * l.cout_unitaire, 2)',
                $endommagees, "ROUND($endommagees * l.cout_unitaire, 2)"];
    }

    /**
     * Lignes sorties du stock dans la période (ventes.sortie_le), vente non annulée :
     * chiffre d'affaires net de remise et de retours − coût de revient figé à la sortie (unités remises en stock déduites).
     * Renvoie ca, cout, marge, taux (% du chiffre d'affaires), quantite, ventes, frais_livraison (hors marge, pour mémoire),
     * pertes_retours ['quantite', 'cout'] : unités retournées endommagées, DÉJÀ comprises dans « cout ».
     */
    public static function marge(string $du, string $au): array {
        [$ca, $cout, $endommagees, $perte] = self::colonnesMarge();
        $r = self::ligne("SELECT COUNT(DISTINCT v.id) AS ventes, COALESCE(SUM(l.quantite_sortie - l.quantite_retournee), 0) AS quantite,
                                 COALESCE(SUM($ca), 0) AS ca, COALESCE(SUM($cout), 0) AS cout,
                                 COALESCE(SUM($endommagees), 0) AS pertes_quantite, COALESCE(SUM($perte), 0) AS pertes_cout
                          FROM vente_lignes l JOIN ventes v ON v.id = l.vente_id
                          WHERE v.boutique_id = ? AND v.statut <> 'annulee' AND l.quantite_sortie > 0 AND " . self::entre('v.sortie_le'),
                         [boutique_id(), $du, $au]);
        $frais = self::ligne('SELECT COALESCE(SUM(' . self::conv(self::fraisDus()) . "), 0) AS frais FROM ventes
                              WHERE boutique_id = ? AND statut <> 'annulee' AND " . self::entre('sortie_le'), [boutique_id(), $du, $au]);
        $chiffre = round((float) $r['ca'], 2);
        $couts = round((float) $r['cout'], 2);
        return [
            'devise' => devise_principale(), 'ca' => $chiffre, 'cout' => $couts, 'marge' => round($chiffre - $couts, 2),
            'taux' => abs($chiffre) >= 0.005 ? round(100 * ($chiffre - $couts) / $chiffre, 1) : null,
            'quantite' => (int) $r['quantite'], 'ventes' => (int) $r['ventes'], 'frais_livraison' => round((float) $frais['frais'], 2),
            'pertes_retours' => ['quantite' => (int) $r['pertes_quantite'], 'cout' => round((float) $r['pertes_cout'], 2)],
        ];
    }

    // ------------------------------------------------------------------ 4. Résultat de gestion estimé

    /**
     * Marge commerciale − charges de la période, sans double comptage.
     * Charges = dépenses non annulées (date_depense dans la période, montant constaté, payé ou non)
     *         + rémunérations (total_du) dont la période se termine dans l'intervalle (date_fin, à défaut date de saisie).
     * Ne sont PAS des charges : les avances aux agents (déjà dans la rémunération sur laquelle elles sont imputées), les
     * règlements fournisseurs et les frais d'approvisionnement (dans le coût des articles vendus), les retraits du
     * propriétaire, les transferts, les remboursements clients (déjà en moins des ventes). Ils sont renvoyés dans
     * « pour_memoire » pour que la personne voie qu'ils existent et pourquoi ils ne sont pas retranchés.
     */
    public static function resultat(string $du, string $au): array {
        $marge = self::marge($du, $au);
        $categories = self::lignes("SELECT COALESCE(c.nom, 'Sans catégorie') AS categorie, COUNT(*) AS nombre, SUM(" . self::conv('d.montant', 'd.devise', 'd.taux') . ") AS montant
                                    FROM depenses d LEFT JOIN depense_categories c ON c.id = d.categorie_id
                                    WHERE d.boutique_id = ? AND d.statut <> 'annulee' AND d.date_depense BETWEEN ? AND ?
                                    GROUP BY COALESCE(c.nom, 'Sans catégorie') ORDER BY montant DESC", [boutique_id(), $du, $au]);
        $categories = array_map(fn($c) => ['categorie' => $c['categorie'], 'nombre' => (int) $c['nombre'], 'montant' => (float) $c['montant']], $categories);
        $depenses = self::somme($categories, 'montant');
        $rem = self::ligne('SELECT COUNT(*) AS nombre, COALESCE(SUM(' . self::conv('total_du') . '), 0) AS montant FROM remunerations
                            WHERE boutique_id = ? AND COALESCE(date_fin, DATE(cree_le)) BETWEEN ? AND ?', [boutique_id(), $du, $au]);
        $remunerations = round((float) $rem['montant'], 2);
        $charges = round($depenses + $remunerations, 2);

        $natures = self::mouvementsParNature($du, $au)['par_nature'];
        $memoire = [];
        foreach (['avance_agent' => 'Avances aux agents (déjà comprises dans les rémunérations)',
                  'achat' => 'Règlements aux fournisseurs (déjà dans le coût des articles vendus)',
                  'remboursement_client' => 'Remboursements aux clients (déjà en moins des ventes)',
                  'retrait' => 'Retraits du propriétaire', 'transfert' => 'Transferts entre caisses'] as $nature => $libelle) {
            if (($natures[$nature]['sorties'] ?? 0) >= 0.005) {
                $memoire[] = ['nature' => $nature, 'libelle' => $libelle, 'montant' => $natures[$nature]['sorties']];
            }
        }
        return [
            'devise' => devise_principale(), 'marge' => $marge, 'depenses' => $depenses, 'depenses_nombre' => array_sum(array_column($categories, 'nombre')),
            'depenses_par_categorie' => $categories, 'remunerations' => $remunerations, 'remunerations_nombre' => (int) $rem['nombre'],
            'charges' => $charges, 'resultat' => round($marge['marge'] - $charges, 2), 'pour_memoire' => $memoire,
        ];
    }

    // ------------------------------------------------------------------ 5. Trésorerie

    /**
     * Soldes à l'instant (Tresorerie::caisses) : par caisse, par devise, et total réuni AU TAUX DU JOUR (seule exception
     * à la règle du taux d'opération, à libeller comme telle). Mouvements de la période par nature.
     */
    public static function tresorerie(string $du, string $au): array {
        $caisses = Tresorerie::caisses(false);
        $par_devise = [];
        $total = 0.0;
        foreach ($caisses as $c) {
            $par_devise[$c['devise']] = round(($par_devise[$c['devise']] ?? 0) + (float) $c['solde'], 2);
            $total += convertir($c['solde'], $c['devise'], devise_principale(), taux_du_jour());
        }
        krsort($par_devise);
        return ['devise' => devise_principale(), 'caisses' => $caisses, 'par_devise' => $par_devise, 'total_jour' => round($total, 2),
                'taux_jour' => taux_du_jour(), 'mouvements' => self::mouvementsParNature($du, $au)];
    }

    /**
     * Mouvements de caisse de la période, par nature, en devise principale au taux de chaque mouvement.
     * Renvoie par_nature [nature => ['libelle', 'entrees', 'sorties', 'nombre']], entrees et sorties d'activité (hors
     * apports, retraits, transferts et soldes initiaux), apports, retraits, transferts.
     */
    public static function mouvementsParNature(string $du, string $au): array {
        $par_nature = [];
        foreach (self::lignes('SELECT nature, sens, COUNT(*) AS nombre, SUM(' . self::conv('montant') . ') AS principal
                               FROM caisse_mouvements WHERE boutique_id = ? AND ' . self::entre('date_operation') . '
                               GROUP BY nature, sens', [boutique_id(), $du, $au]) as $l) {
            $par_nature[$l['nature']] ??= ['libelle' => Tresorerie::NATURES[$l['nature']] ?? $l['nature'], 'entrees' => 0.0, 'sorties' => 0.0, 'nombre' => 0];
            $par_nature[$l['nature']][$l['sens'] === 'entree' ? 'entrees' : 'sorties'] += round((float) $l['principal'], 2);
            $par_nature[$l['nature']]['nombre'] += (int) $l['nombre'];
        }
        // Même ordre que la liste des natures de la trésorerie.
        $par_nature = array_replace(array_intersect_key(array_flip(array_keys(Tresorerie::NATURES)), $par_nature), $par_nature);
        $r = ['devise' => devise_principale(), 'par_nature' => $par_nature, 'entrees' => 0.0, 'sorties' => 0.0, 'apports' => 0.0, 'retraits' => 0.0, 'transferts' => 0.0];
        foreach ($par_nature as $nature => $n) {
            if ($nature === 'apport') {
                $r['apports'] += $n['entrees'] - $n['sorties'];
            } elseif ($nature === 'retrait') {
                $r['retraits'] += $n['sorties'] - $n['entrees'];
            } elseif ($nature === 'transfert') {
                $r['transferts'] += $n['sorties'];
            } elseif ($nature !== 'solde_initial') {
                $r['entrees'] += $n['entrees'];
                $r['sorties'] += $n['sorties'];
            }
        }
        foreach (['entrees', 'sorties', 'apports', 'retraits', 'transferts'] as $cle) {
            $r[$cle] = round($r[$cle], 2);
        }
        return $r;
    }

    // ------------------------------------------------------------------ 6. Créances et dettes (à ce jour)

    /** Un bloc de soldes : lignes, nombre, totaux par devise d'origine, et total en devise principale au taux de chaque document. */
    private static function bloc(array $lignes, string $cle = 'reste', string $cle_principal = 'reste_principal'): array {
        return ['lignes' => $lignes, 'nombre' => count($lignes), 'par_devise' => self::parDevise($lignes, $cle),
                'principal' => self::somme($lignes, $cle_principal)];
    }

    /**
     * Soldes à ce jour, chacun par devise : clients (reste à payer), à rembourser aux clients, fournisseurs,
     * rémunérations, dépenses, argent chez les livreurs. Chaque bloc : lignes, nombre, par_devise, principal.
     */
    public static function creances(): array {
        $b = boutique_id();
        $reste = '(v.total - v.total_retours) - (v.montant_encaisse - v.montant_rembourse)';
        $client = "COALESCE(NULLIF(c.nom, ''), NULLIF(v.client_nom, ''), 'Client de passage')";
        $colonnes_vente = "v.id, v.numero, v.client_id, $client AS client, v.client_telephone, v.statut, v.statut_paiement, v.devise, v.taux,
                           COALESCE(v.confirme_le, v.cree_le) AS date_vente, DATEDIFF(CURDATE(), COALESCE(v.confirme_le, v.cree_le)) AS anciennete,
                           v.total - v.total_retours AS net, v.montant_encaisse - v.montant_rembourse AS paye";
        $clients = self::lignes("SELECT $colonnes_vente, $reste AS reste, " . self::conv($reste, 'v.devise', 'v.taux') . " AS reste_principal
                                 FROM ventes v LEFT JOIN clients c ON c.id = v.client_id AND c.boutique_id = v.boutique_id
                                 WHERE v.boutique_id = ? AND v.statut <> 'annulee' AND $reste > 0.004
                                 ORDER BY COALESCE(v.confirme_le, v.cree_le), v.id", [$b]);

        // Vente annulée : plus rien n'est dû par le client, tout ce qu'il a versé et qui n'a pas été rendu lui est dû.
        $du_client = "CASE WHEN v.statut = 'annulee' THEN v.montant_encaisse - v.montant_rembourse ELSE -($reste) END";
        $a_rembourser = self::lignes("SELECT $colonnes_vente, $du_client AS reste, " . self::conv($du_client, 'v.devise', 'v.taux') . " AS reste_principal
                                      FROM ventes v LEFT JOIN clients c ON c.id = v.client_id AND c.boutique_id = v.boutique_id
                                      WHERE v.boutique_id = ? AND $du_client > 0.004
                                      ORDER BY COALESCE(v.confirme_le, v.cree_le), v.id", [$b]);

        // Ce qui est refusé au contrôle n'est pas dû au fournisseur (même formule que Appro::reste).
        $du_fournisseur = 'a.total_articles - a.total_refuse + a.total_frais - a.montant_paye';
        $fournisseurs = self::lignes("SELECT a.id, a.numero, a.date_achat, a.statut, a.devise, a.taux, a.fournisseur_id, COALESCE(f.nom, 'Sans fournisseur') AS fournisseur,
                                             a.total_articles - a.total_refuse + a.total_frais AS total, a.montant_paye AS paye, DATEDIFF(CURDATE(), a.date_achat) AS anciennete,
                                             $du_fournisseur AS reste, " . self::conv($du_fournisseur, 'a.devise', 'a.taux') . " AS reste_principal
                                      FROM appros a LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id AND f.boutique_id = a.boutique_id
                                      WHERE a.boutique_id = ? AND a.statut NOT IN ('brouillon', 'annule') AND $du_fournisseur > 0.004
                                      ORDER BY a.date_achat, a.id", [$b]);

        $du_agent = 'r.total_du - r.avances_deduites - r.montant_paye';
        $remunerations = self::lignes("SELECT r.id, r.agent_id, g.nom AS agent, r.periode, r.date_fin, r.statut, r.devise, r.taux, r.total_du, r.avances_deduites, r.montant_paye AS paye,
                                              $du_agent AS reste, " . self::conv($du_agent, 'r.devise', 'r.taux') . " AS reste_principal
                                       FROM remunerations r JOIN agents g ON g.id = r.agent_id
                                       WHERE r.boutique_id = ? AND $du_agent > 0.004 ORDER BY COALESCE(r.date_fin, DATE(r.cree_le)), r.id", [$b]);

        $du_depense = 'd.montant - d.montant_paye';
        $depenses = self::lignes("SELECT d.id, d.date_depense, d.beneficiaire, d.motif, COALESCE(c.nom, 'Sans catégorie') AS categorie, d.statut, d.devise, d.taux,
                                         d.montant, d.montant_paye AS paye, $du_depense AS reste, " . self::conv($du_depense, 'd.devise', 'd.taux') . " AS reste_principal
                                  FROM depenses d LEFT JOIN depense_categories c ON c.id = d.categorie_id
                                  WHERE d.boutique_id = ? AND d.statut <> 'annulee' AND $du_depense > 0.004 ORDER BY d.date_depense, d.id", [$b]);

        $bloc_clients = self::bloc($clients);
        // Regroupement par client et par devise, le plus ancien dû d'abord.
        $par_client = [];
        foreach ($clients as $l) {
            $cle = ($l['client_id'] !== null ? 'c' . $l['client_id'] : 'n' . mb_strtolower($l['client'])) . '|' . $l['devise'];
            $par_client[$cle] ??= ['client_id' => $l['client_id'], 'client' => $l['client'], 'telephone' => $l['client_telephone'], 'devise' => $l['devise'],
                                   'ventes' => 0, 'reste' => 0.0, 'reste_principal' => 0.0, 'anciennete' => 0];
            $par_client[$cle]['ventes']++;
            $par_client[$cle]['reste'] = round($par_client[$cle]['reste'] + (float) $l['reste'], 2);
            $par_client[$cle]['reste_principal'] = round($par_client[$cle]['reste_principal'] + (float) $l['reste_principal'], 2);
            $par_client[$cle]['anciennete'] = max($par_client[$cle]['anciennete'], (int) $l['anciennete']);
        }
        usort($par_client, fn($x, $y) => $y['reste_principal'] <=> $x['reste_principal']);
        $bloc_clients['par_client'] = $par_client;
        // Les commandes en attente de confirmation sont comprises dans le total : leur part est donnée pour être lisible.
        $en_attente = array_values(array_filter($clients, fn($l) => $l['statut'] === 'en_attente'));
        $bloc_clients['en_attente'] = ['nombre' => count($en_attente), 'par_devise' => self::parDevise($en_attente, 'reste'), 'principal' => self::somme($en_attente, 'reste_principal')];

        $livreurs = array_values(array_filter(self::soldesLivreurs(), fn($l) => abs($l['reste']) >= 0.005));
        return [
            'devise' => devise_principale(), 'clients' => $bloc_clients, 'a_rembourser' => self::bloc($a_rembourser),
            'fournisseurs' => self::bloc($fournisseurs), 'remunerations' => self::bloc($remunerations), 'depenses' => self::bloc($depenses),
            'livreurs' => ['lignes' => $livreurs, 'nombre' => count($livreurs), 'par_devise' => self::parDevise($livreurs, 'reste')],
        ];
    }

    /** Restes à payer des clients, pour le tableau de bord : nombre de ventes et totaux par devise (même définition que creances()). */
    public static function restesClients(): array {
        $reste = '(total - total_retours) - (montant_encaisse - montant_rembourse)';
        $lignes = self::lignes("SELECT devise, COUNT(*) AS nombre, SUM($reste) AS reste FROM ventes
                                WHERE boutique_id = ? AND statut <> 'annulee' AND $reste > 0.004 GROUP BY devise", [boutique_id()]);
        return ['nombre' => array_sum(array_map(fn($l) => (int) $l['nombre'], $lignes)), 'par_devise' => self::parDevise($lignes, 'reste')];
    }

    // ------------------------------------------------------------------ 7. Activité et stocks

    /**
     * Variantes à réapprovisionner (ni la variante ni son article ne sont archivés) :
     *   « faible »  : seuil d'alerte > 0 et disponible ≤ seuil ;
     *   « rupture » : plus rien de disponible (disponible ≤ 0), avec ou sans seuil.
     * Chaque ligne porte faible (0/1) et rupture (0/1) ; les ruptures viennent en tête.
     */
    public static function stocksFaibles(): array {
        $dispo = 'v.stock_physique - v.stock_reserve';
        return self::lignes("SELECT v.id, v.article_id, a.reference, a.designation, v.taille, v.couleur, v.stock_physique, v.stock_reserve,
                                    $dispo AS disponible, v.seuil_alerte, (v.seuil_alerte > 0 AND $dispo <= v.seuil_alerte) AS faible, ($dispo <= 0) AS rupture
                             FROM variantes v JOIN articles a ON a.id = v.article_id
                             WHERE v.boutique_id = ? AND v.archive = 0 AND a.archive = 0 AND ((v.seuil_alerte > 0 AND $dispo <= v.seuil_alerte) OR $dispo <= 0)
                             ORDER BY $dispo, a.designation, v.taille, v.couleur", [boutique_id()]);
    }

    /**
     * Meilleures ventes de la période, par variante : commandes confirmées ou clôturées (date de confirmation, comme
     * l'indicateur Ventes), quantités et chiffre nets de retours et de remise, en devise principale.
     */
    public static function meilleuresVentes(string $du, string $au, int $limite = 10, bool $par_article = false): array {
        $quantite = 'l.quantite - l.quantite_retournee';
        $groupe = $par_article ? 'a.id, a.reference, a.designation' : 'vr.id, a.id, a.reference, a.designation, vr.taille, vr.couleur';
        $colonnes = $par_article ? "a.id AS article_id, a.reference, a.designation, '' AS taille, '' AS couleur, NULL AS variante_id"
                                 : 'a.id AS article_id, a.reference, a.designation, vr.taille, vr.couleur, vr.id AS variante_id';
        return self::lignes("SELECT $colonnes, SUM($quantite) AS quantite, SUM(" . self::conv(self::caLigne($quantite), 'v.devise', 'v.taux') . ") AS chiffre
                             FROM vente_lignes l JOIN ventes v ON v.id = l.vente_id JOIN variantes vr ON vr.id = l.variante_id JOIN articles a ON a.id = vr.article_id
                             WHERE v.boutique_id = ? AND v.statut IN ('confirmee', 'cloturee') AND " . self::entre('v.confirme_le') . "
                             GROUP BY $groupe HAVING SUM($quantite) > 0
                             ORDER BY chiffre DESC, quantite DESC, a.designation LIMIT " . max(1, $limite), [boutique_id(), $du, $au]);
    }

    /** Livraisons qui attendent une action : à préparer, prêtes, en cours, en échec (vente non annulée). Les échecs d'abord. */
    public static function livraisonsEnAttente(): array {
        return self::lignes("SELECT l.id, l.vente_id, v.numero, l.client_nom, l.telephone, l.commune, l.quartier, l.statut, l.date_prevue,
                                    l.montant_a_encaisser, l.devise, l.livreur_id, u.nom_complet AS livreur, l.cree_le
                             FROM livraisons l JOIN ventes v ON v.id = l.vente_id LEFT JOIN utilisateurs u ON u.id = l.livreur_id
                             WHERE l.boutique_id = ? AND l.statut IN ('a_preparer', 'prete', 'en_cours', 'echec') AND v.statut <> 'annulee'
                             ORDER BY FIELD(l.statut, 'echec', 'en_cours', 'prete', 'a_preparer'), l.date_prevue IS NULL, l.date_prevue, l.id", [boutique_id()]);
    }

    /** Approvisionnements dont la marchandise n'est pas entièrement reçue, avec les quantités achetées, traitées et restantes. */
    public static function approsEnAttente(): array {
        return self::lignes("SELECT a.id, a.numero, a.date_achat, a.statut, a.devise, COALESCE(f.nom, 'Sans fournisseur') AS fournisseur, a.fournisseur_id,
                                    COALESCE(q.quantite, 0) AS quantite, COALESCE(q.recue, 0) AS recue, COALESCE(q.refusee, 0) AS refusee,
                                    COALESCE(q.quantite - q.recue - q.refusee, 0) AS reliquat, DATEDIFF(CURDATE(), a.date_achat) AS anciennete
                             FROM appros a LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id AND f.boutique_id = a.boutique_id
                             LEFT JOIN (SELECT appro_id, SUM(quantite) AS quantite, SUM(quantite_recue) AS recue, SUM(quantite_refusee) AS refusee
                                        FROM appro_lignes WHERE boutique_id = ? GROUP BY appro_id) q ON q.appro_id = a.id
                             WHERE a.boutique_id = ? AND a.statut IN ('achete', 'en_acheminement', 'recu_partiel')
                             ORDER BY a.date_achat, a.id", [boutique_id(), boutique_id()]);
    }

    /** Valeur du stock à l'instant : Σ stock physique × coût de revient (devise principale). À n'afficher qu'avec couts.voir. */
    public static function valeurStock(): array {
        $r = self::ligne('SELECT COALESCE(SUM(ROUND(stock_physique * cout_revient, 2)), 0) AS valeur, COALESCE(SUM(stock_physique), 0) AS pieces,
                                 COALESCE(SUM(stock_reserve), 0) AS reservees, COUNT(*) AS variantes
                          FROM variantes WHERE boutique_id = ? AND stock_physique > 0', [boutique_id()]);
        return ['devise' => devise_principale(), 'valeur' => (float) $r['valeur'], 'pieces' => (int) $r['pieces'],
                'reservees' => (int) $r['reservees'], 'variantes' => (int) $r['variantes']];
    }

    /** Réunit l'indicateur 7. $couts : charger aussi la valeur du stock (permission couts.voir). */
    public static function stocks(string $du, string $au, bool $couts = false): array {
        $a_reappro = self::stocksFaibles();
        return [
            'devise' => devise_principale(), 'a_reappro' => $a_reappro,
            'faibles' => count(array_filter($a_reappro, fn($l) => (int) $l['faible'] === 1)),
            'ruptures' => count(array_filter($a_reappro, fn($l) => (int) $l['rupture'] === 1)),
            'meilleures_ventes' => self::meilleuresVentes($du, $au, 5),
            'livraisons' => self::livraisonsEnAttente(), 'appros' => self::approsEnAttente(),
            'valeur' => $couts ? self::valeurStock() : null,
        ];
    }

    // ------------------------------------------------------------------ 8. Livreurs

    /**
     * Cumul à ce jour, par livreur et par devise : reçu des clients (paiements recu_par = 'livreur', encaissements),
     * reversé à la caisse (reversements), reste à reverser = reçu − reversé. Avec une période : aussi les montants de la période.
     * Un paiement « reçu par un livreur » sans livreur désigné est rangé sous « Livreur non précisé » pour ne rien perdre.
     */
    private static function soldesLivreurs(?string $du = null, ?string $au = null): array {
        $b = boutique_id();
        $periode = $du !== null && $au !== null;
        $dans = fn(string $colonne) => $periode ? 'SUM(CASE WHEN ' . self::entre($colonne) . ' THEN montant ELSE 0 END)' : '0';
        $bornes = $periode ? [$du, $au] : [];
        $soldes = [];
        $ajouter = function (array $l, string $quoi) use (&$soldes) {
            $cle = (int) $l['livreur_id'] . '|' . $l['devise'];
            $soldes[$cle] ??= ['livreur_id' => (int) $l['livreur_id'], 'devise' => $l['devise'], 'encaisse_periode' => 0.0, 'encaisse_total' => 0.0,
                               'reverse_periode' => 0.0, 'reverse_total' => 0.0];
            $soldes[$cle][$quoi . '_periode'] = (float) $l['periode'];
            $soldes[$cle][$quoi . '_total'] = (float) $l['total'];
        };
        foreach (self::lignes('SELECT COALESCE(livreur_id, 0) AS livreur_id, devise, ' . $dans('date_paiement') . " AS periode, SUM(montant) AS total
                               FROM paiements WHERE boutique_id = ? AND recu_par = 'livreur' AND sens = 'encaissement'
                               GROUP BY COALESCE(livreur_id, 0), devise", [...$bornes, $b]) as $l) {
            $ajouter($l, 'encaisse');
        }
        foreach (self::lignes('SELECT livreur_id, devise, ' . $dans('date_reversement') . ' AS periode, SUM(montant) AS total
                               FROM reversements WHERE boutique_id = ? GROUP BY livreur_id, devise', [...$bornes, $b]) as $l) {
            $ajouter($l, 'reverse');
        }
        foreach ($soldes as $cle => $s) {
            $soldes[$cle]['reste'] = round($s['encaisse_total'] - $s['reverse_total'], 2);
        }
        if ($soldes) {
            $noms = [];
            foreach (self::lignes('SELECT id, nom_complet FROM utilisateurs WHERE boutique_id = ?', [$b]) as $u) {
                $noms[(int) $u['id']] = $u['nom_complet'];
            }
            foreach ($soldes as $cle => $s) {
                $soldes[$cle]['livreur'] = $s['livreur_id'] === 0 ? 'Livreur non précisé' : ($noms[$s['livreur_id']] ?? 'Compte supprimé');
            }
        }
        uasort($soldes, fn($x, $y) => [$x['livreur'], $y['devise']] <=> [$y['livreur'], $x['devise']]);
        return array_values($soldes);
    }

    /** Argent encore chez les livreurs, tous livreurs réunis : [devise => montant], et nombre de livreurs concernés. */
    public static function resteAReverser(): array {
        $lignes = array_filter(self::soldesLivreurs(), fn($l) => abs($l['reste']) >= 0.005);
        return ['par_devise' => self::parDevise($lignes, 'reste'), 'livreurs' => count(array_unique(array_column($lignes, 'livreur_id')))];
    }

    /**
     * Par livreur : livraisons livrées et en échec dans la période, et par devise encaissé / reversé (période et cumul),
     * reste à reverser (cumul à ce jour). Renvoie livreurs [id => ['nom', 'livrees', 'echecs', 'devises' => [...]]],
     * lignes (une par livreur et devise, pour un tableau) et reste_par_devise.
     */
    public static function livreurs(string $du, string $au): array {
        $b = boutique_id();
        $livreurs = [];
        foreach (self::lignes("SELECT id, nom_complet, actif FROM utilisateurs WHERE boutique_id = ? AND FIND_IN_SET('livreur', roles) ORDER BY nom_complet", [$b]) as $u) {
            $livreurs[(int) $u['id']] = ['id' => (int) $u['id'], 'nom' => $u['nom_complet'], 'livrees' => 0, 'echecs' => 0, 'devises' => []];
        }
        $soldes = self::soldesLivreurs($du, $au);
        foreach ($soldes as $s) {
            $livreurs[$s['livreur_id']] ??= ['id' => $s['livreur_id'], 'nom' => $s['livreur'], 'livrees' => 0, 'echecs' => 0, 'devises' => []];
            $livreurs[$s['livreur_id']]['devises'][$s['devise']] = $s;
        }
        // Livrées : remise datée dans la période. Échecs : un événement « echec » horodaté dans la période (une livraison
        // tentée deux fois sans succès compte une fois).
        foreach (self::lignes("SELECT livreur_id, COUNT(*) AS n FROM livraisons
                               WHERE boutique_id = ? AND livreur_id IS NOT NULL AND statut = 'livree' AND " . self::entre('date_remise') . '
                               GROUP BY livreur_id', [$b, $du, $au]) as $l) {
            if (isset($livreurs[(int) $l['livreur_id']])) {
                $livreurs[(int) $l['livreur_id']]['livrees'] = (int) $l['n'];
            }
        }
        foreach (self::lignes("SELECT l.livreur_id, COUNT(DISTINCT l.id) AS n FROM livraison_evenements e JOIN livraisons l ON l.id = e.livraison_id
                               WHERE l.boutique_id = ? AND l.livreur_id IS NOT NULL AND e.statut = 'echec' AND " . self::entre('e.cree_le') . '
                               GROUP BY l.livreur_id', [$b, $du, $au]) as $l) {
            if (isset($livreurs[(int) $l['livreur_id']])) {
                $livreurs[(int) $l['livreur_id']]['echecs'] = (int) $l['n'];
            }
        }
        $lignes = [];
        foreach ($livreurs as $livreur) {
            $devises = $livreur['devises'] ?: [devise_principale() => ['devise' => devise_principale(), 'encaisse_periode' => 0.0, 'encaisse_total' => 0.0,
                                                                        'reverse_periode' => 0.0, 'reverse_total' => 0.0, 'reste' => 0.0]];
            foreach ($devises as $s) {
                $lignes[] = ['livreur_id' => $livreur['id'], 'livreur' => $livreur['nom'], 'livrees' => $livreur['livrees'], 'echecs' => $livreur['echecs'],
                             'devise' => $s['devise'], 'encaisse_periode' => $s['encaisse_periode'], 'reverse_periode' => $s['reverse_periode'],
                             'encaisse_total' => $s['encaisse_total'], 'reverse_total' => $s['reverse_total'], 'reste' => $s['reste']];
            }
        }
        return ['livreurs' => $livreurs, 'lignes' => $lignes, 'reste_par_devise' => self::parDevise($soldes, 'reste'),
                'encaisse_par_devise' => self::parDevise($soldes, 'encaisse_periode'), 'reverse_par_devise' => self::parDevise($soldes, 'reverse_periode'),
                'livrees' => array_sum(array_column($livreurs, 'livrees')), 'echecs' => array_sum(array_column($livreurs, 'echecs'))];
    }

    // ------------------------------------------------------------------ Synthèse (écran Rapports et PDF)

    /**
     * Les huit indicateurs d'une période, calculés une seule fois pour l'écran Rapports et pour la synthèse PDF :
     * les deux affichent donc exactement les mêmes chiffres. Sans $couts (permission couts.voir), ni marge, ni résultat,
     * ni valeur du stock ne sont calculés.
     */
    public static function synthese(string $du, string $au, bool $couts): array {
        $resultat = $couts ? self::resultat($du, $au) : null;
        return [
            'devise' => devise_principale(), 'du' => $du, 'au' => $au, 'couts' => $couts,
            'ventes' => self::ventes($du, $au), 'encaissements' => self::encaissements($du, $au),
            'marge' => $resultat['marge'] ?? null, 'resultat' => $resultat,
            'tresorerie' => self::tresorerie($du, $au), 'creances' => self::creances(),
            'stocks' => self::stocks($du, $au, $couts), 'livreurs' => self::livreurs($du, $au),
        ];
    }

    // ------------------------------------------------------------------ Tableau de bord

    /** Compteurs « à faire » du tableau de bord. $cles : seulement ceux que la personne a le droit de voir. */
    public static function aFaire(array $cles): array {
        $dispo = 'v.stock_physique - v.stock_reserve';
        $requetes = [
            'commandes_en_attente' => "SELECT COUNT(*) FROM ventes WHERE boutique_id = ? AND statut = 'en_attente'",
            // Vente au comptoir confirmée dont la marchandise n'est pas encore sortie du stock.
            'a_remettre' => "SELECT COUNT(*) FROM ventes WHERE boutique_id = ? AND statut = 'confirmee' AND mode_remise = 'boutique' AND sortie_le IS NULL",
            'livraisons_en_attente' => "SELECT COUNT(*) FROM livraisons l JOIN ventes v ON v.id = l.vente_id
                                        WHERE l.boutique_id = ? AND l.statut IN ('a_preparer', 'prete', 'en_cours', 'echec') AND v.statut <> 'annulee'",
            'receptions_attendues' => "SELECT COUNT(*) FROM appros WHERE boutique_id = ? AND statut IN ('achete', 'en_acheminement', 'recu_partiel')",
            'stocks_faibles' => "SELECT COUNT(*) FROM variantes v JOIN articles a ON a.id = v.article_id
                                 WHERE v.boutique_id = ? AND v.archive = 0 AND a.archive = 0 AND v.seuil_alerte > 0 AND $dispo <= v.seuil_alerte",
            'retours_a_controler' => "SELECT COUNT(*) FROM retours WHERE boutique_id = ? AND statut = 'declare'",
            'inventaires_a_valider' => "SELECT COUNT(*) FROM inventaires WHERE boutique_id = ? AND statut = 'brouillon'",
        ];
        $compteurs = [];
        foreach (array_intersect_key($requetes, array_flip($cles)) as $cle => $sql) {
            $compteurs[$cle] = self::compte($sql, [boutique_id()]);
        }
        return $compteurs;
    }

    /** Où en est une boutique neuve : articles créés, réceptions faites, ventes enregistrées (accueil guidé du tableau de bord). */
    public static function demarrage(): array {
        $b = boutique_id();
        return [
            'articles' => self::compte('SELECT COUNT(*) FROM articles WHERE boutique_id = ? AND archive = 0', [$b]),
            'achats' => self::compte("SELECT COUNT(*) FROM appros WHERE boutique_id = ? AND statut <> 'annule'", [$b]),
            'receptions' => self::compte('SELECT COUNT(*) FROM receptions WHERE boutique_id = ?', [$b]),
            'ventes' => self::compte('SELECT COUNT(*) FROM ventes WHERE boutique_id = ?', [$b]),
        ];
    }

    // ------------------------------------------------------------------ Rapports détaillés et exports

    /** Décrit une colonne d'un tableau de rapport. Formats : texte, date, dateheure, entier, montant (devise de la ligne), principal, taux, statut:<domaine>. */
    private static function col(string $cle, string $titre, string $format = 'texte', array $options = []): array {
        return ['cle' => $cle, 'titre' => $titre, 'format' => $format] + $options;
    }

    /**
     * Rapport détaillé d'un type (clés de TYPES) : liste de tableaux
     *   ['cle', 'titre', 'aide', 'colonnes' => [col…], 'lignes' => [une ligne par opération], 'vide' => texte si aucune ligne].
     * Options d'une colonne : 'lien' => [route, clé de l'identifiant], 'total' => true (somme en pied de tableau),
     * 'total_devises' => true (sommes par devise d'origine), 'csv_seul' => true (absente de l'écran), 'devise' => clé de la devise.
     * Les mêmes lignes servent à l'écran et à l'export CSV, où devise et taux d'origine figurent toujours.
     */
    public static function detail(string $type, string $du, string $au, bool $couts = false): array {
        if (in_array($type, self::TYPES_COUTS, true) && !$couts) {
            return [];
        }
        return match ($type) {
            'ventes' => self::detailVentes($du, $au),
            'encaissements' => self::detailEncaissements($du, $au),
            'marge' => self::detailMarge($du, $au),
            'resultat' => self::detailResultat($du, $au),
            'tresorerie' => self::detailTresorerie($du, $au),
            'creances' => self::detailCreances(),
            'stocks' => self::detailStocks($du, $au, $couts),
            'livreurs' => self::detailLivreurs($du, $au),
            default => [],
        };
    }

    private static function detailVentes(string $du, string $au): array {
        $reste = '(v.total - v.total_retours) - (v.montant_encaisse - v.montant_rembourse)';
        $lignes = self::lignes("SELECT v.id, v.numero, v.confirme_le, COALESCE(NULLIF(v.client_nom, ''), 'Client de passage') AS client, v.canal, v.mode_remise,
                                       v.statut, v.statut_paiement, v.statut_livraison, v.devise, v.taux, v.sous_total, v.remise, v.frais_livraison, v.total, v.total_retours,
                                       v.total - v.total_retours AS net, " . self::conv('v.total', 'v.devise', 'v.taux') . ' - ' . self::conv('v.total_retours', 'v.devise', 'v.taux') . " AS net_principal,
                                       v.montant_encaisse - v.montant_rembourse AS paye, $reste AS reste, u.nom_complet AS vendeur
                                FROM ventes v LEFT JOIN utilisateurs u ON u.id = v.vendeur_id
                                WHERE v.boutique_id = ? AND v.statut IN ('confirmee', 'cloturee') AND " . self::entre('v.confirme_le') . '
                                ORDER BY v.confirme_le, v.id', [boutique_id(), $du, $au]);
        foreach ($lignes as &$l) {
            $l['canal'] = self::CANAUX[$l['canal']] ?? $l['canal'];
            $l['mode_remise'] = self::MODES_REMISE[$l['mode_remise']] ?? $l['mode_remise'];
        }
        unset($l);
        return [[
            'cle' => 'ventes', 'titre' => 'Ventes confirmées dans la période', 'aide' => self::DEFINITIONS['ventes'],
            'vide' => 'Aucune vente confirmée dans cette période.', 'lignes' => $lignes,
            'colonnes' => [
                self::col('numero', 'Vente', 'texte', ['lien' => ['vente', 'id']]), self::col('confirme_le', 'Confirmée le', 'dateheure'),
                self::col('client', 'Client'), self::col('canal', 'Canal', 'texte', ['csv_seul' => true]),
                self::col('mode_remise', 'Mode de remise', 'texte', ['csv_seul' => true]), self::col('vendeur', 'Vendeur', 'texte', ['csv_seul' => true]),
                self::col('statut', 'Commande', 'statut:commande', ['csv_seul' => true]), self::col('statut_paiement', 'Paiement', 'statut:paiement'),
                self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                self::col('sous_total', 'Sous-total', 'montant', ['csv_seul' => true]), self::col('remise', 'Remise accordée', 'montant', ['csv_seul' => true]),
                self::col('frais_livraison', 'Frais de livraison', 'montant', ['csv_seul' => true]), self::col('total', 'Total', 'montant'),
                self::col('total_retours', 'Retours', 'montant'), self::col('net', 'Vendu (devise d\'origine)', 'montant', ['csv_seul' => true]),
                self::col('net_principal', 'Vendu (' . devise_principale() . ')', 'principal', ['total' => true]),
                self::col('paye', 'Encaissé net', 'montant', ['csv_seul' => true]), self::col('reste', 'Reste à payer', 'montant', ['total_devises' => true]),
            ],
        ]];
    }

    private static function detailEncaissements(string $du, string $au): array {
        $lignes = self::lignes("SELECT p.id, p.date_paiement, p.vente_id, v.numero, COALESCE(NULLIF(v.client_nom, ''), 'Client de passage') AS client, p.sens, p.moyen,
                                       p.reference, p.recu_par, c.nom AS caisse, l.nom_complet AS livreur, p.montant, p.devise, p.taux, u.nom_complet AS auteur,
                                       " . self::conv('p.montant', 'p.devise', 'p.taux') . ' AS principal
                                FROM paiements p JOIN ventes v ON v.id = p.vente_id LEFT JOIN caisses c ON c.id = p.caisse_id
                                LEFT JOIN utilisateurs l ON l.id = p.livreur_id LEFT JOIN utilisateurs u ON u.id = p.utilisateur_id
                                WHERE p.boutique_id = ? AND ' . self::entre('p.date_paiement') . '
                                ORDER BY p.date_paiement, p.id', [boutique_id(), $du, $au]);
        foreach ($lignes as &$l) {
            $signe = $l['sens'] === 'remboursement' ? -1 : 1;
            $l['montant'] = $signe * (float) $l['montant'];
            $l['principal'] = $signe * (float) $l['principal'];
            $l['sens'] = $signe > 0 ? 'Encaissement' : 'Remboursement';
            $l['moyen'] = MOYENS_PAIEMENT[$l['moyen']] ?? $l['moyen'];
            $l['recu_par'] = $l['recu_par'] === 'livreur' ? 'Livreur : ' . ($l['livreur'] ?? 'non précisé') : ($l['caisse'] ?? 'Caisse');
        }
        unset($l);
        return [[
            'cle' => 'encaissements', 'titre' => 'Paiements de la période', 'aide' => self::DEFINITIONS['encaissements'],
            'vide' => 'Aucun paiement dans cette période.', 'lignes' => $lignes,
            'colonnes' => [
                self::col('date_paiement', 'Date', 'dateheure', ['premiere' => true]), self::col('numero', 'Vente', 'texte', ['lien' => ['vente', 'vente_id']]),
                self::col('client', 'Client'), self::col('sens', 'Opération'), self::col('moyen', 'Moyen'), self::col('recu_par', 'Reçu par'),
                self::col('reference', 'Référence', 'texte', ['csv_seul' => true]), self::col('auteur', 'Saisi par', 'texte', ['csv_seul' => true]),
                self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                self::col('montant', 'Montant', 'montant', ['total_devises' => true]),
                self::col('principal', 'Montant (' . devise_principale() . ')', 'principal', ['total' => true]),
            ],
        ]];
    }

    private static function detailMarge(string $du, string $au): array {
        [$ca, $cout, $endommagees, $perte] = self::colonnesMarge();
        $lignes = self::lignes("SELECT v.id AS vente_id, v.numero, v.sortie_le, v.devise, v.taux, l.designation, l.quantite_sortie, l.quantite_retournee,
                                       l.quantite_sortie - l.quantite_retournee AS quantite, l.prix_unitaire, v.remise AS remise_vente, l.cout_unitaire,
                                       $ca AS ca, $cout AS cout, $endommagees AS quantite_endommagee, $perte AS perte
                                FROM vente_lignes l JOIN ventes v ON v.id = l.vente_id
                                WHERE v.boutique_id = ? AND v.statut <> 'annulee' AND l.quantite_sortie > 0 AND " . self::entre('v.sortie_le') . '
                                ORDER BY v.sortie_le, v.id, l.id', [boutique_id(), $du, $au]);
        foreach ($lignes as &$l) {
            $l['marge'] = round((float) $l['ca'] - (float) $l['cout'], 2);
        }
        unset($l);
        $p = devise_principale();
        // Pertes sur retours endommagés : une ligne par article concerné, quantité et coût (déjà compris dans « Coût » ci-dessus).
        $pertes = array_values(array_filter($lignes, fn($l) => (int) $l['quantite_endommagee'] > 0));
        return [[
            'cle' => 'marge', 'titre' => 'Articles sortis du stock dans la période', 'aide' => self::DEFINITIONS['marge'],
            'vide' => 'Aucun article sorti du stock dans cette période.', 'lignes' => $lignes,
            'colonnes' => [
                self::col('designation', 'Article'), self::col('numero', 'Vente', 'texte', ['lien' => ['vente', 'vente_id']]),
                self::col('sortie_le', 'Sorti le', 'dateheure'), self::col('quantite_sortie', 'Qté sortie', 'entier', ['csv_seul' => true]),
                self::col('quantite_retournee', 'Qté retournée', 'entier', ['csv_seul' => true]),
                self::col('quantite_endommagee', 'dont retournée endommagée', 'entier', ['csv_seul' => true]),
                self::col('quantite', 'Qté nette', 'entier', ['total' => true]),
                self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                self::col('prix_unitaire', 'Prix unitaire', 'montant'), self::col('remise_vente', 'Remise de la vente', 'montant', ['csv_seul' => true]),
                self::col('cout_unitaire', "Coût unitaire ($p)", 'principal', ['csv_seul' => true]),
                self::col('ca', "Chiffre net ($p)", 'principal', ['total' => true]), self::col('cout', "Coût ($p)", 'principal', ['total' => true]),
                self::col('perte', "dont perte sur retour endommagé ($p)", 'principal', ['csv_seul' => true]),
                self::col('marge', "Marge ($p)", 'principal', ['total' => true]),
            ],
        ], [
            'cle' => 'pertes_retours', 'titre' => 'Pertes sur retours endommagés', 'aide' => self::DEFINITIONS['pertes_retours'],
            'vide' => 'Aucun article retourné endommagé parmi les ventes de cette période.', 'lignes' => $pertes,
            'colonnes' => [
                self::col('designation', 'Article'), self::col('numero', 'Vente', 'texte', ['lien' => ['vente', 'vente_id']]),
                self::col('sortie_le', 'Sorti le', 'dateheure'), self::col('quantite_endommagee', 'Qté retournée endommagée', 'entier', ['total' => true]),
                self::col('cout_unitaire', "Coût unitaire ($p)", 'principal'), self::col('perte', "Perte ($p)", 'principal', ['total' => true]),
            ],
        ]];
    }

    private static function detailResultat(string $du, string $au): array {
        $b = boutique_id();
        $charges = [];
        foreach (self::lignes("SELECT d.id, d.date_depense AS date_charge, d.motif, d.beneficiaire, COALESCE(c.nom, 'Sans catégorie') AS categorie, d.statut,
                                      d.montant, d.montant_paye AS paye, d.devise, d.taux, " . self::conv('d.montant', 'd.devise', 'd.taux') . " AS principal
                               FROM depenses d LEFT JOIN depense_categories c ON c.id = d.categorie_id
                               WHERE d.boutique_id = ? AND d.statut <> 'annulee' AND d.date_depense BETWEEN ? AND ?", [$b, $du, $au]) as $l) {
            $charges[] = ['type' => 'Dépense', 'route' => 'depense', 'id' => $l['id'], 'date_charge' => $l['date_charge'], 'libelle' => $l['motif'],
                          'tiers' => $l['beneficiaire'], 'categorie' => $l['categorie'], 'statut' => $l['statut'], 'montant' => $l['montant'], 'paye' => $l['paye'],
                          'devise' => $l['devise'], 'taux' => $l['taux'], 'principal' => $l['principal']];
        }
        foreach (self::lignes('SELECT r.id, r.agent_id, COALESCE(r.date_fin, DATE(r.cree_le)) AS date_charge, r.periode, g.nom AS agent, r.statut, r.total_du,
                                      r.avances_deduites + r.montant_paye AS paye, r.devise, r.taux, ' . self::conv('r.total_du', 'r.devise', 'r.taux') . ' AS principal
                               FROM remunerations r JOIN agents g ON g.id = r.agent_id
                               WHERE r.boutique_id = ? AND COALESCE(r.date_fin, DATE(r.cree_le)) BETWEEN ? AND ?', [$b, $du, $au]) as $l) {
            $charges[] = ['type' => 'Rémunération', 'route' => 'agent', 'id' => $l['agent_id'], 'date_charge' => $l['date_charge'], 'libelle' => 'Rémunération ' . $l['periode'],
                          'tiers' => $l['agent'], 'categorie' => 'Rémunérations', 'statut' => $l['statut'], 'montant' => $l['total_du'], 'paye' => $l['paye'],
                          'devise' => $l['devise'], 'taux' => $l['taux'], 'principal' => $l['principal']];
        }
        usort($charges, fn($x, $y) => [$x['date_charge'], $x['type'], $x['id']] <=> [$y['date_charge'], $y['type'], $y['id']]);
        $memoire = array_map(fn($m) => ['libelle' => $m['libelle'], 'montant' => $m['montant']], self::resultat($du, $au)['pour_memoire']);
        $p = devise_principale();
        return [
            ['cle' => 'charges', 'titre' => 'Charges de la période', 'aide' => self::DEFINITIONS['charges'],
             'vide' => 'Aucune charge constatée dans cette période.', 'lignes' => $charges,
             'colonnes' => [
                 self::col('libelle', 'Charge', 'texte', ['lien_ligne' => true]), self::col('type', 'Nature'), self::col('date_charge', 'Date', 'date'),
                 self::col('tiers', 'Bénéficiaire'), self::col('categorie', 'Catégorie'), self::col('statut', 'Règlement', 'statut:charge'),
                 self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                 self::col('montant', 'Montant', 'montant'), self::col('paye', 'Déjà réglé ou imputé', 'montant', ['csv_seul' => true]),
                 self::col('principal', "Charge ($p)", 'principal', ['total' => true]),
             ]],
            ['cle' => 'memoire', 'titre' => 'Sorties de caisse qui ne sont pas des charges', 'vide' => 'Aucune dans cette période.', 'lignes' => $memoire,
             'aide' => 'Pour mémoire : ces décaissements de la période ne sont pas retranchés du résultat, ils sont déjà comptés ailleurs ou ne concernent pas l\'exploitation.',
             'colonnes' => [self::col('libelle', 'Décaissement'), self::col('montant', "Montant ($p)", 'principal')]],
        ];
    }

    private static function detailTresorerie(string $du, string $au): array {
        $caisses = [];
        foreach (Tresorerie::caisses(false) as $c) {
            if ($c['actif'] || abs((float) $c['solde']) >= 0.005) {
                $caisses[] = ['nom' => $c['nom'], 'type' => Tresorerie::TYPES[$c['type']] ?? $c['type'], 'etat' => $c['actif'] ? 'Active' : 'Désactivée',
                              'devise' => $c['devise'], 'solde' => (float) $c['solde']];
            }
        }
        $mouvements = self::lignes('SELECT m.id, m.date_operation, c.nom AS caisse, m.sens, m.nature, m.motif, m.origine, m.origine_id, m.montant, m.devise, m.taux,
                                           u.nom_complet AS auteur, ' . self::conv('m.montant', 'm.devise', 'm.taux') . ' AS principal
                                    FROM caisse_mouvements m JOIN caisses c ON c.id = m.caisse_id LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                                    WHERE m.boutique_id = ? AND ' . self::entre('m.date_operation') . '
                                    ORDER BY m.date_operation, m.id', [boutique_id(), $du, $au]);
        foreach ($mouvements as &$l) {
            $signe = $l['sens'] === 'sortie' ? -1 : 1;
            $l['montant'] = $signe * (float) $l['montant'];
            $l['principal'] = $signe * (float) $l['principal'];
            $l['sens'] = $signe > 0 ? 'Entrée' : 'Sortie';
            $l['nature'] = Tresorerie::NATURES[$l['nature']] ?? $l['nature'];
        }
        unset($l);
        return [
            ['cle' => 'soldes', 'titre' => 'Soldes à cet instant', 'aide' => self::DEFINITIONS['tresorerie'], 'vide' => 'Aucune caisse.', 'lignes' => $caisses,
             'colonnes' => [self::col('nom', 'Caisse ou compte'), self::col('type', 'Type'), self::col('etat', 'État', 'texte', ['csv_seul' => true]),
                            self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('solde', 'Solde', 'montant', ['total_devises' => true])]],
            ['cle' => 'mouvements', 'titre' => 'Mouvements de la période', 'aide' => self::DEFINITIONS['mouvements'],
             'vide' => 'Aucun mouvement de caisse dans cette période.', 'lignes' => $mouvements,
             'colonnes' => [
                 self::col('date_operation', 'Date', 'dateheure', ['premiere' => true]), self::col('caisse', 'Caisse'), self::col('nature', 'Nature'),
                 self::col('sens', 'Sens', 'texte', ['csv_seul' => true]), self::col('motif', 'Motif'), self::col('auteur', 'Saisi par', 'texte', ['csv_seul' => true]),
                 self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                 self::col('montant', 'Montant', 'montant', ['total_devises' => true]),
                 self::col('principal', 'Montant (' . devise_principale() . ')', 'principal', ['csv_seul' => true]),
             ]],
        ];
    }

    private static function detailCreances(): array {
        $c = self::creances();
        $p = devise_principale();
        $devise = [self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true])];
        $fin = fn(string $titre) => [self::col('reste', $titre, 'montant', ['total_devises' => true]),
                                     self::col('reste_principal', "$titre ($p)", 'principal', ['csv_seul' => true, 'total' => true])];
        $vente = fn(string $titre) => [
            self::col('numero', 'Vente', 'texte', ['lien' => ['vente', 'id']]), self::col('client', 'Client', 'texte', ['lien' => ['client', 'client_id']]),
            self::col('client_telephone', 'Téléphone', 'texte', ['csv_seul' => true]), self::col('date_vente', 'Date', 'dateheure'),
            self::col('anciennete', 'Ancienneté (jours)', 'entier'), self::col('statut', 'Commande', 'statut:commande'), ...$devise,
            self::col('net', 'Total net de retours', 'montant'), self::col('paye', 'Encaissé net', 'montant'), ...$fin($titre),
        ];
        $livreurs = array_map(fn($l) => ['livreur_id' => $l['livreur_id'], 'livreur' => $l['livreur'], 'devise' => $l['devise'],
                                         'encaisse_total' => $l['encaisse_total'], 'reverse_total' => $l['reverse_total'], 'reste' => $l['reste']], $c['livreurs']['lignes']);
        return [
            ['cle' => 'clients', 'titre' => 'Clients : restes à payer', 'aide' => self::DEFINITIONS['creances_clients'], 'vide' => 'Aucun client ne doit d\'argent.',
             'lignes' => $c['clients']['lignes'], 'colonnes' => $vente('Reste à payer')],
            ['cle' => 'a_rembourser', 'titre' => 'Clients : sommes à leur rembourser', 'aide' => self::DEFINITIONS['a_rembourser'], 'vide' => 'Rien à rembourser.',
             'lignes' => $c['a_rembourser']['lignes'], 'colonnes' => $vente('À rembourser')],
            ['cle' => 'fournisseurs', 'titre' => 'Fournisseurs : restes à régler', 'aide' => self::DEFINITIONS['dettes_fournisseurs'], 'vide' => 'Aucune dette envers un fournisseur.',
             'lignes' => $c['fournisseurs']['lignes'],
             'colonnes' => [self::col('numero', 'Achat', 'texte', ['lien' => ['appro', 'id']]), self::col('fournisseur', 'Fournisseur', 'texte', ['lien' => ['fournisseur', 'fournisseur_id']]),
                            self::col('date_achat', 'Date', 'date'), self::col('anciennete', 'Ancienneté (jours)', 'entier'), self::col('statut', 'État', 'statut:appro'), ...$devise,
                            self::col('total', 'Articles + frais', 'montant'), self::col('paye', 'Déjà payé', 'montant'), ...$fin('Reste dû')]],
            ['cle' => 'remunerations', 'titre' => 'Agents : rémunérations restant à payer', 'aide' => self::DEFINITIONS['remunerations_dues'], 'vide' => 'Toutes les rémunérations sont payées.',
             'lignes' => $c['remunerations']['lignes'],
             'colonnes' => [self::col('agent', 'Agent', 'texte', ['lien' => ['agent', 'agent_id']]), self::col('periode', 'Période'), self::col('statut', 'Règlement', 'statut:charge'), ...$devise,
                            self::col('total_du', 'Total dû', 'montant'), self::col('avances_deduites', 'Avances imputées', 'montant'), self::col('paye', 'Déjà payé', 'montant'), ...$fin('Reste à payer')]],
            ['cle' => 'depenses', 'titre' => 'Dépenses restant à payer', 'aide' => self::DEFINITIONS['depenses_dues'], 'vide' => 'Toutes les dépenses sont payées.',
             'lignes' => $c['depenses']['lignes'],
             'colonnes' => [self::col('motif', 'Dépense', 'texte', ['lien' => ['depense', 'id']]), self::col('date_depense', 'Date', 'date'), self::col('beneficiaire', 'Bénéficiaire'),
                            self::col('categorie', 'Catégorie'), self::col('statut', 'Règlement', 'statut:charge'), ...$devise,
                            self::col('montant', 'Montant', 'montant'), self::col('paye', 'Déjà payé', 'montant'), ...$fin('Reste à payer')]],
            ['cle' => 'livreurs', 'titre' => 'Argent chez les livreurs', 'aide' => self::DEFINITIONS['livreurs'], 'vide' => 'Aucun livreur ne détient d\'argent de la boutique.',
             'lignes' => $livreurs,
             'colonnes' => [self::col('livreur', 'Livreur'), self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('encaisse_total', 'Reçu des clients (cumul)', 'montant'),
                            self::col('reverse_total', 'Reversé (cumul)', 'montant'), self::col('reste', 'Reste à reverser', 'montant', ['total_devises' => true])]],
        ];
    }

    private static function detailStocks(string $du, string $au, bool $couts): array {
        $p = devise_principale();
        $a_reappro = array_map(fn($l) => ['id' => $l['id'], 'article' => designation_variante($l), 'reference' => $l['reference'],
                                          'etat' => (int) $l['rupture'] === 1 ? 'Rupture' : 'Stock faible', 'stock_physique' => (int) $l['stock_physique'],
                                          'stock_reserve' => (int) $l['stock_reserve'], 'disponible' => (int) $l['disponible'], 'seuil_alerte' => (int) $l['seuil_alerte'],
                                          'alerte' => true], self::stocksFaibles());
        $ventes = fn(bool $par_article) => array_map(fn($l) => ['variante_id' => $l['variante_id'], 'article_id' => $l['article_id'], 'article' => designation_variante($l),
                                                                'reference' => $l['reference'], 'quantite' => (int) $l['quantite'], 'chiffre' => (float) $l['chiffre']],
                                                     self::meilleuresVentes($du, $au, 1000, $par_article));
        $livraisons = array_map(fn($l) => ['id' => $l['id'], 'numero' => $l['numero'], 'client_nom' => $l['client_nom'], 'telephone' => telephone_affiche($l['telephone']),
                                           'lieu' => implode(', ', array_filter([$l['commune'], $l['quartier']])), 'statut' => $l['statut'], 'date_prevue' => $l['date_prevue'],
                                           'livreur' => $l['livreur'] ?? 'Non affectée', 'devise' => $l['devise'], 'montant_a_encaisser' => (float) $l['montant_a_encaisser']],
                                self::livraisonsEnAttente());
        $tableaux = [
            ['cle' => 'a_reappro', 'titre' => 'Stocks faibles et ruptures', 'aide' => self::DEFINITIONS['stocks_faibles'], 'vide' => 'Aucun stock faible, aucune rupture.',
             'lignes' => $a_reappro,
             'colonnes' => [self::col('article', 'Article', 'texte', ['lien' => ['stock-variante', 'id']]), self::col('reference', 'Référence'), self::col('etat', 'État'),
                            self::col('stock_physique', 'Physique', 'entier'), self::col('stock_reserve', 'Réservé', 'entier'), self::col('disponible', 'Disponible', 'entier'),
                            self::col('seuil_alerte', 'Seuil d\'alerte', 'entier')]],
            ['cle' => 'meilleures_ventes', 'titre' => 'Meilleures ventes de la période, par variante', 'aide' => self::DEFINITIONS['meilleures_ventes'],
             'vide' => 'Aucune vente confirmée dans cette période.', 'lignes' => $ventes(false),
             'colonnes' => [self::col('article', 'Article', 'texte', ['lien' => ['stock-variante', 'variante_id']]), self::col('reference', 'Référence'),
                            self::col('quantite', 'Quantité vendue', 'entier', ['total' => true]), self::col('chiffre', "Chiffre ($p)", 'principal', ['total' => true])]],
            ['cle' => 'ventes_par_article', 'titre' => 'Meilleures ventes de la période, par article', 'aide' => 'Les mêmes ventes, toutes tailles et couleurs d\'un article réunies.',
             'vide' => 'Aucune vente confirmée dans cette période.', 'lignes' => $ventes(true),
             'colonnes' => [self::col('article', 'Article', 'texte', ['lien' => ['article', 'article_id']]), self::col('reference', 'Référence'),
                            self::col('quantite', 'Quantité vendue', 'entier', ['total' => true]), self::col('chiffre', "Chiffre ($p)", 'principal', ['total' => true])]],
            ['cle' => 'livraisons', 'titre' => 'Livraisons en attente', 'aide' => self::DEFINITIONS['livraisons_attente'], 'vide' => 'Aucune livraison en attente.',
             'lignes' => $livraisons,
             'colonnes' => [self::col('numero', 'Vente', 'texte', ['lien' => ['livraison', 'id']]), self::col('client_nom', 'Client'), self::col('telephone', 'Téléphone', 'texte', ['csv_seul' => true]),
                            self::col('lieu', 'Lieu'), self::col('statut', 'État', 'statut:livraison'), self::col('date_prevue', 'Prévue le', 'dateheure'),
                            self::col('livreur', 'Livreur'), self::col('devise', 'Devise', 'texte', ['csv_seul' => true]),
                            self::col('montant_a_encaisser', 'À encaisser', 'montant', ['total_devises' => true])]],
            ['cle' => 'appros', 'titre' => 'Approvisionnements en attente de réception', 'aide' => self::DEFINITIONS['receptions_attendues'], 'vide' => 'Aucune réception attendue.',
             'lignes' => self::approsEnAttente(),
             'colonnes' => [self::col('numero', 'Achat', 'texte', ['lien' => ['appro', 'id']]), self::col('fournisseur', 'Fournisseur'), self::col('date_achat', 'Acheté le', 'date'),
                            self::col('anciennete', 'Depuis (jours)', 'entier'), self::col('statut', 'État', 'statut:appro'), self::col('quantite', 'Acheté', 'entier'),
                            self::col('recue', 'Reçu', 'entier'), self::col('refusee', 'Refusé', 'entier', ['csv_seul' => true]), self::col('reliquat', 'Reste à recevoir', 'entier', ['total' => true])]],
        ];
        if ($couts) {
            $valeur = self::lignes("SELECT v.id, a.reference, a.designation, v.taille, v.couleur, v.stock_physique, v.cout_revient, ROUND(v.stock_physique * v.cout_revient, 2) AS valeur
                                    FROM variantes v JOIN articles a ON a.id = v.article_id WHERE v.boutique_id = ? AND v.stock_physique > 0
                                    ORDER BY valeur DESC, a.designation", [boutique_id()]);
            $valeur = array_map(fn($l) => ['id' => $l['id'], 'article' => designation_variante($l), 'reference' => $l['reference'], 'stock_physique' => (int) $l['stock_physique'],
                                           'cout_revient' => (float) $l['cout_revient'], 'valeur' => (float) $l['valeur']], $valeur);
            $tableaux[] = ['cle' => 'valeur', 'titre' => 'Valeur du stock', 'aide' => self::DEFINITIONS['valeur_stock'], 'vide' => 'Aucun article en stock.', 'lignes' => $valeur,
                           'colonnes' => [self::col('article', 'Article', 'texte', ['lien' => ['stock-variante', 'id']]), self::col('reference', 'Référence'),
                                          self::col('stock_physique', 'Stock physique', 'entier', ['total' => true]), self::col('cout_revient', "Coût de revient ($p)", 'principal'),
                                          self::col('valeur', "Valeur ($p)", 'principal', ['total' => true])]];
        }
        return $tableaux;
    }

    private static function detailLivreurs(string $du, string $au): array {
        $b = boutique_id();
        $synthese = self::livreurs($du, $au)['lignes'];
        $operations = [];
        foreach (self::lignes("SELECT p.id, p.date_paiement AS date_operation, COALESCE(u.nom_complet, 'Livreur non précisé') AS livreur, p.sens, p.montant, p.devise, p.taux,
                                      v.numero, p.vente_id, COALESCE(NULLIF(v.client_nom, ''), 'Client de passage') AS client
                               FROM paiements p JOIN ventes v ON v.id = p.vente_id LEFT JOIN utilisateurs u ON u.id = p.livreur_id
                               WHERE p.boutique_id = ? AND p.recu_par = 'livreur' AND p.sens = 'encaissement' AND " . self::entre('p.date_paiement'), [$b, $du, $au]) as $l) {
            $operations[] = ['date_operation' => $l['date_operation'], 'livreur' => $l['livreur'], 'operation' => 'Reçu du client', 'detail' => $l['numero'] . ' · ' . $l['client'],
                             'devise' => $l['devise'], 'taux' => $l['taux'], 'encaisse' => (float) $l['montant'], 'reverse' => 0.0];
        }
        foreach (self::lignes("SELECT r.id, r.date_reversement AS date_operation, COALESCE(u.nom_complet, 'Compte supprimé') AS livreur, r.montant, r.devise, r.taux, c.nom AS caisse
                               FROM reversements r LEFT JOIN utilisateurs u ON u.id = r.livreur_id LEFT JOIN caisses c ON c.id = r.caisse_id
                               WHERE r.boutique_id = ? AND " . self::entre('r.date_reversement'), [$b, $du, $au]) as $l) {
            $operations[] = ['date_operation' => $l['date_operation'], 'livreur' => $l['livreur'], 'operation' => 'Reversé à la caisse', 'detail' => (string) $l['caisse'],
                             'devise' => $l['devise'], 'taux' => $l['taux'], 'encaisse' => 0.0, 'reverse' => (float) $l['montant']];
        }
        usort($operations, fn($x, $y) => [$x['date_operation'], $x['operation']] <=> [$y['date_operation'], $y['operation']]);
        return [
            ['cle' => 'synthese', 'titre' => 'Par livreur et par devise', 'aide' => self::DEFINITIONS['livreurs'], 'vide' => 'Aucun livreur dans cette boutique.', 'lignes' => $synthese,
             'colonnes' => [self::col('livreur', 'Livreur'), self::col('livrees', 'Livrées (période)', 'entier'), self::col('echecs', 'Échecs (période)', 'entier'),
                            self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('encaisse_periode', 'Encaissé (période)', 'montant', ['total_devises' => true]),
                            self::col('reverse_periode', 'Reversé (période)', 'montant', ['total_devises' => true]), self::col('encaisse_total', 'Encaissé (cumul)', 'montant', ['csv_seul' => true]),
                            self::col('reverse_total', 'Reversé (cumul)', 'montant', ['csv_seul' => true]), self::col('reste', 'Reste à reverser à ce jour', 'montant', ['total_devises' => true])]],
            ['cle' => 'operations', 'titre' => 'Encaissements et reversements de la période', 'vide' => 'Aucune opération de livreur dans cette période.', 'lignes' => $operations,
             'aide' => 'Une ligne par paiement reçu d\'un client par un livreur et par reversement à la caisse, dans la période.',
             'colonnes' => [self::col('date_operation', 'Date', 'dateheure', ['premiere' => true]), self::col('livreur', 'Livreur'), self::col('operation', 'Opération'), self::col('detail', 'Détail'),
                            self::col('devise', 'Devise', 'texte', ['csv_seul' => true]), self::col('taux', 'Taux', 'taux', ['csv_seul' => true]),
                            self::col('encaisse', 'Reçu', 'montant', ['total_devises' => true]), self::col('reverse', 'Reversé', 'montant', ['total_devises' => true])]],
        ];
    }

    // ------------------------------------------------------------------ Totaux et export d'un tableau

    /**
     * Totaux d'un tableau de rapport, calculés sur TOUTES ses lignes : [clé de colonne => nombre] pour 'total',
     * [clé => [devise => montant]] pour 'total_devises'.
     */
    public static function totaux(array $tableau): array {
        $totaux = [];
        foreach ($tableau['colonnes'] as $c) {
            if (!empty($c['total'])) {
                $totaux[$c['cle']] = self::somme($tableau['lignes'], $c['cle']);
            } elseif (!empty($c['total_devises'])) {
                $totaux[$c['cle']] = self::parDevise($tableau['lignes'], $c['cle']);
            }
        }
        return $totaux;
    }

    /** En-têtes et lignes d'un tableau de rapport pour exporter_csv() : valeurs brutes, statuts en clair, devise et taux compris. */
    public static function csv(array $tableau): array {
        $colonnes = array_values(array_filter($tableau['colonnes'], fn($c) => empty($c['ecran_seul'])));
        $lignes = [];
        foreach ($tableau['lignes'] as $l) {
            $ligne = [];
            foreach ($colonnes as $c) {
                $valeur = $l[$c['cle']] ?? '';
                $ligne[] = match (true) {
                    str_starts_with($c['format'], 'statut:') => libelle_statut(substr($c['format'], 7), (string) $valeur),
                    in_array($c['format'], ['montant', 'principal', 'taux'], true) => $valeur === '' || $valeur === null ? '' : (float) $valeur,
                    $c['format'] === 'entier' => (int) $valeur,
                    $c['format'] === 'dateheure' => $valeur ? substr((string) $valeur, 0, 16) : '',
                    default => (string) $valeur,
                };
            }
            $lignes[] = $ligne;
        }
        return [array_column($colonnes, 'titre'), $lignes];
    }
}

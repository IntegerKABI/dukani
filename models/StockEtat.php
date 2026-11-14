<?php
/**
 * Lectures du stock : état par variante, stocks faibles, valeur au coût de revient, journal des mouvements.
 * Aucune écriture ici : toute modification du stock passe par models/Stock.php.
 *
 *   disponible = physique − réservé ;
 *   stock faible : disponible ≤ seuil d'alerte de la variante ; rupture : disponible ≤ 0 (une rupture est aussi « faible ») ;
 *   valeur du stock = Σ physique × coût de revient (CMUP, devise principale) — à ne montrer qu'avec couts.voir.
 *
 * Une variante archivée reste dans l'état du stock tant qu'il lui reste des pièces : elles ont une valeur.
 */
class StockEtat {
    const NIVEAUX = ['faible' => 'Stock faible', 'rupture' => 'Rupture'];

    private const DE = 'FROM variantes v JOIN articles a ON a.id = v.article_id LEFT JOIN categories c ON c.id = a.categorie_id';

    private const NIVEAU_SQL = [
        'faible' => 'v.stock_physique - v.stock_reserve <= v.seuil_alerte',
        'rupture' => 'v.stock_physique - v.stock_reserve <= 0',
    ];

    // ------------------------------------------------------------------ État du stock

    /**
     * Variantes avec leur stock : id, article_id, reference, designation, taille, couleur, code_barres, categorie,
     * stock_physique, stock_reserve, disponible, seuil_alerte, prix_vente, cout_revient, valeur, niveau ('rupture',
     * 'faible' ou 'normal'). Filtres facultatifs : q (nom, référence, code-barres), niveau ('faible' | 'rupture'), categorie_id.
     */
    public static function etat(array $filtres = [], int $limite = 50, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare('SELECT v.id, v.article_id, a.reference, a.designation, v.taille, v.couleur, v.code_barres, c.nom AS categorie,
                                     v.stock_physique, v.stock_reserve, v.stock_physique - v.stock_reserve AS disponible, v.seuil_alerte,
                                     v.prix_vente, v.cout_revient, v.stock_physique * v.cout_revient AS valeur, v.archive, a.archive AS article_archive
                              ' . self::DE . " WHERE $condition ORDER BY a.designation, v.taille, v.couleur, v.id"
                              . ($limite > 0 ? ' LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage : ''));
        $st->execute($valeurs);
        return array_map([self::class, 'completer'], $st->fetchAll());
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare('SELECT COUNT(*) ' . self::DE . " WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** Nombre de variantes par niveau pour les puces de filtre : ['tous' => n, 'faible' => n, 'rupture' => n] (le filtre de niveau est ignoré). */
    public static function comptes(array $filtres = []): array {
        unset($filtres['niveau']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare('SELECT COUNT(*) AS tous, COALESCE(SUM(' . self::NIVEAU_SQL['faible'] . '), 0) AS faible,
                                     COALESCE(SUM(' . self::NIVEAU_SQL['rupture'] . '), 0) AS rupture ' . self::DE . " WHERE $condition");
        $st->execute($valeurs);
        return array_map('intval', $st->fetch());
    }

    /**
     * Totaux du stock (mêmes filtres que etat) : ['variantes', 'pieces' (physique), 'reservees', 'valeur' (coût de revient,
     * devise principale), 'valeur_vente' (au prix de vente)].
     */
    public static function valeur(array $filtres = []): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare('SELECT COUNT(*) AS variantes, COALESCE(SUM(v.stock_physique), 0) AS pieces, COALESCE(SUM(v.stock_reserve), 0) AS reservees,
                                     COALESCE(SUM(v.stock_physique * v.cout_revient), 0) AS valeur,
                                     COALESCE(SUM(v.stock_physique * v.prix_vente), 0) AS valeur_vente ' . self::DE . " WHERE $condition");
        $st->execute($valeurs);
        $t = $st->fetch();
        return ['variantes' => (int) $t['variantes'], 'pieces' => (int) $t['pieces'], 'reservees' => (int) $t['reservees'],
                'valeur' => round((float) $t['valeur'], 2), 'valeur_vente' => round((float) $t['valeur_vente'], 2)];
    }

    /** Variantes à réapprovisionner (disponible ≤ seuil), les plus basses d'abord : pour le tableau de bord. */
    public static function stocksFaibles(int $limite = 10): array {
        [$condition, $valeurs] = self::condition(['niveau' => 'faible']);
        $st = bdd()->prepare('SELECT v.id, v.article_id, a.reference, a.designation, v.taille, v.couleur, v.code_barres, c.nom AS categorie,
                                     v.stock_physique, v.stock_reserve, v.stock_physique - v.stock_reserve AS disponible, v.seuil_alerte,
                                     v.prix_vente, v.cout_revient, v.stock_physique * v.cout_revient AS valeur, v.archive, a.archive AS article_archive
                              ' . self::DE . " WHERE $condition AND v.archive = 0 AND a.archive = 0
                              ORDER BY v.stock_physique - v.stock_reserve - v.seuil_alerte, a.designation LIMIT " . (int) $limite);
        $st->execute($valeurs);
        return array_map([self::class, 'completer'], $st->fetchAll());
    }

    /** Catégories de la boutique (id, nom) pour le filtre de l'état du stock et la création d'un inventaire. */
    public static function categories(): array {
        $st = bdd()->prepare('SELECT id, nom FROM categories WHERE boutique_id = ? ORDER BY nom');
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Journal des mouvements

    /**
     * Mouvements de stock, les plus récents d'abord, avec l'article, l'auteur et l'opération liée (appro_id et
     * appro_numero pour une réception, vente_numero, inventaire_numero, retour_vente_numero). Filtres facultatifs : variante_id, type
     * (clé de Stock::TYPES), du, au (AAAA-MM-JJ), q (article ou motif).
     */
    public static function mouvements(array $filtres = [], int $limite = 50, int $decalage = 0): array {
        [$condition, $valeurs] = self::conditionMouvements($filtres);
        $st = bdd()->prepare("SELECT m.*, a.reference, a.designation, v.taille, v.couleur, u.nom_complet AS auteur,
                                     r.appro_id, ap.numero AS appro_numero, ve.numero AS vente_numero, i.numero AS inventaire_numero,
                                     vr.numero AS retour_vente_numero
                              FROM stock_mouvements m
                              JOIN variantes v ON v.id = m.variante_id JOIN articles a ON a.id = v.article_id
                              LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                              LEFT JOIN receptions r ON m.origine = 'reception' AND r.id = m.origine_id AND r.boutique_id = m.boutique_id
                              LEFT JOIN appros ap ON ap.id = r.appro_id
                              LEFT JOIN ventes ve ON m.origine = 'vente' AND ve.id = m.origine_id AND ve.boutique_id = m.boutique_id
                              LEFT JOIN inventaires i ON m.origine = 'inventaire' AND i.id = m.origine_id AND i.boutique_id = m.boutique_id
                              LEFT JOIN retours rt ON m.origine = 'retour' AND rt.id = m.origine_id AND rt.boutique_id = m.boutique_id
                              LEFT JOIN ventes vr ON vr.id = rt.vente_id
                              WHERE $condition ORDER BY m.id DESC" . ($limite > 0 ? ' LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage : ''));
        $st->execute($valeurs);
        $mouvements = $st->fetchAll();
        foreach ($mouvements as &$m) {
            $m['libelle'] = designation_variante($m);
            $m['operation'] = self::operation($m);
        }
        return $mouvements;
    }

    public static function compterMouvements(array $filtres = []): int {
        [$condition, $valeurs] = self::conditionMouvements($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM stock_mouvements m JOIN variantes v ON v.id = m.variante_id JOIN articles a ON a.id = v.article_id
                              WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /**
     * Opération à l'origine d'un mouvement : ['libelle' => 'Réception A-2026-00003', 'page' => 'appro', 'id' => 3,
     * 'permission' => 'appros.voir'] ; « page » est null quand il n'y a pas de fiche à ouvrir (ajustement manuel…).
     */
    public static function operation(array $m): array {
        if ($m['origine'] === 'reception' && !empty($m['appro_id'])) {
            return ['libelle' => 'Réception ' . $m['appro_numero'], 'page' => 'appro', 'id' => (int) $m['appro_id'], 'permission' => 'appros.voir'];
        }
        if ($m['origine'] === 'vente' && !empty($m['vente_numero'])) {
            return ['libelle' => 'Vente ' . $m['vente_numero'], 'page' => 'vente', 'id' => (int) $m['origine_id'], 'permission' => 'ventes.voir'];
        }
        if ($m['origine'] === 'inventaire' && !empty($m['inventaire_numero'])) {
            return ['libelle' => 'Inventaire ' . $m['inventaire_numero'], 'page' => 'inventaire', 'id' => (int) $m['origine_id'], 'permission' => 'stock.voir'];
        }
        if ($m['origine'] === 'retour' && !empty($m['retour_vente_numero'])) {
            return ['libelle' => 'Retour sur ' . $m['retour_vente_numero'], 'page' => 'retour', 'id' => (int) $m['origine_id'], 'permission' => 'ventes.voir'];
        }
        $libelles = ['reception' => 'Réception', 'vente' => 'Vente', 'livraison' => 'Livraison', 'retour' => 'Retour client',
                     'inventaire' => 'Inventaire', 'manuel' => 'Saisie manuelle'];
        return ['libelle' => $libelles[$m['origine']] ?? ucfirst((string) $m['origine']), 'page' => null, 'id' => null, 'permission' => null];
    }

    // ------------------------------------------------------------------ Interne

    private static function completer(array $v): array {
        $v['libelle'] = designation_variante($v);
        $v['disponible'] = (int) $v['disponible'];
        $v['niveau'] = $v['disponible'] <= 0 ? 'rupture' : ($v['disponible'] <= (int) $v['seuil_alerte'] ? 'faible' : 'normal');
        $v['valeur'] = round((float) $v['valeur'], 2);
        return $v;
    }

    /** Chaque mot de la recherche doit se retrouver dans la désignation, la référence, le modèle, le code-barres, la taille ou la couleur. */
    private static function recherche(string $saisie, array $colonnes): array {
        $condition = '';
        $valeurs = [];
        foreach (array_slice(preg_split('/\s+/u', trim($saisie), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $mot) {
            $motif = '%' . addcslashes($mot, '%_\\') . '%';
            $condition .= ' AND (' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $colonnes)) . ')';
            $valeurs = array_merge($valeurs, array_fill(0, count($colonnes), $motif));
        }
        return [$condition, $valeurs];
    }

    private static function condition(array $filtres): array {
        $condition = 'v.boutique_id = ? AND ((v.archive = 0 AND a.archive = 0) OR v.stock_physique <> 0)';
        $valeurs = [boutique_id()];
        [$recherche, $motifs] = self::recherche((string) ($filtres['q'] ?? ''),
            ['a.designation', 'a.reference', 'a.modele', 'v.code_barres', 'v.taille', 'v.couleur']);
        $condition .= $recherche;
        $valeurs = array_merge($valeurs, $motifs);
        if (isset(self::NIVEAU_SQL[$filtres['niveau'] ?? ''])) {
            $condition .= ' AND ' . self::NIVEAU_SQL[$filtres['niveau']];
        }
        if (!empty($filtres['categorie_id'])) {
            $condition .= ' AND a.categorie_id = ?';
            $valeurs[] = (int) $filtres['categorie_id'];
        }
        return [$condition, $valeurs];
    }

    private static function conditionMouvements(array $filtres): array {
        $condition = 'm.boutique_id = ?';
        $valeurs = [boutique_id()];
        if (!empty($filtres['variante_id'])) {
            $condition .= ' AND m.variante_id = ?';
            $valeurs[] = (int) $filtres['variante_id'];
        }
        if (isset(Stock::TYPES[$filtres['type'] ?? ''])) {
            $condition .= ' AND m.type = ?';
            $valeurs[] = $filtres['type'];
        }
        if (!empty($filtres['du'])) {
            $condition .= ' AND m.cree_le >= ?';
            $valeurs[] = $filtres['du'];
        }
        if (!empty($filtres['au'])) {
            $condition .= ' AND m.cree_le < ? + INTERVAL 1 DAY';
            $valeurs[] = $filtres['au'];
        }
        [$recherche, $motifs] = self::recherche((string) ($filtres['q'] ?? ''), ['a.designation', 'a.reference', 'v.taille', 'v.couleur', 'm.motif']);
        return [$condition . $recherche, array_merge($valeurs, $motifs)];
    }
}

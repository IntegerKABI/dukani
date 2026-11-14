<?php
/**
 * Journal des marchandises : SEUL endroit qui modifie variantes.stock_physique et variantes.stock_reserve.
 *
 *   stock physique   : ce qui est réellement dans la boutique ;
 *   stock réservé    : ce qui est promis à des commandes confirmées, pas encore sorti ;
 *   stock disponible : physique − réservé, ce qu'on peut encore vendre.
 *
 * Chaque méthode d'écriture verrouille la variante, écrit UN mouvement et met les compteurs à jour dans la même
 * transaction. La clé d'idempotence (« cle ») interdit de refaire un mouvement déjà fait : la méthode renvoie alors
 * false sans rien changer (reprise de connexion, double clic, écran rejoué).
 *
 * Contexte commun ($ctx) : 'cle' (chaîne unique dans la boutique, ex. "vente-ligne:12:reservation"),
 * 'motif', 'origine' ('reception', 'vente', 'livraison', 'retour', 'inventaire', 'manuel'), 'origine_id'.
 */
class Stock {
    const TYPES = [
        'entree' => 'Entrée (réception)', 'reservation' => 'Réservation', 'liberation' => 'Réservation libérée',
        'sortie' => 'Sortie', 'retour' => 'Retour en stock', 'inventaire' => 'Inventaire',
        'perte' => 'Perte', 'dommage' => 'Article endommagé', 'ajustement' => 'Ajustement',
    ];

    // ------------------------------------------------------------------ Écritures

    /**
     * Entrée de marchandises réceptionnées et contrôlées. $cout_unitaire : coût de revient d'une unité, en devise
     * principale (prix d'achat + part des frais). Met à jour le coût moyen pondéré de la variante.
     */
    public static function entrer(int $variante_id, int $quantite, float $cout_unitaire, array $ctx = []): bool {
        self::positif($quantite);
        return transaction(function () use ($variante_id, $quantite, $cout_unitaire, $ctx) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return false;
            }
            $cout = self::coutMoyen((int) $v['stock_physique'], (float) $v['cout_revient'], $quantite, $cout_unitaire);
            bdd()->prepare('UPDATE variantes SET cout_revient = ? WHERE id = ?')->execute([$cout, $variante_id]);
            self::ecrire($v, 'entree', $quantite, 0, ['cout_unitaire' => $cout_unitaire] + $ctx);
            return true;
        });
    }

    /** Commande confirmée : réserve la quantité (le disponible baisse, le physique ne bouge pas). Refuse au-delà du disponible. */
    public static function reserver(int $variante_id, int $quantite, array $ctx = []): bool {
        self::positif($quantite);
        return transaction(function () use ($variante_id, $quantite, $ctx) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return false;
            }
            $disponible = (int) $v['stock_physique'] - (int) $v['stock_reserve'];
            if ($quantite > $disponible) {
                throw new ErreurMetier('Stock insuffisant pour « ' . designation_variante($v) . ' » : ' . $disponible
                    . ' disponible' . ($disponible > 1 ? 's' : '') . ', ' . $quantite . ' demandé' . ($quantite > 1 ? 's' : '') . '.');
            }
            self::ecrire($v, 'reservation', 0, $quantite, $ctx);
            return true;
        });
    }

    /** Annulation avant sortie : libère une réservation. */
    public static function liberer(int $variante_id, int $quantite, array $ctx = []): bool {
        self::positif($quantite);
        return transaction(function () use ($variante_id, $quantite, $ctx) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return false;
            }
            self::ecrire($v, 'liberation', 0, -$quantite, $ctx);
            return true;
        });
    }

    /**
     * Sortie physique (remise en boutique ou départ en livraison), une seule fois par clé.
     * $reservee = true : la quantité avait été réservée, la réservation est soldée en même temps (pas de double déduction).
     * $reservee = false : vente directe sans réservation préalable ; refusée au-delà du disponible.
     * Renvoie le coût de revient unitaire au moment de la sortie (à figer sur la ligne de vente), ou null si déjà faite.
     */
    public static function sortir(int $variante_id, int $quantite, array $ctx = [], bool $reservee = true): ?float {
        self::positif($quantite);
        return transaction(function () use ($variante_id, $quantite, $ctx, $reservee) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return null;
            }
            $disponible = (int) $v['stock_physique'] - (int) $v['stock_reserve'];
            if (!$reservee && $quantite > $disponible) {
                throw new ErreurMetier('Stock insuffisant pour « ' . designation_variante($v) . ' » : ' . $disponible
                    . ' disponible' . ($disponible > 1 ? 's' : '') . ', ' . $quantite . ' demandé' . ($quantite > 1 ? 's' : '') . '.');
            }
            self::ecrire($v, 'sortie', -$quantite, $reservee ? -$quantite : 0, ['cout_unitaire' => (float) $v['cout_revient']] + $ctx);
            return (float) $v['cout_revient'];
        });
    }

    /**
     * Retour contrôlé : réintègre uniquement ce qui est effectivement revenu en bon état.
     * $cout_unitaire : coût figé à la sortie (vente_lignes.cout_unitaire), pour garder un coût moyen juste.
     */
    public static function retourner(int $variante_id, int $quantite, float $cout_unitaire, array $ctx = []): bool {
        self::positif($quantite);
        return transaction(function () use ($variante_id, $quantite, $cout_unitaire, $ctx) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return false;
            }
            $cout = self::coutMoyen((int) $v['stock_physique'], (float) $v['cout_revient'], $quantite, $cout_unitaire);
            bdd()->prepare('UPDATE variantes SET cout_revient = ? WHERE id = ?')->execute([$cout, $variante_id]);
            self::ecrire($v, 'retour', $quantite, 0, ['cout_unitaire' => $cout_unitaire] + $ctx);
            return true;
        });
    }

    /**
     * Correction du stock physique : $type 'inventaire' ou 'ajustement' (écart positif ou négatif), 'perte' ou 'dommage'
     * (toujours une diminution : passer $ecart négatif). Un motif est obligatoire ; l'appelant doit avoir vérifié la
     * permission stock.ajuster. Ne peut pas descendre sous la quantité réservée.
     */
    public static function ajuster(int $variante_id, int $ecart, string $type, array $ctx = []): bool {
        if (!in_array($type, ['inventaire', 'ajustement', 'perte', 'dommage'], true)) {
            throw new LogicException("Type d'ajustement inconnu : $type");
        }
        if (trim((string) ($ctx['motif'] ?? '')) === '') {
            throw new ErreurMetier('Un motif est obligatoire pour corriger le stock.');
        }
        if ($ecart === 0) {
            return false;
        }
        if (in_array($type, ['perte', 'dommage'], true) && $ecart > 0) {
            throw new ErreurMetier('Une perte ou un dommage diminue le stock.');
        }
        return transaction(function () use ($variante_id, $ecart, $type, $ctx) {
            $v = self::verrouiller($variante_id);
            if (self::dejaFait($ctx)) {
                return false;
            }
            // Pièces trouvées sur un article jamais réceptionné (aucun coût connu) : on les valorise au dernier prix
            // d'achat saisi sur la fiche, sinon le stock compterait pour zéro dans la valeur et dans la marge.
            $cout = (float) $v['cout_revient'];
            if ($ecart > 0 && $cout <= 0 && (float) $v['prix_achat'] > 0) {
                $cout = (float) $v['prix_achat'];
                bdd()->prepare('UPDATE variantes SET cout_revient = ? WHERE id = ?')->execute([$cout, $variante_id]);
            }
            self::ecrire($v, $type, $ecart, 0, ['cout_unitaire' => $cout] + $ctx);
            return true;
        });
    }

    // ------------------------------------------------------------------ Lectures communes

    /** Variante de la boutique en cours avec son article : id, article_id, reference, designation, taille, couleur, prix, stocks, disponible. */
    public static function variante(int $variante_id): ?array {
        $st = bdd()->prepare('SELECT v.*, a.reference, a.designation, a.modele, a.categorie_id, a.archive AS article_archive,
                                     v.stock_physique - v.stock_reserve AS disponible
                              FROM variantes v JOIN articles a ON a.id = v.article_id
                              WHERE v.id = ? AND v.boutique_id = ?');
        $st->execute([$variante_id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Recherche de variantes non archivées par désignation, référence, modèle ou code-barres (sélecteur d'articles des
     * ventes, achats et inventaires). Un code-barres exact arrive en tête.
     */
    public static function rechercher(string $saisie, int $limite = 20): array {
        $saisie = mb_substr(trim($saisie), 0, 100);
        $valeurs = [boutique_id()];
        $condition = '';
        if ($saisie !== '') {
            // Chaque mot doit se retrouver quelque part : « chemise M » trouve « Chemise blanche — M ».
            foreach (array_slice(preg_split('/\s+/u', $saisie), 0, 5) as $mot) {
                $motif = '%' . addcslashes($mot, '%_\\') . '%';
                $condition .= ' AND (a.designation LIKE ? OR a.reference LIKE ? OR a.modele LIKE ? OR v.code_barres LIKE ? OR v.taille LIKE ? OR v.couleur LIKE ?)';
                array_push($valeurs, $motif, $motif, $motif, $motif, $motif, $motif);
            }
        }
        $valeurs[] = $saisie;
        $st = bdd()->prepare('SELECT v.id, v.article_id, a.reference, a.designation, v.taille, v.couleur, v.code_barres,
                                     v.prix_vente, v.prix_achat, v.cout_revient, v.stock_physique, v.stock_reserve,
                                     v.stock_physique - v.stock_reserve AS disponible
                              FROM variantes v JOIN articles a ON a.id = v.article_id
                              WHERE v.boutique_id = ? AND v.archive = 0 AND a.archive = 0' . $condition . '
                              ORDER BY (v.code_barres = ?) DESC, a.designation, v.taille, v.couleur LIMIT ' . (int) $limite);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    /** Mouvements liés à une opération (fiche d'une vente, d'une réception…), du plus ancien au plus récent. */
    public static function mouvementsDe(string $origine, int $origine_id): array {
        $st = bdd()->prepare('SELECT m.*, a.designation, v.taille, v.couleur, u.nom_complet AS auteur
                              FROM stock_mouvements m JOIN variantes v ON v.id = m.variante_id JOIN articles a ON a.id = v.article_id
                              LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                              WHERE m.boutique_id = ? AND m.origine = ? AND m.origine_id = ? ORDER BY m.id');
        $st->execute([boutique_id(), $origine, $origine_id]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Interne

    private static function positif(int $quantite): void {
        if ($quantite <= 0) {
            throw new ErreurMetier('La quantité doit être supérieure à zéro.');
        }
    }

    /** Verrouille la variante jusqu'à la fin de la transaction : deux ventes simultanées du dernier article passent l'une après l'autre. */
    private static function verrouiller(int $variante_id): array {
        $st = bdd()->prepare('SELECT v.*, a.designation, a.reference FROM variantes v JOIN articles a ON a.id = v.article_id
                              WHERE v.id = ? AND v.boutique_id = ? FOR UPDATE');
        $st->execute([$variante_id, boutique_id()]);
        $v = $st->fetch();
        if (!$v) {
            throw new ErreurMetier('Article introuvable dans cette boutique.');
        }
        return $v;
    }

    private static function dejaFait(array $ctx): bool {
        if (empty($ctx['cle'])) {
            return false;
        }
        $st = bdd()->prepare('SELECT 1 FROM stock_mouvements WHERE boutique_id = ? AND cle = ?');
        $st->execute([boutique_id(), (string) $ctx['cle']]);
        return (bool) $st->fetchColumn();
    }

    private static function coutMoyen(int $stock, float $cout_actuel, int $quantite, float $cout_entree): float {
        if ($stock <= 0) {
            return round($cout_entree, 4);
        }
        return round(($stock * $cout_actuel + $quantite * $cout_entree) / ($stock + $quantite), 4);
    }

    private static function ecrire(array $v, string $type, int $effet_physique, int $effet_reserve, array $ctx): void {
        $physique = (int) $v['stock_physique'] + $effet_physique;
        $reserve = (int) $v['stock_reserve'] + $effet_reserve;
        $nom = designation_variante($v);
        if ($reserve < 0) {
            throw new ErreurMetier("Impossible de libérer ou de sortir plus que la quantité réservée pour « $nom ».");
        }
        if ($physique < 0) {
            throw new ErreurMetier("Le stock de « $nom » ne peut pas devenir négatif (stock actuel : {$v['stock_physique']}).");
        }
        if ($physique < $reserve) {
            throw new ErreurMetier("« $nom » : $reserve unité(s) sont réservées à des commandes confirmées ; le stock ne peut pas descendre en dessous.");
        }
        bdd()->prepare('UPDATE variantes SET stock_physique = ?, stock_reserve = ? WHERE id = ?')->execute([$physique, $reserve, $v['id']]);
        bdd()->prepare('INSERT INTO stock_mouvements (boutique_id, variante_id, type, quantite, effet_reserve, physique_apres, reserve_apres,
                                                      cout_unitaire, motif, origine, origine_id, utilisateur_id, cle)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
             ->execute([boutique_id(), $v['id'], $type, $effet_physique, $effet_reserve, $physique, $reserve,
                        $ctx['cout_unitaire'] ?? null, mb_substr((string) ($ctx['motif'] ?? ''), 0, 255), (string) ($ctx['origine'] ?? 'manuel'),
                        $ctx['origine_id'] ?? null, utilisateur_id(), !empty($ctx['cle']) ? (string) $ctx['cle'] : null]);
    }
}

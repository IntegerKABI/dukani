<?php
/**
 * Inventaires : comptage du stock par le magasinier (brouillon, enregistrable en plusieurs fois), puis validation par
 * une personne autorisée (stock.ajuster) avec un motif.
 *
 * Chaque ligne garde le stock théorique (stock physique connu de l'application) relevé au moment où la quantité comptée
 * est saisie. À la validation, l'écart (compté − théorique) est appliqué EN DELTA par Stock::ajuster : une vente faite
 * entre le comptage et la validation reste juste (compté 8 pour 10 théoriques, puis 1 vendu : le stock passe de 9 à 7,
 * pas à 8). Une ligne non comptée n'est pas touchée.
 *
 * Deux inventaires en brouillon ne peuvent pas porter sur la même variante : le même écart serait appliqué deux fois.
 */
class Inventaire {
    /** Vues de la liste des lignes d'un inventaire. */
    const VUES = ['a_compter' => 'À compter', 'comptees' => 'Comptées', 'ecarts' => 'Écarts'];

    private const VUE_SQL = [
        'a_compter' => 'l.stock_compte IS NULL',
        'comptees' => 'l.stock_compte IS NOT NULL',
        'ecarts' => 'l.stock_compte IS NOT NULL AND l.stock_compte <> l.stock_theorique',
    ];

    // ------------------------------------------------------------------ Lectures

    /**
     * Inventaire avec son résumé : lignes, comptees, ecarts (lignes dont l'écart ≠ 0), surplus et manquants (pièces),
     * valeur_ecart (au coût de revient actuel, devise principale), perimetre (« Tout le stock » ou le nom de la catégorie).
     */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT i.*, uc.nom_complet AS auteur, uv.nom_complet AS valideur
                              FROM inventaires i LEFT JOIN utilisateurs uc ON uc.id = i.cree_par LEFT JOIN utilisateurs uv ON uv.id = i.valide_par
                              WHERE i.id = ? AND i.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        $inventaire = $st->fetch();
        return $inventaire ? self::completer([$inventaire])[0] : null;
    }

    /** Inventaires de la boutique, les plus récents d'abord, chacun avec son résumé. $statut : filtre facultatif. */
    public static function lister(?string $statut = null, int $limite = 25, int $decalage = 0): array {
        $filtre = isset(STATUTS['inventaire'][$statut]) ? ' AND i.statut = ?' : '';
        $st = bdd()->prepare('SELECT i.*, uc.nom_complet AS auteur, uv.nom_complet AS valideur
                              FROM inventaires i LEFT JOIN utilisateurs uc ON uc.id = i.cree_par LEFT JOIN utilisateurs uv ON uv.id = i.valide_par
                              WHERE i.boutique_id = ?' . $filtre . ' ORDER BY i.id DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($filtre ? [boutique_id(), $statut] : [boutique_id()]);
        return self::completer($st->fetchAll());
    }

    /** Nombre d'inventaires par statut : ['brouillon' => n, 'valide' => n, 'annule' => n]. */
    public static function comptes(): array {
        $st = bdd()->prepare('SELECT statut, COUNT(*) AS n FROM inventaires WHERE boutique_id = ? GROUP BY statut');
        $st->execute([boutique_id()]);
        return array_map('intval', array_column($st->fetchAll(), 'n', 'statut'));
    }

    /**
     * Lignes d'un inventaire : id, variante_id, libelle, reference, stock_theorique, stock_compte (null = non compté),
     * ecart (null si non compté), stock_actuel (physique à l'instant), cout_revient. Filtres : q, vue (clé de VUES).
     */
    public static function lignes(int $inventaire_id, array $filtres = [], int $limite = 0, int $decalage = 0): array {
        [$condition, $valeurs] = self::conditionLignes($inventaire_id, $filtres);
        $st = bdd()->prepare('SELECT l.*, a.reference, a.designation, v.taille, v.couleur, v.stock_physique AS stock_actuel, v.stock_reserve, v.cout_revient,
                                     l.stock_compte - l.stock_theorique AS ecart
                              FROM inventaire_lignes l JOIN inventaires i ON i.id = l.inventaire_id
                              JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                              WHERE ' . $condition . ' ORDER BY a.designation, v.taille, v.couleur, l.id'
                              . ($limite > 0 ? ' LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage : ''));
        $st->execute($valeurs);
        $lignes = $st->fetchAll();
        foreach ($lignes as &$l) {
            $l['libelle'] = designation_variante($l);
            $l['stock_compte'] = $l['stock_compte'] === null ? null : (int) $l['stock_compte'];
            $l['ecart'] = $l['ecart'] === null ? null : (int) $l['ecart'];
        }
        return $lignes;
    }

    public static function compterLignes(int $inventaire_id, array $filtres = []): int {
        [$condition, $valeurs] = self::conditionLignes($inventaire_id, $filtres);
        $st = bdd()->prepare('SELECT COUNT(*) FROM inventaire_lignes l JOIN inventaires i ON i.id = l.inventaire_id
                              JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id WHERE ' . $condition);
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    // ------------------------------------------------------------------ Écritures

    /**
     * Ouvre un inventaire en brouillon sur tout le stock ($categorie_id null) ou sur une catégorie : une ligne par
     * variante non archivée (ou archivée mais encore en stock). Renvoie son identifiant.
     */
    public static function creer(?int $categorie_id = null, ?string $date = null): int {
        self::exiger('stock.inventorier');
        $date = $date ?? date('Y-m-d');
        if (!date_saisie($date) || $date > date('Y-m-d')) {
            throw new ErreurMetier('La date de l\'inventaire n\'est pas valide (elle ne peut pas être dans le futur).');
        }
        return transaction(function () use ($categorie_id, $date) {
            $perimetre = 'v.boutique_id = ? AND ((v.archive = 0 AND a.archive = 0) OR v.stock_physique <> 0)';
            $valeurs = [boutique_id()];
            if ($categorie_id) {
                $st = bdd()->prepare('SELECT 1 FROM categories WHERE id = ? AND boutique_id = ?');
                $st->execute([$categorie_id, boutique_id()]);
                if (!$st->fetchColumn()) {
                    throw new ErreurMetier('Catégorie introuvable.');
                }
                $perimetre .= ' AND a.categorie_id = ?';
                $valeurs[] = $categorie_id;
            }
            $st = bdd()->prepare("SELECT i.numero FROM inventaire_lignes l JOIN inventaires i ON i.id = l.inventaire_id
                                  JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                                  WHERE i.boutique_id = ? AND i.statut = 'brouillon' AND $perimetre LIMIT 1");
            $st->execute(array_merge([boutique_id()], $valeurs));
            if ($ouvert = $st->fetchColumn()) {
                throw new ErreurMetier("L'inventaire $ouvert, encore en brouillon, porte déjà sur ces articles : terminez-le ou annulez-le d'abord.");
            }
            bdd()->prepare('INSERT INTO inventaires (boutique_id, numero, date_inventaire, cree_par) VALUES (?, ?, ?, ?)')
                 ->execute([boutique_id(), Numero::suivant('I'), $date, utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            $st = bdd()->prepare("INSERT INTO inventaire_lignes (inventaire_id, variante_id, stock_theorique)
                                  SELECT ?, v.id, v.stock_physique FROM variantes v JOIN articles a ON a.id = v.article_id WHERE $perimetre");
            $st->execute(array_merge([$id], $valeurs));
            if ($st->rowCount() === 0) {
                throw new ErreurMetier($categorie_id ? 'Cette catégorie ne contient aucun article à inventorier.' : 'Il n\'y a encore aucun article à inventorier.');
            }
            return $id;
        });
    }

    /**
     * Enregistre des quantités comptées (en plusieurs fois si besoin). $comptes : [inventaire_ligne_id => quantité],
     * une valeur null ou '' efface le comptage de la ligne. Quand une quantité est saisie ou change, le stock théorique
     * de la ligne est relevé à cet instant. Renvoie le nombre de lignes modifiées.
     */
    public static function saisir(int $id, array $comptes): int {
        self::exiger('stock.inventorier');
        return transaction(function () use ($id, $comptes) {
            self::verrouiller($id, 'brouillon');
            $st = bdd()->prepare('SELECT l.id, l.stock_compte, v.stock_physique FROM inventaire_lignes l JOIN variantes v ON v.id = l.variante_id
                                  WHERE l.inventaire_id = ?');
            $st->execute([$id]);
            $lignes = array_column($st->fetchAll(), null, 'id');
            $maj = bdd()->prepare('UPDATE inventaire_lignes SET stock_compte = ?, stock_theorique = ? WHERE id = ?');
            $modifiees = 0;
            foreach ($comptes as $ligne_id => $quantite) {
                if (!isset($lignes[$ligne_id])) {
                    throw new ErreurMetier('Une ligne saisie ne fait pas partie de cet inventaire : rechargez la page.');
                }
                $quantite = ($quantite === null || $quantite === '') ? null : $quantite;
                if ($quantite !== null && (!is_numeric($quantite) || (int) $quantite != $quantite || (int) $quantite < 0 || (int) $quantite > 1000000)) {
                    throw new ErreurMetier('Une quantité comptée doit être un nombre entier, zéro ou plus.');
                }
                $avant = $lignes[$ligne_id]['stock_compte'];
                if (($quantite === null) === ($avant === null) && ($quantite === null || (int) $quantite === (int) $avant)) {
                    continue;
                }
                $maj->execute([$quantite === null ? null : (int) $quantite, (int) $lignes[$ligne_id]['stock_physique'], $ligne_id]);
                $modifiees++;
            }
            return $modifiees;
        });
    }

    /**
     * Valide l'inventaire (permission stock.ajuster, motif obligatoire) : pour chaque ligne comptée dont l'écart n'est
     * pas nul, UN ajustement de stock de type « inventaire » (clé inventaire-ligne:<id>). Renvoie le nombre de lignes ajustées.
     */
    public static function valider(int $id, string $motif): int {
        if (!peut('stock.ajuster')) {
            throw new ErreurMetier('La validation d\'un inventaire est réservée au gérant ou au propriétaire.');
        }
        $motif = texte_saisi($motif, 200);
        if ($motif === '') {
            throw new ErreurMetier('Indiquez le motif de la validation (inventaire mensuel, contrôle après un vol…).');
        }
        return transaction(function () use ($id, $motif) {
            $inventaire = self::verrouiller($id, 'brouillon');
            $st = bdd()->prepare('SELECT * FROM inventaire_lignes WHERE inventaire_id = ? AND stock_compte IS NOT NULL ORDER BY id');
            $st->execute([$id]);
            $lignes = $st->fetchAll();
            if (!$lignes) {
                throw new ErreurMetier('Aucune quantité n\'a encore été comptée : il n\'y a rien à valider.');
            }
            $ajustees = 0;
            $surplus = 0;
            $manquants = 0;
            foreach ($lignes as $l) {
                $ecart = (int) $l['stock_compte'] - (int) $l['stock_theorique'];
                if ($ecart !== 0 && Stock::ajuster((int) $l['variante_id'], $ecart, 'inventaire', [
                        'cle' => 'inventaire-ligne:' . $l['id'], 'origine' => 'inventaire', 'origine_id' => $id,
                        'motif' => 'Inventaire ' . $inventaire['numero'] . ' : ' . $motif])) {
                    $ajustees++;
                    $surplus += max(0, $ecart);
                    $manquants += max(0, -$ecart);
                }
            }
            bdd()->prepare("UPDATE inventaires SET statut = 'valide', motif = ?, valide_par = ?, valide_le = NOW() WHERE id = ? AND boutique_id = ?")
                 ->execute([$motif, utilisateur_id(), $id, boutique_id()]);
            Journal::noter('inventaire.valider', 'inventaire', $id, ['numero' => $inventaire['numero'], 'motif' => $motif,
                'lignes_comptees' => count($lignes), 'lignes_ajustees' => $ajustees, 'surplus' => $surplus, 'manquants' => $manquants]);
            return $ajustees;
        });
    }

    /** Abandonne un inventaire encore en brouillon : aucun stock n'est touché. */
    public static function annuler(int $id): void {
        if (!peut('stock.inventorier', 'stock.ajuster')) {
            throw new ErreurMetier('Votre rôle ne permet pas d\'annuler un inventaire.');
        }
        transaction(function () use ($id) {
            $inventaire = self::verrouiller($id, 'brouillon');
            bdd()->prepare("UPDATE inventaires SET statut = 'annule' WHERE id = ? AND boutique_id = ?")->execute([$id, boutique_id()]);
            Journal::noter('inventaire.annuler', 'inventaire', $id, ['numero' => $inventaire['numero']]);
        });
    }

    // ------------------------------------------------------------------ Interne

    private static function exiger(string $permission): void {
        if (!peut($permission)) {
            throw new ErreurMetier('Votre rôle ne permet pas de saisir un inventaire.');
        }
    }

    /** Verrouille l'inventaire jusqu'à la fin de la transaction ; refuse s'il n'est plus dans le statut attendu. */
    private static function verrouiller(int $id, string $statut): array {
        $st = bdd()->prepare('SELECT * FROM inventaires WHERE id = ? AND boutique_id = ? FOR UPDATE');
        $st->execute([$id, boutique_id()]);
        $inventaire = $st->fetch();
        if (!$inventaire) {
            throw new ErreurMetier('Inventaire introuvable.');
        }
        if ($inventaire['statut'] !== $statut) {
            throw new ErreurMetier('L\'inventaire ' . $inventaire['numero'] . ' est déjà ' . ($inventaire['statut'] === 'valide' ? 'validé' : 'annulé')
                . ' : il ne peut plus être modifié.');
        }
        return $inventaire;
    }

    private static function conditionLignes(int $inventaire_id, array $filtres): array {
        $condition = 'l.inventaire_id = ? AND i.boutique_id = ?';
        $valeurs = [$inventaire_id, boutique_id()];
        if (isset(self::VUE_SQL[$filtres['vue'] ?? ''])) {
            $condition .= ' AND ' . self::VUE_SQL[$filtres['vue']];
        }
        foreach (array_slice(preg_split('/\s+/u', trim((string) ($filtres['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $mot) {
            $motif = '%' . addcslashes($mot, '%_\\') . '%';
            $condition .= ' AND (a.designation LIKE ? OR a.reference LIKE ? OR v.code_barres LIKE ? OR v.taille LIKE ? OR v.couleur LIKE ?)';
            array_push($valeurs, $motif, $motif, $motif, $motif, $motif);
        }
        return [$condition, $valeurs];
    }

    /** Ajoute à chaque inventaire son résumé (une seule requête pour toute la liste). */
    private static function completer(array $inventaires): array {
        if (!$inventaires) {
            return [];
        }
        $ids = array_map(fn($i) => (int) $i['id'], $inventaires);
        $st = bdd()->prepare('SELECT l.inventaire_id, COUNT(*) AS lignes, COUNT(l.stock_compte) AS comptees,
                                     COALESCE(SUM(l.stock_compte IS NOT NULL AND l.stock_compte <> l.stock_theorique), 0) AS ecarts,
                                     COALESCE(SUM(GREATEST(l.stock_compte - l.stock_theorique, 0)), 0) AS surplus,
                                     COALESCE(SUM(GREATEST(l.stock_theorique - l.stock_compte, 0)), 0) AS manquants,
                                     COALESCE(SUM((l.stock_compte - l.stock_theorique) * v.cout_revient), 0) AS valeur_ecart,
                                     COUNT(DISTINCT COALESCE(a.categorie_id, 0)) AS categories, MIN(c.nom) AS categorie
                              FROM inventaire_lignes l JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                              LEFT JOIN categories c ON c.id = a.categorie_id
                              WHERE l.inventaire_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY l.inventaire_id');
        $st->execute($ids);
        $resumes = array_column($st->fetchAll(), null, 'inventaire_id');
        foreach ($inventaires as &$i) {
            $r = $resumes[$i['id']] ?? [];
            foreach (['lignes', 'comptees', 'ecarts', 'surplus', 'manquants'] as $cle) {
                $i[$cle] = (int) ($r[$cle] ?? 0);
            }
            $i['valeur_ecart'] = round((float) ($r['valeur_ecart'] ?? 0), 2);
            // Une seule catégorie parmi les lignes : l'inventaire a été ouvert sur elle (ou la boutique n'en a qu'une).
            $i['perimetre'] = ((int) ($r['categories'] ?? 0) === 1 && !empty($r['categorie'])) ? 'Catégorie « ' . $r['categorie'] . ' »' : 'Tout le stock';
        }
        return $inventaires;
    }
}

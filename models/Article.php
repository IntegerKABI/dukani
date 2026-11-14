<?php
/**
 * Catalogue : articles et variantes (« Chemise blanche — M / Blanc »). Chaque variante a son propre stock.
 *
 * Ce modèle n'écrit JAMAIS stock_physique, stock_reserve ni cout_revient : une variante naît avec un stock de zéro,
 * le stock vient des réceptions (models/Stock.php) et le coût de revient est calculé par Stock.
 * Un article ou une variante qui a déjà servi (achat, vente, mouvement de stock, inventaire) ne se supprime pas : il s'archive.
 */
class Article {
    /** Nombre maximal de photos gardées par article. */
    const PHOTOS_MAX = 8;

    // ------------------------------------------------------------------ Lectures

    /** Article de la boutique en cours, avec le nom de sa catégorie (« categorie »), ou null. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT a.*, c.nom AS categorie FROM articles a LEFT JOIN categories c ON c.id = a.categorie_id
                              WHERE a.id = ? AND a.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Toutes les variantes d'un article, dans l'ordre de leur création (S, M, L… tel que saisi), les archivées à la fin.
     * Chaque ligne porte aussi « disponible » (physique − réservé), « reference » et « designation » (pour designation_variante()).
     */
    public static function variantes(int $article_id): array {
        $st = bdd()->prepare('SELECT v.*, v.stock_physique - v.stock_reserve AS disponible, a.reference, a.designation
                              FROM variantes v JOIN articles a ON a.id = v.article_id
                              WHERE v.article_id = ? AND v.boutique_id = ? ORDER BY v.archive, v.id');
        $st->execute([$article_id, boutique_id()]);
        return $st->fetchAll();
    }

    /** Variante de la boutique en cours (sans son article), ou null. */
    public static function variante(int $variante_id): ?array {
        $st = bdd()->prepare('SELECT v.*, a.designation, a.reference FROM variantes v JOIN articles a ON a.id = v.article_id
                              WHERE v.id = ? AND v.boutique_id = ?');
        $st->execute([$variante_id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Nombre d'articles ['actifs' => n, 'archives' => n] répondant à la recherche et à la catégorie. */
    public static function compterParEtat(string $recherche = '', ?int $categorie_id = null): array {
        [$condition, $valeurs] = self::conditionListe($recherche, $categorie_id);
        $st = bdd()->prepare("SELECT a.archive, COUNT(*) AS n FROM articles a WHERE $condition GROUP BY a.archive");
        $st->execute($valeurs);
        $comptes = ['actifs' => 0, 'archives' => 0];
        foreach ($st->fetchAll() as $ligne) {
            $comptes[$ligne['archive'] ? 'archives' : 'actifs'] = (int) $ligne['n'];
        }
        return $comptes;
    }

    /**
     * Page de la liste des articles. Chaque ligne : nombre de variantes, stock physique et disponible totaux, prix de vente
     * le plus bas et le plus haut, et « sous_seuil » = nombre de variantes dont le disponible a atteint le seuil d'alerte.
     * Les variantes archivées d'un article actif ne comptent pas.
     */
    public static function lister(bool $archives, string $recherche = '', ?int $categorie_id = null, int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::conditionListe($recherche, $categorie_id);
        $valeurs[] = (int) $archives;
        $st = bdd()->prepare("SELECT a.id, a.reference, a.designation, a.modele, a.archive, c.nom AS categorie,
                                     COUNT(v.id) AS variantes,
                                     COALESCE(SUM(v.stock_physique), 0) AS physique,
                                     COALESCE(SUM(v.stock_physique - v.stock_reserve), 0) AS disponible,
                                     MIN(v.prix_vente) AS prix_min, MAX(v.prix_vente) AS prix_max,
                                     COALESCE(SUM(v.archive = 0 AND v.seuil_alerte > 0 AND v.stock_physique - v.stock_reserve <= v.seuil_alerte), 0) AS sous_seuil
                              FROM articles a
                              LEFT JOIN categories c ON c.id = a.categorie_id
                              LEFT JOIN variantes v ON v.article_id = a.id AND (v.archive = 0 OR a.archive = 1)
                              WHERE $condition AND a.archive = ?
                              GROUP BY a.id, a.reference, a.designation, a.modele, a.archive, c.nom
                              ORDER BY a.designation, a.id LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    /** Recherche par nom, référence, modèle ou code-barres d'une variante ; filtre par catégorie. */
    private static function conditionListe(string $recherche, ?int $categorie_id): array {
        $parties = ['a.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if ($categorie_id) {
            $parties[] = 'a.categorie_id = ?';
            $valeurs[] = $categorie_id;
        }
        if ($recherche !== '') {
            $motif = '%' . addcslashes($recherche, '%_\\') . '%';
            $parties[] = '(a.designation LIKE ? OR a.reference LIKE ? OR a.modele LIKE ?
                           OR EXISTS (SELECT 1 FROM variantes vb WHERE vb.article_id = a.id AND vb.code_barres LIKE ?))';
            array_push($valeurs, $motif, $motif, $motif, $motif);
        }
        return [implode(' AND ', $parties), $valeurs];
    }

    /**
     * Variantes qui ont déjà servi parmi celles données : [variante_id => true]. « Servi » = présente dans un mouvement
     * de stock, une ligne d'achat, de vente ou d'inventaire. Ces variantes (et leur article) ne peuvent qu'être archivées.
     */
    public static function utilisations(array $variante_ids): array {
        $variante_ids = array_values(array_unique(array_map('intval', $variante_ids)));
        if (!$variante_ids) {
            return [];
        }
        $liste = implode(',', array_fill(0, count($variante_ids), '?'));
        $st = bdd()->prepare("SELECT variante_id FROM stock_mouvements WHERE boutique_id = ? AND variante_id IN ($liste)
                              UNION SELECT variante_id FROM appro_lignes WHERE boutique_id = ? AND variante_id IN ($liste)
                              UNION SELECT variante_id FROM vente_lignes WHERE boutique_id = ? AND variante_id IN ($liste)
                              UNION SELECT l.variante_id FROM inventaire_lignes l JOIN inventaires i ON i.id = l.inventaire_id
                                    WHERE i.boutique_id = ? AND l.variante_id IN ($liste)");
        $b = boutique_id();
        $st->execute([$b, ...$variante_ids, $b, ...$variante_ids, $b, ...$variante_ids, $b, ...$variante_ids]);
        return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
    }

    /** Vrai si une variante au moins de l'article a déjà servi : la suppression définitive n'est alors plus possible. */
    public static function aServi(int $article_id): bool {
        return (bool) self::utilisations(array_column(self::variantes($article_id), 'id'));
    }

    /**
     * Référence proposée quand la saisie est laissée vide : trois premières lettres de la désignation et un numéro
     * d'ordre, libre dans la boutique (« Chemise blanche » → CHE-001, CHE-002…).
     */
    public static function proposerReference(string $designation): string {
        $accents = ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
                    'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', 'æ' => 'ae'];
        $lettres = strtoupper(preg_replace('/[^a-z0-9]+/', '', strtr(mb_strtolower($designation), $accents)));
        $prefixe = strlen($lettres) >= 2 ? substr($lettres, 0, 3) : 'ART';
        $st = bdd()->prepare('SELECT reference FROM articles WHERE boutique_id = ? AND reference LIKE ?');
        $st->execute([boutique_id(), $prefixe . '-%']);
        $dernier = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $reference) {
            if (preg_match('/^' . $prefixe . '-(\d{1,6})$/i', $reference, $m)) {
                $dernier = max($dernier, (int) $m[1]);
            }
        }
        return sprintf('%s-%03d', $prefixe, $dernier + 1);
    }

    // ------------------------------------------------------------------ Écritures

    /**
     * Crée ($id null) ou modifie un article et ses variantes, dans une seule transaction. Renvoie l'identifiant de l'article.
     *
     * $donnees   : reference (vide = proposée automatiquement), designation, categorie_id, modele, description.
     * $variantes : lignes telles que saisies — id (variante existante à modifier), taille, couleur, code_barres,
     *              prix_achat, prix_vente, seuil_alerte. Une ligne nouvelle laissée entièrement vide est ignorée.
     *              Les variantes existantes absentes de la saisie ne sont pas touchées (elles s'archivent, elles ne se retirent pas).
     *
     * Prix : à la création d'une variante, le prix de vente saisi est accepté (ajoutée à un article existant sans
     * prix.modifier, il est journalisé : « prix.creer »). Ensuite, le changer exige prix.modifier
     * (sans elle, la valeur reçue est ignorée) et chaque changement est journalisé. Le prix d'achat n'est lu qu'avec couts.voir.
     * Lève ErreurMetier ; plusieurs erreurs de saisie sont séparées par un retour à la ligne.
     */
    public static function enregistrer(array $donnees, array $variantes, ?int $id = null): int {
        $article = $id !== null ? self::trouver($id) : null;
        if ($id !== null && !$article) {
            throw new ErreurMetier('Article introuvable.');
        }
        $erreurs = [];
        $designation = texte_saisi($donnees['designation'] ?? '', 150);
        $reference = texte_saisi($donnees['reference'] ?? '', 40);
        $modele = texte_saisi($donnees['modele'] ?? '', 80);
        $description = texte_saisi($donnees['description'] ?? '', 500);
        $categorie_id = (int) ($donnees['categorie_id'] ?? 0) ?: null;

        if (mb_strlen($designation) < 2) {
            $erreurs[] = 'Indiquez la désignation de l\'article.';
        }
        if ($categorie_id !== null && !Categorie::trouver($categorie_id)) {
            $erreurs[] = 'Cette catégorie n\'existe plus : choisissez-en une autre.';
        }
        if ($reference === '' && $article) {
            $reference = $article['reference'];
        }
        if ($reference !== '') {
            $st = bdd()->prepare('SELECT designation FROM articles WHERE boutique_id = ? AND reference = ? AND id <> ?');
            $st->execute([boutique_id(), $reference, (int) $id]);
            if (($autre = $st->fetchColumn()) !== false) {
                $erreurs[] = 'La référence « ' . $reference . ' » est déjà celle de « ' . $autre . ' ».';
            }
        }

        $existantes = $id !== null ? array_column(self::variantes($id), null, 'id') : [];
        $lignes = self::lireVariantes($variantes, $existantes, $erreurs);
        if (!$lignes && !$existantes && !$erreurs) {
            $erreurs[] = 'Ajoutez au moins une variante, avec son prix de vente (taille et couleur facultatives).';
        }
        if ($erreurs) {
            throw new ErreurMetier(implode("\n", array_unique($erreurs)));
        }

        $prix_modifiables = peut('prix.modifier');
        $couts_visibles = peut('couts.voir');
        try {
            return transaction(function () use ($id, $article, $designation, $reference, $modele, $description, $categorie_id,
                                                $lignes, $existantes, $prix_modifiables, $couts_visibles) {
                if ($id === null) {
                    $reference = $reference !== '' ? $reference : self::proposerReference($designation);
                    bdd()->prepare('INSERT INTO articles (boutique_id, reference, designation, categorie_id, modele, description) VALUES (?, ?, ?, ?, ?, ?)')
                         ->execute([boutique_id(), $reference, $designation, $categorie_id, $modele, $description]);
                    $id = (int) bdd()->lastInsertId();
                } else {
                    bdd()->prepare('UPDATE articles SET reference = ?, designation = ?, categorie_id = ?, modele = ?, description = ? WHERE id = ? AND boutique_id = ?')
                         ->execute([$reference, $designation, $categorie_id, $modele, $description, $id, boutique_id()]);
                }
                $ajout = bdd()->prepare('INSERT INTO variantes (boutique_id, article_id, taille, couleur, code_barres, prix_achat, prix_vente, seuil_alerte)
                                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $maj = bdd()->prepare('UPDATE variantes SET taille = ?, couleur = ?, code_barres = ?, prix_achat = ?, prix_vente = ?, seuil_alerte = ?
                                       WHERE id = ? AND boutique_id = ?');
                foreach ($lignes as $l) {
                    if (!$l['id']) {
                        $ajout->execute([boutique_id(), $id, $l['taille'], $l['couleur'], $l['code_barres'],
                                         $couts_visibles ? (float) $l['prix_achat'] : 0, (float) $l['prix_vente'], $l['seuil_alerte']]);
                        if ($article && !$prix_modifiables) {
                            // Une déclinaison ajoutée à un article existant fixe un prix de vente sans la permission
                            // prix.modifier (le magasinier crée ses tailles et couleurs) : le propriétaire le voit au journal.
                            Journal::noter('prix.creer', 'variante', (int) bdd()->lastInsertId(), [
                                'prix_vente' => (float) $l['prix_vente'],
                                'article' => designation_variante(['designation' => $designation, 'taille' => $l['taille'], 'couleur' => $l['couleur']]),
                            ]);
                        }
                        continue;
                    }
                    $avant = $existantes[$l['id']];
                    // Sans la permission, la valeur reçue ne compte pas : on garde le prix en place.
                    $prix_vente = ($prix_modifiables && $l['prix_vente'] !== null) ? (float) $l['prix_vente'] : (float) $avant['prix_vente'];
                    $prix_achat = ($couts_visibles && $l['prix_achat'] !== null) ? (float) $l['prix_achat'] : (float) $avant['prix_achat'];
                    $maj->execute([$l['taille'], $l['couleur'], $l['code_barres'], $prix_achat, $prix_vente, $l['seuil_alerte'], $l['id'], boutique_id()]);
                    $nom = designation_variante(['designation' => $designation, 'taille' => $l['taille'], 'couleur' => $l['couleur']]);
                    if (abs($prix_vente - (float) $avant['prix_vente']) >= 0.005) {
                        Journal::noter('prix.modifier', 'variante', (int) $l['id'], ['avant' => (float) $avant['prix_vente'], 'apres' => $prix_vente, 'variante' => $nom]);
                    }
                    if (abs($prix_achat - (float) $avant['prix_achat']) >= 0.005) {
                        Journal::noter('prix_achat.modifier', 'variante', (int) $l['id'], ['avant' => (float) $avant['prix_achat'], 'apres' => $prix_achat, 'variante' => $nom]);
                    }
                }
                return $id;
            });
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            // Deux enregistrements simultanés : l'index unique de la base a tranché.
            throw new ErreurMetier('Cette référence, ce code-barres ou cette variante vient d\'être enregistré par quelqu\'un d\'autre. Vérifiez puis recommencez.');
        }
    }

    /**
     * Contrôle les lignes de variantes saisies et les renvoie nettoyées. Une valeur de prix laissée vide sur une variante
     * existante vaut null (« ne pas toucher »). Ajoute ses messages à $erreurs.
     */
    private static function lireVariantes(array $saisie, array $existantes, array &$erreurs): array {
        $lignes = [];
        $n = 0;
        foreach ($saisie as $ligne) {
            if (!is_array($ligne)) {
                continue;
            }
            $vid = (int) ($ligne['id'] ?? 0);
            $taille = texte_saisi($ligne['taille'] ?? '', 30);
            $couleur = texte_saisi($ligne['couleur'] ?? '', 40);
            $code = mb_substr(preg_replace('/\s+/u', '', (string) ($ligne['code_barres'] ?? '')), 0, 40);
            $achat = trim((string) ($ligne['prix_achat'] ?? ''));
            $vente = trim((string) ($ligne['prix_vente'] ?? ''));
            $seuil = trim((string) ($ligne['seuil_alerte'] ?? ''));
            if (!$vid && $taille === '' && $couleur === '' && $code === '' && $achat === '' && $vente === '') {
                continue;   // ligne ajoutée puis laissée vide
            }
            $n++;
            $nom = 'Variante ' . $n . (($taille . $couleur) !== '' ? ' (' . implode(' / ', array_filter([$taille, $couleur], fn($x) => $x !== '')) . ')' : '');
            if ($vid && !isset($existantes[$vid])) {
                $erreurs[] = "$nom : cette variante n'appartient pas à cet article. Rechargez la page.";
                continue;
            }
            $prix_vente = $vente === '' ? null : montant_saisi($vente);
            $prix_achat = $achat === '' ? null : montant_saisi($achat);
            $seuil_alerte = $seuil === '' ? 0 : entier_saisi($seuil, 0, 100000);
            if ($vente !== '' && $prix_vente === null) {
                $erreurs[] = "$nom : le prix de vente n'est pas un montant valide.";
            } elseif ($vente === '' && !$vid) {
                $erreurs[] = "$nom : indiquez le prix de vente.";
            }
            if ($achat !== '' && $prix_achat === null) {
                $erreurs[] = "$nom : le prix d'achat n'est pas un montant valide.";
            }
            if ($seuil_alerte === null) {
                $erreurs[] = "$nom : le seuil d'alerte doit être un nombre entier.";
            }
            $lignes[] = ['id' => $vid, 'nom' => $nom, 'taille' => $taille, 'couleur' => $couleur, 'code_barres' => $code !== '' ? $code : null,
                         'prix_achat' => $prix_achat, 'prix_vente' => $prix_vente, 'seuil_alerte' => (int) $seuil_alerte];
        }

        // Une même taille et couleur, ou un même code-barres, ne se répète pas : ni dans la saisie, ni avec le reste du catalogue.
        $saisies = array_filter(array_column($lignes, 'id'));
        $cles = [];
        $codes = [];
        foreach ($existantes as $v) {
            if (!in_array((int) $v['id'], $saisies, true)) {
                $cles[mb_strtolower($v['taille'] . "\n" . $v['couleur'])] = true;
            }
        }
        foreach ($lignes as $l) {
            $cle = mb_strtolower($l['taille'] . "\n" . $l['couleur']);
            if (isset($cles[$cle])) {
                $erreurs[] = $l['nom'] . ' : cet article a déjà une variante de cette taille et de cette couleur'
                           . (($l['taille'] . $l['couleur']) === '' ? ' (précisez la taille ou la couleur).' : '.');
            }
            $cles[$cle] = true;
            if ($l['code_barres'] === null) {
                continue;
            }
            $code = mb_strtolower($l['code_barres']);
            if (isset($codes[$code])) {
                $erreurs[] = $l['nom'] . ' : le code-barres ' . $l['code_barres'] . ' est saisi deux fois.';
            }
            $codes[$code] = true;
            $st = bdd()->prepare('SELECT v.id, v.taille, v.couleur, a.designation FROM variantes v JOIN articles a ON a.id = v.article_id
                                  WHERE v.boutique_id = ? AND v.code_barres = ? AND v.id <> ?');
            $st->execute([boutique_id(), $l['code_barres'], $l['id']]);
            foreach ($st->fetchAll() as $autre) {
                if (!in_array((int) $autre['id'], $saisies, true)) {
                    $erreurs[] = $l['nom'] . ' : le code-barres ' . $l['code_barres'] . ' est déjà celui de « ' . designation_variante($autre) . ' ».';
                }
            }
        }
        return $lignes;
    }

    /** Archive ou remet en service un article. Refusé tant qu'il lui reste du stock (physique ou réservé). */
    public static function archiver(int $id, bool $archive = true): void {
        $article = self::trouver($id);
        if (!$article) {
            throw new ErreurMetier('Article introuvable.');
        }
        if ($archive) {
            $st = bdd()->prepare('SELECT COALESCE(SUM(stock_physique), 0) AS physique, COALESCE(SUM(stock_reserve), 0) AS reserve
                                  FROM variantes WHERE article_id = ? AND boutique_id = ?');
            $st->execute([$id, boutique_id()]);
            $stock = $st->fetch();
            if ((int) $stock['physique'] !== 0 || (int) $stock['reserve'] !== 0) {
                throw new ErreurMetier('« ' . $article['designation'] . ' » a encore du stock (' . self::texteStock((int) $stock['physique'], (int) $stock['reserve'])
                    . ') : il ne peut pas être archivé. Écoulez ce stock ou corrigez-le par un inventaire.');
            }
        }
        bdd()->prepare('UPDATE articles SET archive = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $archive, $id, boutique_id()]);
        Journal::noter($archive ? 'article.archiver' : 'article.desarchiver', 'article', $id, ['reference' => $article['reference'], 'designation' => $article['designation']]);
    }

    /**
     * Archive ou remet en service une variante ; renvoie l'identifiant de son article. Une variante qui a du stock
     * (physique ou réservé) ne s'archive pas, pas plus que la dernière variante active d'un article (on archive alors l'article).
     */
    public static function archiverVariante(int $variante_id, bool $archive = true): int {
        $v = self::variante($variante_id);
        if (!$v) {
            throw new ErreurMetier('Variante introuvable.');
        }
        if ($archive) {
            if ((int) $v['stock_physique'] !== 0 || (int) $v['stock_reserve'] !== 0) {
                throw new ErreurMetier('« ' . designation_variante($v) . ' » a encore du stock (' . self::texteStock((int) $v['stock_physique'], (int) $v['stock_reserve'])
                    . ') : cette variante ne peut pas être archivée. Écoulez ce stock ou corrigez-le par un inventaire.');
            }
            $st = bdd()->prepare('SELECT COUNT(*) FROM variantes WHERE article_id = ? AND boutique_id = ? AND archive = 0 AND id <> ?');
            $st->execute([$v['article_id'], boutique_id(), $variante_id]);
            if (!$v['archive'] && (int) $st->fetchColumn() === 0) {
                throw new ErreurMetier('C\'est la dernière variante active de cet article : archivez plutôt l\'article entier.');
            }
        }
        bdd()->prepare('UPDATE variantes SET archive = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $archive, $variante_id, boutique_id()]);
        Journal::noter($archive ? 'variante.archiver' : 'variante.desarchiver', 'variante', $variante_id, ['variante' => designation_variante($v)]);
        return (int) $v['article_id'];
    }

    /** Suppression définitive d'un article, de ses variantes et de ses photos : seulement s'il n'a jamais servi. */
    public static function supprimer(int $id): void {
        $article = self::trouver($id);
        if (!$article) {
            throw new ErreurMetier('Article introuvable.');
        }
        $photos = Depot::liste('article', $id);
        transaction(function () use ($id, $article) {
            if (self::aServi($id)) {
                throw new ErreurMetier('« ' . $article['designation'] . ' » a déjà servi (achat, vente, mouvement de stock ou inventaire) : il ne peut plus être supprimé, seulement archivé.');
            }
            bdd()->prepare('DELETE FROM articles WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);   // ses variantes suivent (clé étrangère)
            Journal::noter('article.supprimer', 'article', $id, ['reference' => $article['reference'], 'designation' => $article['designation']]);
        });
        foreach ($photos as $photo) {
            Depot::supprimer((int) $photo['id']);
        }
    }

    /** Suppression définitive d'une variante jamais utilisée ; renvoie l'identifiant de son article, qui garde au moins une variante. */
    public static function supprimerVariante(int $variante_id): int {
        $v = self::variante($variante_id);
        if (!$v) {
            throw new ErreurMetier('Variante introuvable.');
        }
        return transaction(function () use ($v, $variante_id) {
            if (self::utilisations([$variante_id])) {
                throw new ErreurMetier('« ' . designation_variante($v) . ' » a déjà servi (achat, vente, mouvement de stock ou inventaire) : elle ne peut plus être supprimée, seulement archivée.');
            }
            $st = bdd()->prepare('SELECT COUNT(*) FROM variantes WHERE article_id = ? AND boutique_id = ? AND id <> ?');
            $st->execute([$v['article_id'], boutique_id(), $variante_id]);
            if ((int) $st->fetchColumn() === 0) {
                throw new ErreurMetier('Un article garde au moins une variante : supprimez plutôt l\'article.');
            }
            bdd()->prepare('DELETE FROM variantes WHERE id = ? AND boutique_id = ?')->execute([$variante_id, boutique_id()]);
            Journal::noter('variante.supprimer', 'variante', $variante_id, ['variante' => designation_variante($v)]);
            return (int) $v['article_id'];
        });
    }

    private static function texteStock(int $physique, int $reserve): string {
        return $physique . ' en boutique' . ($reserve > 0 ? ', dont ' . $reserve . ' réservé' . ($reserve > 1 ? 's' : '') : '');
    }
}

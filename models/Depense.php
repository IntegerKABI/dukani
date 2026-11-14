<?php
/**
 * Dépenses (autres charges) : loyer, électricité, Internet, publicité, emballages, transport, autres frais.
 *
 * La dépense est la charge constatée (montant, devise, taux du jour) ; ses règlements sont des mouvements de caisse
 * (nature « depense », origine « depense », clé « depense:<id>:reglement:<jeton> ») qui lui restent liés.
 * Reste à payer = montant − montant_paye. Un règlement rejoué (même jeton) ne décaisse pas une seconde fois.
 * Une dépense n'est jamais supprimée : elle s'annule avec un motif, et seulement tant que rien n'a été payé.
 */
class Depense {
    // ------------------------------------------------------------------ Catégories

    /** Catégories de la boutique avec le nombre de dépenses qui les utilisent (« utilisations »). */
    public static function categories(): array {
        $st = bdd()->prepare('SELECT c.id, c.nom, (SELECT COUNT(*) FROM depenses d WHERE d.categorie_id = c.id AND d.boutique_id = c.boutique_id) AS utilisations
                              FROM depense_categories c WHERE c.boutique_id = ? ORDER BY c.nom');
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    public static function trouverCategorie(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM depense_categories WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Ajoute ($id null) ou renomme une catégorie. Deux catégories ne portent pas le même nom. */
    public static function enregistrerCategorie(string $nom, ?int $id = null): int {
        Caisse::autoriser('depenses.gerer');
        $nom = texte_saisi($nom, 80);
        if (mb_strlen($nom) < 2) {
            throw new ErreurMetier('Indiquez le nom de la catégorie.');
        }
        if ($id !== null && !self::trouverCategorie($id)) {
            throw new ErreurMetier('Catégorie introuvable.');
        }
        $st = bdd()->prepare('SELECT 1 FROM depense_categories WHERE boutique_id = ? AND nom = ? AND id <> ?');
        $st->execute([boutique_id(), $nom, (int) $id]);
        if ($st->fetchColumn()) {
            throw new ErreurMetier("La catégorie « $nom » existe déjà.");
        }
        if ($id === null) {
            bdd()->prepare('INSERT INTO depense_categories (boutique_id, nom) VALUES (?, ?)')->execute([boutique_id(), $nom]);
            return (int) bdd()->lastInsertId();
        }
        bdd()->prepare('UPDATE depense_categories SET nom = ? WHERE id = ? AND boutique_id = ?')->execute([$nom, $id, boutique_id()]);
        return $id;
    }

    /** Supprime une catégorie qu'aucune dépense n'utilise ; sinon on la renomme. */
    public static function supprimerCategorie(int $id): void {
        Caisse::autoriser('depenses.gerer');
        $categorie = self::trouverCategorie($id);
        if (!$categorie) {
            throw new ErreurMetier('Catégorie introuvable.');
        }
        $st = bdd()->prepare('SELECT COUNT(*) FROM depenses WHERE boutique_id = ? AND categorie_id = ?');
        $st->execute([boutique_id(), $id]);
        if ((int) $st->fetchColumn() > 0) {
            throw new ErreurMetier("« {$categorie['nom']} » sert à des dépenses déjà enregistrées : renommez-la plutôt que de la supprimer.");
        }
        bdd()->prepare('DELETE FROM depense_categories WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
    }

    // ------------------------------------------------------------------ Lectures

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT d.*, c.nom AS categorie, u.nom_complet AS auteur
                              FROM depenses d LEFT JOIN depense_categories c ON c.id = d.categorie_id LEFT JOIN utilisateurs u ON u.id = d.utilisateur_id
                              WHERE d.id = ? AND d.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    public static function reste(array $d): float {
        return $d['statut'] === 'annulee' ? 0.0 : round((float) $d['montant'] - (float) $d['montant_paye'], 2);
    }

    /** Filtres : categorie_id, statut, du, au (AAAA-MM-JJ), q (bénéficiaire ou motif). */
    public static function lister(array $filtres = [], int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT d.*, c.nom AS categorie FROM depenses d LEFT JOIN depense_categories c ON c.id = d.categorie_id
                              WHERE $condition ORDER BY d.date_depense DESC, d.id DESC LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM depenses d WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** Nombre de dépenses par statut pour les mêmes filtres, statut mis à part : ['a_payer' => 3, …]. */
    public static function comptesParStatut(array $filtres = []): array {
        unset($filtres['statut']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT d.statut, COUNT(*) FROM depenses d WHERE $condition GROUP BY d.statut");
        $st->execute($valeurs);
        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Totaux par devise des dépenses filtrées, annulées exclues : ['USD' => ['montant' => …, 'paye' => …, 'reste' => …, 'nombre' => n]].
     * Jamais d'addition entre devises : chaque total reste dans la sienne.
     */
    public static function totaux(array $filtres = []): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT d.devise, SUM(d.montant) AS montant, SUM(d.montant_paye) AS paye, COUNT(*) AS nombre
                              FROM depenses d WHERE $condition AND d.statut <> 'annulee' GROUP BY d.devise ORDER BY d.devise DESC");
        $st->execute($valeurs);
        $totaux = [];
        foreach ($st->fetchAll() as $l) {
            $totaux[$l['devise']] = ['montant' => (float) $l['montant'], 'paye' => (float) $l['paye'],
                                     'reste' => round((float) $l['montant'] - (float) $l['paye'], 2), 'nombre' => (int) $l['nombre']];
        }
        return $totaux;
    }

    private static function condition(array $filtres): array {
        $parties = ['d.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (!empty($filtres['categorie_id'])) {
            $parties[] = 'd.categorie_id = ?';
            $valeurs[] = (int) $filtres['categorie_id'];
        }
        if (!empty($filtres['statut']) && isset(STATUTS['charge'][$filtres['statut']])) {
            $parties[] = 'd.statut = ?';
            $valeurs[] = $filtres['statut'];
        }
        if (!empty($filtres['du'])) {
            $parties[] = 'd.date_depense >= ?';
            $valeurs[] = $filtres['du'];
        }
        if (!empty($filtres['au'])) {
            $parties[] = 'd.date_depense <= ?';
            $valeurs[] = $filtres['au'];
        }
        [$recherche, $motifs] = condition_recherche((string) ($filtres['q'] ?? ''), ['d.beneficiaire', 'd.motif']);
        if ($recherche !== '') {
            $parties[] = $recherche;
            $valeurs = array_merge($valeurs, $motifs);
        }
        return [implode(' AND ', $parties), $valeurs];
    }

    // ------------------------------------------------------------------ Écritures

    /**
     * Constate une dépense. $d : date_depense (défaut aujourd'hui), beneficiaire, categorie_id, motif, montant, devise,
     * taux. Rien ne sort de la caisse ici : le règlement est un acte distinct (payer()). Renvoie son identifiant.
     */
    public static function creer(array $d): int {
        Caisse::autoriser('depenses.gerer');
        $date = date_saisie($d['date_depense'] ?? date('Y-m-d'));
        if (!$date || $date > date('Y-m-d')) {
            throw new ErreurMetier('La date de la dépense n\'est pas valide (elle ne peut pas être dans le futur).');
        }
        $motif = texte_saisi($d['motif'] ?? '', 255);
        if (mb_strlen($motif) < 3) {
            throw new ErreurMetier('Indiquez le motif de la dépense.');
        }
        $montant = is_float($d['montant'] ?? null) || is_int($d['montant'] ?? null) ? round((float) $d['montant'], 2) : montant_saisi($d['montant'] ?? '');
        if ($montant === null || $montant <= 0) {
            throw new ErreurMetier('Le montant de la dépense doit être supérieur à zéro.');
        }
        if (!devise_valide($d['devise'] ?? null)) {
            throw new ErreurMetier('Choisissez la devise de la dépense.');
        }
        $categorie = self::trouverCategorie((int) ($d['categorie_id'] ?? 0));
        if (!$categorie) {
            throw new ErreurMetier('Choisissez la catégorie de la dépense.');
        }
        // Le taux de la dépense sert par défaut à son règlement et aux rapports : borné lui aussi autour du taux du jour.
        $taux = taux_operation((float) ($d['taux'] ?? 0));
        bdd()->prepare('INSERT INTO depenses (boutique_id, date_depense, beneficiaire, categorie_id, motif, montant, devise, taux, utilisateur_id)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
             ->execute([boutique_id(), $date, texte_saisi($d['beneficiaire'] ?? '', 120), $categorie['id'], $motif, $montant, $d['devise'], $taux, utilisateur_id()]);
        return (int) bdd()->lastInsertId();
    }

    /**
     * Règle tout ou partie d'une dépense depuis une caisse : UN mouvement par règlement, jamais plus que le reste.
     * $options : jeton (du formulaire : rejoué, il ne décaisse pas une seconde fois), date (défaut aujourd'hui),
     * taux (si la caisse est dans l'autre devise : le mouvement est converti dans la devise de la caisse, la dépense
     * garde son montant dans la sienne).
     * Renvoie l'identifiant du mouvement, ou null si ce règlement était déjà enregistré.
     */
    public static function payer(int $id, float $montant, int $caisse_id, array $options = []): ?int {
        Caisse::autoriser('depenses.gerer');
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant payé doit être supérieur à zéro.');
        }
        $caisse = Tresorerie::caisseSaisie($caisse_id);
        $date_operation = Caisse::dateOperation($options['date'] ?? null);
        $jeton = preg_match('/^[a-f0-9]{32}$/', (string) ($options['jeton'] ?? '')) ? $options['jeton'] : bin2hex(random_bytes(16));

        return transaction(function () use ($id, $montant, $caisse, $date_operation, $jeton, $options) {
            // Verrou sur la dépense : deux règlements simultanés ne dépassent pas le reste à eux deux.
            $st = bdd()->prepare('SELECT * FROM depenses WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$id, boutique_id()]);
            $d = $st->fetch();
            if (!$d) {
                throw new ErreurMetier('Dépense introuvable.');
            }
            if (Caisse::dejaEcrit("depense:$id:reglement:$jeton")) {
                return null;   // même jeton : ce règlement a déjà décaissé, on ne touche plus à rien
            }
            if ($d['statut'] === 'annulee') {
                throw new ErreurMetier('Cette dépense est annulée : elle ne peut plus être payée.');
            }
            $reste = self::reste($d);
            if ($reste <= 0.004) {
                throw new ErreurMetier('Cette dépense est déjà entièrement payée.');
            }
            if ($montant > $reste + 0.004) {
                throw new ErreurMetier('Le montant dépasse le reste à payer (' . argent($reste, $d['devise']) . ').');
            }
            // Un taux saisi est borné autour du taux du jour (sauf pour le propriétaire) ; sans saisie, celui de la dépense.
            $taux = (float) ($options['taux'] ?? 0) > 0 ? taux_operation((float) $options['taux']) : (float) $d['taux'];
            $mouvement = Tresorerie::mouvement((int) $caisse['id'], 'sortie', convertir($montant, $d['devise'], $caisse['devise'], $taux), 'depense', [
                'cle' => "depense:$id:reglement:$jeton", 'origine' => 'depense', 'origine_id' => $id, 'taux' => $taux, 'date_operation' => $date_operation,
                'motif' => mb_substr(($d['beneficiaire'] !== '' ? $d['beneficiaire'] . ' : ' : '') . $d['motif'], 0, 255),
            ]);
            if ($mouvement === null) {
                return null;
            }
            $paye =round((float) $d['montant_paye'] + $montant, 2);
            bdd()->prepare('UPDATE depenses SET montant_paye = ?, statut = ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$paye, $paye >= (float) $d['montant'] - 0.004 ? 'payee' : 'partiel', $id, boutique_id()]);
            return $mouvement;
        });
    }

    /**
     * Annule une dépense saisie par erreur, avec un motif. Refusé dès qu'un règlement existe : l'argent est sorti,
     * la charge et son décaissement restent liés (l'erreur se corrige alors par une entrée en caisse motivée).
     */
    public static function annuler(int $id, string $motif): void {
        Caisse::autoriser('depenses.gerer');
        $motif = texte_saisi($motif, 255);
        if (mb_strlen($motif) < 3) {
            throw new ErreurMetier('Indiquez le motif de l\'annulation.');
        }
        transaction(function () use ($id, $motif) {
            $st = bdd()->prepare('SELECT * FROM depenses WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$id, boutique_id()]);
            $d = $st->fetch();
            if (!$d) {
                throw new ErreurMetier('Dépense introuvable.');
            }
            if ($d['statut'] === 'annulee') {
                throw new ErreurMetier('Cette dépense est déjà annulée.');
            }
            if ((float) $d['montant_paye'] > 0.004) {
                throw new ErreurMetier('Cette dépense a déjà été payée (' . argent($d['montant_paye'], $d['devise']) . ') : elle ne peut plus être annulée.');
            }
            bdd()->prepare("UPDATE depenses SET statut = 'annulee' WHERE id = ? AND boutique_id = ?")->execute([$id, boutique_id()]);
            Journal::noter('depense.annuler', 'depense', $id, ['motif' => $motif, 'montant' => (float) $d['montant'], 'devise' => $d['devise'],
                                                               'beneficiaire' => $d['beneficiaire'], 'objet' => $d['motif']]);
        });
    }

    /** Motif et auteur de l'annulation (gardés au journal des modifications), ou null. */
    public static function annulation(int $id): ?array {
        $st = bdd()->prepare("SELECT j.details, j.cree_le, u.nom_complet AS auteur FROM journal j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
                              WHERE j.boutique_id = ? AND j.action = 'depense.annuler' AND j.objet = 'depense' AND j.objet_id = ? ORDER BY j.id DESC LIMIT 1");
        $st->execute([boutique_id(), $id]);
        $l = $st->fetch();
        if (!$l) {
            return null;
        }
        $details = json_decode((string) $l['details'], true) ?: [];
        return ['motif' => (string) ($details['motif'] ?? ''), 'auteur' => (string) $l['auteur'], 'cree_le' => $l['cree_le']];
    }
}

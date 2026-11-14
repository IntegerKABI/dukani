<?php
/**
 * Fournisseurs d'une boutique. La dette envers un fournisseur se lit dans ses approvisionnements :
 * total des articles − articles refusés au contrôle + frais − montant payé, hors brouillons et achats annulés, par devise.
 * Un fournisseur qui a des approvisionnements ne se supprime pas : il s'archive.
 */
class Fournisseur {
    /** Ce qui est dû en tout sur un approvisionnement : ce qui est refusé au contrôle n'est pas dû. */
    const TOTAL_DU = '(total_articles - total_refuse + total_frais)';
    /** Reste dû sur un approvisionnement (négatif : avoir chez le fournisseur). */
    const RESTE = '(total_articles - total_refuse + total_frais - montant_paye)';
    /** Un brouillon n'engage rien, un achat annulé ne doit plus rien. */
    const ENGAGES = "statut NOT IN ('brouillon', 'annule')";

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM fournisseurs WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Fournisseurs non archivés (id, nom), par ordre alphabétique : liste déroulante d'un approvisionnement. */
    public static function actifs(): array {
        $st = bdd()->prepare('SELECT id, nom FROM fournisseurs WHERE boutique_id = ? AND archive = 0 ORDER BY nom, id');
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    /**
     * Crée ($id null) ou modifie un fournisseur ; renvoie son identifiant.
     * $donnees : nom, telephone, email, adresse, notes. En modification, une clé absente laisse la valeur en place.
     */
    public static function enregistrer(array $donnees, ?int $id = null): int {
        $existant = $id !== null ? self::trouver($id) : null;
        if ($id !== null && !$existant) {
            throw new ErreurMetier('Fournisseur introuvable.');
        }
        $v = [];
        foreach (['nom' => 120, 'email' => 150, 'adresse' => 255, 'notes' => 500] as $champ => $longueur) {
            $v[$champ] = array_key_exists($champ, $donnees) ? texte_saisi($donnees[$champ], $longueur) : (string) ($existant[$champ] ?? '');
        }
        $v['email'] = strtolower($v['email']);
        $v['telephone'] = (string) ($existant['telephone'] ?? '');
        $erreurs = [];
        if (array_key_exists('telephone', $donnees)) {
            $saisi = trim((string) $donnees['telephone']);
            $v['telephone'] = $saisi === '' ? '' : (string) normaliser_telephone($saisi);
            if ($saisi !== '' && $v['telephone'] === '') {
                $erreurs[] = 'Le numéro de téléphone n\'est pas valide (exemples : 097 65 26 633, +256 772 123 456).';
            }
        }
        if (mb_strlen($v['nom']) < 2) {
            $erreurs[] = 'Indiquez le nom du fournisseur.';
        }
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'L\'adresse e-mail n\'est pas valide.';
        }
        if ($erreurs) {
            throw new ErreurMetier(implode("\n", $erreurs));
        }
        $valeurs = [$v['nom'], $v['telephone'], $v['email'], $v['adresse'], $v['notes']];
        if ($id === null) {
            bdd()->prepare('INSERT INTO fournisseurs (boutique_id, nom, telephone, email, adresse, notes) VALUES (?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), ...$valeurs]);
            return (int) bdd()->lastInsertId();
        }
        bdd()->prepare('UPDATE fournisseurs SET nom = ?, telephone = ?, email = ?, adresse = ?, notes = ? WHERE id = ? AND boutique_id = ?')
             ->execute([...$valeurs, $id, boutique_id()]);
        return $id;
    }

    /** Autre fournisseur non archivé du même nom (doublon probable), ou null. */
    public static function parNom(string $nom, int $sauf_id = 0): ?array {
        $st = bdd()->prepare('SELECT * FROM fournisseurs WHERE boutique_id = ? AND nom = ? AND archive = 0 AND id <> ? ORDER BY id LIMIT 1');
        $st->execute([boutique_id(), texte_saisi($nom, 120), $sauf_id]);
        return $st->fetch() ?: null;
    }

    // ------------------------------------------------------------------ Liste

    /** ['actifs' => n, 'archives' => n] pour la recherche en cours. */
    public static function compterParEtat(string $recherche = ''): array {
        [$condition, $valeurs] = self::conditionListe($recherche);
        $st = bdd()->prepare("SELECT archive, COUNT(*) AS n FROM fournisseurs f WHERE $condition GROUP BY archive");
        $st->execute($valeurs);
        $comptes = ['actifs' => 0, 'archives' => 0];
        foreach ($st->fetchAll() as $ligne) {
            $comptes[$ligne['archive'] ? 'archives' : 'actifs'] = (int) $ligne['n'];
        }
        return $comptes;
    }

    /** Page de la liste, avec le nombre d'approvisionnements engagés de chaque fournisseur (« appros »). */
    public static function lister(bool $archives, string $recherche = '', int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::conditionListe($recherche);
        $valeurs[] = (int) $archives;
        $st = bdd()->prepare('SELECT f.*, (SELECT COUNT(*) FROM appros a WHERE a.fournisseur_id = f.id AND a.boutique_id = f.boutique_id AND a.' . self::ENGAGES . ") AS appros
                              FROM fournisseurs f WHERE $condition AND f.archive = ?
                              ORDER BY f.nom, f.id LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    private static function conditionListe(string $recherche): array {
        [$condition, $valeurs] = condition_recherche($recherche, ['f.nom', 'f.adresse', 'f.email'], ['f.telephone']);
        return ['f.boutique_id = ?' . ($condition ? " AND $condition" : ''), [boutique_id(), ...$valeurs]];
    }

    // ------------------------------------------------------------------ Approvisionnements et dette (lecture de la table appros)

    /** Dette envers plusieurs fournisseurs, par devise : [fournisseur_id => ['USD' => 250.0]]. Les devises soldées n'apparaissent pas. */
    public static function dettes(array $fournisseur_ids): array {
        $fournisseur_ids = array_values(array_unique(array_map('intval', $fournisseur_ids)));
        if (!$fournisseur_ids) {
            return [];
        }
        $st = bdd()->prepare('SELECT fournisseur_id, devise, SUM(' . self::RESTE . ') AS reste FROM appros
                              WHERE boutique_id = ? AND ' . self::ENGAGES . ' AND fournisseur_id IN (' . implode(',', array_fill(0, count($fournisseur_ids), '?')) . ')
                              GROUP BY fournisseur_id, devise HAVING ABS(SUM(' . self::RESTE . ')) >= 0.005');
        $st->execute([boutique_id(), ...$fournisseur_ids]);
        $dettes = [];
        foreach ($st->fetchAll() as $ligne) {
            $dettes[(int) $ligne['fournisseur_id']][$ligne['devise']] = (float) $ligne['reste'];
        }
        return $dettes;
    }

    /**
     * Résumé des approvisionnements engagés d'un fournisseur, par devise (« total » : ce qui est dû, articles refusés déduits) :
     * ['USD' => ['appros' => 4, 'total' => 1800.0, 'paye' => 1500.0, 'reste' => 300.0], …].
     */
    public static function resume(int $id): array {
        $st = bdd()->prepare('SELECT devise, COUNT(*) AS appros, SUM(' . self::TOTAL_DU . ') AS total, SUM(montant_paye) AS paye, SUM(' . self::RESTE . ') AS reste
                              FROM appros WHERE boutique_id = ? AND fournisseur_id = ? AND ' . self::ENGAGES . ' GROUP BY devise ORDER BY devise DESC');
        $st->execute([boutique_id(), $id]);
        $resume = [];
        foreach ($st->fetchAll() as $ligne) {
            $resume[$ligne['devise']] = ['appros' => (int) $ligne['appros'], 'total' => (float) $ligne['total'],
                                         'paye' => (float) $ligne['paye'], 'reste' => (float) $ligne['reste']];
        }
        return $resume;
    }

    /** Nombre d'approvisionnements du fournisseur, brouillons et annulés compris (zéro = suppression possible). */
    public static function compterAppros(int $id): int {
        $st = bdd()->prepare('SELECT COUNT(*) FROM appros WHERE boutique_id = ? AND fournisseur_id = ?');
        $st->execute([boutique_id(), $id]);
        return (int) $st->fetchColumn();
    }

    /** Approvisionnements du fournisseur, les plus récents d'abord, avec « total » (articles non refusés + frais) et « reste » dû. */
    public static function appros(int $id, int $limite = 25, int $decalage = 0): array {
        $st = bdd()->prepare('SELECT id, numero, date_achat, devise, statut, total_articles, total_frais, total_refuse, montant_paye,
                                     ' . self::TOTAL_DU . ' AS total, ' . self::RESTE . ' AS reste
                              FROM appros WHERE boutique_id = ? AND fournisseur_id = ?
                              ORDER BY date_achat DESC, id DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute([boutique_id(), $id]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Archivage

    public static function archiver(int $id, bool $archive = true): void {
        if (!self::trouver($id)) {
            throw new ErreurMetier('Fournisseur introuvable.');
        }
        bdd()->prepare('UPDATE fournisseurs SET archive = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $archive, $id, boutique_id()]);
    }

    /** Suppression définitive : seulement pour un fournisseur sans aucun approvisionnement (fiche créée par erreur, doublon). */
    public static function supprimer(int $id): void {
        $fournisseur = self::trouver($id);
        if (!$fournisseur) {
            throw new ErreurMetier('Fournisseur introuvable.');
        }
        if (self::compterAppros($id) > 0) {
            throw new ErreurMetier('« ' . $fournisseur['nom'] . ' » a des approvisionnements : sa fiche ne peut plus être supprimée, seulement archivée.');
        }
        bdd()->prepare('DELETE FROM fournisseurs WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
    }
}

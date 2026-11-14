<?php
/**
 * Clients d'une boutique. Le téléphone est facultatif (vente au comptoir) mais, s'il est donné, il est rangé au format
 * international (normaliser_telephone) pour être retrouvé quelle que soit la façon de le saisir. Commune, quartier et
 * repère servent aux livraisons. Un client qui a des ventes ne se supprime pas : il s'archive.
 */
class Client {
    /** Reste à payer d'une vente (CLAUDE.md) : négatif = somme à rembourser au client. */
    const RESTE = '((total - total_retours) - (montant_encaisse - montant_rembourse))';

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM clients WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Clients non archivés dont le nom ou le numéro contient la saisie (« Aline », « 097 65… », « +243 97… »), pour le
     * formulaire de vente. Sans saisie : les premiers par ordre alphabétique.
     */
    public static function rechercher(string $q, int $limite = 10): array {
        $q = mb_substr(trim($q), 0, 100);
        [$condition, $valeurs] = condition_recherche($q, ['nom'], ['telephone']);
        $st = bdd()->prepare('SELECT id, nom, telephone, email, adresse, commune, quartier, repere FROM clients
                              WHERE boutique_id = ? AND archive = 0' . ($condition ? " AND $condition" : '') . '
                              ORDER BY nom, id LIMIT ' . max(1, min(50, $limite)));
        $st->execute([boutique_id(), ...$valeurs]);
        return $st->fetchAll();
    }

    /**
     * Crée ($id null) ou modifie un client ; renvoie son identifiant.
     * $donnees : nom, telephone, email, adresse, commune, quartier, repere, notes. En modification, une clé absente
     * laisse la valeur en place. Un numéro déjà porté par un autre client n'est pas refusé (famille, téléphone partagé) :
     * à l'appelant de le signaler avec Client::parTelephone().
     */
    public static function enregistrer(array $donnees, ?int $id = null): int {
        $existant = $id !== null ? self::trouver($id) : null;
        if ($id !== null && !$existant) {
            throw new ErreurMetier('Client introuvable.');
        }
        $v = [];
        foreach (['nom' => 120, 'email' => 150, 'adresse' => 255, 'commune' => 80, 'quartier' => 80, 'repere' => 255, 'notes' => 500] as $champ => $longueur) {
            $v[$champ] = array_key_exists($champ, $donnees) ? texte_saisi($donnees[$champ], $longueur) : (string) ($existant[$champ] ?? '');
        }
        $v['email'] = strtolower($v['email']);
        $v['telephone'] = (string) ($existant['telephone'] ?? '');
        $erreurs = [];
        if (array_key_exists('telephone', $donnees)) {
            $saisi = trim((string) $donnees['telephone']);
            $v['telephone'] = $saisi === '' ? '' : (string) normaliser_telephone($saisi);
            if ($saisi !== '' && $v['telephone'] === '') {
                $erreurs[] = 'Le numéro de téléphone n\'est pas valide (exemple : 097 65 26 633). Laissez-le vide si le client n\'en a pas.';
            }
        }
        if (mb_strlen($v['nom']) < 2) {
            $erreurs[] = 'Indiquez le nom du client.';
        }
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'L\'adresse e-mail n\'est pas valide.';
        }
        if ($erreurs) {
            throw new ErreurMetier(implode("\n", $erreurs));
        }
        $valeurs = [$v['nom'], $v['telephone'], $v['email'], $v['adresse'], $v['commune'], $v['quartier'], $v['repere'], $v['notes']];
        if ($id === null) {
            bdd()->prepare('INSERT INTO clients (boutique_id, nom, telephone, email, adresse, commune, quartier, repere, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), ...$valeurs]);
            return (int) bdd()->lastInsertId();
        }
        bdd()->prepare('UPDATE clients SET nom = ?, telephone = ?, email = ?, adresse = ?, commune = ?, quartier = ?, repere = ?, notes = ?
                        WHERE id = ? AND boutique_id = ?')->execute([...$valeurs, $id, boutique_id()]);
        return $id;
    }

    /** Autre client non archivé portant ce numéro (doublon probable), ou null. $telephone : saisi ou déjà normalisé. */
    public static function parTelephone(string $telephone, int $sauf_id = 0): ?array {
        $numero = normaliser_telephone($telephone);
        if ($numero === null) {
            return null;
        }
        $st = bdd()->prepare('SELECT * FROM clients WHERE boutique_id = ? AND telephone = ? AND archive = 0 AND id <> ? ORDER BY id LIMIT 1');
        $st->execute([boutique_id(), $numero, $sauf_id]);
        return $st->fetch() ?: null;
    }

    // ------------------------------------------------------------------ Liste

    /** ['actifs' => n, 'archives' => n] pour la recherche en cours. */
    public static function compterParEtat(string $recherche = ''): array {
        [$condition, $valeurs] = self::conditionListe($recherche);
        $st = bdd()->prepare("SELECT archive, COUNT(*) AS n FROM clients c WHERE $condition GROUP BY archive");
        $st->execute($valeurs);
        $comptes = ['actifs' => 0, 'archives' => 0];
        foreach ($st->fetchAll() as $ligne) {
            $comptes[$ligne['archive'] ? 'archives' : 'actifs'] = (int) $ligne['n'];
        }
        return $comptes;
    }

    /** Page de la liste, avec le nombre de ventes non annulées de chaque client (« ventes »). */
    public static function lister(bool $archives, string $recherche = '', int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::conditionListe($recherche);
        $valeurs[] = (int) $archives;
        $st = bdd()->prepare("SELECT c.*, (SELECT COUNT(*) FROM ventes v WHERE v.client_id = c.id AND v.boutique_id = c.boutique_id AND v.statut <> 'annulee') AS ventes
                              FROM clients c WHERE $condition AND c.archive = ?
                              ORDER BY c.nom, c.id LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    private static function conditionListe(string $recherche): array {
        [$condition, $valeurs] = condition_recherche($recherche, ['c.nom', 'c.commune', 'c.quartier', 'c.adresse'], ['c.telephone']);
        return ['c.boutique_id = ?' . ($condition ? " AND $condition" : ''), [boutique_id(), ...$valeurs]];
    }

    // ------------------------------------------------------------------ Ventes et solde dû (lecture de la table ventes)

    /**
     * Solde dû par plusieurs clients, par devise : [client_id => ['USD' => 12.5, 'CDF' => 30000]].
     * Somme des restes à payer des ventes non annulées ; les devises soldées n'apparaissent pas.
     */
    public static function soldes(array $client_ids): array {
        $client_ids = array_values(array_unique(array_map('intval', $client_ids)));
        if (!$client_ids) {
            return [];
        }
        $st = bdd()->prepare('SELECT client_id, devise, SUM(' . self::RESTE . ") AS reste FROM ventes
                              WHERE boutique_id = ? AND statut <> 'annulee' AND client_id IN (" . implode(',', array_fill(0, count($client_ids), '?')) . ')
                              GROUP BY client_id, devise HAVING ABS(SUM(' . self::RESTE . ')) >= 0.005');
        $st->execute([boutique_id(), ...$client_ids]);
        $soldes = [];
        foreach ($st->fetchAll() as $ligne) {
            $soldes[(int) $ligne['client_id']][$ligne['devise']] = (float) $ligne['reste'];
        }
        return $soldes;
    }

    /**
     * Résumé des ventes non annulées d'un client, par devise :
     * ['USD' => ['ventes' => 3, 'total' => 120.0, 'encaisse' => 80.0, 'reste' => 40.0], …] (total net des retours).
     */
    public static function resume(int $id): array {
        $st = bdd()->prepare('SELECT devise, COUNT(*) AS ventes, SUM(total - total_retours) AS total,
                                     SUM(montant_encaisse - montant_rembourse) AS encaisse, SUM(' . self::RESTE . ") AS reste
                              FROM ventes WHERE boutique_id = ? AND client_id = ? AND statut <> 'annulee' GROUP BY devise ORDER BY devise DESC");
        $st->execute([boutique_id(), $id]);
        $resume = [];
        foreach ($st->fetchAll() as $ligne) {
            $resume[$ligne['devise']] = ['ventes' => (int) $ligne['ventes'], 'total' => (float) $ligne['total'],
                                         'encaisse' => (float) $ligne['encaisse'], 'reste' => (float) $ligne['reste']];
        }
        return $resume;
    }

    /** Nombre de ventes du client, annulées comprises (pagination de sa fiche ; zéro = suppression possible). */
    public static function compterVentes(int $id): int {
        $st = bdd()->prepare('SELECT COUNT(*) FROM ventes WHERE boutique_id = ? AND client_id = ?');
        $st->execute([boutique_id(), $id]);
        return (int) $st->fetchColumn();
    }

    /** Ventes du client, les plus récentes d'abord, chacune avec son « reste » à payer. */
    public static function ventes(int $id, int $limite = 25, int $decalage = 0): array {
        $st = bdd()->prepare('SELECT id, numero, cree_le, mode_remise, devise, total, total_retours, montant_encaisse, montant_rembourse,
                                     statut, statut_paiement, statut_livraison, ' . self::RESTE . ' AS reste
                              FROM ventes WHERE boutique_id = ? AND client_id = ?
                              ORDER BY cree_le DESC, id DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute([boutique_id(), $id]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Archivage

    public static function archiver(int $id, bool $archive = true): void {
        if (!self::trouver($id)) {
            throw new ErreurMetier('Client introuvable.');
        }
        bdd()->prepare('UPDATE clients SET archive = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $archive, $id, boutique_id()]);
    }

    /** Suppression définitive : seulement pour un client qui n'a aucune vente (fiche créée par erreur, doublon). */
    public static function supprimer(int $id): void {
        $client = self::trouver($id);
        if (!$client) {
            throw new ErreurMetier('Client introuvable.');
        }
        if (self::compterVentes($id) > 0) {
            throw new ErreurMetier('« ' . $client['nom'] . ' » a des ventes : sa fiche ne peut plus être supprimée, seulement archivée.');
        }
        bdd()->prepare('DELETE FROM clients WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
    }
}

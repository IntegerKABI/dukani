<?php
/**
 * Agents de la boutique (personnel) : identité, fonction, rémunération convenue, avances.
 * Suivi simple, sans moteur de paie réglementaire : aucune cotisation ni impôt n'est calculé.
 *
 * Une avance est décaissée UNE fois, au moment où elle est remise (caisse_mouvements nature « avance_agent »,
 * clé « avance:<id> »). Elle est ensuite imputée sur une rémunération (models/Remuneration.php) sans nouveau
 * mouvement de caisse : c'est ce qui interdit de payer deux fois la même somme.
 */
class Agent {
    const PERIODICITES = ['mensuelle' => 'Mensuelle', 'hebdomadaire' => 'Hebdomadaire', 'journaliere' => 'Journalière', 'a_la_tache' => 'À la tâche'];

    // ------------------------------------------------------------------ Contrat avec les autres modules

    /** Agents actifs (id, nom, fonction), par ordre alphabétique : liste de choix de l'agent acheteur d'un approvisionnement. */
    public static function actifs(): array {
        $st = bdd()->prepare('SELECT id, nom, fonction FROM agents WHERE boutique_id = ? AND actif = 1 ORDER BY nom');
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    /** Agent de la boutique en cours (avec le nom de son compte de connexion, « compte »), ou null. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT a.*, u.nom_complet AS compte FROM agents a
                              LEFT JOIN utilisateurs u ON u.id = a.utilisateur_id AND u.boutique_id = a.boutique_id
                              WHERE a.id = ? AND a.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    // ------------------------------------------------------------------ Lectures

    /**
     * Agents avec, par devise, leurs avances non imputées (« avances_libres ») et le reste à payer de leurs
     * rémunérations (« restes ») : ['USD' => 30.0, …]. $etat : 'actifs', 'inactifs' ou null (tous).
     */
    public static function lister(string $recherche = '', ?string $etat = null): array {
        [$condition, $valeurs] = condition_recherche($recherche, ['a.nom', 'a.fonction'], ['a.telephone']);
        $sql = 'SELECT a.* FROM agents a WHERE a.boutique_id = ?' . ($condition ? " AND $condition" : '');
        if ($etat === 'actifs' || $etat === 'inactifs') {
            $sql .= ' AND a.actif = ' . ($etat === 'actifs' ? 1 : 0);
        }
        $st = bdd()->prepare($sql . ' ORDER BY a.actif DESC, a.nom');
        $st->execute([boutique_id(), ...$valeurs]);
        $agents = [];
        foreach ($st->fetchAll() as $a) {
            $agents[(int) $a['id']] = $a + ['avances_libres' => [], 'restes' => []];
        }
        $st = bdd()->prepare('SELECT agent_id, devise, SUM(montant) AS total FROM agent_avances
                              WHERE boutique_id = ? AND remuneration_id IS NULL GROUP BY agent_id, devise');
        $st->execute([boutique_id()]);
        foreach ($st->fetchAll() as $l) {
            if (isset($agents[(int) $l['agent_id']])) {
                $agents[(int) $l['agent_id']]['avances_libres'][$l['devise']] = (float) $l['total'];
            }
        }
        $st = bdd()->prepare('SELECT agent_id, devise, SUM(total_du - avances_deduites - montant_paye) AS total FROM remunerations
                              WHERE boutique_id = ? GROUP BY agent_id, devise HAVING total > 0.004');
        $st->execute([boutique_id()]);
        foreach ($st->fetchAll() as $l) {
            if (isset($agents[(int) $l['agent_id']])) {
                $agents[(int) $l['agent_id']]['restes'][$l['devise']] = (float) $l['total'];
            }
        }
        return array_values($agents);
    }

    /** Nombre d'agents actifs et inactifs : ['actifs' => n, 'inactifs' => n]. */
    public static function comptes(): array {
        $st = bdd()->prepare('SELECT SUM(actif = 1) AS actifs, SUM(actif = 0) AS inactifs FROM agents WHERE boutique_id = ?');
        $st->execute([boutique_id()]);
        $l = $st->fetch() ?: [];
        return ['actifs' => (int) ($l['actifs'] ?? 0), 'inactifs' => (int) ($l['inactifs'] ?? 0)];
    }

    /** Avances d'un agent, les plus récentes d'abord, avec la période de la rémunération d'imputation et la caisse du décaissement. */
    public static function avances(int $agent_id): array {
        $st = bdd()->prepare("SELECT av.*, r.periode, c.nom AS caisse, u.nom_complet AS auteur
                              FROM agent_avances av
                              LEFT JOIN remunerations r ON r.id = av.remuneration_id
                              LEFT JOIN caisse_mouvements m ON m.boutique_id = av.boutique_id AND m.cle = CONCAT('avance:', av.id)
                              LEFT JOIN caisses c ON c.id = m.caisse_id
                              LEFT JOIN utilisateurs u ON u.id = av.utilisateur_id
                              WHERE av.boutique_id = ? AND av.agent_id = ? ORDER BY av.date_avance DESC, av.id DESC");
        $st->execute([boutique_id(), $agent_id]);
        return $st->fetchAll();
    }

    public static function trouverAvance(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM agent_avances WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Situation d'un agent, par devise : total dû (« du »), avances imputées, payé, reste à payer, avances non encore
     * imputées (« avances_libres ») et solde net (« net » = reste − avances non imputées ; négatif : l'agent a reçu
     * plus que ce qui lui est dû pour l'instant).
     */
    public static function soldes(int $agent_id): array {
        $vide = ['du' => 0.0, 'avances_imputees' => 0.0, 'paye' => 0.0, 'reste' => 0.0, 'avances_libres' => 0.0, 'net' => 0.0];
        $soldes = [];
        $st = bdd()->prepare('SELECT devise, SUM(total_du) AS du, SUM(avances_deduites) AS avances_imputees, SUM(montant_paye) AS paye
                              FROM remunerations WHERE boutique_id = ? AND agent_id = ? GROUP BY devise');
        $st->execute([boutique_id(), $agent_id]);
        foreach ($st->fetchAll() as $l) {
            $soldes[$l['devise']] = ['du' => (float) $l['du'], 'avances_imputees' => (float) $l['avances_imputees'], 'paye' => (float) $l['paye']] + $vide;
        }
        $st = bdd()->prepare('SELECT devise, SUM(montant) AS total FROM agent_avances
                              WHERE boutique_id = ? AND agent_id = ? AND remuneration_id IS NULL GROUP BY devise');
        $st->execute([boutique_id(), $agent_id]);
        foreach ($st->fetchAll() as $l) {
            $soldes[$l['devise']] = ['avances_libres' => (float) $l['total']] + ($soldes[$l['devise']] ?? $vide);
        }
        foreach ($soldes as $devise => $s) {
            $soldes[$devise]['reste'] = round($s['du'] - $s['avances_imputees'] - $s['paye'], 2);
            $soldes[$devise]['net'] = round($soldes[$devise]['reste'] - $s['avances_libres'], 2);
        }
        ksort($soldes);
        return array_reverse($soldes, true);   // USD avant CDF
    }

    /** Tout ce qui est sorti des caisses pour cet agent (avances et règlements de rémunérations), le plus récent d'abord. */
    public static function decaissements(int $agent_id): array {
        $st = bdd()->prepare("SELECT m.*, c.nom AS caisse, u.nom_complet AS auteur
                              FROM caisse_mouvements m JOIN caisses c ON c.id = m.caisse_id LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                              WHERE m.boutique_id = ?
                                AND ((m.origine = 'avance' AND m.origine_id IN (SELECT id FROM agent_avances WHERE agent_id = ? AND boutique_id = ?))
                                  OR (m.origine = 'remuneration' AND m.origine_id IN (SELECT id FROM remunerations WHERE agent_id = ? AND boutique_id = ?)))
                              ORDER BY m.date_operation DESC, m.id DESC");
        $st->execute([boutique_id(), $agent_id, boutique_id(), $agent_id, boutique_id()]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Écritures

    /**
     * Crée ou modifie un agent. $donnees : nom, telephone, fonction, remuneration_convenue, devise, periodicite,
     * utilisateur_id (compte de connexion lié, facultatif). Lève une ErreurMetier si la saisie est refusée.
     */
    public static function enregistrer(array $donnees, ?int $id = null): int {
        Caisse::autoriser('agents.gerer');
        $avant = $id !== null ? self::trouver($id) : null;
        if ($id !== null && !$avant) {
            throw new ErreurMetier('Agent introuvable.');
        }
        $nom = texte_saisi($donnees['nom'] ?? '', 120);
        if (mb_strlen($nom) < 2) {
            throw new ErreurMetier('Indiquez le nom de l\'agent.');
        }
        $telephone = '';
        if (trim((string) ($donnees['telephone'] ?? '')) !== '') {
            $telephone = normaliser_telephone((string) $donnees['telephone']);
            if (!$telephone) {
                throw new ErreurMetier('Le numéro de téléphone n\'est pas valide (exemple : 097 65 26 633).');
            }
        }
        $convenue = montant_saisi(($donnees['remuneration_convenue'] ?? '') === '' ? '0' : $donnees['remuneration_convenue']);
        if ($convenue === null) {
            throw new ErreurMetier('La rémunération convenue n\'est pas un montant valide.');
        }
        $devise = devise_valide($donnees['devise'] ?? null) ? $donnees['devise'] : devise_principale();
        $periodicite = isset(self::PERIODICITES[$donnees['periodicite'] ?? '']) ? $donnees['periodicite'] : 'mensuelle';
        $utilisateur_id = (int) ($donnees['utilisateur_id'] ?? 0) ?: null;
        if ($utilisateur_id !== null) {
            // Le compte lié vient du navigateur : il doit être de cette boutique et ne servir qu'à un seul agent.
            if (!Utilisateur::deLaBoutique($utilisateur_id)) {
                throw new ErreurMetier('Ce compte de connexion n\'existe pas dans la boutique.');
            }
            $st = bdd()->prepare('SELECT nom FROM agents WHERE boutique_id = ? AND utilisateur_id = ? AND id <> ?');
            $st->execute([boutique_id(), $utilisateur_id, (int) $id]);
            if ($autre = $st->fetchColumn()) {
                throw new ErreurMetier("Ce compte de connexion est déjà lié à l'agent « $autre ».");
            }
        }
        $fonction = texte_saisi($donnees['fonction'] ?? '', 80);

        return transaction(function () use ($id, $avant, $nom, $telephone, $fonction, $convenue, $devise, $periodicite, $utilisateur_id) {
            if ($id === null) {
                bdd()->prepare('INSERT INTO agents (boutique_id, utilisateur_id, nom, telephone, fonction, remuneration_convenue, devise, periodicite)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                     ->execute([boutique_id(), $utilisateur_id, $nom, $telephone, $fonction, $convenue, $devise, $periodicite]);
                $id = (int) bdd()->lastInsertId();
                Journal::noter('agent.creer', 'agent', $id, ['nom' => $nom, 'remuneration_convenue' => $convenue, 'devise' => $devise]);
                return $id;
            }
            bdd()->prepare('UPDATE agents SET utilisateur_id = ?, nom = ?, telephone = ?, fonction = ?, remuneration_convenue = ?, devise = ?, periodicite = ?
                            WHERE id = ? AND boutique_id = ?')
                 ->execute([$utilisateur_id, $nom, $telephone, $fonction, $convenue, $devise, $periodicite, $id, boutique_id()]);
            Journal::noter('agent.modifier', 'agent', $id, [
                'avant' => ['nom' => $avant['nom'], 'fonction' => $avant['fonction'], 'remuneration_convenue' => (float) $avant['remuneration_convenue'], 'devise' => $avant['devise']],
                'apres' => ['nom' => $nom, 'fonction' => $fonction, 'remuneration_convenue' => $convenue, 'devise' => $devise],
            ]);
            return $id;
        });
    }

    /** Un agent qui a servi n'est jamais supprimé : on le désactive (il disparaît des listes de choix, son historique reste). */
    public static function activer(int $id, bool $actif): void {
        Caisse::autoriser('agents.gerer');
        if (!self::trouver($id)) {
            throw new ErreurMetier('Agent introuvable.');
        }
        bdd()->prepare('UPDATE agents SET actif = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $actif, $id, boutique_id()]);
        Journal::noter($actif ? 'agent.activer' : 'agent.desactiver', 'agent', $id);
    }

    /**
     * Remet une avance à un agent : la ligne agent_avances puis SON décaissement (clé « avance:<id> »), le seul que
     * cette avance produira jamais. $options : date (AAAA-MM-JJ, défaut aujourd'hui), motif, taux (utile si la caisse
     * est dans l'autre devise : le mouvement est alors converti dans la devise de la caisse).
     * Renvoie l'identifiant de l'avance.
     */
    public static function avancer(int $agent_id, float $montant, string $devise, int $caisse_id, array $options = []): int {
        Caisse::autoriser('agents.gerer');
        $agent = self::trouver($agent_id);
        if (!$agent) {
            throw new ErreurMetier('Agent introuvable.');
        }
        if (!$agent['actif']) {
            throw new ErreurMetier("« {$agent['nom']} » est désactivé : réactivez l'agent avant de lui remettre une avance.");
        }
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant de l\'avance doit être supérieur à zéro.');
        }
        if (!devise_valide($devise)) {
            throw new ErreurMetier('Choisissez la devise de l\'avance.');
        }
        $caisse = Tresorerie::caisseSaisie($caisse_id);
        // Taux saisi borné autour du taux du jour (sauf pour le propriétaire) ; vide : le taux du jour.
        $taux = taux_operation((float) ($options['taux'] ?? 0));
        $date_operation = Caisse::dateOperation($options['date'] ?? null);
        $motif = texte_saisi($options['motif'] ?? '', 200) ?: 'Avance sur rémunération';

        return transaction(function () use ($agent, $montant, $devise, $caisse, $taux, $date_operation, $motif) {
            bdd()->prepare('INSERT INTO agent_avances (boutique_id, agent_id, date_avance, montant, devise, taux, motif, utilisateur_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $agent['id'], substr($date_operation, 0, 10), $montant, $devise, $taux, $motif, utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            Tresorerie::mouvement((int) $caisse['id'], 'sortie', convertir($montant, $devise, $caisse['devise'], $taux), 'avance_agent', [
                'cle' => "avance:$id", 'origine' => 'avance', 'origine_id' => $id, 'taux' => $taux, 'date_operation' => $date_operation,
                'motif' => "Avance à {$agent['nom']} : $motif",
            ]);
            return $id;
        });
    }
}

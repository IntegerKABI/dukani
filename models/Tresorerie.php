<?php
/**
 * Journal de l'argent : SEUL endroit qui écrit dans caisse_mouvements. Toute entrée ou sortie d'une caisse, d'un compte
 * mobile money ou d'un compte bancaire passe par Tresorerie::mouvement(), une seule fois par opération.
 *
 * La clé d'idempotence (« cle », ex. "paiement:55", "avance:7", "depense:12:reglement:<jeton>") garantit qu'un achat,
 * un paiement d'agent ou une dépense ne produit qu'UN décaissement, même si l'opération apparaît dans plusieurs écrans
 * ou si la requête est rejouée : la méthode renvoie alors null sans rien écrire.
 *
 * Un mouvement n'est jamais modifié ni supprimé : une erreur se corrige par un mouvement inverse motivé.
 */
class Tresorerie {
    const TYPES = ['caisse' => 'Caisse (espèces)', 'mobile_money' => 'Mobile money', 'banque' => 'Compte bancaire'];

    const NATURES = [
        'solde_initial' => 'Solde initial', 'vente' => 'Encaissement de vente', 'remboursement_client' => 'Remboursement client',
        'reversement_livreur' => 'Reversement d\'un livreur', 'achat' => 'Règlement fournisseur', 'depense' => 'Dépense',
        'remuneration' => 'Rémunération d\'agent', 'avance_agent' => 'Avance à un agent', 'apport' => 'Apport du propriétaire',
        'retrait' => 'Retrait du propriétaire', 'transfert' => 'Transfert entre caisses', 'ecart_cloture' => 'Écart de clôture',
    ];

    /** Moyen de paiement → type de caisse attendu. */
    const TYPE_PAR_MOYEN = ['especes' => 'caisse', 'mobile_money' => 'mobile_money', 'virement' => 'banque'];

    // ------------------------------------------------------------------ Écriture

    /**
     * Enregistre un mouvement. $sens : 'entree' ou 'sortie'. $montant : positif, dans la devise de la caisse.
     * $ctx : 'cle' (idempotence), 'origine' + 'origine_id' (opération liée), 'motif', 'date_operation' (défaut : maintenant),
     * 'taux' (défaut : taux du jour).
     * Refuse : une caisse d'une autre boutique ou désactivée, une date déjà clôturée, une sortie supérieure au solde.
     * Renvoie l'identifiant du mouvement, ou null si la clé a déjà servi.
     */
    public static function mouvement(int $caisse_id, string $sens, float $montant, string $nature, array $ctx = []): ?int {
        if (!in_array($sens, ['entree', 'sortie'], true) || !isset(self::NATURES[$nature])) {
            throw new LogicException("Mouvement de caisse invalide : $sens / $nature");
        }
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant doit être supérieur à zéro.');
        }
        return transaction(function () use ($caisse_id, $sens, $montant, $nature, $ctx) {
            // Verrou sur la caisse : deux décaissements simultanés ne peuvent pas dépasser le solde à eux deux.
            $st = bdd()->prepare('SELECT * FROM caisses WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$caisse_id, boutique_id()]);
            $caisse = $st->fetch();
            if (!$caisse) {
                throw new ErreurMetier('Caisse ou compte introuvable.');
            }
            if (!empty($ctx['cle'])) {
                $st = bdd()->prepare('SELECT 1 FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?');
                $st->execute([boutique_id(), (string) $ctx['cle']]);
                if ($st->fetchColumn()) {
                    return null;
                }
            }
            if (!$caisse['actif']) {
                throw new ErreurMetier("« {$caisse['nom']} » est désactivée : choisissez une autre caisse.");
            }
            $date = (string) ($ctx['date_operation'] ?? date('Y-m-d H:i:s'));
            $cloture = self::derniereCloture($caisse_id);
            if ($cloture && substr($date, 0, 10) <= $cloture['date_cloture']) {
                throw new ErreurMetier("« {$caisse['nom']} » est clôturée jusqu'au " . date_courte($cloture['date_cloture'])
                    . ' : enregistrez l\'opération à une date postérieure.');
            }
            if ($sens === 'sortie') {
                // Le solde doit suffire à la date de l'opération ET à chaque instant ensuite : une sortie antidatée ne
                // peut pas s'appuyer sur de l'argent arrivé plus tard, ni rendre négatif un solde déjà constaté.
                $solde = self::soldeMinimumDepuis($caisse_id, $date);
                if ($montant > $solde + 0.004) {
                    throw new ErreurMetier("Solde insuffisant dans « {$caisse['nom']} » : " . argent($solde, $caisse['devise'])
                        . ' disponible, ' . argent($montant, $caisse['devise']) . ' demandé.');
                }
            }
            bdd()->prepare('INSERT INTO caisse_mouvements (boutique_id, caisse_id, sens, montant, devise, taux, nature, origine, origine_id,
                                                           motif, utilisateur_id, date_operation, cle)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $caisse_id, $sens, $montant, $caisse['devise'], (float) ($ctx['taux'] ?? taux_du_jour()), $nature,
                            (string) ($ctx['origine'] ?? 'manuel'), $ctx['origine_id'] ?? null, mb_substr((string) ($ctx['motif'] ?? ''), 0, 255),
                            utilisateur_id(), $date, !empty($ctx['cle']) ? (string) $ctx['cle'] : null]);
            return (int) bdd()->lastInsertId();
        });
    }

    // ------------------------------------------------------------------ Lectures communes

    /** Caisses et comptes de la boutique avec leur solde. $devise : seulement ceux de cette devise. */
    public static function caisses(bool $actives_seulement = true, ?string $devise = null): array {
        $sql = "SELECT c.*, COALESCE((SELECT SUM(CASE WHEN m.sens = 'entree' THEN m.montant ELSE -m.montant END)
                                      FROM caisse_mouvements m WHERE m.caisse_id = c.id), 0) AS solde
                FROM caisses c WHERE c.boutique_id = ?";
        $valeurs = [boutique_id()];
        if ($actives_seulement) {
            $sql .= ' AND c.actif = 1';
        }
        if ($devise !== null) {
            $sql .= ' AND c.devise = ?';
            $valeurs[] = $devise;
        }
        $st = bdd()->prepare($sql . " ORDER BY c.actif DESC, FIELD(c.type, 'caisse', 'mobile_money', 'banque'), c.devise DESC, c.nom");
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function trouver(int $caisse_id): ?array {
        $st = bdd()->prepare('SELECT * FROM caisses WHERE id = ? AND boutique_id = ?');
        $st->execute([$caisse_id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Solde d'une caisse ; $jusqu_au (AAAA-MM-JJ) : solde à la fin de cette journée. */
    public static function solde(int $caisse_id, ?string $jusqu_au = null): float {
        $sql = "SELECT COALESCE(SUM(CASE WHEN sens = 'entree' THEN montant ELSE -montant END), 0)
                FROM caisse_mouvements WHERE caisse_id = ? AND boutique_id = ?";
        $valeurs = [$caisse_id, boutique_id()];
        if ($jusqu_au !== null) {
            $sql .= ' AND date_operation < ? + INTERVAL 1 DAY';
            $valeurs[] = $jusqu_au;
        }
        $st = bdd()->prepare($sql);
        $st->execute($valeurs);
        return round((float) $st->fetchColumn(), 2);
    }

    /**
     * Plus petit solde de la caisse entre un instant donné (AAAA-MM-JJ HH:MM:SS) et maintenant : ce qu'on peut encore
     * sortir à cet instant sans que la caisse passe en négatif à un moment quelconque de son histoire.
     */
    public static function soldeMinimumDepuis(int $caisse_id, string $instant): float {
        $st = bdd()->prepare("SELECT COALESCE(SUM(CASE WHEN sens = 'entree' THEN montant ELSE -montant END), 0)
                              FROM caisse_mouvements WHERE caisse_id = ? AND boutique_id = ? AND date_operation <= ?");
        $st->execute([$caisse_id, boutique_id(), $instant]);
        $solde = (float) $st->fetchColumn();
        $minimum = $solde;
        $st = bdd()->prepare('SELECT sens, montant FROM caisse_mouvements WHERE caisse_id = ? AND boutique_id = ? AND date_operation > ?
                              ORDER BY date_operation, id');
        $st->execute([$caisse_id, boutique_id(), $instant]);
        foreach ($st as $m) {
            $solde += $m['sens'] === 'entree' ? (float) $m['montant'] : -(float) $m['montant'];
            $minimum = min($minimum, $solde);
        }
        return round($minimum, 2);
    }

    public static function derniereCloture(int $caisse_id): ?array {
        $st = bdd()->prepare('SELECT * FROM caisse_clotures WHERE caisse_id = ? AND boutique_id = ? ORDER BY date_cloture DESC LIMIT 1');
        $st->execute([$caisse_id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Mouvements liés à une opération (règlements d'un achat, d'une dépense, d'une rémunération…), du plus ancien au plus récent. */
    public static function mouvementsDe(string $origine, int $origine_id): array {
        $st = bdd()->prepare('SELECT m.*, c.nom AS caisse, u.nom_complet AS auteur
                              FROM caisse_mouvements m JOIN caisses c ON c.id = m.caisse_id LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                              WHERE m.boutique_id = ? AND m.origine = ? AND m.origine_id = ? ORDER BY m.date_operation, m.id');
        $st->execute([boutique_id(), $origine, $origine_id]);
        return $st->fetchAll();
    }

    /**
     * Caisse choisie dans un formulaire (POST caisse_id) : doit exister, être active et, si $devise est donné, être
     * dans cette devise. Lève une ErreurMetier sinon.
     */
    public static function caisseSaisie($caisse_id, ?string $devise = null): array {
        $caisse = self::trouver((int) $caisse_id);
        if (!$caisse || !$caisse['actif']) {
            throw new ErreurMetier('Choisissez la caisse ou le compte concerné.');
        }
        if ($devise !== null && $caisse['devise'] !== $devise) {
            throw new ErreurMetier("« {$caisse['nom']} » est en {$caisse['devise']} : choisissez une caisse en $devise.");
        }
        return $caisse;
    }
}

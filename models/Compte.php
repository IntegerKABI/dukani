<?php
/**
 * Administration des caisses et comptes de la boutique (Paramètres › Caisses et comptes) : ajout, renommage,
 * désactivation. L'argent lui-même reste l'affaire de Tresorerie : le solde initial d'un compte est un mouvement
 * comme un autre (Tresorerie::mouvement, nature « solde_initial », clé « solde-initial:<id> » : jamais deux fois).
 *
 * Règles :
 *   - le nom d'un compte est unique dans la boutique ;
 *   - ni le type ni la devise d'un compte qui a déjà des mouvements ne changent (son historique deviendrait faux) ;
 *   - un compte ne se supprime pas ; on le désactive, et seulement quand son solde est nul.
 * Chaque modification est inscrite au journal (avant / après).
 */
class Compte {
    /** Caisses et comptes de la boutique, désactivés compris, avec leur solde et leur nombre de mouvements. */
    public static function tous(): array {
        $st = bdd()->prepare("SELECT c.*,
                                     COALESCE((SELECT SUM(CASE WHEN m.sens = 'entree' THEN m.montant ELSE -m.montant END)
                                               FROM caisse_mouvements m WHERE m.caisse_id = c.id), 0) AS solde,
                                     (SELECT COUNT(*) FROM caisse_mouvements m WHERE m.caisse_id = c.id) AS mouvements
                              FROM caisses c WHERE c.boutique_id = ?
                              ORDER BY c.actif DESC, FIELD(c.type, 'caisse', 'mobile_money', 'banque'), c.devise DESC, c.nom");
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    /** Vrai si le compte a servi : mouvement, clôture, paiement ou reversement rattaché. */
    public static function aServi(int $id): bool {
        foreach (['caisse_mouvements', 'caisse_clotures', 'paiements', 'reversements'] as $table) {
            $st = bdd()->prepare("SELECT 1 FROM $table WHERE caisse_id = ? AND boutique_id = ? LIMIT 1");
            $st->execute([$id, boutique_id()]);
            if ($st->fetchColumn()) {
                return true;
            }
        }
        return false;
    }

    private static function nomPris(string $nom, int $sauf_id = 0): bool {
        $st = bdd()->prepare('SELECT 1 FROM caisses WHERE boutique_id = ? AND nom = ? AND id <> ?');
        $st->execute([boutique_id(), $nom, $sauf_id]);
        return (bool) $st->fetchColumn();
    }

    private static function controler(string $nom, string $type, string $devise, int $sauf_id = 0): void {
        if (mb_strlen($nom) < 2) {
            throw new ErreurMetier('Donnez un nom à la caisse ou au compte (exemple : « Caisse boutique USD »).');
        }
        if (!isset(Tresorerie::TYPES[$type])) {
            throw new ErreurMetier('Choisissez le type : caisse, mobile money ou banque.');
        }
        if (!devise_valide($devise)) {
            throw new ErreurMetier('Choisissez la devise du compte : USD ou CDF.');
        }
        if (self::nomPris($nom, $sauf_id)) {
            throw new ErreurMetier("Un compte s'appelle déjà « $nom » : choisissez un autre nom.");
        }
    }

    /**
     * Ajoute une caisse ou un compte. $solde_initial facultatif (> 0) : enregistré par Tresorerie, une seule fois.
     * Renvoie l'identifiant du compte.
     */
    public static function creer(string $nom, string $type, string $devise, ?float $solde_initial = null): int {
        $nom = texte_saisi($nom, 80);
        self::controler($nom, $type, $devise);
        return transaction(function () use ($nom, $type, $devise, $solde_initial) {
            bdd()->prepare('INSERT INTO caisses (boutique_id, nom, type, devise) VALUES (?, ?, ?, ?)')
                 ->execute([boutique_id(), $nom, $type, $devise]);
            $id = (int) bdd()->lastInsertId();
            Journal::noter('parametres.caisse.creer', 'caisse', $id, ['apres' => ['nom' => $nom, 'type' => $type, 'devise' => $devise]]);
            if ($solde_initial !== null && $solde_initial > 0) {
                self::soldeInitial($id, $solde_initial);
            }
            return $id;
        });
    }

    /**
     * Solde de départ d'un compte : ce qu'il contenait le jour où la boutique a commencé à utiliser Dukani.
     * Renvoie false si le solde initial de ce compte était déjà enregistré (rejeu : rien n'est écrit).
     * Refusé dès que le compte a d'autres mouvements : la correction passe alors par un apport ou un retrait.
     */
    public static function soldeInitial(int $id, float $montant): bool {
        $compte = Tresorerie::trouver($id);
        if (!$compte) {
            throw new ErreurMetier('Caisse ou compte introuvable.');
        }
        return transaction(function () use ($id, $montant, $compte) {
            $cle = "solde-initial:$id";
            $st = bdd()->prepare('SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ? AND boutique_id = ? AND (cle IS NULL OR cle <> ?)');
            $st->execute([$id, boutique_id(), $cle]);
            if ((int) $st->fetchColumn() > 0) {
                throw new ErreurMetier("« {$compte['nom']} » a déjà des mouvements : son solde de départ ne peut plus être saisi. "
                    . 'Enregistrez plutôt un apport ou un retrait dans la caisse.');
            }
            $mouvement = Tresorerie::mouvement($id, 'entree', $montant, 'solde_initial',
                                               ['cle' => $cle, 'origine' => 'manuel', 'motif' => 'Solde initial de « ' . $compte['nom'] . ' »']);
            if ($mouvement === null) {
                return false;
            }
            Journal::noter('parametres.caisse.solde_initial', 'caisse', $id, ['montant' => round($montant, 2), 'devise' => $compte['devise']]);
            return true;
        });
    }

    /** Renomme un compte ; change son type ou sa devise seulement s'il n'a jamais servi. */
    public static function modifier(int $id, string $nom, ?string $type = null, ?string $devise = null): void {
        $compte = Tresorerie::trouver($id);
        if (!$compte) {
            throw new ErreurMetier('Caisse ou compte introuvable.');
        }
        $nom = texte_saisi($nom, 80);
        $type = $type ?? $compte['type'];
        $devise = $devise ?? $compte['devise'];
        self::controler($nom, $type, $devise, $id);
        if (($type !== $compte['type'] || $devise !== $compte['devise']) && self::aServi($id)) {
            throw new ErreurMetier("« {$compte['nom']} » a déjà des mouvements : ni son type ni sa devise ne peuvent changer. "
                . 'Créez un autre compte, puis désactivez celui-ci quand son solde sera nul.');
        }
        $avant = ['nom' => $compte['nom'], 'type' => $compte['type'], 'devise' => $compte['devise']];
        $apres = ['nom' => $nom, 'type' => $type, 'devise' => $devise];
        if ($avant === $apres) {
            return;
        }
        bdd()->prepare('UPDATE caisses SET nom = ?, type = ?, devise = ? WHERE id = ? AND boutique_id = ?')
             ->execute([$nom, $type, $devise, $id, boutique_id()]);
        Journal::noter('parametres.caisse.modifier', 'caisse', $id, ['avant' => array_diff_assoc($avant, $apres), 'apres' => array_diff_assoc($apres, $avant)]);
    }

    /** Désactive (refusé tant que le solde n'est pas nul) ou réactive un compte. */
    public static function activer(int $id, bool $actif): void {
        $compte = Tresorerie::trouver($id);
        if (!$compte) {
            throw new ErreurMetier('Caisse ou compte introuvable.');
        }
        if ((bool) $compte['actif'] === $actif) {
            return;
        }
        if (!$actif) {
            $solde = Tresorerie::solde($id);
            if (abs($solde) >= 0.005) {
                throw new ErreurMetier("« {$compte['nom']} » contient encore " . argent($solde, $compte['devise'])
                    . ' : transférez ou retirez cette somme avant de désactiver le compte.');
            }
        }
        bdd()->prepare('UPDATE caisses SET actif = ? WHERE id = ? AND boutique_id = ?')->execute([(int) $actif, $id, boutique_id()]);
        Journal::noter($actif ? 'parametres.caisse.reactiver' : 'parametres.caisse.desactiver', 'caisse', $id, ['nom' => $compte['nom']]);
    }
}

<?php
/**
 * Reversements : l'argent qu'un livreur a reçu des clients et qu'il remet à la boutique.
 *
 * Tant qu'il n'est pas reversé, cet argent n'est dans aucune caisse. Le reversement est l'unique moment où il y entre :
 * une ligne « reversements » et UN mouvement de caisse (nature reversement_livreur, clé « reversement:<id> »).
 *
 *   Reste à reverser d'un livreur, par devise = Σ encaissements qu'il a reçus (paiements.recu_par = 'livreur') − Σ reversements.
 *
 * Les deux devises ne se compensent jamais : des francs reçus se reversent en francs, des dollars en dollars.
 */
class Reversement {
    /**
     * Reste à reverser d'un livreur, par devise : ['USD' => 12.5, 'CDF' => 0.0].
     * Le livreur est celui de la boutique en cours ; un identifiant d'une autre boutique donne zéro partout.
     */
    public static function resteAReverser(int $livreur_id): array {
        $restes = array_fill_keys(array_keys(DEVISES), 0.0);
        foreach (self::soldes($livreur_id) as $solde) {
            $restes[$solde['devise']] = $solde['reste'];
        }
        return $restes;
    }

    /**
     * Situation de chaque livreur et de chaque devise où il y a eu de l'argent :
     * [['livreur_id', 'livreur_nom', 'livreur_telephone', 'devise', 'encaisse', 'reverse', 'reste'], …], par nom puis devise.
     * $livreur_id : seulement ce livreur.
     */
    public static function soldes(?int $livreur_id = null): array {
        $filtre = $livreur_id !== null ? ' AND livreur_id = ?' : '';
        $valeurs = $livreur_id !== null ? [boutique_id(), $livreur_id] : [boutique_id()];

        $st = bdd()->prepare("SELECT livreur_id, devise, SUM(montant) AS total FROM paiements
                              WHERE boutique_id = ? AND sens = 'encaissement' AND recu_par = 'livreur' AND livreur_id IS NOT NULL$filtre
                              GROUP BY livreur_id, devise");
        $st->execute($valeurs);
        $lignes = [];
        foreach ($st->fetchAll() as $l) {
            $lignes[$l['livreur_id'] . ':' . $l['devise']] = ['livreur_id' => (int) $l['livreur_id'], 'devise' => $l['devise'],
                                                              'encaisse' => round((float) $l['total'], 2), 'reverse' => 0.0];
        }
        $st = bdd()->prepare("SELECT livreur_id, devise, SUM(montant) AS total FROM reversements WHERE boutique_id = ?$filtre GROUP BY livreur_id, devise");
        $st->execute($valeurs);
        foreach ($st->fetchAll() as $l) {
            $cle = $l['livreur_id'] . ':' . $l['devise'];
            $lignes[$cle] ??= ['livreur_id' => (int) $l['livreur_id'], 'devise' => $l['devise'], 'encaisse' => 0.0, 'reverse' => 0.0];
            $lignes[$cle]['reverse'] = round((float) $l['total'], 2);
        }
        if (!$lignes) {
            return [];
        }
        // Les noms viennent des comptes de la boutique : un compte désactivé qui doit encore de l'argent reste affiché.
        $st = bdd()->prepare('SELECT id, nom_complet, telephone FROM utilisateurs WHERE boutique_id = ?');
        $st->execute([boutique_id()]);
        $comptes = array_column($st->fetchAll(), null, 'id');
        foreach ($lignes as &$l) {
            $l['reste'] = round($l['encaisse'] - $l['reverse'], 2);
            $l['livreur_nom'] = (string) ($comptes[$l['livreur_id']]['nom_complet'] ?? 'Compte supprimé');
            $l['livreur_telephone'] = (string) ($comptes[$l['livreur_id']]['telephone'] ?? '');
        }
        unset($l);
        usort($lignes, fn($a, $b) => [$a['livreur_nom'], $a['livreur_id'], $b['devise']] <=> [$b['livreur_nom'], $b['livreur_id'], $a['devise']]);
        return array_values($lignes);
    }

    /** Total restant à reverser à la boutique, par devise (tous livreurs) : ['USD' => …, 'CDF' => …]. */
    public static function totalAReverser(): array {
        $totaux = array_fill_keys(array_keys(DEVISES), 0.0);
        foreach (self::soldes() as $solde) {
            $totaux[$solde['devise']] = round($totaux[$solde['devise']] + $solde['reste'], 2);
        }
        return $totaux;
    }

    /**
     * Reçoit en caisse l'argent d'un livreur (permission reversements.recevoir vérifiée par le contrôleur).
     * Refuse plus que le reste à reverser dans cette devise, une caisse d'une autre devise, une date à venir ou déjà
     * clôturée. Écrit la ligne « reversements » puis l'unique mouvement de caisse, et note l'opération au journal.
     * À appeler dans Operation::unique('reversement', …). $date : AAAA-MM-JJ (défaut : aujourd'hui).
     * Renvoie l'identifiant du reversement.
     */
    public static function enregistrer(int $livreur_id, float $montant, string $devise, int $caisse_id, ?string $date = null, string $notes = ''): int {
        if (!devise_valide($devise)) {
            throw new ErreurMetier('Choisissez la devise du reversement.');
        }
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Indiquez le montant remis par le livreur.');
        }
        $date = $date ?: date('Y-m-d');
        if (!date_saisie($date) || $date > date('Y-m-d')) {
            throw new ErreurMetier('La date du reversement ne peut pas être dans le futur.');
        }
        // Reversement du jour : à l'heure réelle ; saisi après coup : à midi de la date indiquée.
        $moment = $date === date('Y-m-d') ? date('Y-m-d H:i:s') : $date . ' 12:00:00';
        $notes = texte_saisi($notes, 255);

        return transaction(function () use ($livreur_id, $montant, $devise, $caisse_id, $moment, $notes) {
            // Verrou sur le compte du livreur : deux reversements simultanés ne dépassent pas son reste à eux deux.
            $st = bdd()->prepare('SELECT id, nom_complet FROM utilisateurs WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$livreur_id, boutique_id()]);
            $livreur = $st->fetch();
            if (!$livreur) {
                throw new ErreurMetier('Choisissez le livreur qui remet l\'argent.');
            }
            $caisse = Tresorerie::caisseSaisie($caisse_id, $devise);
            $reste = self::resteAReverser($livreur_id)[$devise];
            if ($reste <= 0.004) {
                throw new ErreurMetier($livreur['nom_complet'] . ' n\'a rien à reverser en ' . $devise . '.');
            }
            if ($montant > $reste + 0.004) {
                throw new ErreurMetier('Le montant dépasse ce que ' . $livreur['nom_complet'] . ' doit reverser en ' . $devise . ' : '
                    . argent($reste, $devise) . '.');
            }
            $taux = taux_du_jour();
            bdd()->prepare('INSERT INTO reversements (boutique_id, livreur_id, montant, devise, taux, caisse_id, date_reversement, notes, utilisateur_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $livreur_id, $montant, $devise, $taux, $caisse_id, $moment, $notes, utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            Tresorerie::mouvement($caisse_id, 'entree', $montant, 'reversement_livreur', [
                'cle' => 'reversement:' . $id, 'origine' => 'reversement', 'origine_id' => $id, 'taux' => $taux, 'date_operation' => $moment,
                'motif' => 'Reversement de ' . $livreur['nom_complet'] . ($notes !== '' ? ' — ' . $notes : ''),
            ]);
            Journal::noter('reversement.recevoir', 'reversement', $id, [
                'livreur_id' => $livreur_id, 'livreur' => $livreur['nom_complet'], 'montant' => $montant, 'devise' => $devise,
                'caisse' => $caisse['nom'], 'reste_apres' => round($reste - $montant, 2),
            ]);
            return $id;
        });
    }

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM reversements WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Historique, du plus récent au plus ancien. $livreur_id : seulement ce livreur. */
    public static function historique(?int $livreur_id = null, int $limite = 25, int $decalage = 0): array {
        $sql = 'SELECT r.*, l.nom_complet AS livreur_nom, c.nom AS caisse_nom, a.nom_complet AS recu_par_nom
                FROM reversements r JOIN utilisateurs l ON l.id = r.livreur_id JOIN caisses c ON c.id = r.caisse_id
                LEFT JOIN utilisateurs a ON a.id = r.utilisateur_id
                WHERE r.boutique_id = ?';
        $valeurs = [boutique_id()];
        if ($livreur_id !== null) {
            $sql .= ' AND r.livreur_id = ?';
            $valeurs[] = $livreur_id;
        }
        $st = bdd()->prepare($sql . ' ORDER BY r.date_reversement DESC, r.id DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(?int $livreur_id = null): int {
        $sql = 'SELECT COUNT(*) FROM reversements WHERE boutique_id = ?';
        $valeurs = [boutique_id()];
        if ($livreur_id !== null) {
            $sql .= ' AND livreur_id = ?';
            $valeurs[] = $livreur_id;
        }
        $st = bdd()->prepare($sql);
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }
}

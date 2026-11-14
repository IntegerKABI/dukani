<?php
/**
 * Rémunération d'un agent pour une période : la charge constatée (total dû = base + primes + commissions − retenues),
 * les avances qui y sont imputées et ses règlements.
 *
 *   Reste à payer = total_du − avances_deduites − montant_paye.
 *
 * Une avance a déjà été décaissée le jour où elle a été remise : l'imputer ne touche PAS la caisse, elle réduit
 * seulement le reste à payer. Seul le paiement du reste produit un mouvement (nature « remuneration »,
 * clé « remuneration:<id>:reglement:<jeton> »). Avance de 30 puis salaire de 100 : 70 à payer, 100 décaissés en tout.
 */
class Remuneration {
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT r.*, a.nom AS agent, a.fonction, a.actif AS agent_actif, u.nom_complet AS auteur
                              FROM remunerations r JOIN agents a ON a.id = r.agent_id LEFT JOIN utilisateurs u ON u.id = r.utilisateur_id
                              WHERE r.id = ? AND r.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Rémunérations d'un agent, de la plus récente à la plus ancienne. */
    public static function deAgent(int $agent_id): array {
        $st = bdd()->prepare('SELECT * FROM remunerations WHERE boutique_id = ? AND agent_id = ? ORDER BY COALESCE(date_debut, DATE(cree_le)) DESC, id DESC');
        $st->execute([boutique_id(), $agent_id]);
        return $st->fetchAll();
    }

    public static function reste(array $r): float {
        return round((float) $r['total_du'] - (float) $r['avances_deduites'] - (float) $r['montant_paye'], 2);
    }

    /** Avances imputées sur cette rémunération. */
    public static function avances(int $id): array {
        $st = bdd()->prepare('SELECT * FROM agent_avances WHERE boutique_id = ? AND remuneration_id = ? ORDER BY date_avance, id');
        $st->execute([boutique_id(), $id]);
        return $st->fetchAll();
    }

    /** Avances de l'agent encore imputables sur cette rémunération (même devise, non imputées) : leur total. */
    public static function avancesImputables(array $r): float {
        $st = bdd()->prepare('SELECT COALESCE(SUM(montant), 0) FROM agent_avances
                              WHERE boutique_id = ? AND agent_id = ? AND devise = ? AND remuneration_id IS NULL');
        $st->execute([boutique_id(), $r['agent_id'], $r['devise']]);
        return round((float) $st->fetchColumn(), 2);
    }

    /** Période proposée à la saisie selon la périodicité de l'agent : « 2026-11 », « 2026-S46 » ou la date du jour. */
    public static function periodeProposee(string $periodicite): string {
        return match ($periodicite) {
            'hebdomadaire' => date('o-\SW'),
            'journaliere', 'a_la_tache' => date('Y-m-d'),
            default => date('Y-m'),
        };
    }

    // ------------------------------------------------------------------ Écritures

    /**
     * Constate la rémunération d'une période. $d : periode (obligatoire, une seule par agent et par période), base,
     * primes, commissions, retenues, devise (défaut : celle de l'agent), taux, notes.
     * Les avances non encore imputées de l'agent, dans la même devise, sont imputées aussitôt (sans mouvement de caisse).
     */
    public static function creer(int $agent_id, array $d): int {
        Caisse::autoriser('agents.gerer');
        $agent = Agent::trouver($agent_id);
        if (!$agent) {
            throw new ErreurMetier('Agent introuvable.');
        }
        $periode = texte_saisi($d['periode'] ?? '', 20);
        if (!preg_match('/^[\p{L}\d][\p{L}\d \-\/.]{1,19}$/u', $periode)) {
            throw new ErreurMetier('Indiquez la période (exemple : ' . date('Y-m') . ').');
        }
        [$base, $primes, $commissions, $retenues, $total] = self::montants($d);
        $devise = devise_valide($d['devise'] ?? null) ? $d['devise'] : $agent['devise'];
        $taux = (float) ($d['taux'] ?? 0) > 0 ? (float) $d['taux'] : taux_du_jour();
        // Un mois « AAAA-MM » donne ses bornes : elles servent aux rapports (charges de la période).
        [$debut, $fin] = [null, null];
        if (preg_match('/^(\d{4})-(\d{2})$/', $periode, $m) && checkdate((int) $m[2], 1, (int) $m[1])) {
            $debut = "$periode-01";
            $fin = date('Y-m-t', strtotime($debut));
        }

        return transaction(function () use ($agent, $periode, $base, $primes, $commissions, $retenues, $total, $devise, $taux, $debut, $fin, $d) {
            // Verrou sur l'agent : deux saisies simultanées de la même période ne passent pas toutes les deux.
            bdd()->prepare('SELECT id FROM agents WHERE id = ? AND boutique_id = ? FOR UPDATE')->execute([$agent['id'], boutique_id()]);
            $st = bdd()->prepare('SELECT id FROM remunerations WHERE boutique_id = ? AND agent_id = ? AND periode = ?');
            $st->execute([boutique_id(), $agent['id'], $periode]);
            if ($st->fetchColumn()) {
                throw new ErreurMetier("La rémunération de {$agent['nom']} pour la période « $periode » existe déjà : ouvrez-la pour la corriger ou la payer.");
            }
            bdd()->prepare('INSERT INTO remunerations (boutique_id, agent_id, periode, date_debut, date_fin, devise, taux, base, primes, commissions,
                                                       retenues, total_du, notes, utilisateur_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $agent['id'], $periode, $debut, $fin, $devise, $taux, $base, $primes, $commissions, $retenues, $total,
                            texte_saisi($d['notes'] ?? '', 500), utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            $imputees = self::imputerAvances($id);
            Journal::noter('remuneration.creer', 'remuneration', $id, ['agent' => $agent['nom'], 'periode' => $periode, 'total_du' => $total,
                                                                        'devise' => $devise, 'avances_imputees' => $imputees]);
            return $id;
        });
    }

    /**
     * Corrige les montants d'une rémunération (erreur de saisie d'une prime, d'une retenue…). Le nouveau total ne peut
     * pas descendre sous ce qui a déjà été imputé et payé : l'argent sorti ne se « dé-paie » pas ici.
     */
    public static function corriger(int $id, array $d): void {
        Caisse::autoriser('agents.gerer');
        [$base, $primes, $commissions, $retenues, $total] = self::montants($d);
        transaction(function () use ($id, $base, $primes, $commissions, $retenues, $total, $d) {
            $r = self::verrouiller($id);
            $regle = round((float) $r['avances_deduites'] + (float) $r['montant_paye'], 2);
            if ($total < $regle - 0.004) {
                throw new ErreurMetier('Le total dû ne peut pas être inférieur à ce qui a déjà été imputé et payé ('
                    . argent($regle, $r['devise']) . ').');
            }
            bdd()->prepare('UPDATE remunerations SET base = ?, primes = ?, commissions = ?, retenues = ?, total_du = ?, notes = ?
                            WHERE id = ? AND boutique_id = ?')
                 ->execute([$base, $primes, $commissions, $retenues, $total, texte_saisi($d['notes'] ?? $r['notes'], 500), $id, boutique_id()]);
            self::majStatut($id);
            Journal::noter('remuneration.corriger', 'remuneration', $id, [
                'avant' => ['base' => (float) $r['base'], 'primes' => (float) $r['primes'], 'commissions' => (float) $r['commissions'],
                            'retenues' => (float) $r['retenues'], 'total_du' => (float) $r['total_du']],
                'apres' => ['base' => $base, 'primes' => $primes, 'commissions' => $commissions, 'retenues' => $retenues, 'total_du' => $total],
            ]);
        });
    }

    /**
     * Impute sur cette rémunération les avances de l'agent qui ne le sont pas encore, dans la MÊME devise, de la plus
     * ancienne à la plus récente, dans la limite du reste à payer. Aucun mouvement de caisse : l'avance est déjà sortie.
     *
     * Une avance plus grande que le reste est scindée : la part qui solde la période est imputée, le reliquat reste
     * une avance à déduire d'une prochaine période (le total des avances de l'agent ne change pas).
     * Renvoie le montant imputé.
     */
    public static function imputerAvances(int $id): float {
        Caisse::autoriser('agents.gerer');
        return transaction(function () use ($id) {
            $r = self::verrouiller($id);
            $limite = self::reste($r);
            $st = bdd()->prepare('SELECT * FROM agent_avances WHERE boutique_id = ? AND agent_id = ? AND devise = ? AND remuneration_id IS NULL
                                  ORDER BY date_avance, id FOR UPDATE');
            $st->execute([boutique_id(), $r['agent_id'], $r['devise']]);
            $imputees = 0.0;
            foreach ($st->fetchAll() as $avance) {
                if ($limite <= 0.004) {
                    break;
                }
                $montant = (float) $avance['montant'];
                $part = min($montant, $limite);
                if ($part < $montant - 0.004) {
                    $reliquat = round($montant - $part, 2);
                    bdd()->prepare('UPDATE agent_avances SET montant = ? WHERE id = ? AND boutique_id = ?')->execute([$part, $avance['id'], boutique_id()]);
                    bdd()->prepare('INSERT INTO agent_avances (boutique_id, agent_id, date_avance, montant, devise, taux, motif, utilisateur_id)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([boutique_id(), $avance['agent_id'], $avance['date_avance'], $reliquat, $avance['devise'], $avance['taux'],
                                    mb_substr('Reliquat de l\'avance du ' . date_courte($avance['date_avance']) . ' (' . argent($montant, $avance['devise'])
                                              . ') : ' . $avance['motif'], 0, 255), $avance['utilisateur_id']]);
                    Journal::noter('avance.scinder', 'avance', (int) $avance['id'], ['montant' => $montant, 'impute' => $part, 'reliquat' => $reliquat,
                                                                                   'reliquat_id' => (int) bdd()->lastInsertId(), 'remuneration_id' => $id]);
                }
                bdd()->prepare('UPDATE agent_avances SET remuneration_id = ? WHERE id = ? AND boutique_id = ?')->execute([$id, $avance['id'], boutique_id()]);
                $imputees = round($imputees + $part, 2);
                $limite = round($limite - $part, 2);
            }
            if ($imputees > 0) {
                bdd()->prepare('UPDATE remunerations SET avances_deduites = avances_deduites + ? WHERE id = ? AND boutique_id = ?')
                     ->execute([$imputees, $id, boutique_id()]);
                self::majStatut($id);
            }
            return $imputees;
        });
    }

    /**
     * Règle tout ou partie du reste à payer : UN mouvement de caisse par règlement, jamais plus que le reste.
     * $options : jeton (du formulaire : rejoué, il ne décaisse pas une seconde fois), date, taux (si la caisse est dans
     * l'autre devise, le mouvement est converti dans la devise de la caisse), motif.
     * Renvoie l'identifiant du mouvement, ou null si ce règlement était déjà enregistré.
     */
    public static function payer(int $id, float $montant, int $caisse_id, array $options = []): ?int {
        Caisse::autoriser('agents.gerer');
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant payé doit être supérieur à zéro.');
        }
        $caisse = Tresorerie::caisseSaisie($caisse_id);
        $date_operation = Caisse::dateOperation($options['date'] ?? null);
        $jeton = preg_match('/^[a-f0-9]{32}$/', (string) ($options['jeton'] ?? '')) ? $options['jeton'] : bin2hex(random_bytes(16));

        return transaction(function () use ($id, $montant, $caisse, $date_operation, $jeton, $options) {
            $r = self::verrouiller($id);
            if (Caisse::dejaEcrit("remuneration:$id:reglement:$jeton")) {
                return null;   // même jeton : ce règlement a déjà décaissé, on ne touche plus à rien
            }
            $reste = self::reste($r);
            if ($reste <= 0.004) {
                throw new ErreurMetier('Cette rémunération est déjà soldée.');
            }
            if ($montant > $reste + 0.004) {
                throw new ErreurMetier('Le montant dépasse le reste à payer (' . argent($reste, $r['devise']) . ') : les avances déjà versées en sont déduites.');
            }
            // Un taux saisi est borné autour du taux du jour (sauf pour le propriétaire) ; sans saisie, celui de la rémunération.
            $taux = (float) ($options['taux'] ?? 0) > 0 ? taux_operation((float) $options['taux']) : (float) $r['taux'];
            $motif = texte_saisi($options['motif'] ?? '', 150);
            $mouvement = Tresorerie::mouvement((int) $caisse['id'], 'sortie', convertir($montant, $r['devise'], $caisse['devise'], $taux), 'remuneration', [
                'cle' => "remuneration:$id:reglement:$jeton", 'origine' => 'remuneration', 'origine_id' => $id, 'taux' => $taux,
                'date_operation' => $date_operation, 'motif' => "Rémunération de {$r['agent']}, période {$r['periode']}" . ($motif !== '' ? " : $motif" : ''),
            ]);
            if ($mouvement === null) {
                return null;
            }
            bdd()->prepare('UPDATE remunerations SET montant_paye = montant_paye + ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$montant, $id, boutique_id()]);
            self::majStatut($id);
            return $mouvement;
        });
    }

    // ------------------------------------------------------------------ Interne

    /** Montants saisis d'une rémunération : [base, primes, commissions, retenues, total dû]. */
    private static function montants(array $d): array {
        $valeurs = [];
        foreach (['base' => 'La base', 'primes' => 'Le montant des primes', 'commissions' => 'Le montant des commissions', 'retenues' => 'Le montant des retenues'] as $champ => $libelle) {
            $saisie = $d[$champ] ?? '';
            $valeurs[$champ] = is_float($saisie) || is_int($saisie) ? round((float) $saisie, 2) : montant_saisi(trim((string) $saisie) === '' ? '0' : $saisie);
            if ($valeurs[$champ] === null || $valeurs[$champ] < 0) {
                throw new ErreurMetier("$libelle n'est pas un montant valide.");
            }
        }
        $total = round($valeurs['base'] + $valeurs['primes'] + $valeurs['commissions'] - $valeurs['retenues'], 2);
        if ($total <= 0) {
            throw new ErreurMetier('Le total dû (base + primes + commissions − retenues) doit être supérieur à zéro.');
        }
        return [$valeurs['base'], $valeurs['primes'], $valeurs['commissions'], $valeurs['retenues'], $total];
    }

    /** Relit la rémunération en la verrouillant : imputations et règlements simultanés ne dépassent pas le total dû. */
    private static function verrouiller(int $id): array {
        $st = bdd()->prepare('SELECT r.*, a.nom AS agent FROM remunerations r JOIN agents a ON a.id = r.agent_id
                              WHERE r.id = ? AND r.boutique_id = ? FOR UPDATE');
        $st->execute([$id, boutique_id()]);
        $r = $st->fetch();
        if (!$r) {
            throw new ErreurMetier('Rémunération introuvable.');
        }
        return $r;
    }

    /** Statut selon ce qui est déjà couvert : une avance imputée compte comme un règlement partiel. */
    private static function majStatut(int $id): void {
        bdd()->prepare("UPDATE remunerations SET statut = CASE
                            WHEN total_du - avances_deduites - montant_paye <= 0.004 THEN 'payee'
                            WHEN avances_deduites + montant_paye > 0 THEN 'partiel'
                            ELSE 'a_payer' END
                        WHERE id = ? AND boutique_id = ?")->execute([$id, boutique_id()]);
    }
}

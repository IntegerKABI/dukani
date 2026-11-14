<?php
/**
 * Caisse : lectures du journal de l'argent, opérations manuelles (apport et retrait du propriétaire, transfert entre
 * caisses) et clôture quotidienne.
 *
 * Aucune écriture directe dans caisse_mouvements : tout passe par Tresorerie::mouvement(). Il n'existe ici aucune saisie
 * libre d'« encaissement de vente » ni de « dépense » : ces mouvements naissent dans leurs modules, une seule fois.
 * Le journal est en lecture seule ; une erreur se corrige par l'opération inverse.
 */
class Caisse {
    /** Types d'opération manuelle → [sens, libellé]. La nature du mouvement porte le même nom que le type. */
    const OPERATIONS = ['apport' => ['entree', 'Apport du propriétaire'], 'retrait' => ['sortie', 'Retrait du propriétaire']];

    /**
     * Seconde vérification d'accès, côté modèle (le contrôleur l'a déjà faite avec exiger_permission) : une écriture
     * d'argent reste refusée même si elle est appelée depuis un autre écran.
     */
    public static function autoriser(string ...$permissions): void {
        if (!peut(...$permissions)) {
            throw new ErreurMetier('Votre rôle ne permet pas cette opération.');
        }
    }

    /**
     * Date et heure d'un mouvement à partir de la date saisie (AAAA-MM-JJ) : aujourd'hui → maintenant ; un jour passé →
     * midi de ce jour. Une date future est refusée (on ne décaisse pas demain).
     */
    public static function dateOperation(?string $date): string {
        $aujourdhui = date('Y-m-d');
        $date = ($date === null || $date === '') ? $aujourdhui : date_saisie($date);
        if (!$date) {
            throw new ErreurMetier('La date n\'est pas valide.');
        }
        if ($date > $aujourdhui) {
            throw new ErreurMetier('La date ne peut pas être dans le futur.');
        }
        return $date === $aujourdhui ? date('Y-m-d H:i:s') : $date . ' 12:00:00';
    }

    /**
     * Vrai si un mouvement porte déjà cette clé d'idempotence : le règlement a déjà décaissé. Les modèles qui règlent
     * une charge le vérifient AVANT de contrôler le reste à payer, pour qu'un envoi rejoué soit reconnu comme tel
     * (et non refusé comme « supérieur au reste »).
     */
    public static function dejaEcrit(string $cle): bool {
        $st = bdd()->prepare('SELECT 1 FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?');
        $st->execute([boutique_id(), $cle]);
        return (bool) $st->fetchColumn();
    }

    // ------------------------------------------------------------------ Vue d'ensemble

    /**
     * Caisses et comptes avec leur solde et leur dernière clôture (« cloture », ou null). Une caisse désactivée
     * n'apparaît que s'il y reste de l'argent.
     */
    public static function vueEnsemble(): array {
        $st = bdd()->prepare('SELECT cl.* FROM caisse_clotures cl
                              WHERE cl.boutique_id = ?
                                AND cl.date_cloture = (SELECT MAX(x.date_cloture) FROM caisse_clotures x WHERE x.caisse_id = cl.caisse_id)');
        $st->execute([boutique_id()]);
        $clotures = array_column($st->fetchAll(), null, 'caisse_id');
        $caisses = [];
        foreach (Tresorerie::caisses(false) as $c) {
            if ($c['actif'] || abs((float) $c['solde']) > 0.004) {
                $caisses[] = $c + ['cloture' => $clotures[$c['id']] ?? null];
            }
        }
        return $caisses;
    }

    /** Total des soldes par devise : ['USD' => 1250.5, 'CDF' => 350000.0]. Jamais d'addition entre devises. */
    public static function totauxParDevise(array $caisses): array {
        $totaux = [];
        foreach ($caisses as $c) {
            $totaux[$c['devise']] = round(($totaux[$c['devise']] ?? 0) + (float) $c['solde'], 2);
        }
        krsort($totaux);
        return $totaux;
    }

    // ------------------------------------------------------------------ Journal (lecture seule)

    /** Requête commune des mouvements, avec de quoi nommer et relier l'opération d'origine. */
    private static function selection(): string {
        return "SELECT m.*, c.nom AS caisse, u.nom_complet AS auteur,
                       COALESCE(p.vente_id, vd.id) AS vente_id, COALESCE(v.numero, vd.numero) AS vente_numero,
                       ap.numero AS appro_numero, av.agent_id AS avance_agent_id, ag.nom AS avance_agent,
                       r.periode AS remuneration_periode, ra.nom AS remuneration_agent
                FROM caisse_mouvements m
                JOIN caisses c ON c.id = m.caisse_id
                LEFT JOIN utilisateurs u ON u.id = m.utilisateur_id
                LEFT JOIN paiements p ON m.origine = 'paiement' AND p.id = m.origine_id AND p.boutique_id = m.boutique_id
                LEFT JOIN ventes v ON v.id = p.vente_id
                LEFT JOIN ventes vd ON m.origine = 'vente' AND vd.id = m.origine_id AND vd.boutique_id = m.boutique_id
                LEFT JOIN appros ap ON m.origine = 'appro' AND ap.id = m.origine_id AND ap.boutique_id = m.boutique_id
                LEFT JOIN agent_avances av ON m.origine = 'avance' AND av.id = m.origine_id AND av.boutique_id = m.boutique_id
                LEFT JOIN agents ag ON ag.id = av.agent_id
                LEFT JOIN remunerations r ON m.origine = 'remuneration' AND r.id = m.origine_id AND r.boutique_id = m.boutique_id
                LEFT JOIN agents ra ON ra.id = r.agent_id";
    }

    /** Derniers mouvements de toutes les caisses, le plus récent d'abord. */
    public static function derniersMouvements(int $limite = 12): array {
        $st = bdd()->prepare(self::selection() . ' WHERE m.boutique_id = ? ORDER BY m.date_operation DESC, m.id DESC LIMIT ' . (int) $limite);
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    /**
     * Journal d'une caisse sur une période, dans l'ordre chronologique, avec le solde après chaque mouvement.
     * Le solde progressif est calculé sur TOUS les mouvements de la période ; les filtres ($nature, $sens) ne font que
     * masquer des lignes, si bien que le solde affiché sur une ligne reste le vrai solde de la caisse à cet instant.
     * Renvoie ['ouverture' => solde avant la période, 'lignes' => […], 'entrees' => total affiché, 'sorties' => total
     * affiché, 'fermeture' => solde en fin de période].
     */
    public static function journal(int $caisse_id, string $du, string $au, ?string $nature = null, ?string $sens = null): array {
        $ouverture = Tresorerie::solde($caisse_id, date('Y-m-d', strtotime($du . ' -1 day')));
        $st = bdd()->prepare(self::selection() . ' WHERE m.boutique_id = ? AND m.caisse_id = ? AND m.date_operation >= ?
                                                    AND m.date_operation < ? + INTERVAL 1 DAY ORDER BY m.date_operation, m.id');
        $st->execute([boutique_id(), $caisse_id, $du, $au]);
        $solde = $ouverture;
        $resultat = ['ouverture' => $ouverture, 'lignes' => [], 'entrees' => 0.0, 'sorties' => 0.0];
        foreach ($st->fetchAll() as $m) {
            $solde = round($solde + ($m['sens'] === 'entree' ? 1 : -1) * (float) $m['montant'], 2);
            if (($nature !== null && $m['nature'] !== $nature) || ($sens !== null && $m['sens'] !== $sens)) {
                continue;
            }
            $m['solde'] = $solde;
            $resultat['lignes'][] = $m;
            $resultat[$m['sens'] === 'entree' ? 'entrees' : 'sorties'] += (float) $m['montant'];
        }
        $resultat['fermeture'] = $solde;
        return $resultat;
    }

    /**
     * Opération à l'origine d'un mouvement : ['libelle' => « Vente V-2026-00012 », 'url' => adresse ou null].
     * L'adresse n'est donnée que si la personne connectée a le droit d'ouvrir l'écran visé. Null : mouvement manuel.
     */
    public static function lienOrigine(array $m): ?array {
        $id = (int) ($m['origine_id'] ?? 0);
        switch ($m['origine']) {
            case 'paiement':
            case 'vente':
                if (empty($m['vente_id'])) {
                    return null;
                }
                return ['libelle' => 'Vente ' . $m['vente_numero'], 'url' => peut('ventes.voir') ? url('vente', ['id' => (int) $m['vente_id']]) : null];
            case 'appro':
                return $id ? ['libelle' => 'Achat ' . ($m['appro_numero'] ?? "n° $id"), 'url' => peut('appros.voir') ? url('appro', ['id' => $id]) : null] : null;
            case 'depense':
                return $id ? ['libelle' => "Dépense n° $id", 'url' => peut('depenses.voir') ? url('depense', ['id' => $id]) : null] : null;
            case 'remuneration':
                return $id ? ['libelle' => trim('Rémunération ' . ($m['remuneration_agent'] ?? '') . ' ' . ($m['remuneration_periode'] ?? '')),
                              'url' => peut('agents.voir') ? url('remuneration', ['id' => $id]) : null] : null;
            case 'avance':
                return !empty($m['avance_agent_id']) ? ['libelle' => 'Avance à ' . $m['avance_agent'],
                                                        'url' => peut('agents.voir') ? url('agent', ['id' => (int) $m['avance_agent_id']]) : null] : null;
            case 'reversement':
                return ['libelle' => 'Reversement d\'un livreur', 'url' => peut('livraisons.voir') ? url('reversements') : null];
            case 'cloture':
                return ['libelle' => 'Clôture de caisse', 'url' => url('caisse-clotures', ['caisse_id' => (int) $m['caisse_id']])];
        }
        return null;
    }

    /** Justificatif joint à chaque mouvement d'une liste : [mouvement_id => piece_id]. */
    public static function justificatifs(array $mouvements): array {
        return Depot::premieres('caisse', array_column($mouvements, 'id'));
    }

    // ------------------------------------------------------------------ Opérations manuelles

    /**
     * Apport ($type 'apport') ou retrait ($type 'retrait') du propriétaire : des natures à part, qui ne sont ni une
     * vente ni une charge. Motif obligatoire. $options : date (AAAA-MM-JJ, défaut aujourd'hui), jeton (du formulaire :
     * rejoué, il n'écrit rien). Renvoie l'identifiant du mouvement, ou null s'il était déjà enregistré.
     */
    public static function operation(string $type, int $caisse_id, float $montant, string $motif, array $options = []): ?int {
        if (!isset(self::OPERATIONS[$type])) {
            throw new ErreurMetier('Opération de caisse inconnue.');
        }
        self::autoriser('apports.gerer');
        $motif = texte_saisi($motif, 255);
        if (mb_strlen($motif) < 3) {
            throw new ErreurMetier('Indiquez le motif de l\'opération.');
        }
        $caisse = Tresorerie::caisseSaisie($caisse_id);
        $date_operation = self::dateOperation($options['date'] ?? null);
        $jeton = preg_match('/^[a-f0-9]{32}$/', (string) ($options['jeton'] ?? '')) ? $options['jeton'] : null;

        return transaction(function () use ($type, $caisse, $montant, $motif, $date_operation, $jeton) {
            $mouvement = Tresorerie::mouvement((int) $caisse['id'], self::OPERATIONS[$type][0], $montant, $type, [
                'cle' => $jeton !== null ? "$type:$jeton" : null, 'origine' => 'manuel', 'motif' => $motif, 'date_operation' => $date_operation,
            ]);
            if ($mouvement !== null) {
                Journal::noter("caisse.$type", 'caisse', (int) $caisse['id'], ['mouvement_id' => $mouvement, 'montant' => round($montant, 2),
                                                                                'devise' => $caisse['devise'], 'motif' => $motif]);
            }
            return $mouvement;
        });
    }

    /** Montant qui arrive dans la caisse de destination d'un transfert (converti au taux saisi si les devises diffèrent). */
    public static function montantRecu(array $source, array $destination, float $montant, float $taux): float {
        return convertir($montant, $source['devise'], $destination['devise'], $taux);
    }

    /**
     * Transfert entre deux caisses : une sortie et une entrée de nature « transfert », dans la même transaction
     * (clés « transfert:<jeton>:sortie » et « transfert:<jeton>:entree »). $montant est dans la devise de la caisse
     * de départ. $options : taux (obligatoire si les devises diffèrent), date, jeton.
     * Renvoie ['sortie' => id, 'entree' => id, 'montant_recu' => …], ou null si ce transfert était déjà enregistré.
     */
    public static function transferer(int $source_id, int $destination_id, float $montant, string $motif, array $options = []): ?array {
        self::autoriser('caisse.gerer');
        if ($source_id === $destination_id) {
            throw new ErreurMetier('Choisissez deux caisses différentes.');
        }
        $source = Tresorerie::caisseSaisie($source_id);
        $destination = Tresorerie::caisseSaisie($destination_id);
        $motif = texte_saisi($motif, 200);
        if (mb_strlen($motif) < 3) {
            throw new ErreurMetier('Indiquez le motif du transfert.');
        }
        $taux = (float) ($options['taux'] ?? 0);
        if ($source['devise'] !== $destination['devise'] && $taux <= 0) {
            throw new ErreurMetier('Les deux caisses ne sont pas dans la même devise : saisissez le taux de change.');
        }
        // Taux borné autour du taux du jour (sauf pour le propriétaire) : un taux fantaisiste ferait disparaître de
        // l'argent des livres sans aucun écart de clôture. Vide : le taux du jour.
        $taux = taux_operation($taux);
        $montant = round($montant, 2);
        $recu = self::montantRecu($source, $destination, $montant, $taux);
        if ($montant <= 0 || $recu <= 0) {
            throw new ErreurMetier('Le montant doit être supérieur à zéro.');
        }
        $date_operation = self::dateOperation($options['date'] ?? null);
        $jeton = preg_match('/^[a-f0-9]{32}$/', (string) ($options['jeton'] ?? '')) ? $options['jeton'] : bin2hex(random_bytes(16));

        return transaction(function () use ($source, $destination, $montant, $recu, $taux, $motif, $date_operation, $jeton) {
            // Les deux caisses sont verrouillées dans le même ordre quel que soit le sens : deux transferts croisés ne se bloquent pas.
            bdd()->prepare('SELECT id FROM caisses WHERE boutique_id = ? AND id IN (?, ?) ORDER BY id FOR UPDATE')
                 ->execute([boutique_id(), $source['id'], $destination['id']]);
            $ctx = ['origine' => 'manuel', 'taux' => $taux, 'date_operation' => $date_operation];
            $sortie = Tresorerie::mouvement((int) $source['id'], 'sortie', $montant, 'transfert',
                ['cle' => "transfert:$jeton:sortie", 'motif' => "Vers « {$destination['nom']} » : $motif"] + $ctx);
            if ($sortie === null) {
                return null;   // même jeton : le transfert est déjà fait, ses deux mouvements existent
            }
            $entree = Tresorerie::mouvement((int) $destination['id'], 'entree', $recu, 'transfert',
                ['cle' => "transfert:$jeton:entree", 'motif' => "Depuis « {$source['nom']} » : $motif"] + $ctx);
            Journal::noter('caisse.transfert', 'caisse', (int) $source['id'], [
                'vers' => (int) $destination['id'], 'montant' => $montant, 'devise' => $source['devise'], 'montant_recu' => $recu,
                'devise_recue' => $destination['devise'], 'taux' => $taux, 'motif' => $motif, 'sortie_id' => $sortie, 'entree_id' => $entree,
            ]);
            return ['sortie' => $sortie, 'entree' => $entree, 'montant_recu' => $recu];
        });
    }

    // ------------------------------------------------------------------ Clôture quotidienne

    /**
     * Récapitulatif d'une journée de caisse : ['ouverture' => solde la veille au soir, 'entrees' => [nature => total],
     * 'sorties' => [nature => total], 'total_entrees', 'total_sorties', 'theorique' => solde à la fin de la journée,
     * 'nombre' => mouvements du jour].
     */
    public static function recapitulatif(int $caisse_id, string $date): array {
        $st = bdd()->prepare('SELECT nature, sens, SUM(montant) AS total, COUNT(*) AS nombre FROM caisse_mouvements
                              WHERE boutique_id = ? AND caisse_id = ? AND date_operation >= ? AND date_operation < ? + INTERVAL 1 DAY
                              GROUP BY nature, sens ORDER BY nature');
        $st->execute([boutique_id(), $caisse_id, $date, $date]);
        $recap = ['ouverture' => Tresorerie::solde($caisse_id, date('Y-m-d', strtotime($date . ' -1 day'))), 'entrees' => [], 'sorties' => [],
                  'total_entrees' => 0.0, 'total_sorties' => 0.0, 'nombre' => 0];
        foreach ($st->fetchAll() as $l) {
            $groupe = $l['sens'] === 'entree' ? 'entrees' : 'sorties';
            $recap[$groupe][$l['nature']] = (float) $l['total'];
            $recap['total_' . $groupe] += (float) $l['total'];
            $recap['nombre'] += (int) $l['nombre'];
        }
        $recap['theorique'] = Tresorerie::solde($caisse_id, $date);
        return $recap;
    }

    /**
     * Clôture d'une journée de caisse : compare le solde théorique au montant compté. Si l'écart n'est pas nul, une
     * justification est exigée et un mouvement « ecart_cloture » daté du jour clôturé (entrée si excédent, sortie si
     * manque, clé « cloture:<caisse>:<date> ») aligne le solde sur le compté. La ligne de clôture est écrite APRÈS ce
     * mouvement : une fois la date clôturée, Tresorerie::mouvement refuse toute écriture à cette date ou avant.
     * Une seule clôture par caisse et par jour ; la date doit suivre la dernière clôture. Renvoie l'identifiant de la clôture.
     */
    public static function cloturer(int $caisse_id, string $date, float $compte, string $justification = ''): int {
        self::autoriser('caisse.cloturer');
        $caisse = Tresorerie::caisseSaisie($caisse_id);
        if (!date_saisie($date)) {
            throw new ErreurMetier('La date de clôture n\'est pas valide.');
        }
        if ($date > date('Y-m-d')) {
            throw new ErreurMetier('On ne clôture pas une journée qui n\'a pas encore eu lieu.');
        }
        $compte = round($compte, 2);
        if ($compte < 0) {
            throw new ErreurMetier('Le montant compté ne peut pas être négatif.');
        }
        $justification = texte_saisi($justification, 255);

        return transaction(function () use ($caisse, $date, $compte, $justification) {
            $caisse_id = (int) $caisse['id'];
            // Verrou sur la caisse : aucun mouvement ne se glisse entre le calcul du solde théorique et la clôture.
            bdd()->prepare('SELECT id FROM caisses WHERE id = ? AND boutique_id = ? FOR UPDATE')->execute([$caisse_id, boutique_id()]);
            $derniere = Tresorerie::derniereCloture($caisse_id);
            if ($derniere && $date <= $derniere['date_cloture']) {
                throw new ErreurMetier($date === $derniere['date_cloture']
                    ? "« {$caisse['nom']} » est déjà clôturée pour le " . date_courte($date) . '.'
                    : "« {$caisse['nom']} » est déjà clôturée jusqu'au " . date_courte($derniere['date_cloture']) . ' : choisissez une date postérieure.');
            }
            $theorique = Tresorerie::solde($caisse_id, $date);
            $ecart = round($compte - $theorique, 2);
            if (abs($ecart) >= 0.005) {
                if (mb_strlen($justification) < 3) {
                    throw new ErreurMetier('Le montant compté diffère du solde théorique de ' . argent(abs($ecart), $caisse['devise'])
                        . ($ecart > 0 ? ' (excédent)' : ' (manque)') . ' : la justification de l\'écart est obligatoire.');
                }
                Tresorerie::mouvement($caisse_id, $ecart > 0 ? 'entree' : 'sortie', abs($ecart), 'ecart_cloture', [
                    'cle' => "cloture:$caisse_id:$date", 'origine' => 'cloture', 'date_operation' => $date . ' 23:59:59',
                    'motif' => 'Écart de clôture du ' . date_courte($date) . ' : ' . $justification,
                ]);
            }
            bdd()->prepare('INSERT INTO caisse_clotures (boutique_id, caisse_id, date_cloture, solde_theorique, montant_compte, ecart, justification, utilisateur_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $caisse_id, $date, $theorique, $compte, $ecart, $justification, utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            Journal::noter('caisse.cloturer', 'caisse', $caisse_id, ['cloture_id' => $id, 'date' => $date, 'solde_theorique' => $theorique,
                                                                      'montant_compte' => $compte, 'ecart' => $ecart, 'justification' => $justification]);
            return $id;
        });
    }

    /** Historique des clôtures, la plus récente d'abord ; $caisse_id : celles de cette caisse seulement. */
    public static function clotures(?int $caisse_id = null, int $limite = 25, int $decalage = 0): array {
        $st = bdd()->prepare('SELECT cl.*, c.nom AS caisse, c.devise, u.nom_complet AS auteur
                              FROM caisse_clotures cl JOIN caisses c ON c.id = cl.caisse_id LEFT JOIN utilisateurs u ON u.id = cl.utilisateur_id
                              WHERE cl.boutique_id = ?' . ($caisse_id ? ' AND cl.caisse_id = ?' : '') . '
                              ORDER BY cl.date_cloture DESC, cl.id DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($caisse_id ? [boutique_id(), $caisse_id] : [boutique_id()]);
        return $st->fetchAll();
    }

    public static function compterClotures(?int $caisse_id = null): int {
        $st = bdd()->prepare('SELECT COUNT(*) FROM caisse_clotures WHERE boutique_id = ?' . ($caisse_id ? ' AND caisse_id = ?' : ''));
        $st->execute($caisse_id ? [boutique_id(), $caisse_id] : [boutique_id()]);
        return (int) $st->fetchColumn();
    }
}

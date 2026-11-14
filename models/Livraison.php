<?php
/**
 * Livraisons : affectation à un livreur, départ, preuve de remise, échec, retour en boutique, encaissement par le livreur.
 *
 * Trois choses restent séparées, comme le veut le cahier des charges (§ 7) :
 *   - la MARCHANDISE : elle sort du stock une seule fois, au départ (Vente::sortirStock), et n'y revient qu'après le
 *     contrôle d'un retour (module Ventes) ;
 *   - la REMISE au client : statut « livrée » + preuve (code, signature, photo ou explication) ;
 *   - l'ARGENT : un encaissement du livreur n'entre pas en caisse, il augmente son reste à reverser (models/Reversement.php).
 * Une commande livrée n'est donc pas réglée tant que son paiement est incomplet.
 *
 * Chaque changement de statut écrit un événement horodaté (livraison_evenements) et se répercute sur la vente
 * (Vente::changerStatutLivraison). Un livreur n'agit que sur les livraisons qui lui sont affectées : la règle est
 * vérifiée ici, pas seulement dans le contrôleur.
 */
class Livraison {
    /** Seuls enchaînements permis ; tout autre est refusé. */
    const TRANSITIONS = [
        'a_preparer' => ['prete'],
        'prete' => ['en_cours'],
        'en_cours' => ['livree', 'echec'],
        'echec' => ['en_cours', 'retour'],
        'livree' => [],
        'retour' => [],
    ];

    /** Tant que la livraison n'est pas partie, le gérant peut encore l'affecter, la corriger ou la supprimer. */
    const AVANT_DEPART = ['a_preparer', 'prete'];

    /** Les articles sont chez le livreur : sortis du stock, ni remis au client ni rapportés. */
    const CHEZ_LE_LIVREUR = ['en_cours', 'echec'];

    const MOTIFS_ECHEC = [
        'client_absent' => 'Client absent',
        'injoignable' => 'Client injoignable',
        'adresse_introuvable' => 'Adresse introuvable',
        'refus' => 'Refus du client',
        'report' => 'Report demandé par le client',
        'autre' => 'Autre',
    ];

    const PREUVES = ['code' => 'Code du client', 'signature' => 'Signature', 'photo' => 'Photo', 'autre' => 'Autre preuve'];

    /** Un livreur reçoit des espèces, ou du mobile money sur son propre téléphone (jamais de virement). */
    const MOYENS = ['especes' => 'Espèces', 'mobile_money' => 'Mobile money'];

    /** Essais du code de remise permis par livraison et par heure. */
    const ESSAIS_CODE = 5;

    /** Événements de la chronologie qui ne sont pas des statuts. */
    const EVENEMENT_AFFECTATION = 'affectation';
    const EVENEMENT_CORRECTION = 'correction';

    private const SELECTION = "SELECT l.*, v.numero AS vente_numero, v.statut AS vente_statut, v.statut_paiement, v.total AS vente_total,
               GREATEST(0, (v.total - v.total_retours) - (v.montant_encaisse - v.montant_rembourse)) AS reste,
               u.nom_complet AS livreur_nom, u.telephone AS livreur_telephone
        FROM livraisons l JOIN ventes v ON v.id = l.vente_id LEFT JOIN utilisateurs u ON u.id = l.livreur_id";

    // ------------------------------------------------------------------ Contrat avec le module Ventes

    /**
     * Crée la livraison d'une vente à livrer (appelée par Ventes dans la transaction de création de la vente).
     * $donnees : client_nom, telephone, adresse, commune, quartier, repere, gps_lat, gps_lng, frais, date_prevue.
     * Statut « à préparer », devise de la vente, code de remise de 6 chiffres tiré au hasard, premier événement.
     * Rappelée pour une vente dont la livraison n'est pas encore partie (vente modifiée) : les coordonnées sont mises à jour.
     */
    public static function creerPourVente(int $vente_id, array $donnees): int {
        $vente = Vente::trouver($vente_id);
        if (!$vente) {
            throw new ErreurMetier('Vente introuvable : la livraison ne peut pas être créée.');
        }
        $c = self::coordonnees($donnees);
        $frais = self::montant($donnees['frais'] ?? ($vente['frais_livraison'] ?? 0));
        $a_encaisser = max(0, round((float) Vente::reste($vente), 2));

        return transaction(function () use ($vente_id, $vente, $c, $frais, $a_encaisser) {
            $existante = self::deVente($vente_id);
            if ($existante) {
                if (!in_array($existante['statut'], self::AVANT_DEPART, true)) {
                    throw new ErreurMetier('La livraison de cette vente est déjà partie : ses coordonnées ne peuvent plus changer.');
                }
                bdd()->prepare('UPDATE livraisons SET client_nom = ?, telephone = ?, adresse = ?, commune = ?, quartier = ?, repere = ?,
                                       gps_lat = ?, gps_lng = ?, frais = ?, montant_a_encaisser = ?, devise = ?, date_prevue = ?
                                WHERE id = ? AND boutique_id = ?')
                     ->execute([$c['client_nom'], $c['telephone'], $c['adresse'], $c['commune'], $c['quartier'], $c['repere'],
                                $c['gps_lat'], $c['gps_lng'], $frais, $a_encaisser, $vente['devise'], $c['date_prevue'],
                                $existante['id'], boutique_id()]);
                return (int) $existante['id'];
            }
            bdd()->prepare('INSERT INTO livraisons (boutique_id, vente_id, client_nom, telephone, adresse, commune, quartier, repere,
                                                    gps_lat, gps_lng, frais, montant_a_encaisser, devise, date_prevue, statut, code_remise)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $vente_id, $c['client_nom'], $c['telephone'], $c['adresse'], $c['commune'], $c['quartier'],
                            $c['repere'], $c['gps_lat'], $c['gps_lng'], $frais, $a_encaisser, $vente['devise'], $c['date_prevue'],
                            'a_preparer', str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)]);
            $id = (int) bdd()->lastInsertId();
            self::evenement($id, 'a_preparer', 'Livraison enregistrée.');
            return $id;
        });
    }

    /** Livraison d'une vente de la boutique en cours, ou null. */
    public static function deVente(int $vente_id): ?array {
        $st = bdd()->prepare(self::SELECTION . ' WHERE l.vente_id = ? AND l.boutique_id = ?');
        $st->execute([$vente_id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Supprime la livraison d'une vente annulée avant le départ. Refusée dès que les articles sont partis : il faut
     * alors déclarer l'échec puis le retour, pour que la marchandise soit contrôlée avant de revenir en stock.
     */
    public static function supprimerPourVente(int $vente_id): void {
        transaction(function () use ($vente_id) {
            $st = bdd()->prepare('SELECT id, statut FROM livraisons WHERE vente_id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$vente_id, boutique_id()]);
            $l = $st->fetch();
            if (!$l) {
                return;
            }
            if (!in_array($l['statut'], self::AVANT_DEPART, true)) {
                throw new ErreurMetier('La livraison est déjà partie : elle ne peut plus être supprimée. Déclarez l\'échec puis le retour en boutique.');
            }
            bdd()->prepare('DELETE FROM livraisons WHERE id = ? AND boutique_id = ?')->execute([$l['id'], boutique_id()]);
        });
    }

    // ------------------------------------------------------------------ Lectures

    /** Livraison de la boutique en cours (écrans du gérant), avec le numéro et les statuts de sa vente, ou null. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare(self::SELECTION . ' WHERE l.id = ? AND l.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Livraison affectée au compte connecté (écrans du livreur), ou null : la livraison d'un collègue ou d'une autre
     * boutique est « introuvable », exactement comme un identifiant qui n'existe pas.
     */
    public static function mienne(int $id): ?array {
        $st = bdd()->prepare(self::SELECTION . ' WHERE l.id = ? AND l.boutique_id = ? AND l.livreur_id = ?');
        $st->execute([$id, boutique_id(), (int) utilisateur_id()]);
        return $st->fetch() ?: null;
    }

    /**
     * Liste du gérant. $filtres : 'statut', 'livreur_id', 'recherche' (client, téléphone, numéro de commande, quartier,
     * commune, adresse). Les plus urgentes d'abord : date prévue la plus proche, puis les plus récentes.
     */
    public static function lister(array $filtres = [], int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare(self::SELECTION . " WHERE $condition
                              ORDER BY FIELD(l.statut, 'en_cours', 'echec', 'prete', 'a_preparer', 'livree', 'retour'),
                                       l.date_prevue IS NULL, l.date_prevue, l.id DESC
                              LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    /** Nombre de livraisons par statut pour les onglets ($filtres : 'livreur_id', 'recherche'). */
    public static function compterParStatut(array $filtres = []): array {
        unset($filtres['statut']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT l.statut, COUNT(*) AS n FROM livraisons l JOIN ventes v ON v.id = l.vente_id WHERE $condition GROUP BY l.statut");
        $st->execute($valeurs);
        return array_map('intval', array_column($st->fetchAll(), 'n', 'statut')) + array_fill_keys(array_keys(self::TRANSITIONS), 0);
    }

    /**
     * Missions d'un livreur : tout ce qui n'est pas terminé, les livraisons remises mais pas entièrement payées
     * (il reste de l'argent à prendre), et celles terminées depuis moins de $jours jours.
     */
    public static function duLivreur(int $livreur_id, int $jours = 7): array {
        // La date du dernier événement s'ajoute aux colonnes de SELECTION, avant son FROM.
        $st = bdd()->prepare(str_replace('FROM livraisons l JOIN',
            ', (SELECT MAX(e.cree_le) FROM livraison_evenements e WHERE e.livraison_id = l.id) AS dernier_evenement FROM livraisons l JOIN',
            self::SELECTION) . "
                              WHERE l.boutique_id = ? AND l.livreur_id = ?
                                AND (l.statut IN ('a_preparer', 'prete', 'en_cours', 'echec')
                                     OR (l.statut = 'livree' AND (v.total - v.total_retours) - (v.montant_encaisse - v.montant_rembourse) > 0.004
                                         AND v.statut <> 'annulee')
                                     OR COALESCE(l.date_remise, (SELECT MAX(e2.cree_le) FROM livraison_evenements e2 WHERE e2.livraison_id = l.id))
                                        >= NOW() - INTERVAL " . (int) $jours . " DAY)
                              ORDER BY l.date_prevue IS NULL, l.date_prevue, l.id");
        $st->execute([boutique_id(), $livreur_id]);
        return $st->fetchAll();
    }

    /** Statuts horodatés d'une livraison, du plus ancien au plus récent, avec leur auteur. */
    public static function evenements(int $livraison_id): array {
        $st = bdd()->prepare('SELECT e.*, u.nom_complet AS auteur
                              FROM livraison_evenements e JOIN livraisons l ON l.id = e.livraison_id
                              LEFT JOIN utilisateurs u ON u.id = e.utilisateur_id
                              WHERE e.livraison_id = ? AND l.boutique_id = ? ORDER BY e.id');
        $st->execute([$livraison_id, boutique_id()]);
        return $st->fetchAll();
    }

    /** Encaissements reçus par le livreur pour cette livraison (ils n'entrent en caisse qu'au reversement). */
    public static function paiementsDe(int $livraison_id): array {
        $st = bdd()->prepare("SELECT p.*, u.nom_complet AS livreur_nom FROM paiements p LEFT JOIN utilisateurs u ON u.id = p.livreur_id
                              WHERE p.boutique_id = ? AND p.livraison_id = ? AND p.recu_par = 'livreur' ORDER BY p.date_paiement, p.id");
        $st->execute([boutique_id(), $livraison_id]);
        return $st->fetchAll();
    }

    /** Dernier retour déclaré pour cette livraison (son contrôle se fait dans le module Ventes), ou null. */
    public static function retourDe(int $livraison_id): ?array {
        $st = bdd()->prepare('SELECT id, statut, motif, cree_le FROM retours WHERE boutique_id = ? AND livraison_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([boutique_id(), $livraison_id]);
        return $st->fetch() ?: null;
    }

    /**
     * Articles en cours de livraison (sortis du stock, ni remis ni rapportés), regroupés par livreur :
     * [['livreur_id', 'livreur_nom', 'pieces', 'livraisons' => [['id', 'vente_numero', 'client_nom', 'statut', 'articles' => [['designation', 'quantite']]]]]].
     * $livreur_id : seulement ce livreur.
     */
    public static function articlesConfies(?int $livreur_id = null): array {
        $sql = "SELECT l.id, l.livreur_id, l.statut, l.client_nom, v.numero AS vente_numero, u.nom_complet AS livreur_nom,
                       vl.designation, vl.quantite_sortie - vl.quantite_retournee AS quantite
                FROM livraisons l JOIN ventes v ON v.id = l.vente_id JOIN vente_lignes vl ON vl.vente_id = v.id
                LEFT JOIN utilisateurs u ON u.id = l.livreur_id
                WHERE l.boutique_id = ? AND l.statut IN ('en_cours', 'echec') AND vl.quantite_sortie > vl.quantite_retournee";
        $valeurs = [boutique_id()];
        if ($livreur_id !== null) {
            $sql .= ' AND l.livreur_id = ?';
            $valeurs[] = $livreur_id;
        }
        $st = bdd()->prepare($sql . ' ORDER BY u.nom_complet, l.livreur_id, l.id, vl.id');
        $st->execute($valeurs);
        $groupes = [];
        foreach ($st->fetchAll() as $ligne) {
            $cle = (int) $ligne['livreur_id'];
            $groupes[$cle] ??= ['livreur_id' => $cle, 'livreur_nom' => (string) ($ligne['livreur_nom'] ?? 'Sans livreur'), 'pieces' => 0, 'livraisons' => []];
            $groupes[$cle]['livraisons'][(int) $ligne['id']] ??= ['id' => (int) $ligne['id'], 'vente_numero' => $ligne['vente_numero'],
                'client_nom' => $ligne['client_nom'], 'statut' => $ligne['statut'], 'articles' => []];
            $groupes[$cle]['livraisons'][(int) $ligne['id']]['articles'][] = ['designation' => $ligne['designation'], 'quantite' => (int) $ligne['quantite']];
            $groupes[$cle]['pieces'] += (int) $ligne['quantite'];
        }
        return array_values(array_map(fn($g) => ['livraisons' => array_values($g['livraisons'])] + $g, $groupes));
    }

    /** Nombre de livraisons qui attendent une action du gérant ou d'un livreur (pastille éventuelle du menu). */
    public static function compterActives(): int {
        $st = bdd()->prepare("SELECT COUNT(*) FROM livraisons WHERE boutique_id = ? AND statut IN ('a_preparer', 'prete', 'en_cours', 'echec')");
        $st->execute([boutique_id()]);
        return (int) $st->fetchColumn();
    }

    // ------------------------------------------------------------------ Gestes du gérant (avant le départ)

    /** La commande est emballée, prête à partir (gérant). Renvoie false si elle l'était déjà. */
    public static function preparer(int $id): bool {
        return transaction(function () use ($id) {
            $l = self::verrouiller($id);
            self::exigerAcces($l, true);
            return self::passer($l, 'prete', 'Commande prête à partir.');
        });
    }

    /**
     * Affecte la livraison à un livreur actif de la boutique, ou la retire ($livreur_id null). Possible tant que la
     * livraison n'est pas partie : ensuite les articles sont chez le livreur, on ne change plus de main sans retour.
     */
    public static function affecter(int $id, ?int $livreur_id): void {
        transaction(function () use ($id, $livreur_id) {
            $l = self::verrouiller($id);
            self::exigerAcces($l, true);
            if (!in_array($l['statut'], self::AVANT_DEPART, true)) {
                throw new ErreurMetier('La livraison est déjà partie : le livreur ne peut plus être changé.');
            }
            if ((int) $l['livreur_id'] === (int) $livreur_id) {
                return;
            }
            $nom = null;
            if ($livreur_id !== null) {
                $livreurs = array_column(Utilisateur::livreurs(), 'nom_complet', 'id');
                if (!isset($livreurs[$livreur_id])) {
                    throw new ErreurMetier('Choisissez un livreur actif de la boutique.');
                }
                $nom = $livreurs[$livreur_id];
            }
            bdd()->prepare('UPDATE livraisons SET livreur_id = ? WHERE id = ? AND boutique_id = ?')->execute([$livreur_id, $id, boutique_id()]);
            self::evenement($id, self::EVENEMENT_AFFECTATION, $nom !== null ? 'Confiée à ' . $nom . '.' : 'Livreur retiré.');
        });
    }

    /**
     * Corrige les coordonnées ou la date prévue avant le départ (gérant). $donnees : mêmes clés que creerPourVente,
     * sauf frais (ils font partie du total de la vente).
     */
    public static function corriger(int $id, array $donnees): void {
        $c = self::coordonnees($donnees, true);
        transaction(function () use ($id, $c) {
            $l = self::verrouiller($id);
            self::exigerAcces($l, true);
            if (!in_array($l['statut'], self::AVANT_DEPART, true)) {
                throw new ErreurMetier('La livraison est déjà partie : ses coordonnées ne peuvent plus être corrigées.');
            }
            bdd()->prepare('UPDATE livraisons SET client_nom = ?, telephone = ?, adresse = ?, commune = ?, quartier = ?, repere = ?,
                                   gps_lat = ?, gps_lng = ?, date_prevue = ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$c['client_nom'], $c['telephone'], $c['adresse'], $c['commune'], $c['quartier'], $c['repere'],
                            $c['gps_lat'], $c['gps_lng'], $c['date_prevue'], $id, boutique_id()]);
            // Les coordonnées GPS reviennent de la base avec leurs zéros (« -2.5083000 ») : on les compare en nombres.
            $differe = fn($apres, $avant) => (is_numeric($apres) && is_numeric($avant))
                ? abs((float) $apres - (float) $avant) > 0.00000005 : (string) $apres !== (string) $avant;
            $change = array_keys(array_filter($c, fn($valeur, $cle) => $differe($valeur, $l[$cle] ?? ''), ARRAY_FILTER_USE_BOTH));
            if ($change) {
                self::evenement($id, self::EVENEMENT_CORRECTION, 'Coordonnées ou date prévue corrigées.');
                Journal::noter('livraison.corriger', 'livraison', $id, ['champs' => $change]);
            }
        });
    }

    // ------------------------------------------------------------------ Départ, remise, échec, retour

    /**
     * Départ en livraison (gérant ou livreur affecté). Exige un livreur et une commande confirmée. C'est ici, et une
     * seule fois, que les articles sortent du stock : ils sont dès lors « confiés au livreur ».
     * Sert aussi à repartir après un échec (nouvelle tentative) : rien ne ressort du stock.
     * Renvoie false si la livraison était déjà en cours (double envoi) : rien n'est refait.
     */
    public static function partir(int $id): bool {
        return transaction(function () use ($id) {
            $l = self::verrouiller($id);
            self::exigerAcces($l);
            if ($l['statut'] === 'en_cours') {
                return false;
            }
            self::exigerTransition($l['statut'], 'en_cours');
            if (empty($l['livreur_id'])) {
                throw new ErreurMetier('Affectez d\'abord un livreur à cette livraison.');
            }
            $vente = Vente::trouver((int) $l['vente_id']);
            if (!$vente || $vente['statut'] !== 'confirmee') {
                throw new ErreurMetier('La commande doit être confirmée avant le départ en livraison.');
            }
            $nouvelle_tentative = $l['statut'] === 'echec';
            if (!$nouvelle_tentative) {
                Vente::sortirStock((int) $l['vente_id']);
            }
            return self::passer($l, 'en_cours', $nouvelle_tentative ? 'Nouvelle tentative de livraison.' : 'Départ en livraison : articles confiés au livreur.');
        });
    }

    /**
     * Remise au client (livreur affecté ou gérant), avec une preuve :
     *   'code'      : $detail est le code de 6 chiffres donné par le client (5 essais par heure) ;
     *   'signature' : $detail est le nom de la personne qui reçoit ;
     *   'photo'     : photo envoyée dans le champ « preuve » ($detail : observation facultative) ;
     *   'autre'     : $detail explique la preuve.
     * $position : ['lat' => …, 'lng' => …] facultatif (bouton « Utiliser ma position »).
     * La remise ne dit rien du paiement : une commande livrée reste « non payée » tant que l'argent n'est pas encaissé.
     * Renvoie false si la livraison était déjà remise (double envoi).
     */
    public static function remettre(int $id, string $preuve_type, string $detail = '', array $position = []): bool {
        $l = self::trouver($id);
        if (!$l) {
            throw new ErreurMetier('Livraison introuvable.');
        }
        self::exigerAcces($l);
        if ($l['statut'] === 'livree') {
            return false;
        }
        self::exigerTransition($l['statut'], 'livree');
        if (!isset(self::PREUVES[$preuve_type])) {
            throw new ErreurMetier('Choisissez la preuve de remise : code du client, signature, photo ou autre.');
        }
        $detail = texte_saisi($detail, 200);

        if ($preuve_type === 'code') {
            // Vérifié AVANT d'ouvrir la transaction : l'essai manqué doit rester compté même si la remise est refusée.
            // L'essai est compté AVANT la comparaison, sous verrou (Limiteur::essai) : des envois simultanés ne passent
            // pas tous la vérification avant que le premier soit noté (14 essais passaient pour une limite de 5).
            $cle = 'b' . boutique_id() . ':' . $id;
            if (!Limiteur::essai('code-remise', $cle, self::ESSAIS_CODE, 60)) {
                throw new ErreurMetier('Trop d\'essais du code de remise. Réessayez dans une heure, ou utilisez une autre preuve (signature, photo).');
            }
            $saisi = preg_replace('/\D+/', '', $detail);
            if ($l['code_remise'] === '' || !hash_equals((string) $l['code_remise'], (string) $saisi)) {
                throw new ErreurMetier('Ce code de remise n\'est pas le bon. Demandez au client le code de 6 chiffres reçu de la boutique.');
            }
            Limiteur::effacer('code-remise', $cle);
            $detail = 'Code du client confirmé';
        } elseif ($preuve_type === 'signature' && mb_strlen($detail) < 2) {
            throw new ErreurMetier('Indiquez le nom de la personne qui a reçu le colis.');
        } elseif ($preuve_type === 'autre' && mb_strlen($detail) < 5) {
            throw new ErreurMetier('Expliquez en quelques mots la preuve de la remise.');
        } elseif ($preuve_type === 'photo' && !Depot::envois('preuve')) {
            throw new ErreurMetier('Prenez la photo de la remise avant de valider.');
        }

        return transaction(function () use ($id, $preuve_type, $detail, $position) {
            $l = self::verrouiller($id);
            if ($l['statut'] === 'livree') {
                return false;
            }
            $champs = ['preuve_type' => $preuve_type, 'preuve_detail' => $detail, 'date_remise' => date('Y-m-d H:i:s'), 'motif_echec' => ''];
            $point = self::position($position);
            if ($point && $l['gps_lat'] === null) {
                // Le lieu réel de la remise devient le point GPS de la livraison quand la boutique n'en avait pas.
                $champs += ['gps_lat' => $point['lat'], 'gps_lng' => $point['lng']];
            }
            $note = 'Remise au client. Preuve : ' . mb_strtolower(self::PREUVES[$preuve_type])
                  . ($detail !== '' && $preuve_type !== 'code' ? ' (' . $detail . ')' : '') . '.' . self::notePosition($point);
            $fait = self::passer($l, 'livree', $note, $champs);
            if ($preuve_type === 'photo') {
                // En dernier : si l'image est refusée (format, poids), toute la remise est annulée et rien ne reste sur le disque.
                Depot::enregistrerEnvois('preuve', 'livraison', $id, Depot::IMAGES, 3);
            }
            return $fait;
        });
    }

    /** Livraison manquée (livreur affecté ou gérant) : le motif est obligatoire. Les articles restent chez le livreur. */
    public static function echouer(int $id, string $motif, array $position = []): bool {
        $motif = texte_saisi($motif, 200);
        if (mb_strlen($motif) < 3) {
            throw new ErreurMetier('Indiquez pourquoi la livraison a échoué (client absent, adresse introuvable, refus…).');
        }
        return transaction(function () use ($id, $motif, $position) {
            $l = self::verrouiller($id);
            self::exigerAcces($l);
            if ($l['statut'] === 'echec') {
                return false;
            }
            return self::passer($l, 'echec', 'Échec : ' . $motif . '.' . self::notePosition(self::position($position)), ['motif_echec' => $motif]);
        });
    }

    /**
     * Retour en boutique après un échec (livreur affecté ou gérant) : déclare le retour de tout ce qui est sorti et
     * n'est pas encore revenu. Le stock ne bouge pas ici : les articles n'y reviennent qu'après le contrôle du retour
     * (module Ventes). Renvoie l'identifiant du retour déclaré, ou null s'il n'y avait rien à rapporter.
     */
    public static function retourner(int $id): ?int {
        return transaction(function () use ($id) {
            $l = self::verrouiller($id);
            self::exigerAcces($l);
            if ($l['statut'] === 'retour') {
                $retour = self::retourDe($id);
                return $retour ? (int) $retour['id'] : null;
            }
            self::exigerTransition($l['statut'], 'retour');
            $quantites = [];
            foreach (Vente::lignes((int) $l['vente_id']) as $ligne) {
                $reste = (int) $ligne['quantite_sortie'] - (int) $ligne['quantite_retournee'];
                if ($reste > 0) {
                    $quantites[(int) $ligne['id']] = $reste;
                }
            }
            $retour_id = null;
            if ($quantites) {
                $motif = 'Livraison échouée' . ($l['motif_echec'] !== '' ? ' : ' . $l['motif_echec'] : '');
                $retour_id = Retour::declarer((int) $l['vente_id'], $quantites, mb_substr($motif, 0, 255), $id);
            }
            self::passer($l, 'retour', 'Retour en boutique déclaré : articles à contrôler avant de revenir en stock.');
            return $retour_id;
        });
    }

    // ------------------------------------------------------------------ Encaissement par le livreur

    /**
     * Argent reçu du client par le livreur affecté (espèces, ou mobile money sur son téléphone). Le paiement est
     * enregistré par le module Ventes avec recu_par = 'livreur' : il n'entre PAS en caisse, il augmente le reste à
     * reverser du livreur. À appeler dans Operation::unique('paiement-livreur', …).
     * $options : 'reference' (numéro de transaction mobile money), 'notes', 'jeton'.
     * Renvoie l'identifiant du paiement.
     */
    public static function encaisser(int $id, float $montant, string $devise, string $moyen, array $options = []): int {
        return transaction(function () use ($id, $montant, $devise, $moyen, $options) {
            $l = self::verrouiller($id);
            // Seul le livreur à qui la livraison est confiée encaisse ici ; la boutique, elle, encaisse en caisse (module Ventes).
            if (utilisateur_id() === null || (int) $l['livreur_id'] !== utilisateur_id() || !peut('livraisons.miennes')) {
                throw new ErreurMetier('Livraison introuvable.');
            }
            if (!in_array($l['statut'], ['en_cours', 'livree'], true)) {
                throw new ErreurMetier('L\'argent se reçoit chez le client : démarrez d\'abord la livraison.');
            }
            if (!isset(self::MOYENS[$moyen])) {
                throw new ErreurMetier('Choisissez le moyen de paiement : espèces ou mobile money.');
            }
            if (!devise_valide($devise)) {
                throw new ErreurMetier('Choisissez la devise du paiement.');
            }
            $montant = round($montant, 2);
            if ($montant <= 0) {
                throw new ErreurMetier('Indiquez le montant reçu du client.');
            }
            // Vente::encaisser refuse lui-même une vente annulée, déjà soldée, ou un montant supérieur au reste à payer.
            $paiement_id = Vente::encaisser((int) $l['vente_id'], $montant, $devise, $moyen, array_filter([
                'recu_par' => 'livreur', 'livreur_id' => utilisateur_id(), 'livraison_id' => $id, 'taux' => taux_du_jour(),
                'reference' => texte_saisi($options['reference'] ?? '', 80), 'notes' => texte_saisi($options['notes'] ?? '', 255),
                'jeton' => $options['jeton'] ?? null,
            ], fn($valeur) => $valeur !== null && $valeur !== ''));
            self::actualiserMontant($l);
            return $paiement_id;
        });
    }

    // ------------------------------------------------------------------ Affichage

    /** « 14/11/2026 à 10 h 30 », ou la date seule quand aucune heure n'a été fixée. */
    public static function datePrevue(?string $date): string {
        if (!$date) {
            return '';
        }
        return substr($date, 11, 8) === '00:00:00' ? date_courte($date) : date_heure($date);
    }

    /** « Ibanda · Nyalukemba » */
    public static function lieu(array $l): string {
        return implode(' · ', array_filter([trim((string) $l['commune']), trim((string) $l['quartier'])], fn($x) => $x !== ''));
    }

    /** Lien geo: ouvert par l'application de cartes du téléphone, ou null sans point GPS. */
    public static function lienCarte(array $l): ?string {
        if ($l['gps_lat'] === null || $l['gps_lng'] === null) {
            return null;
        }
        $point = rtrim(rtrim(number_format((float) $l['gps_lat'], 7, '.', ''), '0'), '.') . ','
               . rtrim(rtrim(number_format((float) $l['gps_lng'], 7, '.', ''), '0'), '.');
        return 'geo:' . $point . '?q=' . $point;
    }

    /** Libellé d'un événement de la chronologie (statut, affectation ou correction). */
    public static function libelleEvenement(string $statut): string {
        return match ($statut) {
            self::EVENEMENT_AFFECTATION => 'Livreur affecté',
            self::EVENEMENT_CORRECTION => 'Coordonnées corrigées',
            'a_preparer' => 'Livraison enregistrée',
            'prete' => 'Commande prête',
            'en_cours' => 'En cours de livraison',
            'livree' => 'Remise au client',
            'echec' => 'Échec de la livraison',
            'retour' => 'Retour en boutique',
            default => libelle_statut('livraison', $statut),
        };
    }

    // ------------------------------------------------------------------ Interne

    /** Verrouille la livraison jusqu'à la fin de la transaction : deux gestes simultanés passent l'un après l'autre. */
    private static function verrouiller(int $id): array {
        $st = bdd()->prepare('SELECT * FROM livraisons WHERE id = ? AND boutique_id = ? FOR UPDATE');
        $st->execute([$id, boutique_id()]);
        $l = $st->fetch();
        if (!$l) {
            throw new ErreurMetier('Livraison introuvable.');
        }
        return $l;
    }

    /**
     * Le gérant (livraisons.gerer) agit sur toutes les livraisons de la boutique ; un livreur seulement sur les siennes.
     * Pour un autre, la livraison est « introuvable ». $gerant_seul : geste réservé au gérant (préparer, affecter, corriger).
     */
    private static function exigerAcces(array $l, bool $gerant_seul = false): void {
        if (peut('livraisons.gerer')) {
            return;
        }
        if (!$gerant_seul && peut('livraisons.miennes') && utilisateur_id() !== null && (int) $l['livreur_id'] === utilisateur_id()) {
            return;
        }
        throw new ErreurMetier('Livraison introuvable.');
    }

    private static function exigerTransition(string $actuel, string $nouveau): void {
        if (!in_array($nouveau, self::TRANSITIONS[$actuel] ?? [], true)) {
            throw new ErreurMetier('Une livraison « ' . mb_strtolower(libelle_statut('livraison', $actuel)) . ' » ne peut pas passer à « '
                . mb_strtolower(libelle_statut('livraison', $nouveau)) . ' ».');
        }
    }

    /**
     * Change le statut d'une livraison verrouillée : contrôle de l'enchaînement, événement horodaté, répercussion sur la
     * vente. Demander le statut déjà en place ne fait rien (double envoi) et renvoie false. $champs : colonnes à écrire en plus.
     */
    private static function passer(array $l, string $nouveau, string $note = '', array $champs = []): bool {
        if ($l['statut'] === $nouveau) {
            return false;
        }
        self::exigerTransition($l['statut'], $nouveau);
        $champs = ['statut' => $nouveau] + $champs;
        bdd()->prepare('UPDATE livraisons SET ' . implode(' = ?, ', array_keys($champs)) . ' = ? WHERE id = ? AND boutique_id = ?')
             ->execute([...array_values($champs), $l['id'], boutique_id()]);
        self::evenement((int) $l['id'], $nouveau, $note);
        Vente::changerStatutLivraison((int) $l['vente_id'], $nouveau);
        self::actualiserMontant($l);
        return true;
    }

    /** Garde sur la livraison le reste à payer de la vente (la valeur affichée, elle, est toujours recalculée par Vente::reste). */
    private static function actualiserMontant(array $l): void {
        $vente = Vente::trouver((int) $l['vente_id']);
        if ($vente) {
            bdd()->prepare('UPDATE livraisons SET montant_a_encaisser = ? WHERE id = ? AND boutique_id = ?')
                 ->execute([max(0, round((float) Vente::reste($vente), 2)), $l['id'], boutique_id()]);
        }
    }

    private static function evenement(int $livraison_id, string $statut, string $note = ''): void {
        bdd()->prepare('INSERT INTO livraison_evenements (livraison_id, statut, note, utilisateur_id) VALUES (?, ?, ?, ?)')
             ->execute([$livraison_id, $statut, mb_substr($note, 0, 255), utilisateur_id()]);
    }

    /**
     * Coordonnées de livraison nettoyées. Le nom, un téléphone valide et au moins un élément d'adresse sont obligatoires :
     * sans eux le livreur ne peut ni appeler ni trouver le client. $gps_strict : un point GPS mal saisi est refusé
     * (formulaire du gérant) au lieu d'être ignoré (création depuis la vente).
     */
    private static function coordonnees(array $d, bool $gps_strict = false): array {
        $c = [
            'client_nom' => texte_saisi($d['client_nom'] ?? '', 120),
            'telephone' => normaliser_telephone((string) ($d['telephone'] ?? '')),
            'adresse' => texte_saisi($d['adresse'] ?? '', 255),
            'commune' => texte_saisi($d['commune'] ?? '', 80),
            'quartier' => texte_saisi($d['quartier'] ?? '', 80),
            'repere' => texte_saisi($d['repere'] ?? '', 255),
            'gps_lat' => null, 'gps_lng' => null,
            'date_prevue' => self::dateHeure($d['date_prevue'] ?? null),
        ];
        if ($c['client_nom'] === '') {
            throw new ErreurMetier('Le nom du client est obligatoire pour une livraison.');
        }
        if ($c['telephone'] === null) {
            throw new ErreurMetier('Un numéro de téléphone valide du client est obligatoire pour une livraison (exemple : 097 65 26 633).');
        }
        if ($c['adresse'] === '' && $c['commune'] === '' && $c['quartier'] === '' && $c['repere'] === '') {
            throw new ErreurMetier('Indiquez où livrer : adresse, commune, quartier ou repère.');
        }
        $lat = trim(str_replace(',', '.', (string) ($d['gps_lat'] ?? '')));
        $lng = trim(str_replace(',', '.', (string) ($d['gps_lng'] ?? '')));
        if ($lat !== '' || $lng !== '') {
            $point = self::position(['lat' => $lat, 'lng' => $lng]);
            if ($point) {
                $c['gps_lat'] = $point['lat'];
                $c['gps_lng'] = $point['lng'];
            } elseif ($gps_strict) {
                throw new ErreurMetier('Le point GPS est incorrect : latitude entre −90 et 90, longitude entre −180 et 180 (exemple : -2.5083 et 28.8608).');
            }
        }
        return $c;
    }

    /** Point GPS valide ['lat' => float, 'lng' => float], ou null. */
    private static function position(array $p): ?array {
        $lat = $p['lat'] ?? null;
        $lng = $p['lng'] ?? null;
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180
            || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            return null;
        }
        return ['lat' => round((float) $lat, 7), 'lng' => round((float) $lng, 7)];
    }

    private static function notePosition(?array $point): string {
        return $point ? ' Position : ' . $point['lat'] . ', ' . $point['lng'] . '.' : '';
    }

    /** Date prévue reçue d'un champ date, datetime-local ou déjà au format de la base → « AAAA-MM-JJ HH:MM:SS », ou null. */
    private static function dateHeure($saisie): ?string {
        $texte = trim((string) $saisie);
        if ($texte === '') {
            return null;
        }
        if (date_saisie($texte)) {
            return $texte . ' 00:00:00';
        }
        return date_heure_saisie($texte);
    }

    private static function montant($valeur): float {
        return is_numeric($valeur) ? max(0, round((float) $valeur, 2)) : (float) (montant_saisi($valeur) ?? 0);
    }

    private static function condition(array $filtres): array {
        $parties = ['l.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (!empty($filtres['statut'])) {
            $parties[] = 'l.statut = ?';
            $valeurs[] = (string) $filtres['statut'];
        }
        if (!empty($filtres['livreur_id'])) {
            $parties[] = 'l.livreur_id = ?';
            $valeurs[] = (int) $filtres['livreur_id'];
        }
        [$recherche, $valeurs_recherche] = condition_recherche((string) ($filtres['recherche'] ?? ''),
            ['l.client_nom', 'v.numero', 'l.quartier', 'l.commune', 'l.adresse'], ['l.telephone']);
        if ($recherche !== '') {
            $parties[] = $recherche;
            $valeurs = array_merge($valeurs, $valeurs_recherche);
        }
        return [implode(' AND ', $parties), $valeurs];
    }
}

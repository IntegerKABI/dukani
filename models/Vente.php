<?php
/**
 * Ventes et commandes : saisie, confirmation (réservation du stock), remise (sortie du stock), encaissements,
 * remboursements, annulation, clôture.
 *
 * Trois statuts indépendants :
 *   commande  (statut)           en_attente → confirmee → cloturee, ou annulee ;
 *   paiement  (statut_paiement)  recalculé à chaque écriture d'argent ou de retour ;
 *   remise    (statut_livraison) a_preparer … livree (une vente remise au comptoir est « livree »).
 *
 * Ce modèle n'écrit JAMAIS lui-même dans le stock ni dans la caisse : il passe par Stock et Tresorerie, avec une clé
 * d'idempotence par ligne de vente et par paiement. Rejouer une étape ne produit donc aucun double mouvement.
 */
class Vente {
    const CANAUX = ['boutique' => 'Boutique', 'telephone' => 'Téléphone', 'whatsapp' => 'WhatsApp', 'autre' => 'Autre canal'];
    const MODES_REMISE = ['boutique' => 'Remise en boutique', 'livraison' => 'Livraison'];
    const STATUTS_LIVRAISON = ['a_preparer', 'prete', 'en_cours', 'livree', 'echec', 'retour'];
    const LIGNES_MAX = 200;

    /** Nombre de jours dont un paiement ou un remboursement peut être antidaté sans la permission caisse.gerer. */
    const ANTIDATAGE_JOURS = 2;

    // ------------------------------------------------------------------ Lectures (contrat entre modules)

    /** Vente de la boutique en cours (avec le nom du vendeur), ou null — y compris pour l'identifiant d'une autre boutique. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT v.*, u.nom_complet AS vendeur FROM ventes v LEFT JOIN utilisateurs u ON u.id = v.vendeur_id
                              WHERE v.id = ? AND v.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Lignes d'une vente, dans l'ordre de saisie (plus la référence, le prix du catalogue, le coût et le disponible actuels). */
    public static function lignes(int $vente_id): array {
        $st = bdd()->prepare('SELECT l.*, a.reference, v.prix_vente AS prix_catalogue, v.cout_revient AS cout_actuel,
                                     v.stock_physique - v.stock_reserve AS disponible
                              FROM vente_lignes l JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                              WHERE l.vente_id = ? AND l.boutique_id = ? ORDER BY l.id');
        $st->execute([$vente_id, boutique_id()]);
        return $st->fetchAll();
    }

    /** Valeur des marchandises vendues, dans la devise de la vente : sous-total − remise (les frais de livraison n'en font pas partie). */
    public static function marchandises(array $vente): float {
        return round((float) $vente['sous_total'] - (float) $vente['remise'], 2);
    }

    /**
     * Frais de livraison qui ne sont plus dus : quand la livraison n'a jamais abouti et que tout est revenu, le contrôle
     * du retour les ajoute à total_retours (Retour::controler). C'est la part de total_retours au-delà des marchandises.
     */
    public static function fraisLivraisonAnnules(array $vente): float {
        return max(0.0, round((float) $vente['total_retours'] - self::marchandises($vente), 2));
    }

    /** Valeur des marchandises retournées et contrôlées (total_retours sans les frais de livraison annulés). */
    public static function retoursMarchandises(array $vente): float {
        return round((float) $vente['total_retours'] - self::fraisLivraisonAnnules($vente), 2);
    }

    /** Ce que le client doit en tout : total net des retours contrôlés ; rien pour une vente annulée. */
    public static function du(array $vente): float {
        if (($vente['statut'] ?? '') === 'annulee') {
            return 0.0;
        }
        return round((float) $vente['total'] - (float) $vente['total_retours'], 2);
    }

    /**
     * Reste à payer = (total − total_retours) − (montant_encaisse − montant_rembourse), dans la devise de la vente.
     * Négatif : le client a payé plus qu'il ne doit (retour, annulation), la différence est à lui rembourser.
     */
    public static function reste(array $vente): float {
        return round(self::du($vente) - ((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse']), 2);
    }

    /** Somme à rembourser au client (0 si rien), dans la devise de la vente. */
    public static function aRembourser(array $vente): float {
        return max(0.0, -self::reste($vente));
    }

    /** Encaissements et remboursements d'une vente, du plus ancien au plus récent, avec la caisse, l'auteur et le livreur. */
    public static function paiements(int $vente_id): array {
        $st = bdd()->prepare('SELECT p.*, c.nom AS caisse, u.nom_complet AS auteur, l.nom_complet AS livreur
                              FROM paiements p LEFT JOIN caisses c ON c.id = p.caisse_id
                              LEFT JOIN utilisateurs u ON u.id = p.utilisateur_id LEFT JOIN utilisateurs l ON l.id = p.livreur_id
                              WHERE p.vente_id = ? AND p.boutique_id = ? ORDER BY p.date_paiement, p.id');
        $st->execute([$vente_id, boutique_id()]);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Encaissement (contrat entre modules)

    /**
     * Encaisse un paiement sur une vente et renvoie l'identifiant du paiement.
     * $montant est dans $devise (qui peut différer de la devise de la vente : il est converti au taux du paiement).
     * $options : 'caisse_id' (argent reçu en caisse → UN mouvement de caisse) OU 'recu_par' => 'livreur' + 'livreur_id'
     * + 'livraison_id' (aucun mouvement : l'argent entre en caisse au reversement) ; 'reference', 'taux',
     * 'date_paiement', 'notes', 'jeton' (jeton du formulaire : rejoué, il renvoie le paiement déjà enregistré).
     * Refuse : vente annulée, montant nul, montant supérieur au reste à payer (au centime).
     */
    public static function encaisser(int $vente_id, float $montant, string $devise, string $moyen, array $options = []): int {
        return transaction(function () use ($vente_id, $montant, $devise, $moyen, $options) {
            // Verrou sur la vente : deux encaissements simultanés passent l'un après l'autre et ne dépassent pas le reste.
            $vente = self::verrouiller($vente_id);
            $jeton = self::jeton($options['jeton'] ?? null);
            if ($jeton !== null && ($deja = self::paiementDuJeton($jeton)) !== null) {
                return $deja;
            }
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée : aucun encaissement n\'est possible.');
            }
            [$montant, $taux, $montant_vente] = self::montantPaiement($vente, $montant, $devise, $moyen, $options);
            $reste = self::reste($vente);
            if ($reste < 0.005) {
                throw new ErreurMetier('Cette vente est déjà entièrement payée.');
            }
            $montant_vente = self::arrondiDeChange($montant_vente, $reste, $devise, $vente['devise'], $taux);
            if ($montant_vente > $reste + 0.005) {
                throw new ErreurMetier('Le montant dépasse le reste à payer : ' . argent($reste, $vente['devise'])
                    . ($devise !== $vente['devise'] ? ' (soit ' . argent(convertir($reste, $vente['devise'], $devise, $taux), $devise) . ')' : '') . '.');
            }

            $par_livreur = ($options['recu_par'] ?? 'caisse') === 'livreur';
            $caisse = null;
            $livreur_id = null;
            if ($par_livreur) {
                $livreur_id = (int) ($options['livreur_id'] ?? 0);
                $st = bdd()->prepare('SELECT 1 FROM utilisateurs WHERE id = ? AND boutique_id = ?');
                $st->execute([$livreur_id, boutique_id()]);
                if (!$st->fetchColumn()) {
                    throw new ErreurMetier('Livreur introuvable dans cette boutique.');
                }
            } else {
                // La caisse doit être dans la devise du paiement : des francs n'entrent pas dans une caisse en dollars.
                $caisse = Tresorerie::caisseSaisie($options['caisse_id'] ?? 0, $devise);
            }
            $date = self::dateOperation($options['date_paiement'] ?? null);

            bdd()->prepare("INSERT INTO paiements (boutique_id, vente_id, sens, montant, devise, taux, montant_vente, moyen, reference, recu_par,
                                                   caisse_id, livreur_id, livraison_id, utilisateur_id, date_paiement, jeton, notes)
                            VALUES (?, ?, 'encaissement', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                 ->execute([boutique_id(), $vente_id, $montant, $devise, $taux, $montant_vente, $moyen,
                            texte_saisi($options['reference'] ?? '', 80), $par_livreur ? 'livreur' : 'caisse', $caisse['id'] ?? null, $livreur_id,
                            $par_livreur && !empty($options['livraison_id']) ? (int) $options['livraison_id'] : null, utilisateur_id(), $date,
                            $jeton, texte_saisi($options['notes'] ?? '', 255)]);
            $paiement_id = (int) bdd()->lastInsertId();

            if ($caisse) {
                Tresorerie::mouvement((int) $caisse['id'], 'entree', $montant, 'vente', [
                    'cle' => "paiement:$paiement_id", 'origine' => 'paiement', 'origine_id' => $paiement_id, 'taux' => $taux,
                    'date_operation' => $date, 'motif' => 'Vente ' . $vente['numero'] . ($vente['client_nom'] !== '' ? ' — ' . $vente['client_nom'] : ''),
                ]);
            }
            bdd()->prepare('UPDATE ventes SET montant_encaisse = montant_encaisse + ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$montant_vente, $vente_id, boutique_id()]);
            self::recalculer($vente_id);
            return $paiement_id;
        });
    }

    /**
     * Rembourse le client depuis une caisse : au plus la somme à rembourser (trop-perçu après un retour contrôlé, ou
     * encaissé net d'une vente annulée). $options : 'caisse_id' (obligatoire, dans la devise du remboursement),
     * 'reference', 'taux', 'date_paiement', 'notes', 'jeton'. Renvoie l'identifiant du paiement (sens « remboursement »).
     */
    public static function rembourser(int $vente_id, float $montant, string $devise, string $moyen, array $options = []): int {
        return transaction(function () use ($vente_id, $montant, $devise, $moyen, $options) {
            $vente = self::verrouiller($vente_id);
            $jeton = self::jeton($options['jeton'] ?? null);
            if ($jeton !== null && ($deja = self::paiementDuJeton($jeton)) !== null) {
                return $deja;
            }
            [$montant, $taux, $montant_vente] = self::montantPaiement($vente, $montant, $devise, $moyen, $options);
            $plafond = self::aRembourser($vente);
            if ($plafond < 0.005) {
                throw new ErreurMetier('Il n\'y a rien à rembourser sur cette vente.');
            }
            $montant_vente = self::arrondiDeChange($montant_vente, $plafond, $devise, $vente['devise'], $taux);
            if ($montant_vente > $plafond + 0.005) {
                throw new ErreurMetier('Le remboursement dépasse la somme due au client : ' . argent($plafond, $vente['devise'])
                    . ($devise !== $vente['devise'] ? ' (soit ' . argent(convertir($plafond, $vente['devise'], $devise, $taux), $devise) . ')' : '') . '.');
            }
            $caisse = Tresorerie::caisseSaisie($options['caisse_id'] ?? 0, $devise);
            $date = self::dateOperation($options['date_paiement'] ?? null);

            bdd()->prepare("INSERT INTO paiements (boutique_id, vente_id, sens, montant, devise, taux, montant_vente, moyen, reference, recu_par,
                                                   caisse_id, utilisateur_id, date_paiement, jeton, notes)
                            VALUES (?, ?, 'remboursement', ?, ?, ?, ?, ?, ?, 'caisse', ?, ?, ?, ?, ?)")
                 ->execute([boutique_id(), $vente_id, $montant, $devise, $taux, $montant_vente, $moyen, texte_saisi($options['reference'] ?? '', 80),
                            (int) $caisse['id'], utilisateur_id(), $date, $jeton, texte_saisi($options['notes'] ?? '', 255)]);
            $paiement_id = (int) bdd()->lastInsertId();

            Tresorerie::mouvement((int) $caisse['id'], 'sortie', $montant, 'remboursement_client', [
                'cle' => "paiement:$paiement_id", 'origine' => 'paiement', 'origine_id' => $paiement_id, 'taux' => $taux,
                'date_operation' => $date, 'motif' => 'Remboursement vente ' . $vente['numero'] . ($vente['client_nom'] !== '' ? ' — ' . $vente['client_nom'] : ''),
            ]);
            bdd()->prepare('UPDATE ventes SET montant_rembourse = montant_rembourse + ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$montant_vente, $vente_id, boutique_id()]);
            self::recalculer($vente_id);
            Journal::noter('vente.rembourser', 'vente', $vente_id, ['numero' => $vente['numero'], 'montant' => $montant, 'devise' => $devise,
                                                                   'caisse' => $caisse['nom'], 'paiement_id' => $paiement_id]);
            return $paiement_id;
        });
    }

    // ------------------------------------------------------------------ Stock et remise (contrat entre modules)

    /**
     * Sortie physique du stock, UNE fois : remise en boutique ou départ en livraison. Solde la réservation de chaque
     * ligne (aucune double déduction), fige sur la ligne le coût de revient du moment et la quantité sortie.
     * Rejouée, elle ne fait rien. La commande doit être confirmée (c'est la confirmation qui réserve).
     */
    public static function sortirStock(int $vente_id): void {
        transaction(function () use ($vente_id) {
            $vente = self::verrouiller($vente_id);
            if ($vente['sortie_le'] !== null) {
                return;
            }
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée : rien ne peut sortir du stock.');
            }
            if ($vente['statut'] === 'en_attente') {
                throw new ErreurMetier('Confirmez d\'abord la commande : c\'est la confirmation qui réserve les articles.');
            }
            $maj = bdd()->prepare('UPDATE vente_lignes SET cout_unitaire = ?, quantite_sortie = quantite, quantite_reservee = 0 WHERE id = ? AND boutique_id = ?');
            foreach (self::lignes($vente_id) as $l) {
                $cout = Stock::sortir((int) $l['variante_id'], (int) $l['quantite'], [
                    'cle' => "vente-ligne:{$l['id']}:sortie", 'origine' => 'vente', 'origine_id' => $vente_id,
                    'motif' => 'Vente ' . $vente['numero'],
                ], true);
                // null : cette ligne était déjà sortie (étape rejouée), son coût est déjà figé.
                if ($cout !== null) {
                    $maj->execute([$cout, $l['id'], boutique_id()]);
                }
            }
            bdd()->prepare('UPDATE ventes SET sortie_le = NOW() WHERE id = ? AND boutique_id = ?')->execute([$vente_id, boutique_id()]);
        });
    }

    /**
     * Change le statut de remise ou de livraison, puis refait le contrôle de clôture (une vente livrée ET soldée se
     * clôture toute seule ; livrée mais pas entièrement payée, elle reste ouverte).
     * « en_cours » et « livree » exigent que la marchandise soit sortie du stock (sortirStock() d'abord).
     */
    public static function changerStatutLivraison(int $vente_id, string $statut): void {
        if (!in_array($statut, self::STATUTS_LIVRAISON, true)) {
            throw new LogicException("Statut de livraison inconnu : $statut");
        }
        transaction(function () use ($vente_id, $statut) {
            $vente = self::verrouiller($vente_id);
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée.');
            }
            if (in_array($statut, ['en_cours', 'livree'], true) && $vente['sortie_le'] === null) {
                throw new ErreurMetier('La marchandise n\'est pas encore sortie du stock : la vente ne peut pas être « '
                    . mb_strtolower(libelle_statut('livraison', $statut)) . ' ».');
            }
            bdd()->prepare('UPDATE ventes SET statut_livraison = ? WHERE id = ? AND boutique_id = ?')->execute([$statut, $vente_id, boutique_id()]);
            self::recalculer($vente_id);
        });
    }

    // ------------------------------------------------------------------ Création et modification

    /**
     * Enregistre une commande « en attente » (rien n'est réservé) et renvoie son identifiant.
     * $d : canal, mode_remise, client_id OU client_nom + client_telephone, devise, taux, remise, frais_livraison, notes,
     *      et pour une livraison : adresse, commune, quartier, repere, date_prevue.
     * $saisies : lignes du formulaire [['variante_id' => …, 'quantite' => …, 'prix' => …], …].
     * Le prix unitaire est celui du catalogue converti dans la devise de la vente : le prix posté n'est retenu que
     * pour qui a la permission prix.modifier.
     */
    public static function creer(array $d, array $saisies): int {
        return transaction(function () use ($d, $saisies) {
            $c = self::composer($d, $saisies);
            [$client_id, $client_nom, $client_telephone] = self::client($d, $c['mode_remise']);
            $numero = Numero::suivant('V');
            bdd()->prepare('INSERT INTO ventes (boutique_id, numero, canal, mode_remise, client_id, client_nom, client_telephone, devise, taux,
                                                sous_total, remise, frais_livraison, total, vendeur_id, notes)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $numero, $c['canal'], $c['mode_remise'], $client_id, $client_nom, $client_telephone, $c['devise'], $c['taux'],
                            $c['sous_total'], $c['remise'], $c['frais_livraison'], $c['total'], utilisateur_id(), $c['notes']]);
            $vente_id = (int) bdd()->lastInsertId();
            self::ecrireLignes($vente_id, $c['lignes']);
            if ($c['mode_remise'] === 'livraison') {
                Livraison::creerPourVente($vente_id, self::coordonnees($d, $client_nom, $client_telephone, $c['frais_livraison']));
            }
            self::journaliserSaisie($vente_id, $numero, $c);
            return $vente_id;
        });
    }

    /** Modifie une commande encore « en attente » (rien n'est réservé : les lignes sont simplement réécrites). */
    public static function modifier(int $vente_id, array $d, array $saisies): void {
        transaction(function () use ($vente_id, $d, $saisies) {
            $vente = self::verrouiller($vente_id);
            if ($vente['statut'] !== 'en_attente') {
                throw new ErreurMetier('Seule une commande en attente peut être modifiée.');
            }
            $c = self::composer($d, $saisies);
            $net = round((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse'], 2);
            if ($c['total'] < $net - 0.005) {
                throw new ErreurMetier('Le nouveau total (' . argent($c['total'], $c['devise']) . ') est inférieur à ce qui a déjà été encaissé ('
                    . argent($net, $vente['devise']) . ').');
            }
            if ($net > 0 && $c['devise'] !== $vente['devise']) {
                throw new ErreurMetier('Un paiement a déjà été encaissé : la devise de la vente ne peut plus changer.');
            }
            [$client_id, $client_nom, $client_telephone] = self::client($d, $c['mode_remise']);
            bdd()->prepare('UPDATE ventes SET canal = ?, mode_remise = ?, client_id = ?, client_nom = ?, client_telephone = ?, devise = ?, taux = ?,
                                              sous_total = ?, remise = ?, frais_livraison = ?, total = ?, notes = ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$c['canal'], $c['mode_remise'], $client_id, $client_nom, $client_telephone, $c['devise'], $c['taux'],
                            $c['sous_total'], $c['remise'], $c['frais_livraison'], $c['total'], $c['notes'], $vente_id, boutique_id()]);
            bdd()->prepare('DELETE FROM vente_lignes WHERE vente_id = ? AND boutique_id = ?')->execute([$vente_id, boutique_id()]);
            self::ecrireLignes($vente_id, $c['lignes']);
            // La livraison suit la commande : coordonnées mises à jour (son code de remise est gardé), ou livraison
            // supprimée si la vente sera finalement remise en boutique.
            if ($c['mode_remise'] === 'livraison') {
                Livraison::creerPourVente($vente_id, self::coordonnees($d, $client_nom, $client_telephone, $c['frais_livraison']));
            } elseif ($vente['mode_remise'] === 'livraison') {
                Livraison::supprimerPourVente($vente_id);
            }
            self::journaliserSaisie($vente_id, $vente['numero'], $c);
            self::recalculer($vente_id);
        });
    }

    /**
     * Vente au comptoir en un geste : enregistrer + confirmer + remettre tout de suite + encaisser, dans UNE transaction
     * (si le stock ou la caisse refuse, rien n'est enregistré). $paiement : 'moyen', 'caisse_id', 'montant' (null ou
     * absent = tout le total ; inférieur = acompte, la vente reste alors ouverte), 'reference', 'jeton'.
     */
    public static function comptoir(array $d, array $saisies, array $paiement): int {
        return transaction(function () use ($d, $saisies, $paiement) {
            if (($d['mode_remise'] ?? 'boutique') === 'livraison') {
                throw new ErreurMetier('Une vente à livrer ne peut pas être remise au comptoir : enregistrez-la puis confirmez-la.');
            }
            $vente_id = self::creer($d, $saisies);
            self::confirmer($vente_id);
            self::remettre($vente_id);
            $vente = self::trouver($vente_id);
            $montant = $paiement['montant'] ?? null;
            $montant = $montant === null ? (float) $vente['total'] : (float) $montant;
            if ($montant > 0) {
                self::encaisser($vente_id, $montant, $vente['devise'], (string) ($paiement['moyen'] ?? 'especes'), [
                    'caisse_id' => $paiement['caisse_id'] ?? 0, 'reference' => $paiement['reference'] ?? '', 'taux' => (float) $vente['taux'],
                    'jeton' => $paiement['jeton'] ?? null,
                ]);
            }
            return $vente_id;
        });
    }

    // ------------------------------------------------------------------ Étapes de la commande

    /**
     * Confirme la commande : réserve chaque ligne (le disponible baisse, le physique ne bouge pas). Si un seul article
     * manque, une ErreurMetier remonte et rien n'est confirmé. Rejouée sur une commande déjà confirmée : sans effet.
     */
    public static function confirmer(int $vente_id): void {
        transaction(function () use ($vente_id) {
            $vente = self::verrouiller($vente_id);
            if (in_array($vente['statut'], ['confirmee', 'cloturee'], true)) {
                return;
            }
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée : elle ne peut plus être confirmée.');
            }
            $maj = bdd()->prepare('UPDATE vente_lignes SET quantite_reservee = quantite WHERE id = ? AND boutique_id = ?');
            foreach (self::lignes($vente_id) as $l) {
                Stock::reserver((int) $l['variante_id'], (int) $l['quantite'], [
                    'cle' => "vente-ligne:{$l['id']}:reservation", 'origine' => 'vente', 'origine_id' => $vente_id,
                    'motif' => 'Commande ' . $vente['numero'],
                ]);
                $maj->execute([$l['id'], boutique_id()]);
            }
            bdd()->prepare("UPDATE ventes SET statut = 'confirmee', confirme_le = NOW() WHERE id = ? AND boutique_id = ?")->execute([$vente_id, boutique_id()]);
        });
    }

    /** Remise en boutique : sortie du stock puis statut « remise » ; la vente se clôture si elle est soldée. */
    public static function remettre(int $vente_id): void {
        transaction(function () use ($vente_id) {
            $vente = self::verrouiller($vente_id);
            if ($vente['mode_remise'] !== 'boutique') {
                throw new ErreurMetier('Cette vente est à livrer : son départ et sa remise se font depuis la livraison.');
            }
            self::sortirStock($vente_id);
            self::changerStatutLivraison($vente_id, 'livree');
        });
    }

    /**
     * Annule une vente AVANT la sortie du stock : libère les réservations, supprime la livraison prévue. Après la
     * sortie, la marchandise est chez le client ou le livreur : seul un retour contrôlé la fait revenir.
     * L'argent déjà encaissé n'est pas rendu ici : la fiche affiche la somme à rembourser.
     */
    public static function annuler(int $vente_id, string $motif): void {
        $motif = texte_saisi($motif, 255);
        if ($motif === '') {
            throw new ErreurMetier('Indiquez le motif de l\'annulation.');
        }
        transaction(function () use ($vente_id, $motif) {
            $vente = self::verrouiller($vente_id);
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est déjà annulée.');
            }
            if ($vente['sortie_le'] !== null) {
                throw new ErreurMetier('La marchandise est déjà sortie du stock : cette vente ne peut plus être annulée. Enregistrez un retour.');
            }
            $maj = bdd()->prepare('UPDATE vente_lignes SET quantite_reservee = 0 WHERE id = ? AND boutique_id = ?');
            foreach (self::lignes($vente_id) as $l) {
                if ((int) $l['quantite_reservee'] > 0) {
                    Stock::liberer((int) $l['variante_id'], (int) $l['quantite_reservee'], [
                        'cle' => "vente-ligne:{$l['id']}:liberation", 'origine' => 'vente', 'origine_id' => $vente_id,
                        'motif' => 'Annulation de la vente ' . $vente['numero'],
                    ]);
                    $maj->execute([$l['id'], boutique_id()]);
                }
            }
            if ($vente['mode_remise'] === 'livraison') {
                Livraison::supprimerPourVente($vente_id);
            }
            bdd()->prepare("UPDATE ventes SET statut = 'annulee', annule_le = NOW(), motif_annulation = ? WHERE id = ? AND boutique_id = ?")
                 ->execute([$motif, $vente_id, boutique_id()]);
            self::recalculer($vente_id);
            Journal::noter('vente.annuler', 'vente', $vente_id, ['numero' => $vente['numero'], 'motif' => $motif, 'total' => (float) $vente['total'],
                'devise' => $vente['devise'], 'deja_encaisse' => round((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse'], 2)]);
        });
    }

    /**
     * Clôture demandée à la main : ne fait que refaire le contrôle automatique, et dit pourquoi la vente reste ouverte.
     */
    public static function cloturer(int $vente_id): void {
        transaction(function () use ($vente_id) {
            self::verrouiller($vente_id);
            self::recalculer($vente_id);
            $vente = self::trouver($vente_id);
            if ($vente['statut'] === 'cloturee') {
                return;
            }
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée.');
            }
            $reste = self::reste($vente);
            if (!self::remise($vente)) {
                throw new ErreurMetier('La vente ne peut pas être clôturée : la marchandise n\'a pas encore été remise au client.');
            }
            throw new ErreurMetier($reste > 0
                ? 'La vente ne peut pas être clôturée : il reste ' . argent($reste, $vente['devise']) . ' à payer.'
                : 'La vente ne peut pas être clôturée : ' . argent(-$reste, $vente['devise']) . ' sont à rembourser au client.');
        });
    }

    /**
     * Recalcule le statut de paiement et la clôture d'après les montants de la vente. À appeler après chaque écriture
     * (paiement, remboursement, retour contrôlé, changement de statut de livraison).
     *   Paiement — sans remboursement : non_paye (rien d'encaissé), partiel (moins que le dû), paye ;
     *              avec remboursement : rembourse (tout l'encaissé est rendu), sinon rembourse_partiel.
     *   Clôture  — dès que la marchandise est remise (ou entièrement retournée et contrôlée) ET que le reste est nul ;
     *              une vente clôturée qui redevient non soldée (retour contrôlé, somme à rembourser) est rouverte.
     */
    public static function recalculer(int $vente_id): void {
        transaction(function () use ($vente_id) {
            $vente = self::verrouiller($vente_id);
            $encaisse = (float) $vente['montant_encaisse'];
            $rembourse = (float) $vente['montant_rembourse'];
            $net = round($encaisse - $rembourse, 2);
            // Dû « commercial » (même pour une vente annulée : son acompte reste « partiel » tant qu'il n'est pas rendu).
            $du = round((float) $vente['total'] - (float) $vente['total_retours'], 2);
            if ($rembourse > 0.004) {
                $paiement = $net < 0.005 ? 'rembourse' : 'rembourse_partiel';
            } elseif ($net < 0.005) {
                $paiement = 'non_paye';
            } else {
                $paiement = $net < $du - 0.004 ? 'partiel' : 'paye';
            }

            $statut = $vente['statut'];
            if (in_array($statut, ['confirmee', 'cloturee'], true)) {
                $statut = (self::remise($vente) && abs(self::reste($vente)) < 0.005) ? 'cloturee' : 'confirmee';
            }
            if ($paiement === $vente['statut_paiement'] && $statut === $vente['statut']) {
                return;
            }
            bdd()->prepare("UPDATE ventes SET statut_paiement = ?, statut = ?,
                                              cloture_le = CASE WHEN ? = 'cloturee' THEN COALESCE(cloture_le, NOW()) ELSE NULL END
                            WHERE id = ? AND boutique_id = ?")
                 ->execute([$paiement, $statut, $statut, $vente_id, boutique_id()]);
        });
    }

    // ------------------------------------------------------------------ Listes

    /**
     * Ventes de la boutique, les plus récentes d'abord. $filtres : 'statut' (commande), 'paiement' (statut de paiement),
     * 'q' (numéro, client ou téléphone), 'du' et 'au' (AAAA-MM-JJ, date d'enregistrement), 'client_id'.
     */
    public static function lister(array $filtres = [], int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT v.*, u.nom_complet AS vendeur FROM ventes v LEFT JOIN utilisateurs u ON u.id = v.vendeur_id
                              WHERE $condition ORDER BY v.id DESC LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM ventes v WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** Nombre de ventes par statut de commande, pour les onglets de la liste (les autres filtres restent appliqués). */
    public static function comptesParStatut(array $filtres = []): array {
        unset($filtres['statut']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT v.statut, COUNT(*) AS n FROM ventes v WHERE $condition GROUP BY v.statut");
        $st->execute($valeurs);
        return array_map('intval', array_column($st->fetchAll(), 'n', 'statut'));
    }

    private static function condition(array $f): array {
        $parties = ['v.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (isset(STATUTS['commande'][$f['statut'] ?? ''])) {
            $parties[] = 'v.statut = ?';
            $valeurs[] = $f['statut'];
        }
        if (isset(STATUTS['paiement'][$f['paiement'] ?? ''])) {
            $parties[] = 'v.statut_paiement = ?';
            $valeurs[] = $f['paiement'];
        }
        if (!empty($f['client_id'])) {
            $parties[] = 'v.client_id = ?';
            $valeurs[] = (int) $f['client_id'];
        }
        [$recherche, $motifs] = condition_recherche((string) ($f['q'] ?? ''), ['v.numero', 'v.client_nom'], ['v.client_telephone']);
        if ($recherche !== '') {
            $parties[] = $recherche;
            $valeurs = array_merge($valeurs, $motifs);
        }
        if (!empty($f['du'])) {
            $parties[] = 'v.cree_le >= ?';
            $valeurs[] = $f['du'];
        }
        if (!empty($f['au'])) {
            $parties[] = 'v.cree_le < ? + INTERVAL 1 DAY';
            $valeurs[] = $f['au'];
        }
        return [implode(' AND ', $parties), $valeurs];
    }

    // ------------------------------------------------------------------ Calculs communs

    /**
     * Prix de vente d'une variante dans la devise d'une vente : prix du catalogue (devise principale) converti au taux
     * de la vente. Les francs n'ont pas de centimes : arrondi à l'unité, comme le fait l'écran de saisie.
     */
    public static function prixCatalogue(array $variante, string $devise, float $taux): float {
        $prix = convertir($variante['prix_vente'], devise_principale(), $devise, $taux);
        return $devise === 'CDF' ? round($prix) : $prix;
    }

    /** Plafond de remise (montant) de la personne connectée pour un sous-total, ou null si elle n'a pas de plafond. */
    public static function plafondRemise(float $sous_total): ?float {
        if (peut('remises.accorder')) {
            return null;
        }
        return round($sous_total * (float) (boutique()['remise_max_vendeur'] ?? 0) / 100, 2);
    }

    /** Taux retenu pour une opération : celui du jour, sauf pour qui peut modifier les prix (un taux faussé fausse le prix converti). */
    public static function tauxAutorise($saisie): float {
        $taux = montant_saisi($saisie);
        if ($taux !== null && $taux > 0 && peut('prix.modifier')) {
            return (float) $taux;
        }
        return taux_du_jour();
    }

    /** Vrai si la marchandise est chez le client (remise ou livrée), ou entièrement revenue par des retours contrôlés. */
    private static function remise(array $vente): bool {
        if ($vente['sortie_le'] === null) {
            return false;
        }
        if ($vente['statut_livraison'] === 'livree') {
            return true;
        }
        $st = bdd()->prepare('SELECT COALESCE(SUM(quantite_sortie), 0) AS sortie, COALESCE(SUM(quantite_retournee), 0) AS retournee
                              FROM vente_lignes WHERE vente_id = ? AND boutique_id = ?');
        $st->execute([$vente['id'], boutique_id()]);
        $q = $st->fetch();
        return (int) $q['sortie'] > 0 && (int) $q['retournee'] >= (int) $q['sortie'];
    }

    // ------------------------------------------------------------------ Interne

    /** Verrouille la vente jusqu'à la fin de la transaction (deux écritures simultanées passent l'une après l'autre). */
    private static function verrouiller(int $vente_id): array {
        $st = bdd()->prepare('SELECT * FROM ventes WHERE id = ? AND boutique_id = ? FOR UPDATE');
        $st->execute([$vente_id, boutique_id()]);
        $vente = $st->fetch();
        if (!$vente) {
            throw new ErreurMetier('Vente introuvable.');
        }
        return $vente;
    }

    private static function jeton($jeton): ?string {
        return is_string($jeton) && preg_match('/^[a-f0-9]{32}$/', $jeton) ? $jeton : null;
    }

    /** Paiement déjà enregistré avec ce jeton de formulaire (double clic, nouvelle tentative), ou null. */
    private static function paiementDuJeton(string $jeton): ?int {
        $st = bdd()->prepare('SELECT id FROM paiements WHERE jeton = ? AND boutique_id = ?');
        $st->execute([$jeton, boutique_id()]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Contrôle le moyen, la devise et le montant d'un paiement : renvoie [montant, taux, montant dans la devise de la vente]. */
    private static function montantPaiement(array $vente, float $montant, string $devise, string $moyen, array $options): array {
        if (!isset(MOYENS_PAIEMENT[$moyen])) {
            throw new ErreurMetier('Choisissez le moyen de paiement.');
        }
        if (!devise_valide($devise)) {
            throw new ErreurMetier('Choisissez la devise du paiement.');
        }
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant doit être supérieur à zéro.');
        }
        $taux = (float) ($options['taux'] ?? 0);
        if ($taux <= 0) {
            $taux = $devise === $vente['devise'] ? (float) $vente['taux'] : taux_du_jour();
        }
        $montant_vente = convertir($montant, $devise, $vente['devise'], $taux);
        if ($montant_vente <= 0) {
            throw new ErreurMetier('Ce montant est trop faible pour être compté dans la devise de la vente.');
        }
        return [$montant, $taux, $montant_vente];
    }

    /**
     * Paiement dans l'autre devise que la vente : la somme due ne tombe pas toujours juste (50 000 FC = 17,857 $, on
     * encaisse 17,86 $). Un dépassement inférieur à la plus petite unité de la devise du paiement (1 centime, 1 franc)
     * n'est qu'un arrondi de conversion : le paiement est compté pour la somme due, ni plus ni moins.
     */
    private static function arrondiDeChange(float $montant_vente, float $limite, string $devise, string $devise_vente, float $taux): float {
        if ($devise === $devise_vente || $montant_vente <= $limite) {
            return $montant_vente;
        }
        $unite = convertir($devise === 'CDF' ? 1 : 0.01, $devise, $devise_vente, $taux);
        return $montant_vente - $limite <= $unite + 0.005 ? $limite : $montant_vente;
    }

    /** Jour le plus ancien (AAAA-MM-JJ) auquel la personne connectée peut dater un paiement ou un remboursement ; null : pas de limite. */
    public static function dateLaPlusAncienne(): ?string {
        return peut('caisse.gerer') ? null : date('Y-m-d', strtotime('-' . self::ANTIDATAGE_JOURS . ' days'));
    }

    /**
     * Date d'une écriture d'argent : maintenant par défaut ; ni invalide, ni au-delà de demain, ni — sans la permission
     * caisse.gerer — antérieure de plus de ANTIDATAGE_JOURS jours.
     */
    private static function dateOperation($saisie): string {
        if ($saisie === null || $saisie === '') {
            return date('Y-m-d H:i:s');
        }
        $texte = str_replace('T', ' ', trim((string) $saisie));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte)) {
            $texte .= ' ' . date('H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $texte)) {
            $texte .= ':00';
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $texte);
        if (!$d || $d->format('Y-m-d H:i:s') !== $texte) {
            throw new ErreurMetier('La date du paiement n\'est pas valide.');
        }
        if ($d->format('Y-m-d') > date('Y-m-d', strtotime('+1 day'))) {
            throw new ErreurMetier('La date du paiement ne peut pas être dans le futur.');
        }
        // Antidater un encaissement le fait entrer dans une journée déjà comptée : au-delà de quelques jours, c'est un
        // geste de qui gère la caisse (caisse.gerer), pas de la personne qui encaisse au comptoir.
        if (!peut('caisse.gerer') && $d->format('Y-m-d') < self::dateLaPlusAncienne()) {
            throw new ErreurMetier('La date du paiement ne peut pas remonter à plus de ' . self::ANTIDATAGE_JOURS . ' jours (au plus tôt le '
                . date_courte(self::dateLaPlusAncienne()) . ') : pour une date plus ancienne, demandez à un gérant de l\'enregistrer.');
        }
        return $texte;
    }

    /**
     * Contrôle l'en-tête et les lignes saisies et calcule les montants. Renvoie canal, mode_remise, devise, taux, lignes
     * (variante_id, designation, quantite, prix_unitaire, prix_catalogue), sous_total, remise, frais_livraison, total, notes.
     */
    private static function composer(array $d, array $saisies): array {
        $canal = isset(self::CANAUX[$d['canal'] ?? '']) ? (string) $d['canal'] : 'boutique';
        $mode = ($d['mode_remise'] ?? '') === 'livraison' ? 'livraison' : 'boutique';
        $devise = devise_valide($d['devise'] ?? null) ? (string) $d['devise'] : devise_principale();
        $taux = self::tauxAutorise($d['taux'] ?? null);
        $prix_libre = peut('prix.modifier');

        $lignes = [];
        $sous_total = 0.0;
        foreach (array_values($saisies) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $variante_id = (int) ($s['variante_id'] ?? 0);
            if ($variante_id <= 0) {
                // Ligne restée vide : ignorée. Un texte tapé sans choisir l'article dans la liste est signalé.
                $libelle = texte_saisi($s['libelle'] ?? '', 80);
                if ($libelle !== '') {
                    throw new ErreurMetier("« $libelle » : choisissez l'article dans la liste proposée.");
                }
                continue;
            }
            $v = Stock::variante($variante_id);
            if (!$v) {
                throw new ErreurMetier('Un article de la vente est introuvable dans cette boutique.');
            }
            $nom = designation_variante($v);
            if ($v['archive'] || $v['article_archive']) {
                throw new ErreurMetier("« $nom » est archivé : il ne peut plus être vendu.");
            }
            $quantite = entier_saisi($s['quantite'] ?? '', 1, 100000);
            if ($quantite === null) {
                throw new ErreurMetier("« $nom » : la quantité doit être un nombre entier d'au moins 1.");
            }
            $catalogue = self::prixCatalogue($v, $devise, $taux);
            $prix = $catalogue;
            // Le prix affiché par le navigateur n'est qu'une indication : seul qui peut modifier les prix le fait retenir.
            if ($prix_libre && trim((string) ($s['prix'] ?? '')) !== '') {
                $saisi = montant_saisi($s['prix']);
                if ($saisi === null) {
                    throw new ErreurMetier("« $nom » : le prix unitaire n'est pas valide.");
                }
                $prix = $saisi;
            }
            $lignes[] = ['variante_id' => $variante_id, 'designation' => mb_substr($nom, 0, 220), 'quantite' => $quantite,
                         'prix_unitaire' => $prix, 'prix_catalogue' => $catalogue];
            $sous_total += $quantite * $prix;
        }
        if (!$lignes) {
            throw new ErreurMetier('Ajoutez au moins un article à la vente.');
        }
        if (count($lignes) > self::LIGNES_MAX) {
            throw new ErreurMetier('Une vente ne peut pas dépasser ' . self::LIGNES_MAX . ' lignes.');
        }
        $sous_total = round($sous_total, 2);

        $remise = trim((string) ($d['remise'] ?? '')) === '' ? 0.0 : montant_saisi($d['remise']);
        if ($remise === null) {
            throw new ErreurMetier('Le montant de la remise n\'est pas valide.');
        }
        if ($remise > $sous_total + 0.004) {
            throw new ErreurMetier('La remise ne peut pas dépasser le sous-total (' . argent($sous_total, $devise) . ').');
        }
        $plafond = self::plafondRemise($sous_total);
        if ($plafond !== null && $remise > $plafond + 0.004) {
            $pourcentage = (float) (boutique()['remise_max_vendeur'] ?? 0);
            throw new ErreurMetier($pourcentage > 0
                ? 'Remise trop élevée : vous pouvez accorder au plus ' . nombre($pourcentage, fmod($pourcentage, 1.0) ? 2 : 0) . ' % du sous-total, soit '
                  . argent($plafond, $devise) . '. Au-delà, demandez à un gérant.'
                : 'Vous n\'êtes pas autorisé à accorder une remise : demandez à un gérant.');
        }

        $frais = 0.0;
        if ($mode === 'livraison' && trim((string) ($d['frais_livraison'] ?? '')) !== '') {
            $frais = montant_saisi($d['frais_livraison']);
            if ($frais === null) {
                throw new ErreurMetier('Le montant des frais de livraison n\'est pas valide.');
            }
        }
        return ['canal' => $canal, 'mode_remise' => $mode, 'devise' => $devise, 'taux' => $taux, 'lignes' => $lignes,
                'sous_total' => $sous_total, 'remise' => $remise, 'frais_livraison' => $frais,
                'total' => round($sous_total - $remise + $frais, 2), 'notes' => texte_saisi($d['notes'] ?? '', 500)];
    }

    /**
     * Client de la vente : [client_id|null, nom, téléphone] (nom et téléphone sont copiés sur la vente).
     * Client existant choisi dans la recherche, ou nom + téléphone saisis (le client est alors créé, ou retrouvé par son
     * numéro). Facultatif au comptoir ; nom et téléphone obligatoires pour une livraison.
     */
    private static function client(array $d, string $mode): array {
        $client_id = (int) ($d['client_id'] ?? 0);
        $nom = texte_saisi($d['client_nom'] ?? '', 120);
        $saisie = trim((string) ($d['client_telephone'] ?? ''));
        $telephone = '';
        if ($saisie !== '') {
            $telephone = normaliser_telephone($saisie);
            if ($telephone === null) {
                throw new ErreurMetier('Le numéro de téléphone du client n\'est pas valide (exemple : 097 65 26 633).');
            }
        }
        if ($client_id > 0) {
            $client = Client::trouver($client_id);
            if (!$client) {
                throw new ErreurMetier('Client introuvable : choisissez-le de nouveau dans la recherche.');
            }
            $telephone = $telephone !== '' ? $telephone : (string) ($client['telephone'] ?? '');
            if ($mode === 'livraison' && $telephone === '') {
                throw new ErreurMetier('Pour une livraison, le numéro de téléphone du client est obligatoire.');
            }
            return [$client_id, (string) $client['nom'], $telephone];
        }
        if ($mode === 'livraison' && ($nom === '' || $telephone === '')) {
            throw new ErreurMetier('Pour une livraison, le nom et le numéro de téléphone du client sont obligatoires.');
        }
        if ($nom === '') {
            if ($telephone !== '') {
                throw new ErreurMetier('Indiquez le nom du client, ou videz son numéro de téléphone.');
            }
            return [null, '', ''];
        }
        // Même numéro qu'un client déjà enregistré : c'est lui, on ne crée pas de doublon.
        if ($telephone !== '') {
            foreach (Client::rechercher($telephone, 5) as $existant) {
                if ((string) ($existant['telephone'] ?? '') === $telephone) {
                    return [(int) $existant['id'], (string) $existant['nom'], $telephone];
                }
            }
        }
        $donnees = ['nom' => $nom, 'telephone' => $telephone];
        if ($mode === 'livraison') {
            foreach (['adresse' => 255, 'commune' => 80, 'quartier' => 80, 'repere' => 255] as $champ => $longueur) {
                $donnees[$champ] = texte_saisi($d[$champ] ?? '', $longueur);
            }
        }
        return [Client::enregistrer($donnees), $nom, $telephone];
    }

    /** Coordonnées de livraison exigées avec la vente (cahier des charges § 6.1) : adresse, commune et quartier. */
    private static function coordonnees(array $d, string $client_nom, string $client_telephone, float $frais): array {
        $adresse = texte_saisi($d['adresse'] ?? '', 255);
        $commune = texte_saisi($d['commune'] ?? '', 80);
        $quartier = texte_saisi($d['quartier'] ?? '', 80);
        if ($adresse === '' || $commune === '' || $quartier === '') {
            throw new ErreurMetier('Pour une livraison, indiquez l\'adresse, la commune et le quartier du client.');
        }
        $date_prevue = null;
        if (trim((string) ($d['date_prevue'] ?? '')) !== '') {
            $date_prevue = date_heure_saisie($d['date_prevue']) ?? (date_saisie($d['date_prevue']) ? $d['date_prevue'] . ' 00:00:00' : null);
            if ($date_prevue === null) {
                throw new ErreurMetier('La date de livraison prévue n\'est pas valide.');
            }
        }
        return ['client_nom' => $client_nom, 'telephone' => $client_telephone, 'adresse' => $adresse, 'commune' => $commune,
                'quartier' => $quartier, 'repere' => texte_saisi($d['repere'] ?? '', 255), 'gps_lat' => null, 'gps_lng' => null,
                'frais' => $frais, 'date_prevue' => $date_prevue];
    }

    private static function ecrireLignes(int $vente_id, array $lignes): void {
        $st = bdd()->prepare('INSERT INTO vente_lignes (boutique_id, vente_id, variante_id, designation, quantite, prix_unitaire) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($lignes as $l) {
            $st->execute([boutique_id(), $vente_id, $l['variante_id'], $l['designation'], $l['quantite'], $l['prix_unitaire']]);
        }
    }

    /** Toute remise et tout prix différent du catalogue laissent une trace dans le journal. */
    private static function journaliserSaisie(int $vente_id, string $numero, array $c): void {
        if ($c['remise'] > 0) {
            Journal::noter('vente.remise', 'vente', $vente_id, ['numero' => $numero, 'remise' => $c['remise'], 'sous_total' => $c['sous_total'],
                'devise' => $c['devise'], 'pourcentage' => $c['sous_total'] > 0 ? round($c['remise'] * 100 / $c['sous_total'], 2) : 0]);
        }
        $ecarts = [];
        foreach ($c['lignes'] as $l) {
            if (abs($l['prix_unitaire'] - $l['prix_catalogue']) > 0.004) {
                $ecarts[] = ['article' => $l['designation'], 'catalogue' => $l['prix_catalogue'], 'vendu' => $l['prix_unitaire']];
            }
        }
        if ($ecarts) {
            Journal::noter('vente.prix', 'vente', $vente_id, ['numero' => $numero, 'devise' => $c['devise'], 'lignes' => $ecarts]);
        }
    }
}

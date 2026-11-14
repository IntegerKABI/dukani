<?php
// Outils communs aux fichiers de démonstration (scripts/demo/<nn>_<module>.php). Ce fichier ne renvoie pas de fonction :
// scripts/donnees_demo.php le charge en premier (ordre des noms) puis passe aux suivants.
//
// Principe : toutes les écritures passent par les méthodes publiques des modèles, avec la session du compte qui ferait
// le geste dans la vraie vie (demo_comme). Les modèles datent leurs lignes « maintenant » ; pour étaler l'activité sur
// six semaines, demo_le() rejoue chaque geste puis ANTIDATE les seules colonnes de date que le modèle ne laisse pas
// choisir (cree_le, confirme_le, sortie_le…). Jamais un montant, une quantité ni un statut : ceux-là sortent des modèles.
// Les dates des mouvements de caisse (date_operation) ne sont JAMAIS retouchées : elles sont passées aux modèles
// (date_paiement, date, date_reversement…), pour que paiement et mouvement de caisse portent la même date.

if (!function_exists('demo_comme')) {
    /** Instant réel du début du chargement : tout horodatage postérieur a été écrit par la démonstration, « maintenant ». */
    $GLOBALS['demo_debut'] = date('Y-m-d H:i:s', time() - 2);
    /** Moment le plus tardif donné à un geste de la démonstration (« à l'instant ») : toujours AVANT demo_debut, voir demo_antidater(). */
    $GLOBALS['demo_plafond'] = date('Y-m-d H:i:s', time() - 3);

    /** Ouvre la session d'un compte de démonstration : 'admin', 'gerant', 'vendeur', 'magasinier' ou 'livreur'. */
    function demo_comme(array $ctx, string $role): int {
        [$nom, $telephone, $roles] = COMPTES_DEMO[$role];
        $GLOBALS['demo_ctx'] = $ctx;
        $_SESSION['utilisateur'] = ['id' => $ctx['utilisateurs'][$role], 'nom' => $nom, 'telephone' => $telephone, 'roles' => $roles,
                                    'boutique_id' => $ctx['boutique_id'], 'plateforme' => false];
        return (int) $ctx['utilisateurs'][$role];
    }

    /**
     * Écriture d'argent d'une vente (paiement, remboursement) datée dans le passé. Sans la permission caisse.gerer, un
     * paiement ne peut pas être antidaté de plus de Vente::ANTIDATAGE_JOURS jours : pour étaler l'activité sur six
     * semaines, la démonstration fait alors saisir l'encaissement par le gérant (qui gère la caisse), comme il le ferait
     * dans la vraie vie pour un paiement oublié, puis rend la session à la personne qui faisait le geste.
     */
    function demo_argent_date(string $moment, callable $f) {
        $session = $_SESSION['utilisateur'];
        $limite = Vente::dateLaPlusAncienne();
        if ($limite !== null && substr($moment, 0, 10) < $limite) {
            demo_comme($GLOBALS['demo_ctx'], 'gerant');
        }
        try {
            return $f();
        } finally {
            $_SESSION['utilisateur'] = $session;
        }
    }

    /** Date « AAAA-MM-JJ » d'il y a $jours jours (0 = aujourd'hui). */
    function demo_jour(int $jours): string {
        return date('Y-m-d', strtotime("-$jours days"));
    }

    /** Date et heure d'il y a $jours jours ; aujourd'hui, jamais plus tard que le lancement de la démonstration. */
    function demo_moment(int $jours, string $heure = '10:00'): string {
        return min(demo_jour($jours) . ' ' . $heure . ':00', $GLOBALS['demo_plafond']);
    }

    /** Jeton d'opération neuf, comme celui d'un formulaire. */
    function demo_jeton(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Antidate au moment donné tout ce que les modèles viennent d'horodater « maintenant » dans la boutique de
     * démonstration. SEULE écriture directe de la démonstration : uniquement des colonnes de date, jamais
     * caisse_mouvements.date_operation (donnée aux modèles), jamais un montant, une quantité ni un statut.
     * date_paiement n'est antidatée que pour les encaissements reçus par un livreur : Livraison::encaisser() ne
     * permet pas de la choisir, et ces paiements n'ont aucun mouvement de caisse à garder en phase.
     */
    function demo_antidater(string $moment): void {
        // Toujours avant demo_debut : une ligne déjà datée ne sera pas reprise par l'antidatage d'un geste suivant.
        $moment = min($moment, $GLOBALS['demo_plafond']);
        $b = boutique_id();
        $colonnes = [
            'journal' => ['cree_le'], 'articles' => ['cree_le'], 'variantes' => ['cree_le'], 'fournisseurs' => ['cree_le'],
            'clients' => ['cree_le'], 'agents' => ['cree_le'], 'appros' => ['cree_le'], 'appro_frais' => ['cree_le'],
            'receptions' => ['cree_le'], 'stock_mouvements' => ['cree_le'], 'inventaires' => ['cree_le', 'valide_le'],
            'ventes' => ['cree_le', 'confirme_le', 'sortie_le', 'annule_le', 'cloture_le'], 'paiements' => ['cree_le'],
            'retours' => ['cree_le', 'controle_le'], 'livraisons' => ['cree_le', 'date_remise'], 'reversements' => ['cree_le'],
            'depenses' => ['cree_le'], 'remunerations' => ['cree_le'], 'agent_avances' => ['cree_le'],
            'caisse_mouvements' => ['cree_le'], 'caisse_clotures' => ['cree_le'], 'caisses' => ['cree_le'],
            'jetons_operation' => ['cree_le'],
        ];
        foreach ($colonnes as $table => $liste) {
            foreach ($liste as $colonne) {
                bdd()->prepare("UPDATE $table SET $colonne = ? WHERE boutique_id = ? AND $colonne >= ?")
                     ->execute([$moment, $b, $GLOBALS['demo_debut']]);
            }
        }
        bdd()->prepare("UPDATE paiements SET date_paiement = ? WHERE boutique_id = ? AND recu_par = 'livreur' AND date_paiement >= ?")
             ->execute([$moment, $b, $GLOBALS['demo_debut']]);
        bdd()->prepare('UPDATE livraison_evenements e JOIN livraisons l ON l.id = e.livraison_id SET e.cree_le = ?
                        WHERE l.boutique_id = ? AND e.cree_le >= ?')->execute([$moment, $b, $GLOBALS['demo_debut']]);
    }

    /**
     * Joue un geste comme s'il avait eu lieu il y a $jours jours à $heure : $f reçoit la date (AAAA-MM-JJ) et le moment
     * (AAAA-MM-JJ HH:MM:SS) à passer aux modèles qui les acceptent ; le reste est antidaté ensuite.
     */
    function demo_le(int $jours, string $heure, callable $f) {
        $moment = demo_moment($jours, $heure);
        $resultat = $f(substr($moment, 0, 10), $moment);
        demo_antidater($moment);
        return $resultat;
    }

    function demo_valeur(string $sql, array $valeurs) {
        $st = bdd()->prepare($sql);
        $st->execute($valeurs);
        $valeur = $st->fetchColumn();
        if ($valeur === false) {
            throw new LogicException('Démonstration : référence introuvable (' . implode(', ', $valeurs) . ').');
        }
        return $valeur;
    }

    /** Identifiant d'une variante par référence d'article, taille et couleur : demo_variante('CHM-001', 'M'). */
    function demo_variante(string $reference, string $taille = '', string $couleur = ''): int {
        return (int) demo_valeur('SELECT v.id FROM variantes v JOIN articles a ON a.id = v.article_id
                                  WHERE v.boutique_id = ? AND a.reference = ? AND v.taille = ? AND v.couleur = ?',
                                 [boutique_id(), $reference, $taille, $couleur]);
    }

    /** Lignes de vente ou d'achat à partir de « REF|taille|couleur » : [['CHM-001|M', 2], …]. */
    function demo_lignes(array $articles, bool $achat = false): array {
        $lignes = [];
        foreach ($articles as $a) {
            [$reference, $taille, $couleur] = array_pad(explode('|', $a[0]), 3, '');
            $ligne = ['variante_id' => demo_variante($reference, $taille, $couleur), 'quantite' => $a[1]];
            if ($achat) {
                $ligne['prix_unitaire'] = $a[2];
            }
            $lignes[] = $ligne;
        }
        return $lignes;
    }

    function demo_caisse(string $nom): int {
        return (int) demo_valeur('SELECT id FROM caisses WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]);
    }

    function demo_client(string $nom): array {
        $client = Client::trouver((int) demo_valeur('SELECT id FROM clients WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]));
        return $client;
    }

    function demo_fournisseur(string $nom): int {
        return (int) demo_valeur('SELECT id FROM fournisseurs WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]);
    }

    function demo_agent(string $nom): int {
        return (int) demo_valeur('SELECT id FROM agents WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]);
    }

    function demo_categorie_depense(string $nom): int {
        return (int) demo_valeur('SELECT id FROM depense_categories WHERE boutique_id = ? AND nom = ?', [boutique_id(), $nom]);
    }

    /** Caisse qui reçoit un paiement selon son moyen et sa devise (espèces → caisse, mobile money → compte mobile money). */
    function demo_caisse_paiement(string $moyen, string $devise): int {
        return demo_caisse(($moyen === 'mobile_money' ? 'Mobile money ' : 'Caisse ') . $devise);
    }

    /**
     * Vente au comptoir ou commande, étape par étape (enregistrer, confirmer, remettre, encaisser) : la même suite que
     * Vente::comptoir(), mais avec la date du paiement choisie. $v : jours, heure, client (nom ou ''), devise, articles,
     * canal, remise, taux, paiement => [montant|null, moyen] (null = tout le total), remettre (bool, défaut vrai).
     * Renvoie l'identifiant de la vente.
     */
    function demo_vente(array $v): int {
        return demo_le($v['jours'], $v['heure'], function (string $jour, string $moment) use ($v) {
            $entete = ['canal' => $v['canal'] ?? 'boutique', 'mode_remise' => 'boutique', 'devise' => $v['devise'] ?? 'USD',
                       'remise' => $v['remise'] ?? '', 'taux' => $v['taux'] ?? '', 'notes' => $v['notes'] ?? ''];
            if (($v['client'] ?? '') !== '') {
                $entete['client_id'] = demo_client($v['client'])['id'];
            }
            $vente_id = Vente::creer($entete, demo_lignes($v['articles']));
            if ($v['confirmer'] ?? true) {
                Vente::confirmer($vente_id);
            }
            if (($v['remettre'] ?? true) && ($v['confirmer'] ?? true)) {
                Vente::remettre($vente_id);
            }
            if (array_key_exists('paiement', $v)) {
                [$montant, $moyen] = $v['paiement'];
                $vente = Vente::trouver($vente_id);
                demo_argent_date($moment, fn() => Vente::encaisser($vente_id, $montant ?? (float) $vente['total'], $vente['devise'], $moyen, [
                    'caisse_id' => demo_caisse_paiement($moyen, $vente['devise']), 'date_paiement' => $moment, 'jeton' => demo_jeton(),
                    'reference' => $moyen === 'mobile_money' ? 'MM' . random_int(100000, 999999) : '',
                ]));
            }
            return $vente_id;
        });
    }
}

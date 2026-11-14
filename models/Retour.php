<?php
/**
 * Retours de marchandises vendues, en deux temps :
 *   1. déclaration (le client rapporte un article, une livraison échoue) : rien ne bouge encore dans le stock ;
 *   2. contrôle par une personne autorisée : pour chaque ligne, ce qui revient en bon état est réintégré au stock
 *      (Stock::retourner, au coût figé à la sortie), ce qui est endommagé ne l'est pas.
 * Le contrôle diminue la vente nette (ventes.total_retours) : si le client a payé plus que le nouveau dû, la
 * différence devient une somme à rembourser.
 * Frais de livraison : un retour ne les reprend pas (la course a eu lieu)… sauf quand la livraison n'a jamais abouti
 * (échec, retour en boutique) et que TOUT ce qui était sorti est revenu et contrôlé : ils ne sont alors pas dus et
 * s'ajoutent à total_retours, sans quoi la vente resterait ouverte à jamais pour le seul prix d'une course manquée.
 */
class Retour {
    // ------------------------------------------------------------------ Écritures

    /**
     * Déclare un retour sur une vente dont la marchandise est sortie. $quantites : [vente_ligne_id => quantité].
     * Chaque quantité est bornée par ce qui est sorti, moins ce qui est déjà retourné ou déjà déclaré en attente de contrôle.
     * $livraison_id : retour né d'une livraison échouée ou refusée. Renvoie l'identifiant du retour (statut « declare »).
     */
    public static function declarer(int $vente_id, array $quantites, string $motif, ?int $livraison_id = null): int {
        return transaction(function () use ($vente_id, $quantites, $motif, $livraison_id) {
            // Verrou sur la vente : deux déclarations simultanées ne peuvent pas retourner deux fois le même article.
            $st = bdd()->prepare('SELECT * FROM ventes WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$vente_id, boutique_id()]);
            $vente = $st->fetch();
            if (!$vente) {
                throw new ErreurMetier('Vente introuvable.');
            }
            if ($vente['statut'] === 'annulee') {
                throw new ErreurMetier('Cette vente est annulée : il n\'y a rien à retourner.');
            }
            if ($vente['sortie_le'] === null) {
                throw new ErreurMetier('La marchandise n\'est pas encore sortie du stock : annulez la vente au lieu d\'enregistrer un retour.');
            }
            $retournables = self::retournables($vente_id);
            $lignes = [];
            foreach ($quantites as $ligne_id => $quantite) {
                if ($quantite === '' || $quantite === null || (string) $quantite === '0') {
                    continue;
                }
                $quantite = entier_saisi($quantite, 1, 100000);
                $ligne = $retournables[(int) $ligne_id] ?? null;
                if (!$ligne) {
                    throw new ErreurMetier('Une ligne du retour n\'appartient pas à cette vente.');
                }
                if ($quantite === null) {
                    throw new ErreurMetier("« {$ligne['designation']} » : la quantité retournée doit être un nombre entier.");
                }
                if ($quantite > (int) $ligne['retournable']) {
                    throw new ErreurMetier("« {$ligne['designation']} » : au plus {$ligne['retournable']} unité(s) peuvent encore être retournées"
                        . ((int) $ligne['en_attente'] > 0 ? " ({$ligne['en_attente']} déjà déclarée(s), à contrôler)" : '') . '.');
                }
                $lignes[(int) $ligne_id] = $quantite;
            }
            if (!$lignes) {
                throw new ErreurMetier('Indiquez au moins une quantité retournée.');
            }
            bdd()->prepare("INSERT INTO retours (boutique_id, vente_id, livraison_id, motif, statut, declare_par) VALUES (?, ?, ?, ?, 'declare', ?)")
                 ->execute([boutique_id(), $vente_id, $livraison_id, texte_saisi($motif, 255), utilisateur_id()]);
            $retour_id = (int) bdd()->lastInsertId();
            $st = bdd()->prepare('INSERT INTO retour_lignes (retour_id, vente_ligne_id, quantite_declaree) VALUES (?, ?, ?)');
            foreach ($lignes as $ligne_id => $quantite) {
                $st->execute([$retour_id, $ligne_id, $quantite]);
            }
            return $retour_id;
        });
    }

    /**
     * Contrôle un retour déclaré. $controle : [retour_ligne_id => ['reintegree' => n, 'endommagee' => m]] avec, pour
     * chaque ligne, réintégrée + endommagée = déclarée. Seule la quantité réintégrée revient au stock (une fois : clé
     * « retour-ligne:<id> ») ; les unités endommagées ont déjà quitté le stock physique à la sortie et n'y reviennent pas.
     * Met à jour quantite_retournee et total_retours (frais de livraison compris si la livraison n'a jamais abouti et
     * que tout est revenu), puis les statuts de la vente.
     */
    public static function controler(int $retour_id, array $controle): void {
        transaction(function () use ($retour_id, $controle) {
            $st = bdd()->prepare('SELECT * FROM retours WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$retour_id, boutique_id()]);
            $retour = $st->fetch();
            if (!$retour) {
                throw new ErreurMetier('Retour introuvable.');
            }
            if ($retour['statut'] !== 'declare') {
                throw new ErreurMetier('Ce retour a déjà été contrôlé.');
            }
            $st = bdd()->prepare('SELECT * FROM ventes WHERE id = ? AND boutique_id = ? FOR UPDATE');
            $st->execute([$retour['vente_id'], boutique_id()]);
            $vente = $st->fetch();

            $maj_retour = bdd()->prepare('UPDATE retour_lignes SET quantite_reintegree = ?, quantite_endommagee = ? WHERE id = ?');
            $maj_vente = bdd()->prepare('UPDATE vente_lignes SET quantite_retournee = quantite_retournee + ? WHERE id = ? AND boutique_id = ?');
            $valeur = 0.0;
            $reintegrees = 0;
            $endommagees = 0;
            foreach (self::lignes($retour_id) as $l) {
                $saisie = $controle[$l['id']] ?? [];
                $bon = entier_saisi($saisie['reintegree'] ?? '', 0, 100000);
                $abime = entier_saisi($saisie['endommagee'] ?? '', 0, 100000);
                if ($bon === null || $abime === null) {
                    throw new ErreurMetier("« {$l['designation']} » : indiquez la quantité en bon état et la quantité endommagée.");
                }
                $declaree = (int) $l['quantite_declaree'];
                if ($bon + $abime !== $declaree) {
                    throw new ErreurMetier("« {$l['designation']} » : $declaree unité(s) déclarée(s), mais " . ($bon + $abime)
                        . ' contrôlée(s). Bon état + endommagé doit faire ' . $declaree . '.');
                }
                if ($declaree > (int) $l['quantite_sortie'] - (int) $l['quantite_retournee']) {
                    throw new ErreurMetier("« {$l['designation']} » : la quantité déclarée dépasse ce qui peut encore être retourné.");
                }
                if ($bon > 0) {
                    Stock::retourner((int) $l['variante_id'], $bon, (float) $l['cout_unitaire'], [
                        'cle' => "retour-ligne:{$l['id']}", 'origine' => 'retour', 'origine_id' => $retour_id,
                        'motif' => 'Retour sur la vente ' . $vente['numero'],
                    ]);
                }
                $maj_retour->execute([$bon, $abime, $l['id']]);
                $maj_vente->execute([$declaree, $l['vente_ligne_id'], boutique_id()]);
                $valeur += $declaree * (float) $l['prix_unitaire'];
                $reintegrees += $bon;
                $endommagees += $abime;
            }

            // Valeur retirée de la vente : quantité × prix unitaire, la remise de la vente répartie au prorata.
            // Les frais de livraison ne sont pas repris par un retour (sauf livraison jamais aboutie, plus bas).
            $sous_total = (float) $vente['sous_total'];
            $marchandises = Vente::marchandises($vente);
            $deja_retourne = Vente::retoursMarchandises($vente);
            $valeur = $sous_total > 0 ? round($valeur * $marchandises / $sous_total, 2) : 0.0;
            $total_retours = round($deja_retourne + $valeur, 2);
            $st = bdd()->prepare('SELECT COALESCE(SUM(quantite_sortie - quantite_retournee), 0) FROM vente_lignes WHERE vente_id = ? AND boutique_id = ?');
            $st->execute([$vente['id'], boutique_id()]);
            $tout_revenu = (int) $st->fetchColumn() === 0;
            if ($tout_revenu || $total_retours > $marchandises) {
                // Tout est revenu (ou l'arrondi déborde) : la valeur retournée est exactement celle des marchandises vendues.
                $total_retours = $marchandises;
            }
            $valeur = round($total_retours - $deja_retourne, 2);
            // Livraison jamais aboutie (échec ou retour en boutique) et tout est revenu : la course n'a rien livré, ses
            // frais ne sont pas dus. Livrée puis tout retourné : la course a eu lieu, les frais restent dus.
            // Le montant est posé en valeur absolue (marchandises + frais) : rejoué, il ne s'ajouterait pas deux fois.
            $frais_annules = 0.0;
            if ($tout_revenu && in_array($vente['statut_livraison'], ['echec', 'retour'], true) && (float) $vente['frais_livraison'] > 0) {
                $frais_annules = round((float) $vente['frais_livraison'], 2);
                $total_retours = round($marchandises + $frais_annules, 2);
            }
            bdd()->prepare('UPDATE ventes SET total_retours = ? WHERE id = ? AND boutique_id = ?')->execute([$total_retours, $vente['id'], boutique_id()]);
            bdd()->prepare("UPDATE retours SET statut = 'controle', controle_par = ?, controle_le = NOW() WHERE id = ? AND boutique_id = ?")
                 ->execute([utilisateur_id(), $retour_id, boutique_id()]);
            Vente::recalculer((int) $vente['id']);
            Journal::noter('retour.controler', 'retour', $retour_id, ['vente' => $vente['numero'], 'reintegrees' => $reintegrees,
                'endommagees' => $endommagees, 'valeur' => $valeur, 'devise' => $vente['devise']]);
            if ($frais_annules > 0 && Vente::fraisLivraisonAnnules($vente) < 0.005) {
                Journal::noter('vente.frais_livraison_annules', 'vente', (int) $vente['id'], ['numero' => $vente['numero'], 'frais_livraison' => $frais_annules,
                    'devise' => $vente['devise'], 'statut_livraison' => $vente['statut_livraison'], 'retour_id' => $retour_id]);
            }
        });
    }

    // ------------------------------------------------------------------ Lectures

    /** Retour de la boutique en cours, avec le numéro et la devise de sa vente et le nom de ceux qui l'ont déclaré et contrôlé. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT r.*, v.numero, v.devise, v.client_nom, v.client_telephone, d.nom_complet AS declarant, c.nom_complet AS controleur
                              FROM retours r JOIN ventes v ON v.id = r.vente_id
                              LEFT JOIN utilisateurs d ON d.id = r.declare_par LEFT JOIN utilisateurs c ON c.id = r.controle_par
                              WHERE r.id = ? AND r.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Lignes d'un retour avec la ligne de vente d'origine (désignation, prix, coût figé, quantités sorties et déjà retournées). */
    public static function lignes(int $retour_id): array {
        $st = bdd()->prepare('SELECT rl.*, l.variante_id, l.designation, l.prix_unitaire, l.cout_unitaire, l.quantite_sortie, l.quantite_retournee
                              FROM retour_lignes rl JOIN retours r ON r.id = rl.retour_id JOIN vente_lignes l ON l.id = rl.vente_ligne_id
                              WHERE rl.retour_id = ? AND r.boutique_id = ? ORDER BY rl.id');
        $st->execute([$retour_id, boutique_id()]);
        return $st->fetchAll();
    }

    /**
     * Lignes d'une vente avec ce qui peut encore être retourné : [vente_ligne_id => ligne + en_attente, retournable].
     * retournable = sortie − déjà retournée (contrôlée) − déclarée en attente de contrôle.
     */
    public static function retournables(int $vente_id): array {
        $st = bdd()->prepare("SELECT l.*, COALESCE((SELECT SUM(rl.quantite_declaree) FROM retour_lignes rl JOIN retours r ON r.id = rl.retour_id
                                                    WHERE rl.vente_ligne_id = l.id AND r.statut = 'declare'), 0) AS en_attente
                              FROM vente_lignes l WHERE l.vente_id = ? AND l.boutique_id = ? ORDER BY l.id");
        $st->execute([$vente_id, boutique_id()]);
        $lignes = [];
        foreach ($st->fetchAll() as $l) {
            $l['en_attente'] = (int) $l['en_attente'];
            $l['retournable'] = max(0, (int) $l['quantite_sortie'] - (int) $l['quantite_retournee'] - $l['en_attente']);
            $lignes[(int) $l['id']] = $l;
        }
        return $lignes;
    }

    /** Retours d'une vente (fiche de la vente), du plus ancien au plus récent, avec le nombre d'unités de chacun. */
    public static function deVente(int $vente_id): array {
        return self::lister(['vente_id' => $vente_id], 200, 0, 'r.id');
    }

    /** Retours de la boutique. $filtres : 'statut' (declare, controle), 'vente_id', 'q' (numéro de vente ou client). */
    public static function lister(array $filtres = [], int $limite = 25, int $decalage = 0, string $ordre = "r.statut = 'declare' DESC, r.id DESC"): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT r.*, v.numero, v.devise, v.client_nom, v.client_telephone, d.nom_complet AS declarant, c.nom_complet AS controleur,
                                     (SELECT COALESCE(SUM(rl.quantite_declaree), 0) FROM retour_lignes rl WHERE rl.retour_id = r.id) AS unites,
                                     (SELECT COALESCE(SUM(rl.quantite_reintegree), 0) FROM retour_lignes rl WHERE rl.retour_id = r.id) AS reintegrees,
                                     (SELECT COALESCE(SUM(rl.quantite_endommagee), 0) FROM retour_lignes rl WHERE rl.retour_id = r.id) AS endommagees
                              FROM retours r JOIN ventes v ON v.id = r.vente_id
                              LEFT JOIN utilisateurs d ON d.id = r.declare_par LEFT JOIN utilisateurs c ON c.id = r.controle_par
                              WHERE $condition ORDER BY $ordre LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM retours r JOIN ventes v ON v.id = r.vente_id WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** Nombre de retours par statut : ['declare' => 2, 'controle' => 14]. */
    public static function comptesParStatut(array $filtres = []): array {
        unset($filtres['statut']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT r.statut, COUNT(*) AS n FROM retours r JOIN ventes v ON v.id = r.vente_id WHERE $condition GROUP BY r.statut");
        $st->execute($valeurs);
        return array_map('intval', array_column($st->fetchAll(), 'n', 'statut'));
    }

    private static function condition(array $f): array {
        $parties = ['r.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (isset(STATUTS['retour'][$f['statut'] ?? ''])) {
            $parties[] = 'r.statut = ?';
            $valeurs[] = $f['statut'];
        }
        if (!empty($f['vente_id'])) {
            $parties[] = 'r.vente_id = ?';
            $valeurs[] = (int) $f['vente_id'];
        }
        [$recherche, $motifs] = condition_recherche((string) ($f['q'] ?? ''), ['v.numero', 'v.client_nom'], ['v.client_telephone']);
        if ($recherche !== '') {
            $parties[] = $recherche;
            $valeurs = array_merge($valeurs, $motifs);
        }
        return [implode(' AND ', $parties), $valeurs];
    }
}

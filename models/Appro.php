<?php
/**
 * Approvisionnements : achats auprès des fournisseurs, frais, réceptions contrôlées et règlements.
 *
 *   brouillon (lignes modifiables) → achete → en_acheminement → recu_partiel / recu_total ; annule tant que rien
 *   n'est reçu ni payé.
 *
 * Règle essentielle : un achat n'augmente PAS le stock. Seule la quantité reçue ET acceptée au contrôle y entre
 * (Stock::entrer, une fois par ligne de réception). Acheté = accepté + refusé + reste à recevoir, pour chaque ligne.
 *
 * Coût de revient d'une unité = prix unitaire + part des frais, converti en devise principale au taux de l'achat.
 * La part des frais dépend de appros.methode_repartition (voir partFrais) ; elle est conservée sur chaque ligne
 * (appro_lignes.frais_unitaire) et le coût réellement entré en stock sur chaque ligne de réception.
 *
 * Reste dû = total_articles − total_refuse + total_frais − montant_paye : ce qui est refusé au contrôle n'est pas dû
 * au fournisseur (total_refuse = Σ quantité refusée × prix unitaire, tenu à jour à chaque réception). Un reste négatif
 * (payé d'avance, puis refus) est un avoir chez le fournisseur : il s'affiche, sans rien bloquer.
 * Un règlement est UN mouvement de caisse (nature « achat », origine « appro ») : rejoué avec le même jeton, il ne
 * décaisse rien de plus.
 */
class Appro {
    const TYPES_FRAIS = ['transport' => 'Transport', 'manutention' => 'Manutention', 'douane' => 'Douane', 'autre' => 'Autre'];

    const METHODES = ['valeur' => 'Au prorata de la valeur', 'quantite' => 'Au prorata des quantités'];

    const EXPLICATIONS_METHODES = [
        'valeur' => 'Chaque article porte une part des frais proportionnelle à son montant : un article cher en supporte plus.',
        'quantite' => 'Les frais sont divisés par le nombre total de pièces : chaque pièce en supporte autant.',
    ];

    /** Statuts dans lesquels une réception est possible. */
    const RECEVABLES = ['achete', 'en_acheminement', 'recu_partiel'];

    const LIGNES_MAX = 200;

    private const SELECT = 'SELECT a.*, f.nom AS fournisseur, ag.nom AS acheteur, u.nom_complet AS auteur,
                                   (SELECT COALESCE(SUM(l.quantite), 0) FROM appro_lignes l WHERE l.appro_id = a.id) AS quantite_achetee,
                                   (SELECT COALESCE(SUM(l.quantite_recue), 0) FROM appro_lignes l WHERE l.appro_id = a.id) AS quantite_recue,
                                   (SELECT COALESCE(SUM(l.quantite_refusee), 0) FROM appro_lignes l WHERE l.appro_id = a.id) AS quantite_refusee
                              FROM appros a
                              LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id
                              LEFT JOIN agents ag ON ag.id = a.acheteur_id
                              LEFT JOIN utilisateurs u ON u.id = a.utilisateur_id';

    // ------------------------------------------------------------------ Lectures

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare(self::SELECT . ' WHERE a.id = ? AND a.boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        $appro = $st->fetch();
        return $appro ? self::completer($appro) : null;
    }

    /** Reste dû en SQL (alias de table facultatif, « a. ») : la même formule partout où la base fait le calcul. */
    public static function resteSql(string $alias = ''): string {
        return "({$alias}total_articles - {$alias}total_refuse + {$alias}total_frais - {$alias}montant_paye)";
    }

    /** Ce qui est dû en tout pour l'achat : articles acceptés ou encore attendus + frais (les articles refusés au contrôle ne sont pas dus). */
    public static function totalDu(array $appro): float {
        return round((float) $appro['total_articles'] - (float) ($appro['total_refuse'] ?? 0) + (float) $appro['total_frais'], 2);
    }

    /**
     * Reste dû au fournisseur, dans la devise de l'achat. Un achat annulé ne doit plus rien.
     * Négatif : le fournisseur a été payé pour des articles refusés ensuite au contrôle (avoir chez lui).
     */
    public static function reste(array $appro): float {
        if (($appro['statut'] ?? '') === 'annule') {
            return 0.0;
        }
        return round(self::totalDu($appro) - (float) $appro['montant_paye'], 2);
    }

    /**
     * Liste des achats, les plus récents d'abord. Filtres facultatifs : statut, q (numéro ou fournisseur), du, au
     * (date d'achat), fournisseur_id, a_recevoir (bool), a_payer (bool).
     */
    public static function lister(array $filtres = [], int $limite = 25, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare(self::SELECT . " WHERE $condition ORDER BY a.date_achat DESC, a.id DESC LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return array_map([self::class, 'completer'], $st->fetchAll());
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM appros a LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    /** Nombre d'achats par statut pour les puces de filtre (le filtre de statut lui-même est ignoré). */
    public static function comptes(array $filtres = []): array {
        unset($filtres['statut']);
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT a.statut, COUNT(*) AS n FROM appros a LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id WHERE $condition GROUP BY a.statut");
        $st->execute($valeurs);
        return array_map('intval', array_column($st->fetchAll(), 'n', 'statut'));
    }

    /**
     * Ce qui reste en suspens dans la boutique : pièces encore attendues et sommes dues aux fournisseurs, par devise.
     * ['achats_a_recevoir' => n, 'pieces_a_recevoir' => n, 'achats_a_payer' => n, 'reste_du' => ['USD' => x, 'CDF' => y]]
     */
    public static function synthese(): array {
        $st = bdd()->prepare("SELECT COUNT(DISTINCT a.id) AS achats, COALESCE(SUM(l.quantite - l.quantite_recue - l.quantite_refusee), 0) AS pieces
                              FROM appros a JOIN appro_lignes l ON l.appro_id = a.id
                              WHERE a.boutique_id = ? AND a.statut IN ('achete', 'en_acheminement', 'recu_partiel')
                                AND l.quantite > l.quantite_recue + l.quantite_refusee");
        $st->execute([boutique_id()]);
        $attendu = $st->fetch();
        $reste = self::resteSql();
        $st = bdd()->prepare("SELECT devise, COUNT(*) AS achats, SUM($reste) AS reste FROM appros
                              WHERE boutique_id = ? AND statut NOT IN ('brouillon', 'annule') AND $reste > 0.004
                              GROUP BY devise");
        $st->execute([boutique_id()]);
        $du = $st->fetchAll();
        return [
            'achats_a_recevoir' => (int) $attendu['achats'], 'pieces_a_recevoir' => (int) $attendu['pieces'],
            'achats_a_payer' => (int) array_sum(array_column($du, 'achats')),
            'reste_du' => array_map('floatval', array_column($du, 'reste', 'devise')),
        ];
    }

    /**
     * Lignes d'un achat avec l'article, les écarts et les coûts :
     *   reste          quantité encore attendue (achetée − acceptée − refusée) ;
     *   cout_unitaire  coût de revient d'une unité en devise principale, au calcul actuel des frais ;
     *   cout_entre     coût moyen des unités DÉJÀ entrées en stock (null si aucune) : il peut différer du précédent
     *                  quand des frais ont été ajoutés après une réception.
     */
    public static function lignes(int $appro_id): array {
        $appro = self::trouver($appro_id);
        if (!$appro) {
            return [];
        }
        $st = bdd()->prepare('SELECT l.*, v.article_id, v.taille, v.couleur, a.reference, a.designation,
                                     (SELECT SUM(rl.quantite_acceptee * rl.cout_unitaire) / NULLIF(SUM(rl.quantite_acceptee), 0)
                                        FROM reception_lignes rl WHERE rl.appro_ligne_id = l.id) AS cout_entre
                              FROM appro_lignes l JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                              WHERE l.appro_id = ? AND l.boutique_id = ? ORDER BY l.id');
        $st->execute([$appro_id, boutique_id()]);
        $lignes = $st->fetchAll();
        foreach ($lignes as &$l) {
            $l['libelle'] = designation_variante($l);
            $l['reste'] = (int) $l['quantite'] - (int) $l['quantite_recue'] - (int) $l['quantite_refusee'];
            $l['montant'] = round((int) $l['quantite'] * (float) $l['prix_unitaire'], 2);
            $l['cout_unitaire'] = self::coutRevient($appro, (float) $l['prix_unitaire'], (float) $l['frais_unitaire']);
            $l['cout_entre'] = $l['cout_entre'] === null ? null : round((float) $l['cout_entre'], 4);
        }
        return $lignes;
    }

    public static function frais(int $appro_id): array {
        $st = bdd()->prepare('SELECT * FROM appro_frais WHERE appro_id = ? AND boutique_id = ? ORDER BY id');
        $st->execute([$appro_id, boutique_id()]);
        return $st->fetchAll();
    }

    /** Réceptions d'un achat, de la plus ancienne à la plus récente, chacune avec ses « lignes » (article, accepté, refusé, coût, observation). */
    public static function receptions(int $appro_id): array {
        $st = bdd()->prepare('SELECT r.*, u.nom_complet AS auteur FROM receptions r LEFT JOIN utilisateurs u ON u.id = r.utilisateur_id
                              WHERE r.appro_id = ? AND r.boutique_id = ? ORDER BY r.date_reception, r.id');
        $st->execute([$appro_id, boutique_id()]);
        $receptions = [];
        foreach ($st->fetchAll() as $r) {
            $receptions[(int) $r['id']] = $r + ['lignes' => []];
        }
        if ($receptions) {
            $st = bdd()->prepare('SELECT rl.*, a.designation, v.taille, v.couleur
                                  FROM reception_lignes rl JOIN receptions r ON r.id = rl.reception_id
                                  JOIN appro_lignes l ON l.id = rl.appro_ligne_id JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                                  WHERE r.appro_id = ? AND r.boutique_id = ? ORDER BY rl.id');
            $st->execute([$appro_id, boutique_id()]);
            foreach ($st->fetchAll() as $rl) {
                $receptions[(int) $rl['reception_id']]['lignes'][] = $rl + ['libelle' => designation_variante($rl)];
            }
        }
        return array_values($receptions);
    }

    /**
     * Règlements d'un achat (mouvements de caisse), chacun complété de « montant_document » : la somme imputée sur
     * l'achat, dans la devise de l'achat (le mouvement, lui, est dans la devise de la caisse).
     */
    public static function reglements(array $appro): array {
        $reglements = Tresorerie::mouvementsDe('appro', (int) $appro['id']);
        foreach ($reglements as &$m) {
            $m['montant_document'] = convertir($m['montant'], $m['devise'], $appro['devise'], $m['taux']);
        }
        return $reglements;
    }

    // ------------------------------------------------------------------ Calcul des frais et du coût de revient

    /**
     * Part des frais portée par UNE unité d'une ligne, dans la devise de l'achat (4 décimales).
     *   valeur   : frais × (montant de la ligne / total des articles) / quantité de la ligne, soit frais × prix / total ;
     *   quantite : frais / quantité totale achetée.
     * Un achat dont tous les prix sont nuls (échantillons) ne peut être réparti qu'à la quantité.
     */
    public static function partFrais(string $methode, float $total_frais, float $prix_unitaire, float $total_articles, int $quantite_totale): float {
        if ($total_frais <= 0 || $quantite_totale <= 0) {
            return 0.0;
        }
        if ($methode === 'valeur' && $total_articles > 0) {
            return round($total_frais * $prix_unitaire / $total_articles, 4);
        }
        return round($total_frais / $quantite_totale, 4);
    }

    /** Coût de revient d'une unité en devise principale : (prix + part des frais) converti au taux de l'achat. */
    public static function coutRevient(array $appro, float $prix_unitaire, float $frais_unitaire): float {
        return self::versPrincipale($prix_unitaire + $frais_unitaire, (string) $appro['devise'], (float) $appro['taux']);
    }

    /**
     * convertir() arrondit au centime, ce qui fausserait un coût unitaire gardé à 4 décimales (une pièce à 500 FC
     * vaut 0,1754 $, pas 0,18 $) : on convertit donc des centièmes, avec la même règle et le même taux.
     */
    private static function versPrincipale(float $montant, string $devise, float $taux): float {
        return round(convertir($montant * 100, $devise, devise_principale(), $taux) / 100, 4);
    }

    /**
     * Montant unitaire affiché sans perdre sa précision : « 11,50 $ », « 0,1754 $ », « 55 000 FC ». Les coûts unitaires
     * se gardent à 4 décimales ; elles ne s'affichent que si elles portent une valeur.
     */
    public static function montantPrecis($montant, string $devise): string {
        $montant = (float) $montant;
        if ($devise === 'CDF') {
            $decimales = abs($montant - round($montant)) < 0.005 ? 0 : 2;
        } else {
            $decimales = abs($montant * 100 - round($montant * 100)) < 0.005 ? 2 : 4;
        }
        return nombre($montant, $decimales) . "\u{00A0}" . (DEVISES[$devise] ?? $devise);
    }

    /** Taux affiché sans décimales inutiles : « 2 850 », « 2 850,50 ». */
    public static function tauxAffiche($taux): string {
        $taux = (float) $taux;
        return nombre($taux, abs($taux - round($taux)) < 0.005 ? 0 : 2);
    }

    /** Recalcule les totaux de l'achat et la part des frais de chaque ligne (après toute modification des lignes ou des frais). */
    private static function repartir(int $appro_id, string $methode): void {
        $st = bdd()->prepare('SELECT id, quantite, prix_unitaire FROM appro_lignes WHERE appro_id = ? AND boutique_id = ?');
        $st->execute([$appro_id, boutique_id()]);
        $lignes = $st->fetchAll();
        $total_articles = 0.0;
        $quantite_totale = 0;
        foreach ($lignes as $l) {
            $total_articles += (int) $l['quantite'] * (float) $l['prix_unitaire'];
            $quantite_totale += (int) $l['quantite'];
        }
        $total_articles = round($total_articles, 2);
        $st = bdd()->prepare('SELECT COALESCE(SUM(montant), 0) FROM appro_frais WHERE appro_id = ? AND boutique_id = ?');
        $st->execute([$appro_id, boutique_id()]);
        $total_frais = round((float) $st->fetchColumn(), 2);
        $maj = bdd()->prepare('UPDATE appro_lignes SET frais_unitaire = ? WHERE id = ?');
        foreach ($lignes as $l) {
            $maj->execute([self::partFrais($methode, $total_frais, (float) $l['prix_unitaire'], $total_articles, $quantite_totale), $l['id']]);
        }
        bdd()->prepare('UPDATE appros SET total_articles = ?, total_frais = ? WHERE id = ? AND boutique_id = ?')
             ->execute([$total_articles, $total_frais, $appro_id, boutique_id()]);
    }

    // ------------------------------------------------------------------ Création et modification

    /**
     * Enregistre un achat. $donnees : date_achat, fournisseur_id, acheteur_id, devise, taux, methode_repartition, notes,
     * statut ('brouillon' ou 'achete'). $lignes : [['variante_id', 'quantite', 'prix_unitaire'], …] (prix dans la devise
     * de l'achat). $frais : [['type', 'libelle', 'montant'], …]. Renvoie l'identifiant de l'achat.
     */
    public static function creer(array $donnees, array $lignes, array $frais = []): int {
        self::exiger('appros.gerer');
        [$d, $lignes, $frais] = self::controler($donnees, $lignes, $frais);
        return transaction(function () use ($d, $lignes, $frais) {
            bdd()->prepare('INSERT INTO appros (boutique_id, numero, date_achat, fournisseur_id, acheteur_id, devise, taux, statut,
                                                methode_repartition, notes, utilisateur_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), Numero::suivant('A'), $d['date_achat'], $d['fournisseur_id'], $d['acheteur_id'], $d['devise'], $d['taux'],
                            $d['statut'], $d['methode_repartition'], $d['notes'], utilisateur_id()]);
            $id = (int) bdd()->lastInsertId();
            self::ecrireLignes($id, $lignes, $frais);
            self::repartir($id, $d['methode_repartition']);
            return $id;
        });
    }

    /** Modifie un achat encore en brouillon (mêmes paramètres que creer) ; statut 'achete' le valide du même geste. */
    public static function modifier(int $id, array $donnees, array $lignes, array $frais = []): void {
        self::exiger('appros.gerer');
        [$d, $lignes, $frais] = self::controler($donnees, $lignes, $frais);
        transaction(function () use ($id, $d, $lignes, $frais) {
            $appro = self::verrouiller($id);
            if ($appro['statut'] !== 'brouillon') {
                throw new ErreurMetier('Cet achat n\'est plus un brouillon : ses articles ne sont plus modifiables.');
            }
            bdd()->prepare('UPDATE appros SET date_achat = ?, fournisseur_id = ?, acheteur_id = ?, devise = ?, taux = ?, statut = ?,
                                              methode_repartition = ?, notes = ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$d['date_achat'], $d['fournisseur_id'], $d['acheteur_id'], $d['devise'], $d['taux'], $d['statut'],
                            $d['methode_repartition'], $d['notes'], $id, boutique_id()]);
            bdd()->prepare('DELETE FROM appro_lignes WHERE appro_id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
            bdd()->prepare('DELETE FROM appro_frais WHERE appro_id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
            self::ecrireLignes($id, $lignes, $frais);
            self::repartir($id, $d['methode_repartition']);
        });
    }

    /** Brouillon → acheté : les articles sont figés, la réception et les règlements deviennent possibles. */
    public static function valider(int $id): void {
        self::exiger('appros.gerer');
        self::passer($id, ['brouillon'], 'achete', 'Seul un brouillon peut être validé.');
    }

    /** Acheté → en acheminement : la marchandise est en route. */
    public static function acheminer(int $id): void {
        self::exiger('appros.gerer');
        self::passer($id, ['achete'], 'en_acheminement', 'Seul un achat validé, pas encore reçu, peut être marqué en acheminement.');
    }

    /** Annule un achat tant que rien n'a été reçu ni payé. Le motif est gardé dans les notes et dans le journal. */
    public static function annuler(int $id, string $motif): void {
        self::exiger('appros.gerer');
        $motif = texte_saisi($motif, 200);
        if ($motif === '') {
            throw new ErreurMetier('Indiquez le motif de l\'annulation.');
        }
        transaction(function () use ($id, $motif) {
            $appro = self::verrouiller($id);
            if ($appro['statut'] === 'annule') {
                throw new ErreurMetier('Cet achat est déjà annulé.');
            }
            $st = bdd()->prepare('SELECT COUNT(*) FROM receptions WHERE appro_id = ? AND boutique_id = ?');
            $st->execute([$id, boutique_id()]);
            if ((int) $st->fetchColumn() > 0) {
                throw new ErreurMetier('Des marchandises de cet achat ont déjà été réceptionnées : il ne peut plus être annulé.');
            }
            if ((float) $appro['montant_paye'] > 0) {
                throw new ErreurMetier('Un règlement a déjà été enregistré pour cet achat : il ne peut plus être annulé.');
            }
            bdd()->prepare("UPDATE appros SET statut = 'annule', notes = ? WHERE id = ? AND boutique_id = ?")
                 ->execute([mb_substr(($appro['notes'] !== '' ? $appro['notes'] . ' — ' : '') . 'Annulé : ' . $motif, 0, 500), $id, boutique_id()]);
            Journal::noter('appro.annuler', 'appro', $id, ['numero' => $appro['numero'], 'motif' => $motif, 'statut_avant' => $appro['statut']]);
        });
    }

    // ------------------------------------------------------------------ Frais ajoutés après la saisie

    /**
     * Ajoute un frais (transport, manutention, douane, autre) tant que la réception n'est pas totale. La part des frais
     * de chaque ligne est recalculée ; les unités DÉJÀ entrées en stock gardent le coût de leur réception.
     */
    public static function ajouterFrais(int $appro_id, string $type, string $libelle, float $montant): int {
        self::exiger('appros.gerer');
        if (!isset(self::TYPES_FRAIS[$type])) {
            throw new ErreurMetier('Choisissez le type de frais.');
        }
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new ErreurMetier('Le montant du frais doit être supérieur à zéro.');
        }
        return transaction(function () use ($appro_id, $type, $libelle, $montant) {
            $appro = self::verrouiller($appro_id);
            if (in_array($appro['statut'], ['recu_total', 'annule'], true)) {
                throw new ErreurMetier($appro['statut'] === 'annule' ? 'Cet achat est annulé.'
                    : 'Cet achat est reçu totalement : ses frais ne peuvent plus changer le coût des articles.');
            }
            bdd()->prepare('INSERT INTO appro_frais (boutique_id, appro_id, type, libelle, montant) VALUES (?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $appro_id, $type, texte_saisi($libelle, 150), $montant]);
            $frais_id = (int) bdd()->lastInsertId();
            self::repartir($appro_id, $appro['methode_repartition']);
            return $frais_id;
        });
    }

    /**
     * Retire un frais saisi par erreur : possible tant qu'aucune marchandise n'est entrée en stock avec ce frais
     * (aucune réception) et que le total reste au moins égal à ce qui est déjà payé.
     */
    public static function retirerFrais(int $frais_id): void {
        self::exiger('appros.gerer');
        transaction(function () use ($frais_id) {
            $st = bdd()->prepare('SELECT * FROM appro_frais WHERE id = ? AND boutique_id = ?');
            $st->execute([$frais_id, boutique_id()]);
            $frais = $st->fetch();
            if (!$frais) {
                throw new ErreurMetier('Frais introuvable.');
            }
            $appro = self::verrouiller((int) $frais['appro_id']);
            if ($appro['statut'] === 'annule') {
                throw new ErreurMetier('Cet achat est annulé.');
            }
            $st = bdd()->prepare('SELECT COUNT(*) FROM receptions WHERE appro_id = ? AND boutique_id = ?');
            $st->execute([$appro['id'], boutique_id()]);
            if ((int) $st->fetchColumn() > 0) {
                throw new ErreurMetier('Des marchandises sont déjà entrées en stock avec ce frais dans leur coût : il ne peut plus être retiré.');
            }
            if (self::totalDu($appro) - (float) $frais['montant'] < (float) $appro['montant_paye'] - 0.004) {
                throw new ErreurMetier('Ce frais ne peut pas être retiré : l\'achat deviendrait inférieur à ce qui est déjà payé.');
            }
            bdd()->prepare('DELETE FROM appro_frais WHERE id = ? AND boutique_id = ?')->execute([$frais_id, boutique_id()]);
            self::repartir((int) $appro['id'], $appro['methode_repartition']);
            if ($appro['statut'] !== 'brouillon') {
                Journal::noter('appro.frais.retirer', 'appro', (int) $appro['id'],
                    ['numero' => $appro['numero'], 'type' => $frais['type'], 'libelle' => $frais['libelle'], 'montant' => (float) $frais['montant'], 'devise' => $appro['devise']]);
            }
        });
    }

    // ------------------------------------------------------------------ Réception et contrôle

    /**
     * Enregistre une réception contrôlée. $quantites : [appro_ligne_id => ['acceptee' => n, 'refusee' => n, 'observation' => '…']].
     * Pour chaque ligne, accepté + refusé ne peut pas dépasser le reste à recevoir ; une quantité refusée (endommagée,
     * non conforme) exige une observation. SEULE la quantité acceptée entre en stock, à son coût de revient, et ce qui
     * est refusé n'est pas dû au fournisseur (appros.total_refuse).
     * $options : date_reception (AAAA-MM-JJ HH:MM:SS, défaut maintenant), notes. Renvoie l'identifiant de la réception.
     */
    public static function recevoir(int $appro_id, array $quantites, array $options = []): int {
        self::exiger('appros.recevoir');
        return transaction(function () use ($appro_id, $quantites, $options) {
            $appro = self::verrouiller($appro_id);
            if (!in_array($appro['statut'], self::RECEVABLES, true)) {
                throw new ErreurMetier(match ($appro['statut']) {
                    'brouillon' => 'Cet achat est encore un brouillon : validez-le avant de le réceptionner.',
                    'recu_total' => 'Cet achat est déjà reçu totalement.',
                    default => 'Cet achat est annulé : il ne peut pas être réceptionné.',
                });
            }
            $date = (string) ($options['date_reception'] ?? '') ?: date('Y-m-d H:i:s');
            if (!strtotime($date) || substr($date, 0, 10) > date('Y-m-d')) {
                throw new ErreurMetier('La date de réception n\'est pas valide (elle ne peut pas être dans le futur).');
            }

            $st = bdd()->prepare('SELECT l.*, v.taille, v.couleur, a.designation
                                  FROM appro_lignes l JOIN variantes v ON v.id = l.variante_id JOIN articles a ON a.id = v.article_id
                                  WHERE l.appro_id = ? AND l.boutique_id = ? ORDER BY l.id FOR UPDATE');
            $st->execute([$appro_id, boutique_id()]);
            $lignes = array_column($st->fetchAll(), null, 'id');
            if (array_diff_key($quantites, $lignes)) {
                throw new ErreurMetier('Une ligne saisie ne fait pas partie de cet achat : rechargez la page.');
            }

            $recues = [];
            $reste_total = 0;
            foreach ($lignes as $ligne_id => $l) {
                $saisie = is_array($quantites[$ligne_id] ?? null) ? $quantites[$ligne_id] : [];
                $acceptee = (int) ($saisie['acceptee'] ?? 0);
                $refusee = (int) ($saisie['refusee'] ?? 0);
                $observation = texte_saisi($saisie['observation'] ?? '', 255);
                $reste = (int) $l['quantite'] - (int) $l['quantite_recue'] - (int) $l['quantite_refusee'];
                $nom = designation_variante($l);
                if ($acceptee < 0 || $refusee < 0) {
                    throw new ErreurMetier("« $nom » : une quantité ne peut pas être négative.");
                }
                if ($acceptee + $refusee > $reste) {
                    throw new ErreurMetier("« $nom » : il reste $reste pièce" . ($reste > 1 ? 's' : '') . ' à recevoir, vous en saisissez '
                        . ($acceptee + $refusee) . '.');
                }
                if ($refusee > 0 && $observation === '') {
                    throw new ErreurMetier("« $nom » : indiquez pourquoi $refusee pièce" . ($refusee > 1 ? 's sont refusées' : ' est refusée')
                        . ' (endommagée, non conforme…).');
                }
                $reste_total += $reste - $acceptee - $refusee;
                if ($acceptee + $refusee > 0) {
                    $recues[] = [$l, $acceptee, $refusee, $observation];
                }
            }
            if (!$recues) {
                throw new ErreurMetier('Saisissez au moins une quantité acceptée ou refusée.');
            }

            bdd()->prepare('INSERT INTO receptions (boutique_id, appro_id, date_reception, notes, utilisateur_id) VALUES (?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $appro_id, $date, texte_saisi($options['notes'] ?? '', 500), utilisateur_id()]);
            $reception_id = (int) bdd()->lastInsertId();
            $ecrire = bdd()->prepare('INSERT INTO reception_lignes (reception_id, appro_ligne_id, quantite_acceptee, quantite_refusee, cout_unitaire, observation)
                                      VALUES (?, ?, ?, ?, ?, ?)');
            $cumuler = bdd()->prepare('UPDATE appro_lignes SET quantite_recue = quantite_recue + ?, quantite_refusee = quantite_refusee + ? WHERE id = ?');
            $dernier_prix = bdd()->prepare('UPDATE variantes SET prix_achat = ? WHERE id = ? AND boutique_id = ?');
            foreach ($recues as [$l, $acceptee, $refusee, $observation]) {
                $cout = self::coutRevient($appro, (float) $l['prix_unitaire'], (float) $l['frais_unitaire']);
                $ecrire->execute([$reception_id, $l['id'], $acceptee, $refusee, $cout, $observation]);
                $reception_ligne_id = (int) bdd()->lastInsertId();
                $cumuler->execute([$acceptee, $refusee, $l['id']]);
                if ($acceptee > 0) {
                    Stock::entrer((int) $l['variante_id'], $acceptee, $cout, [
                        'cle' => 'reception-ligne:' . $reception_ligne_id, 'origine' => 'reception', 'origine_id' => $reception_id,
                        'motif' => 'Réception ' . $appro['numero'],
                    ]);
                    // Dernier prix d'achat du catalogue (hors frais), en devise principale : proposé au prochain achat.
                    $dernier_prix->execute([convertir($l['prix_unitaire'], $appro['devise'], devise_principale(), $appro['taux']), $l['variante_id'], boutique_id()]);
                }
            }
            // Ce qui est refusé au contrôle n'est pas dû au fournisseur : la valeur refusée (au prix d'achat, hors frais)
            // est recalculée sur l'achat à chaque réception, à partir de ses lignes.
            bdd()->prepare('UPDATE appros SET statut = ?,
                                   total_refuse = (SELECT COALESCE(ROUND(SUM(l.quantite_refusee * l.prix_unitaire), 2), 0)
                                                   FROM appro_lignes l WHERE l.appro_id = ? AND l.boutique_id = ?)
                            WHERE id = ? AND boutique_id = ?')
                 ->execute([$reste_total === 0 ? 'recu_total' : 'recu_partiel', $appro_id, boutique_id(), $appro_id, boutique_id()]);
            return $reception_id;
        });
    }

    // ------------------------------------------------------------------ Règlement du fournisseur

    /**
     * Règle tout ou partie d'un achat : $montant dans la devise de l'achat, sorti de la caisse $caisse_id (converti
     * dans la devise de la caisse au taux donné si elle diffère). Refuse un montant supérieur au reste dû.
     * $options : jeton (obligatoire : celui du formulaire, il rend le règlement unique), date (AAAA-MM-JJ, défaut
     * aujourd'hui), reference, taux (défaut : taux du jour).
     * Renvoie l'identifiant du mouvement de caisse, ou null si ce règlement était déjà enregistré (même jeton).
     */
    public static function payer(int $appro_id, float $montant, int $caisse_id, array $options = []): ?int {
        self::exiger('appros.payer');
        $jeton = (string) ($options['jeton'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) {
            throw new ErreurMetier('Formulaire incomplet : rechargez la page puis recommencez.');
        }
        $montant = round($montant, 2);
        return transaction(function () use ($appro_id, $montant, $caisse_id, $options, $jeton) {
            $appro = self::verrouiller($appro_id);
            $cle = "appro:$appro_id:reglement:$jeton";
            // Règlement rejoué (double clic, nouvelle tentative réseau) : déjà en caisse, rien à refaire — à vérifier
            // AVANT le contrôle du reste dû, que le premier envoi a peut-être ramené à zéro.
            $st = bdd()->prepare('SELECT 1 FROM caisse_mouvements WHERE boutique_id = ? AND cle = ?');
            $st->execute([boutique_id(), $cle]);
            if ($st->fetchColumn()) {
                return null;
            }
            if ($appro['statut'] === 'brouillon' || $appro['statut'] === 'annule') {
                throw new ErreurMetier($appro['statut'] === 'brouillon' ? 'Cet achat est encore un brouillon : validez-le avant de le régler.'
                                                                        : 'Cet achat est annulé : il ne peut pas être réglé.');
            }
            if ($montant <= 0) {
                throw new ErreurMetier('Le montant du règlement doit être supérieur à zéro.');
            }
            $reste = self::reste($appro);
            if ($montant > $reste + 0.004) {
                throw new ErreurMetier('Le règlement (' . argent($montant, $appro['devise']) . ') dépasse le reste dû ('
                    . argent(max(0, $reste), $appro['devise']) . ')'
                    . ($reste < -0.004 ? ' : le fournisseur vous doit déjà un avoir de ' . argent(-$reste, $appro['devise']) . '.' : '.'));
            }
            $jour = (string) ($options['date'] ?? '') ?: date('Y-m-d');
            if (!date_saisie($jour) || $jour > date('Y-m-d')) {
                throw new ErreurMetier('La date du règlement n\'est pas valide (elle ne peut pas être dans le futur).');
            }
            $caisse = Tresorerie::caisseSaisie($caisse_id);
            // Taux saisi borné autour du taux du jour (sauf pour le propriétaire) ; vide : le taux du jour.
            $taux = taux_operation((float) ($options['taux'] ?? 0));
            $montant_caisse = convertir($montant, $appro['devise'], $caisse['devise'], $taux);

            $st = bdd()->prepare('SELECT nom FROM fournisseurs WHERE id = ? AND boutique_id = ?');
            $st->execute([$appro['fournisseur_id'], boutique_id()]);
            $reference = texte_saisi($options['reference'] ?? '', 80);
            $motif = implode(' · ', array_filter([
                'Règlement ' . $appro['numero'], (string) $st->fetchColumn(), $reference !== '' ? 'réf. ' . $reference : '',
                $caisse['devise'] !== $appro['devise'] ? 'pour ' . argent($montant, $appro['devise']) . ' au taux de ' . self::tauxAffiche($taux) : '',
            ]));
            $mouvement_id = Tresorerie::mouvement((int) $caisse['id'], 'sortie', $montant_caisse, 'achat', [
                'origine' => 'appro', 'origine_id' => $appro_id, 'cle' => $cle, 'motif' => $motif, 'taux' => $taux,
                'date_operation' => $jour . ' ' . date('H:i:s'),
            ]);
            if ($mouvement_id === null) {
                return null;
            }
            bdd()->prepare('UPDATE appros SET montant_paye = montant_paye + ? WHERE id = ? AND boutique_id = ?')
                 ->execute([$montant, $appro_id, boutique_id()]);
            return $mouvement_id;
        });
    }

    // ------------------------------------------------------------------ Interne

    /** Les modèles sont aussi appelés hors des contrôleurs (scripts, tests) : la permission est revérifiée ici. */
    private static function exiger(string $permission): void {
        if (!peut($permission)) {
            throw new ErreurMetier('Votre rôle ne permet pas cette opération sur les approvisionnements.');
        }
    }

    private static function completer(array $appro): array {
        $appro['reste_du'] = self::reste($appro);
        // « total » : ce qui a été commandé (articles + frais) ; « total_du » : ce qui est dû, articles refusés déduits.
        $appro['total'] = round((float) $appro['total_articles'] + (float) $appro['total_frais'], 2);
        $appro['total_du'] = self::totalDu($appro);
        $appro['reste_a_recevoir'] = in_array($appro['statut'], ['annule', 'brouillon'], true) ? 0
            : (int) $appro['quantite_achetee'] - (int) $appro['quantite_recue'] - (int) $appro['quantite_refusee'];
        return $appro;
    }

    private static function condition(array $filtres): array {
        $parties = ['a.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (!empty($filtres['statut']) && isset(STATUTS['appro'][$filtres['statut']])) {
            $parties[] = 'a.statut = ?';
            $valeurs[] = $filtres['statut'];
        }
        [$recherche, $motifs] = condition_recherche((string) ($filtres['q'] ?? ''), ['a.numero', 'f.nom']);
        if ($recherche !== '') {
            $parties[] = $recherche;
            $valeurs = array_merge($valeurs, $motifs);
        }
        if (!empty($filtres['du'])) {
            $parties[] = 'a.date_achat >= ?';
            $valeurs[] = $filtres['du'];
        }
        if (!empty($filtres['au'])) {
            $parties[] = 'a.date_achat <= ?';
            $valeurs[] = $filtres['au'];
        }
        if (!empty($filtres['fournisseur_id'])) {
            $parties[] = 'a.fournisseur_id = ?';
            $valeurs[] = (int) $filtres['fournisseur_id'];
        }
        if (!empty($filtres['a_recevoir'])) {
            $parties[] = "a.statut IN ('achete', 'en_acheminement', 'recu_partiel')";
        }
        if (!empty($filtres['a_payer'])) {
            $parties[] = "a.statut NOT IN ('brouillon', 'annule') AND " . self::resteSql('a.') . ' > 0.004';
        }
        return [implode(' AND ', $parties), $valeurs];
    }

    /** Verrouille l'achat jusqu'à la fin de la transaction : deux réceptions ou deux règlements simultanés passent l'un après l'autre. */
    private static function verrouiller(int $id): array {
        $st = bdd()->prepare('SELECT * FROM appros WHERE id = ? AND boutique_id = ? FOR UPDATE');
        $st->execute([$id, boutique_id()]);
        $appro = $st->fetch();
        if (!$appro) {
            throw new ErreurMetier('Approvisionnement introuvable.');
        }
        return $appro;
    }

    private static function passer(int $id, array $depuis, string $vers, string $refus): void {
        transaction(function () use ($id, $depuis, $vers, $refus) {
            $appro = self::verrouiller($id);
            if (!in_array($appro['statut'], $depuis, true)) {
                throw new ErreurMetier($refus);
            }
            bdd()->prepare('UPDATE appros SET statut = ? WHERE id = ? AND boutique_id = ?')->execute([$vers, $id, boutique_id()]);
        });
    }

    /** Contrôle et normalise la saisie d'un achat ; lève une ErreurMetier à la première anomalie. */
    private static function controler(array $donnees, array $lignes, array $frais): array {
        $date = date_saisie($donnees['date_achat'] ?? '');
        if (!$date) {
            throw new ErreurMetier('Indiquez la date de l\'achat.');
        }
        if ($date > date('Y-m-d')) {
            throw new ErreurMetier('La date de l\'achat ne peut pas être dans le futur.');
        }
        $devise = $donnees['devise'] ?? '';
        if (!devise_valide($devise)) {
            throw new ErreurMetier('Choisissez la devise de l\'achat (USD ou CDF).');
        }
        $taux = round((float) ($donnees['taux'] ?? 0), 4);
        if ($taux <= 0 || $taux > 99999999) {
            throw new ErreurMetier('Indiquez le taux du jour (francs congolais pour 1 dollar).');
        }
        // Le taux de l'achat fixe le coût de revient et la valeur de la dette : borné autour du taux du jour, sauf pour le propriétaire.
        $taux = taux_operation($taux);
        $methode = (string) ($donnees['methode_repartition'] ?? '') ?: (string) (boutique()['repartition_frais'] ?? 'valeur');
        if (!isset(self::METHODES[$methode])) {
            throw new ErreurMetier('Choisissez la méthode de répartition des frais.');
        }
        $statut = ($donnees['statut'] ?? 'brouillon') === 'achete' ? 'achete' : 'brouillon';

        // Fournisseur et agent acheteur : facultatifs, mais jamais ceux d'une autre boutique.
        $fournisseur_id = (int) ($donnees['fournisseur_id'] ?? 0) ?: null;
        if ($fournisseur_id !== null && !self::existe('fournisseurs', $fournisseur_id)) {
            throw new ErreurMetier('Fournisseur introuvable : choisissez-le dans la liste.');
        }
        $acheteur_id = (int) ($donnees['acheteur_id'] ?? 0) ?: null;
        if ($acheteur_id !== null && !self::existe('agents', $acheteur_id)) {
            throw new ErreurMetier('Agent acheteur introuvable : choisissez-le dans la liste.');
        }

        if (count($lignes) > self::LIGNES_MAX) {
            throw new ErreurMetier('Un achat ne peut pas dépasser ' . self::LIGNES_MAX . ' lignes : répartissez-le sur deux achats.');
        }
        $propres = [];
        foreach (array_values($lignes) as $i => $l) {
            $variante = Stock::variante((int) ($l['variante_id'] ?? 0));
            if (!$variante) {
                throw new ErreurMetier('Ligne ' . ($i + 1) . ' : choisissez l\'article dans la liste proposée.');
            }
            $nom = designation_variante($variante);
            if ($variante['archive'] || $variante['article_archive']) {
                throw new ErreurMetier("« $nom » est archivé : il ne peut plus être acheté.");
            }
            $quantite = (int) ($l['quantite'] ?? 0);
            if ($quantite < 1 || $quantite > 1000000) {
                throw new ErreurMetier("« $nom » : la quantité achetée doit être d'au moins 1.");
            }
            $prix = $l['prix_unitaire'] ?? null;
            if ($prix === null || !is_numeric($prix) || (float) $prix < 0) {
                throw new ErreurMetier("« $nom » : indiquez le prix d'achat unitaire.");
            }
            $propres[] = ['variante_id' => (int) $variante['id'], 'quantite' => $quantite, 'prix_unitaire' => round((float) $prix, 2)];
        }
        if (!$propres) {
            throw new ErreurMetier('Ajoutez au moins un article à l\'achat.');
        }

        $frais_propres = [];
        foreach (array_values($frais) as $f) {
            $type = (string) ($f['type'] ?? '');
            $montant = $f['montant'] ?? null;
            if (!isset(self::TYPES_FRAIS[$type])) {
                throw new ErreurMetier('Frais : choisissez le type (transport, manutention, douane ou autre).');
            }
            if ($montant === null || !is_numeric($montant) || (float) $montant <= 0) {
                throw new ErreurMetier('Frais « ' . self::TYPES_FRAIS[$type] . ' » : indiquez un montant supérieur à zéro.');
            }
            $frais_propres[] = ['type' => $type, 'libelle' => texte_saisi($f['libelle'] ?? '', 150), 'montant' => round((float) $montant, 2)];
        }

        return [['date_achat' => $date, 'fournisseur_id' => $fournisseur_id, 'acheteur_id' => $acheteur_id, 'devise' => $devise, 'taux' => $taux,
                 'methode_repartition' => $methode, 'statut' => $statut, 'notes' => texte_saisi($donnees['notes'] ?? '', 500)], $propres, $frais_propres];
    }

    private static function existe(string $table, int $id): bool {
        $st = bdd()->prepare("SELECT 1 FROM $table WHERE id = ? AND boutique_id = ?");
        $st->execute([$id, boutique_id()]);
        return (bool) $st->fetchColumn();
    }

    private static function ecrireLignes(int $appro_id, array $lignes, array $frais): void {
        $st = bdd()->prepare('INSERT INTO appro_lignes (boutique_id, appro_id, variante_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?, ?)');
        foreach ($lignes as $l) {
            $st->execute([boutique_id(), $appro_id, $l['variante_id'], $l['quantite'], $l['prix_unitaire']]);
        }
        $st = bdd()->prepare('INSERT INTO appro_frais (boutique_id, appro_id, type, libelle, montant) VALUES (?, ?, ?, ?, ?)');
        foreach ($frais as $f) {
            $st->execute([boutique_id(), $appro_id, $f['type'], $f['libelle'], $f['montant']]);
        }
    }
}

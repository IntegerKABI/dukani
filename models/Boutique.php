<?php
/** Une boutique = un espace de données isolé (SaaS multi-boutiques). */
class Boutique {
    /** Catégories de dépenses créées avec chaque boutique (cahier des charges § 8.2). */
    const DEPENSES_PAR_DEFAUT = ['Loyer', 'Électricité', 'Internet', 'Publicité', 'Emballages', 'Transport', 'Autres frais'];

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM boutiques WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /**
     * Crée la boutique et son propriétaire (rôle admin), avec ses caisses et catégories de dépenses de départ.
     * Renvoie [boutique_id, utilisateur_id].
     */
    public static function creer(string $nom, string $ville, string $devise, string $proprietaire, string $telephone,
                                 ?string $email, string $mot_de_passe, bool $demo = false): array {
        return transaction(function () use ($nom, $ville, $devise, $proprietaire, $telephone, $email, $mot_de_passe, $demo) {
            bdd()->prepare('INSERT INTO boutiques (nom, ville, telephone, devise_principale, demo) VALUES (?, ?, ?, ?, ?)')
                 ->execute([$nom, $ville, $telephone, $devise, (int) $demo]);
            $boutique_id = (int) bdd()->lastInsertId();

            $caisse = bdd()->prepare('INSERT INTO caisses (boutique_id, nom, type, devise) VALUES (?, ?, ?, ?)');
            $caisse->execute([$boutique_id, 'Caisse USD', 'caisse', 'USD']);
            $caisse->execute([$boutique_id, 'Caisse CDF', 'caisse', 'CDF']);
            $caisse->execute([$boutique_id, 'Mobile money USD', 'mobile_money', 'USD']);
            $caisse->execute([$boutique_id, 'Mobile money CDF', 'mobile_money', 'CDF']);

            $categorie = bdd()->prepare('INSERT INTO depense_categories (boutique_id, nom) VALUES (?, ?)');
            foreach (self::DEPENSES_PAR_DEFAUT as $nom_categorie) {
                $categorie->execute([$boutique_id, $nom_categorie]);
            }

            $utilisateur_id = Utilisateur::creer($boutique_id, $proprietaire, $telephone, $email, $mot_de_passe, ['admin']);
            return [$boutique_id, $utilisateur_id];
        });
    }

    /** Réglages modifiables dans Paramètres. $champs : nom, telephone, email, adresse, ville, mentions_recu, taux_usd_cdf, repartition_frais, remise_max_vendeur. */
    public static function mettreAJour(int $id, array $champs): void {
        $autorises = ['nom', 'telephone', 'email', 'adresse', 'ville', 'mentions_recu', 'taux_usd_cdf', 'repartition_frais', 'remise_max_vendeur'];
        $champs = array_intersect_key($champs, array_flip($autorises));
        if (!$champs) {
            return;
        }
        $sql = 'UPDATE boutiques SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($champs))) . ' WHERE id = ?';
        bdd()->prepare($sql)->execute([...array_values($champs), $id]);
        boutique(true);
    }

    // ------------------------------------------------------------------ Plateforme (administrateur du SaaS)

    public static function toutes(string $recherche = '', int $limite = 50, int $decalage = 0): array {
        [$condition, $valeurs] = condition_recherche($recherche, ['b.nom', 'b.ville'], ['b.telephone']);
        $st = bdd()->prepare('SELECT b.*, (SELECT COUNT(*) FROM utilisateurs u WHERE u.boutique_id = b.id) AS comptes,
                                     (SELECT COUNT(*) FROM ventes v WHERE v.boutique_id = b.id) AS ventes,
                                     (SELECT MAX(u.derniere_connexion) FROM utilisateurs u WHERE u.boutique_id = b.id) AS derniere_activite
                              FROM boutiques b ' . ($condition ? "WHERE $condition" : '') . '
                              ORDER BY b.cree_le DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(string $recherche = ''): int {
        [$condition, $valeurs] = condition_recherche($recherche, ['b.nom', 'b.ville'], ['b.telephone']);
        $st = bdd()->prepare('SELECT COUNT(*) FROM boutiques b ' . ($condition ? "WHERE $condition" : ''));
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    public static function changerStatut(int $id, string $statut): void {
        if (in_array($statut, ['active', 'suspendue'], true)) {
            bdd()->prepare('UPDATE boutiques SET statut = ? WHERE id = ?')->execute([$statut, $id]);
        }
    }
}

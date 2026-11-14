<?php
/**
 * Rôles et permissions. Une personne peut cumuler plusieurs rôles : elle a alors l'union de leurs permissions.
 * Les permissions sont vérifiées CÔTÉ SERVEUR par exiger_permission() en tête de chaque action de contrôleur ;
 * peut() ne sert qu'à masquer dans les vues ce qui serait refusé.
 */
class Permission {
    const ROLES = [
        'admin' => 'Administrateur / propriétaire',
        'gerant' => 'Gérant',
        'vendeur' => 'Vendeur / caissier',
        'magasinier' => 'Approvisionneur / magasinier',
        'livreur' => 'Livreur',
    ];

    const ROLES_COURTS = ['admin' => 'Propriétaire', 'gerant' => 'Gérant', 'vendeur' => 'Vendeur', 'magasinier' => 'Magasinier', 'livreur' => 'Livreur'];

    /** Toutes les permissions de l'application et ce qu'elles autorisent. */
    const LISTE = [
        'tableau.voir' => 'Voir le tableau de bord',
        'articles.voir' => 'Consulter les articles et leur stock',
        'articles.gerer' => 'Créer, modifier et archiver les articles et variantes',
        'prix.modifier' => 'Modifier les prix de vente',
        'couts.voir' => 'Voir les prix d\'achat, coûts de revient et marges',
        'appros.voir' => 'Consulter les approvisionnements',
        'appros.gerer' => 'Enregistrer et modifier les achats et leurs frais',
        'appros.recevoir' => 'Réceptionner et contrôler les marchandises',
        'appros.payer' => 'Régler les fournisseurs',
        'stock.voir' => 'Consulter le stock et ses mouvements',
        'stock.inventorier' => 'Saisir un inventaire (à faire valider)',
        'stock.ajuster' => 'Valider un inventaire, constater une perte ou un dommage',
        'ventes.voir' => 'Consulter les ventes et commandes',
        'ventes.creer' => 'Enregistrer une vente ou une commande',
        'ventes.annuler' => 'Annuler une vente, contrôler un retour',
        'remises.accorder' => 'Accorder une remise au-delà du plafond des vendeurs',
        'paiements.encaisser' => 'Encaisser un paiement et éditer un reçu',
        'remboursements.faire' => 'Rembourser un client',
        'clients.voir' => 'Consulter les clients',
        'clients.gerer' => 'Créer et modifier les clients',
        'fournisseurs.voir' => 'Consulter les fournisseurs',
        'fournisseurs.gerer' => 'Créer et modifier les fournisseurs',
        'livraisons.voir' => 'Consulter toutes les livraisons',
        'livraisons.gerer' => 'Préparer et affecter les livraisons',
        'livraisons.miennes' => 'Voir et traiter ses propres livraisons (livreur)',
        'reversements.recevoir' => 'Recevoir en caisse l\'argent des livreurs',
        'caisse.voir' => 'Consulter les caisses et leurs mouvements',
        'caisse.gerer' => 'Enregistrer des encaissements et décaissements divers, transférer',
        'caisse.cloturer' => 'Faire la clôture quotidienne',
        'apports.gerer' => 'Enregistrer les apports et retraits du propriétaire',
        'depenses.voir' => 'Consulter les dépenses',
        'depenses.gerer' => 'Enregistrer et payer les dépenses',
        'agents.voir' => 'Consulter les agents et rémunérations',
        'agents.gerer' => 'Gérer les agents, avances et rémunérations',
        'rapports.voir' => 'Consulter les rapports et exporter',
        'parametres.gerer' => 'Régler la boutique, les devises, les caisses',
        'utilisateurs.gerer' => 'Gérer les comptes et leurs rôles',
        'journal.voir' => 'Consulter le journal des modifications',
        'sauvegardes.gerer' => 'Exporter les données de la boutique',
    ];

    /** Permissions de chaque rôle. L'administrateur les a toutes. */
    const MATRICE = [
        'gerant' => [
            'tableau.voir', 'articles.voir', 'articles.gerer', 'couts.voir',
            'appros.voir', 'appros.gerer', 'appros.recevoir', 'appros.payer',
            'stock.voir', 'stock.inventorier', 'stock.ajuster',
            'ventes.voir', 'ventes.creer', 'ventes.annuler', 'remises.accorder', 'paiements.encaisser', 'remboursements.faire',
            'clients.voir', 'clients.gerer', 'fournisseurs.voir', 'fournisseurs.gerer',
            'livraisons.voir', 'livraisons.gerer', 'reversements.recevoir',
            'caisse.voir', 'caisse.gerer', 'caisse.cloturer', 'depenses.voir', 'depenses.gerer',
            'agents.voir',
        ],
        'vendeur' => [
            'tableau.voir', 'articles.voir', 'stock.voir',
            'ventes.voir', 'ventes.creer', 'paiements.encaisser', 'clients.voir', 'clients.gerer',
        ],
        'magasinier' => [
            'tableau.voir', 'articles.voir', 'articles.gerer', 'couts.voir',
            'appros.voir', 'appros.gerer', 'appros.recevoir',
            'stock.voir', 'stock.inventorier', 'fournisseurs.voir', 'fournisseurs.gerer',
        ],
        'livreur' => ['livraisons.miennes'],
    ];

    /** Vrai si l'un des rôles donne au moins une des permissions demandées. */
    public static function accorde(array $roles, array $permissions): bool {
        if (in_array('admin', $roles, true)) {
            return true;
        }
        foreach ($roles as $role) {
            if (array_intersect($permissions, self::MATRICE[$role] ?? [])) {
                return true;
            }
        }
        return false;
    }

    /** Permissions réunies d'un ensemble de rôles (écran Paramètres › Utilisateurs). */
    public static function de(array $roles): array {
        if (in_array('admin', $roles, true)) {
            return array_keys(self::LISTE);
        }
        $toutes = [];
        foreach ($roles as $role) {
            $toutes = array_merge($toutes, self::MATRICE[$role] ?? []);
        }
        return array_values(array_unique($toutes));
    }

    /** « Gérant, Vendeur » */
    public static function libelles(array $roles, bool $courts = true): string {
        $noms = $courts ? self::ROLES_COURTS : self::ROLES;
        return implode(', ', array_map(fn($r) => $noms[$r] ?? $r, $roles));
    }

    /** Rôles valides parmi une saisie (cases cochées). */
    public static function rolesValides($saisie): array {
        return array_values(array_intersect(array_keys(self::ROLES), is_array($saisie) ? $saisie : []));
    }
}

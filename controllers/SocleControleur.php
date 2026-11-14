<?php
/** Services communs à tous les modules : fichiers déposés, recherche d'articles, guide de style, plateforme. */
class SocleControleur {
    /** Sert une photo ou un justificatif à une personne autorisée de la même boutique (?page=fichier&id=…). */
    public function fichier(): void {
        exiger_connexion();
        $piece = Depot::trouver((int) ($_GET['id'] ?? 0));
        if (!$piece) {
            page_introuvable();
        }
        if (!peut(...(Depot::PERMISSIONS[$piece['objet']] ?? ['parametres.gerer']))) {
            refuser_acces();
        }
        // Un livreur n'ouvre que les preuves de ses propres livraisons.
        if ($piece['objet'] === 'livraison' && !peut('livraisons.voir')) {
            $st = bdd()->prepare('SELECT 1 FROM livraisons WHERE id = ? AND boutique_id = ? AND livreur_id = ?');
            $st->execute([$piece['objet_id'], boutique_id(), utilisateur_id()]);
            if (!$st->fetchColumn()) {
                refuser_acces();
            }
        }
        Depot::envoyer($piece);
    }

    /**
     * Recherche d'articles au fil de la saisie, par nom, référence ou code-barres (?page=articles-recherche&q=…) : JSON
     * pour le sélecteur d'articles des ventes, achats et inventaires (assets/js/lignes.js).
     * Les prix d'achat et coûts ne sont renvoyés qu'aux personnes autorisées (couts.voir).
     */
    public function rechercheArticles(): void {
        exiger_permission('articles.voir', 'ventes.creer', 'appros.gerer', 'stock.voir');
        $couts = peut('couts.voir');
        $resultats = [];
        foreach (Stock::rechercher((string) ($_GET['q'] ?? ''), 20) as $v) {
            $resultats[] = [
                'id' => (int) $v['id'], 'article_id' => (int) $v['article_id'], 'reference' => $v['reference'],
                'libelle' => designation_variante($v), 'code_barres' => (string) $v['code_barres'],
                'prix_vente' => (float) $v['prix_vente'], 'prix_achat' => $couts ? (float) $v['prix_achat'] : null,
                'physique' => (int) $v['stock_physique'], 'reserve' => (int) $v['stock_reserve'], 'disponible' => (int) $v['disponible'],
            ];
        }
        repondre_json(['devise' => devise_principale(), 'taux' => taux_du_jour(), 'resultats' => $resultats]);
    }

    /** Guide de style vivant (tous les composants de l'interface), pour les développeurs. */
    public function guide(): void {
        exiger_permission('parametres.gerer');
        vue('guide', [], 'Guide de style');
    }

    /** Administration de la plateforme SaaS : liste des boutiques, suspension et réactivation. */
    public function plateforme(): void {
        $u = exiger_connexion();
        if (empty($u['plateforme'])) {
            refuser_acces();
        }
        if (est_post()) {
            csrf_verifier();
            $id = (int) ($_POST['boutique_id'] ?? 0);
            $statut = (string) ($_POST['statut'] ?? '');
            if (Boutique::trouver($id) && in_array($statut, ['active', 'suspendue'], true)) {
                Boutique::changerStatut($id, $statut);
                Journal::noter('plateforme.boutique.' . $statut, 'boutique', $id);
                flash('succes', $statut === 'active' ? 'Boutique réactivée.' : 'Boutique suspendue : ses comptes ne peuvent plus se connecter.');
            }
            rediriger(url('plateforme'));
        }
        $recherche = recherche_saisie();
        $pagination = pagination(Boutique::compter($recherche));
        vue('plateforme/boutiques', [
            'boutiques' => Boutique::toutes($recherche, $pagination['par_page'], $pagination['decalage']),
            'recherche' => $recherche, 'pagination' => $pagination,
        ], 'Plateforme');
    }
}

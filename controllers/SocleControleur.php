<?php
/** Services communs à tous les modules : fichiers déposés, recherche d'articles, guide de style, plateforme. */
class SocleControleur {
    /** Sert une photo ou un justificatif à une personne autorisée de la même boutique (fichier/<id>). */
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
     * Recherche d'articles au fil de la saisie, par nom, référence ou code-barres (articles-recherche?q=…) : JSON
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
        $this->exigerPlateforme();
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

    /**
     * Statistiques des visites de la plateforme (models/Visite.php) sur une période, comparées à la période précédente
     * de même durée. ?export=csv : les chiffres jour par jour (ou mois par mois).
     */
    public function visites(): void {
        $this->exigerPlateforme();
        $periode = periode_saisie('mois');
        [$du, $au] = [$periode['du'], $periode['au']];
        $courbe = Visite::courbe($du, $au);
        if (($_GET['export'] ?? '') === 'csv') {
            exporter_csv('visites_' . $du . '_' . $au, [$courbe['pas'] === 'mois' ? 'Mois' : 'Jour', 'Visiteurs du site public', 'Comptes actifs', 'Pages vues'],
                         array_map(fn($p) => [$courbe['pas'] === 'mois' ? substr($p['debut'], 0, 7) : $p['debut'], $p['visiteurs'], $p['comptes'], $p['pages_vues']],
                                   $courbe['points']));
        }
        vue('plateforme/visites', [
            'periode' => $periode,
            'totaux' => Visite::totaux($du, $au),
            'precedent' => Visite::totaux(...Visite::periodePrecedente($du, $au)),
            'courbe' => $courbe,
            'pages' => Visite::pages($du, $au),
            'provenances' => Visite::provenances($du, $au),
            'appareils' => Visite::appareils($du, $au),
            'boutiques' => Visite::boutiques($du, $au),
        ], 'Visites');
    }

    /** Pages de l'administrateur de la plateforme : réservées au compte créé par scripts/creer_admin.php. */
    private function exigerPlateforme(): array {
        $u = exiger_connexion();
        if (empty($u['plateforme'])) {
            refuser_acces();
        }
        return $u;
    }
}

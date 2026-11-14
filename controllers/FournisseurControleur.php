<?php
/** Fournisseurs : liste, fiche (approvisionnements et dette envers lui), création, modification, archivage. */
class FournisseurControleur {
    public function liste(): void {
        exiger_permission('fournisseurs.voir');
        $recherche = recherche_saisie();
        $archives = ($_GET['etat'] ?? '') === 'archives';
        $comptes = Fournisseur::compterParEtat($recherche);
        $pagination = pagination($comptes[$archives ? 'archives' : 'actifs']);
        $fournisseurs = Fournisseur::lister($archives, $recherche, $pagination['par_page'], $pagination['decalage']);
        vue('fournisseurs/liste', [
            'fournisseurs' => $fournisseurs, 'dettes' => peut('appros.voir') ? Fournisseur::dettes(array_column($fournisseurs, 'id')) : [],
            'recherche' => $recherche, 'archives' => $archives, 'comptes' => $comptes, 'pagination' => $pagination,
        ], 'Fournisseurs');
    }

    public function fiche(): void {
        exiger_permission('fournisseurs.voir');
        $fournisseur = Fournisseur::trouver((int) ($_GET['id'] ?? 0));
        if (!$fournisseur) {
            page_introuvable();
        }
        $id = (int) $fournisseur['id'];
        // Les achats et la dette ne se montrent qu'à qui peut consulter les approvisionnements.
        $voir_appros = peut('appros.voir');
        $total_appros = Fournisseur::compterAppros($id);
        $pagination = pagination($voir_appros ? $total_appros : 0);
        vue('fournisseurs/fiche', [
            'fournisseur' => $fournisseur, 'voir_appros' => $voir_appros, 'supprimable' => $total_appros === 0,
            'resume' => $voir_appros ? Fournisseur::resume($id) : [],
            'appros' => $voir_appros ? Fournisseur::appros($id, $pagination['par_page'], $pagination['decalage']) : [],
            'pagination' => $pagination,
        ], $fournisseur['nom']);
    }

    public function nouveau(): void {
        exiger_permission('fournisseurs.gerer');
        if (!est_post()) {
            $this->formulaire(null);
            return;
        }
        csrf_verifier();
        try {
            [$deja, $id] = Operation::unique('fournisseur-nouveau', fn() => Fournisseur::enregistrer($_POST));
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('fournisseur-nouveau'));
        }
        if ($deja) {
            flash('info', 'Ce fournisseur était déjà enregistré.');
            rediriger($id ? url('fournisseur', ['id' => $id]) : url('fournisseurs'));
        }
        oublier_saisie();
        flash('succes', 'Fournisseur enregistré.');
        $this->signalerDoublon((int) $id);
        rediriger(url('fournisseur', ['id' => $id]));
    }

    public function modifier(): void {
        exiger_permission('fournisseurs.gerer');
        $fournisseur = Fournisseur::trouver((int) ($_GET['id'] ?? 0));
        if (!$fournisseur) {
            page_introuvable();
        }
        $id = (int) $fournisseur['id'];
        if (!est_post()) {
            $this->formulaire($fournisseur);
            return;
        }
        csrf_verifier();
        try {
            Fournisseur::enregistrer($_POST, $id);
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('fournisseur-modifier', ['id' => $id]));
        }
        oublier_saisie();
        flash('succes', 'Fiche du fournisseur mise à jour.');
        $this->signalerDoublon($id);
        rediriger(url('fournisseur', ['id' => $id]));
    }

    /** Archiver, remettre en service, ou supprimer une fiche qui n'a aucun approvisionnement. */
    public function action(): void {
        exiger_permission('fournisseurs.gerer');
        csrf_verifier();
        $fournisseur = Fournisseur::trouver((int) ($_POST['id'] ?? 0));
        if (!$fournisseur) {
            page_introuvable();
        }
        $id = (int) $fournisseur['id'];
        $retour = url('fournisseur', ['id' => $id]);
        try {
            switch ((string) ($_POST['action'] ?? '')) {
                case 'archiver':
                    Fournisseur::archiver($id, true);
                    flash('succes', 'Fournisseur archivé : il n\'est plus proposé dans les approvisionnements. Son historique est conservé.');
                    break;
                case 'desarchiver':
                    Fournisseur::archiver($id, false);
                    flash('succes', 'Fournisseur remis dans la liste.');
                    break;
                case 'supprimer':
                    Fournisseur::supprimer($id);
                    flash('succes', 'Fiche de « ' . $fournisseur['nom'] . ' » supprimée.');
                    $retour = url('fournisseurs');
                    break;
                default:
                    throw new ErreurMetier('Action inconnue.');
            }
        } catch (ErreurMetier $e) {
            flash('erreur', $e->getMessage());
        }
        rediriger($retour);
    }

    // ------------------------------------------------------------------ Interne

    private function formulaire(?array $fournisseur): void {
        $cle = 'fournisseur-' . ($fournisseur['id'] ?? 'nouveau');
        $saisie = ancienne_saisie();
        oublier_saisie();
        if (($saisie['formulaire'] ?? '') !== $cle) {
            $saisie = null;   // saisie d'un autre formulaire, abandonné en erreur
        }
        $valeurs = [];
        foreach (['nom', 'telephone', 'email', 'adresse', 'notes'] as $champ) {
            $valeurs[$champ] = (string) (is_scalar($saisie[$champ] ?? null) ? $saisie[$champ] : ($fournisseur[$champ] ?? ''));
        }
        if ($saisie === null && $valeurs['telephone'] !== '') {
            $valeurs['telephone'] = telephone_affiche($valeurs['telephone']);
        }
        vue('fournisseurs/formulaire', ['fournisseur' => $fournisseur, 'valeurs' => $valeurs, 'cle_formulaire' => $cle],
            $fournisseur ? 'Modifier le fournisseur' : 'Nouveau fournisseur');
    }

    private function refuser(ErreurMetier $e, string $retour): void {
        garder_saisie();
        foreach (explode("\n", $e->getMessage()) as $message) {
            flash('erreur', $message);
        }
        rediriger($retour);
    }

    /** Deux fiches du même nom : signalé, jamais bloquant. */
    private function signalerDoublon(int $id): void {
        $fournisseur = Fournisseur::trouver($id);
        if ($fournisseur && Fournisseur::parNom($fournisseur['nom'], $id)) {
            flash('alerte', 'Un autre fournisseur s\'appelle déjà « ' . $fournisseur['nom'] . ' ». Vérifiez qu\'il ne s\'agit pas d\'un doublon.');
        }
    }
}

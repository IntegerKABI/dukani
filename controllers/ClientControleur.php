<?php
/** Clients : liste, fiche (coordonnées de livraison, ventes, solde dû), création, modification, archivage, recherche pour la vente. */
class ClientControleur {
    public function liste(): void {
        exiger_permission('clients.voir');
        $recherche = recherche_saisie();
        $archives = ($_GET['etat'] ?? '') === 'archives';
        $comptes = Client::compterParEtat($recherche);
        $pagination = pagination($comptes[$archives ? 'archives' : 'actifs']);
        $clients = Client::lister($archives, $recherche, $pagination['par_page'], $pagination['decalage']);
        vue('clients/liste', [
            'clients' => $clients, 'soldes' => peut('ventes.voir') ? Client::soldes(array_column($clients, 'id')) : [],
            'recherche' => $recherche, 'archives' => $archives, 'comptes' => $comptes, 'pagination' => $pagination,
        ], 'Clients');
    }

    public function fiche(): void {
        exiger_permission('clients.voir');
        $client = Client::trouver((int) ($_GET['id'] ?? 0));
        if (!$client) {
            page_introuvable();
        }
        $id = (int) $client['id'];
        // Les ventes et le solde d'un client ne se montrent qu'à qui peut consulter les ventes.
        $voir_ventes = peut('ventes.voir');
        $total_ventes = Client::compterVentes($id);
        $pagination = pagination($voir_ventes ? $total_ventes : 0);
        vue('clients/fiche', [
            'client' => $client, 'voir_ventes' => $voir_ventes, 'supprimable' => $total_ventes === 0,
            'resume' => $voir_ventes ? Client::resume($id) : [],
            'ventes' => $voir_ventes ? Client::ventes($id, $pagination['par_page'], $pagination['decalage']) : [],
            'pagination' => $pagination,
        ], $client['nom']);
    }

    public function nouveau(): void {
        exiger_permission('clients.gerer');
        if (!est_post()) {
            $this->formulaire(null);
            return;
        }
        csrf_verifier();
        try {
            [$deja, $id] = Operation::unique('client-nouveau', fn() => Client::enregistrer($_POST));
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('client-nouveau'));
        }
        if ($deja) {
            flash('info', 'Ce client était déjà enregistré.');
            rediriger($id ? url('client', ['id' => $id]) : url('clients'));
        }
        oublier_saisie();
        flash('succes', 'Client enregistré.');
        $this->signalerDoublon((int) $id);
        rediriger(url('client', ['id' => $id]));
    }

    public function modifier(): void {
        exiger_permission('clients.gerer');
        $client = Client::trouver((int) ($_GET['id'] ?? 0));
        if (!$client) {
            page_introuvable();
        }
        $id = (int) $client['id'];
        if (!est_post()) {
            $this->formulaire($client);
            return;
        }
        csrf_verifier();
        try {
            Client::enregistrer($_POST, $id);
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('client-modifier', ['id' => $id]));
        }
        oublier_saisie();
        flash('succes', 'Fiche du client mise à jour.');
        $this->signalerDoublon($id);
        rediriger(url('client', ['id' => $id]));
    }

    /** Archiver, remettre en service, ou supprimer une fiche qui n'a aucune vente. */
    public function action(): void {
        exiger_permission('clients.gerer');
        csrf_verifier();
        $client = Client::trouver((int) ($_POST['id'] ?? 0));
        if (!$client) {
            page_introuvable();
        }
        $id = (int) $client['id'];
        $retour = url('client', ['id' => $id]);
        try {
            switch ((string) ($_POST['action'] ?? '')) {
                case 'archiver':
                    Client::archiver($id, true);
                    flash('succes', 'Client archivé : il n\'est plus proposé dans les ventes. Ses ventes passées sont conservées.');
                    break;
                case 'desarchiver':
                    Client::archiver($id, false);
                    flash('succes', 'Client remis dans la liste.');
                    break;
                case 'supprimer':
                    Client::supprimer($id);
                    flash('succes', 'Fiche de « ' . $client['nom'] . ' » supprimée.');
                    $retour = url('clients');
                    break;
                default:
                    throw new ErreurMetier('Action inconnue.');
            }
        } catch (ErreurMetier $e) {
            flash('erreur', $e->getMessage());
        }
        rediriger($retour);
    }

    /**
     * Recherche au fil de la saisie pour le formulaire de vente (?page=clients-recherche&q=…) :
     * JSON {resultats: [{id, nom, telephone, telephone_affiche, adresse, commune, quartier, repere}]}.
     */
    public function recherche(): void {
        exiger_permission('clients.voir', 'ventes.creer');
        $resultats = [];
        foreach (Client::rechercher((string) ($_GET['q'] ?? ''), 10) as $c) {
            $resultats[] = ['id' => (int) $c['id'], 'nom' => $c['nom'], 'telephone' => $c['telephone'],
                            'telephone_affiche' => telephone_affiche($c['telephone']), 'adresse' => $c['adresse'],
                            'commune' => $c['commune'], 'quartier' => $c['quartier'], 'repere' => $c['repere']];
        }
        repondre_json(['resultats' => $resultats]);
    }

    // ------------------------------------------------------------------ Interne

    private function formulaire(?array $client): void {
        $cle = 'client-' . ($client['id'] ?? 'nouveau');
        $saisie = ancienne_saisie();
        oublier_saisie();
        if (($saisie['formulaire'] ?? '') !== $cle) {
            $saisie = null;   // saisie d'un autre formulaire, abandonné en erreur
        }
        $valeurs = [];
        foreach (['nom', 'telephone', 'email', 'adresse', 'commune', 'quartier', 'repere', 'notes'] as $champ) {
            $valeurs[$champ] = (string) (is_scalar($saisie[$champ] ?? null) ? $saisie[$champ] : ($client[$champ] ?? ''));
        }
        if ($saisie === null && $valeurs['telephone'] !== '') {
            $valeurs['telephone'] = telephone_affiche($valeurs['telephone']);
        }
        vue('clients/formulaire', ['client' => $client, 'valeurs' => $valeurs, 'cle_formulaire' => $cle], $client ? 'Modifier le client' : 'Nouveau client');
    }

    private function refuser(ErreurMetier $e, string $retour): void {
        garder_saisie();
        foreach (explode("\n", $e->getMessage()) as $message) {
            flash('erreur', $message);
        }
        rediriger($retour);
    }

    /** Même numéro qu'un autre client : signalé, jamais bloquant (un téléphone peut servir à toute une famille). */
    private function signalerDoublon(int $id): void {
        $client = Client::trouver($id);
        $autre = $client && $client['telephone'] !== '' ? Client::parTelephone($client['telephone'], $id) : null;
        if ($autre) {
            flash('alerte', 'Le numéro ' . telephone_affiche($client['telephone']) . ' est aussi celui de « ' . $autre['nom'] . ' ». Vérifiez qu\'il ne s\'agit pas de la même personne.');
        }
    }
}

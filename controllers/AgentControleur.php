<?php
/**
 * Agents et rémunérations : liste, fiche, création et modification, avances, rémunérations par période, règlements.
 * Suivi simple, sans moteur de paie. Une avance sort de la caisse une fois ; elle est ensuite imputée, jamais repayée.
 */
class AgentControleur {
    public function liste(): void {
        exiger_permission('agents.voir');
        $recherche = recherche_saisie();
        $etat = in_array($_GET['etat'] ?? '', ['actifs', 'inactifs'], true) ? (string) $_GET['etat'] : null;
        vue('agents/liste', [
            'agents' => Agent::lister($recherche, $etat), 'comptes' => Agent::comptes(), 'recherche' => $recherche, 'etat' => $etat,
        ], 'Agents');
    }

    /** Fiche : identité, situation par devise, avances, rémunérations par période, décaissements, justificatifs. */
    public function fiche(): void {
        exiger_permission('agents.voir');
        $agent = Agent::trouver((int) ($_GET['id'] ?? 0));
        if (!$agent) {
            page_introuvable();
        }
        $id = (int) $agent['id'];
        $avances = Agent::avances($id);
        vue('agents/fiche', [
            'agent' => $agent, 'soldes' => Agent::soldes($id), 'avances' => $avances,
            'pieces_avances' => Depot::premieres('avance', array_column($avances, 'id')),
            'remunerations' => Remuneration::deAgent($id), 'decaissements' => Agent::decaissements($id),
            'pieces' => Depot::liste('agent', $id),
            'caisses' => peut('agents.gerer') ? Tresorerie::caisses() : [],
            'periode_proposee' => Remuneration::periodeProposee($agent['periodicite']),
        ], $agent['nom']);
        oublier_saisie();
    }

    public function nouveau(): void {
        exiger_permission('agents.gerer');
        if (!est_post()) {
            vue('agents/formulaire', ['agent' => null, 'comptes' => Utilisateur::tous()], 'Nouvel agent');
            oublier_saisie();
            return;
        }
        csrf_verifier();
        $id = $this->tenter(fn() => Agent::enregistrer($_POST), url('agent-nouveau'));
        oublier_saisie();
        flash('succes', 'Agent enregistré.');
        rediriger(url('agent', ['id' => $id]));
    }

    public function modifier(): void {
        exiger_permission('agents.gerer');
        $agent = Agent::trouver((int) ($_GET['id'] ?? 0));
        if (!$agent) {
            page_introuvable();
        }
        $id = (int) $agent['id'];
        if (!est_post()) {
            vue('agents/formulaire', ['agent' => $agent, 'comptes' => Utilisateur::tous()], 'Modifier ' . $agent['nom']);
            oublier_saisie();
            return;
        }
        csrf_verifier();
        $this->tenter(fn() => Agent::enregistrer($_POST, $id), url('agent-modifier', ['id' => $id]));
        oublier_saisie();
        flash('succes', 'Fiche de l\'agent mise à jour.');
        rediriger(url('agent', ['id' => $id]));
    }

    /**
     * POST depuis la fiche d'un agent ou d'une rémunération : avance, remuneration (constater une période), imputer
     * (avances non imputées), payer (reste d'une rémunération), corriger, joindre (justificatif), activer, desactiver.
     */
    public function action(): void {
        exiger_permission('agents.gerer');
        csrf_verifier();
        $action = (string) ($_POST['action'] ?? '');
        $jeton = (string) ($_POST['jeton'] ?? '');

        // Actions portées par une rémunération.
        if (in_array($action, ['imputer', 'payer', 'corriger'], true)) {
            $id = (int) ($_POST['remuneration_id'] ?? 0);
            if (!Remuneration::trouver($id)) {
                page_introuvable();
            }
            $retour = url('remuneration', ['id' => $id]);
            if ($action === 'imputer') {
                $imputees = $this->tenter(fn() => Remuneration::imputerAvances($id), $retour);
                flash($imputees > 0 ? 'succes' : 'info', $imputees > 0 ? 'Avances imputées sur cette rémunération, sans mouvement de caisse.'
                    : 'Aucune avance à imputer dans la devise de cette rémunération.');
            } elseif ($action === 'corriger') {
                $this->tenter(fn() => Remuneration::corriger($id, $_POST), $retour);
                flash('succes', 'Rémunération corrigée.');
            } else {
                $montant = montant_saisi($_POST['montant'] ?? '');
                $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
                if ($montant === null || $montant <= 0 || !$date) {
                    flash('erreur', !$date ? 'La date du paiement n\'est pas valide.' : 'Indiquez un montant supérieur à zéro.');
                    garder_saisie();
                    rediriger($retour);
                }
                [$deja] = $this->tenter(fn() => Operation::unique('remuneration-paiement', function () use ($id, $montant, $date, $jeton) {
                    $mouvement = Remuneration::payer($id, $montant, (int) ($_POST['caisse_id'] ?? 0), [
                        'jeton' => $jeton, 'date' => $date, 'taux' => montant_saisi($_POST['taux'] ?? ''), 'motif' => $_POST['motif'] ?? '',
                    ]);
                    Depot::enregistrerEnvois('justificatif', 'remuneration', $id);
                    return $mouvement;
                }), $retour);
                flash($deja ? 'info' : 'succes', $deja ? 'Ce paiement était déjà enregistré.' : 'Paiement enregistré.');
            }
            oublier_saisie();
            rediriger($retour);
        }

        // Justificatif : sur l'agent, sur une de ses avances ou sur une de ses rémunérations.
        if ($action === 'joindre') {
            $objet = (string) ($_POST['objet'] ?? '');
            $objet_id = (int) ($_POST['objet_id'] ?? 0);
            $cible = match ($objet) {
                'agent' => Agent::trouver($objet_id),
                'avance' => Agent::trouverAvance($objet_id),
                'remuneration' => Remuneration::trouver($objet_id),
                default => null,
            };
            if (!$cible) {
                page_introuvable();
            }
            $retour = $objet === 'remuneration' ? url('remuneration', ['id' => $objet_id])
                    : url('agent', ['id' => $objet === 'agent' ? $objet_id : (int) $cible['agent_id']]);
            $nombre = $this->tenter(fn() => Depot::enregistrerEnvois('justificatif', $objet, $objet_id), $retour);
            flash($nombre ? 'succes' : 'erreur', $nombre ? 'Justificatif ajouté.' : 'Choisissez d\'abord un fichier (photo ou PDF).');
            rediriger($retour);
        }

        // Actions portées par l'agent.
        $agent_id = (int) ($_POST['agent_id'] ?? 0);
        if (!Agent::trouver($agent_id)) {
            page_introuvable();
        }
        $retour = url('agent', ['id' => $agent_id]);
        switch ($action) {
            case 'avance':
                $montant = montant_saisi($_POST['montant'] ?? '');
                $date = trim((string) ($_POST['date'] ?? '')) === '' ? date('Y-m-d') : date_saisie($_POST['date']);
                if ($montant === null || $montant <= 0 || !$date) {
                    flash('erreur', !$date ? 'La date de l\'avance n\'est pas valide.' : 'Indiquez un montant supérieur à zéro.');
                    garder_saisie();
                    rediriger($retour);
                }
                [$deja] = $this->tenter(fn() => Operation::unique('avance', function () use ($agent_id, $montant, $date) {
                    $id = Agent::avancer($agent_id, $montant, (string) ($_POST['devise'] ?? ''), (int) ($_POST['caisse_id'] ?? 0), [
                        'date' => $date, 'motif' => $_POST['motif'] ?? '', 'taux' => montant_saisi($_POST['taux'] ?? ''),
                    ]);
                    Depot::enregistrerEnvois('justificatif', 'avance', $id);
                    return $id;
                }), $retour);
                flash($deja ? 'info' : 'succes', $deja ? 'Cette avance était déjà enregistrée.'
                    : 'Avance enregistrée et décaissée. Elle sera déduite de la prochaine rémunération dans la même devise.');
                break;

            case 'remuneration':
                $donnees = ['taux' => montant_saisi($_POST['taux'] ?? '')] + array_intersect_key($_POST, array_flip(['periode', 'base', 'primes', 'commissions', 'retenues', 'devise', 'notes']));
                [$deja, $id] = $this->tenter(fn() => Operation::unique('remuneration', fn() => Remuneration::creer($agent_id, $donnees)), $retour);
                oublier_saisie();
                flash($deja ? 'info' : 'succes', $deja ? 'Cette rémunération était déjà enregistrée.' : 'Rémunération constatée. Les avances de même devise en sont déduites.');
                rediriger($id ? url('remuneration', ['id' => (int) $id]) : $retour);

            case 'activer':
            case 'desactiver':
                $this->tenter(fn() => Agent::activer($agent_id, $action === 'activer'), $retour);
                flash('succes', $action === 'activer' ? 'Agent réactivé.' : 'Agent désactivé : son historique est conservé.');
                break;

            default:
                page_introuvable();
        }
        oublier_saisie();
        rediriger($retour);
    }

    /** Fiche d'une rémunération : total dû, avances imputées, règlements, reste à payer, justificatifs. */
    public function remuneration(): void {
        exiger_permission('agents.voir');
        $r = Remuneration::trouver((int) ($_GET['id'] ?? 0));
        if (!$r) {
            page_introuvable();
        }
        $id = (int) $r['id'];
        vue('agents/remuneration', [
            'r' => $r, 'reste' => Remuneration::reste($r), 'avances' => Remuneration::avances($id),
            'imputables' => Remuneration::avancesImputables($r),
            'reglements' => Tresorerie::mouvementsDe('remuneration', $id),
            'pieces' => Depot::liste('remuneration', $id),
            'caisses' => peut('agents.gerer') ? Tresorerie::caisses() : [],
        ], 'Rémunération ' . $r['periode']);
        oublier_saisie();
    }

    /**
     * Exécute une écriture ; si une règle de gestion la refuse, revient à $retour avec le message et la saisie
     * (comme index.php, mais vers une page connue : le retour ne dépend pas de l'en-tête Referer).
     */
    private function tenter(callable $f, string $retour) {
        try {
            return $f();
        } catch (ErreurMetier $e) {
            if (bdd()->inTransaction()) {
                bdd()->rollBack();
            }
            garder_saisie();
            flash('erreur', $e->getMessage());
            rediriger($retour);
        }
    }
}

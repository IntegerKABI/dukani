<?php
/** Comptes : page d'accueil publique, création d'une boutique, connexion, déconnexion, profil. */
class CompteControleur {
    public function accueil(): void {
        if (utilisateur()) {
            rediriger(page_d_accueil());
        }
        vue('accueil', [], '');
    }

    /** « Créer ma boutique » : crée la boutique et le compte de son propriétaire (rôle admin). */
    public function inscription(): void {
        if (utilisateur()) {
            rediriger(page_d_accueil());
        }
        if (!config('inscriptions_ouvertes')) {
            flash('info', 'La création de boutiques est fermée sur cette installation. Demandez un compte au propriétaire.');
            rediriger(url('connexion'));
        }
        if (!est_post()) {
            vue('compte/inscription', [], 'Créer ma boutique');
            return;
        }
        csrf_verifier();
        garder_saisie(['boutique', 'ville', 'devise', 'nom', 'telephone', 'email']);
        // Chaque essai compte : freine la création de boutiques en masse et la recherche des numéros déjà inscrits.
        if (!Limiteur::essai('inscription', Limiteur::ip(), 10, 60)) {
            flash('erreur', 'Trop de créations depuis cette connexion. Réessayez dans une heure.');
            rediriger(url('inscription'));
        }

        $boutique = texte_saisi($_POST['boutique'] ?? '', 120);
        $ville = texte_saisi($_POST['ville'] ?? '', 80);
        $devise = devise_valide($_POST['devise'] ?? '') ? $_POST['devise'] : 'USD';
        $nom = texte_saisi($_POST['nom'] ?? '', 120);
        $telephone = normaliser_telephone((string) ($_POST['telephone'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? ''))) ?: null;
        $mdp = (string) ($_POST['mot_de_passe'] ?? '');

        $erreurs = [];
        if (mb_strlen($boutique) < 2) {
            $erreurs[] = 'Indiquez le nom de votre boutique.';
        }
        if (mb_strlen($nom) < 3) {
            $erreurs[] = 'Indiquez votre nom complet.';
        }
        if (!$telephone) {
            $erreurs[] = 'Le numéro de téléphone n\'est pas valide (exemple : 097 65 26 633).';
        } elseif (Utilisateur::telephoneExiste($telephone)) {
            $erreurs[] = 'Ce numéro a déjà un compte : connectez-vous.';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'L\'adresse e-mail n\'est pas valide.';
        } elseif ($email && Utilisateur::emailExiste($email)) {
            $erreurs[] = 'Cette adresse e-mail a déjà un compte : connectez-vous.';
        }
        if ($erreur_mdp = Utilisateur::erreurMotDePasse($mdp, 8, (string) $telephone)) {
            $erreurs[] = $erreur_mdp;
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            rediriger(url('inscription'));
        }

        [, $utilisateur_id] = Boutique::creer($boutique, $ville, $devise, $nom, $telephone, $email, $mdp);
        oublier_saisie();
        Utilisateur::connecter(Utilisateur::trouver($utilisateur_id));
        Journal::noter('boutique.creer', 'boutique', boutique_id(), ['nom' => $boutique]);
        flash('succes', 'Bienvenue ' . explode(' ', $nom)[0] . ' : votre boutique « ' . $boutique . ' » est prête. Commencez par vos articles.');
        rediriger(page_d_accueil());
    }

    public function connexion(): void {
        if (utilisateur()) {
            rediriger(page_d_accueil());
        }
        if (!est_post()) {
            vue('compte/connexion', [], 'Connexion');
            return;
        }
        csrf_verifier();
        garder_saisie(['identifiant']);
        $identifiant = (string) ($_POST['identifiant'] ?? '');
        $compte = normaliser_telephone($identifiant) ?? strtolower(trim($identifiant));
        // Force brute : 8 essais par compte ET par adresse en 15 minutes, comptés avant la vérification (des envois
        // simultanés ne passent pas ensemble). Le blocage dur porte sur le couple compte + adresse : un inconnu qui
        // connaît le numéro du propriétaire (imprimé sur les reçus) ne peut pas lui fermer sa propre boutique.
        // Plafonds plus larges, sur les échecs seuls : 100 par compte et par heure, 30 par adresse en 15 minutes.
        $cle = $compte . '|' . Limiteur::ip();
        if (Limiteur::depasse('connexion-ip', Limiteur::ip(), 30, 15) || Limiteur::depasse('connexion-compte', $compte, 100, 60)
            || !Limiteur::essai('connexion', $cle, 8, 15)) {
            flash('erreur', 'Trop de tentatives de connexion. Patientez 15 minutes.');
            rediriger(url('connexion'));
        }
        $u = Utilisateur::parIdentifiant($identifiant);
        if (!Utilisateur::verifierMotDePasse($u, (string) ($_POST['mot_de_passe'] ?? ''))) {
            Limiteur::noter('connexion-compte', $compte);
            Limiteur::noter('connexion-ip', Limiteur::ip());
            flash('erreur', 'Identifiant ou mot de passe incorrect.');
            rediriger(url('connexion'));
        }
        if (!$u['actif']) {
            flash('erreur', 'Ce compte a été désactivé. Adressez-vous au propriétaire de la boutique.');
            rediriger(url('connexion'));
        }
        if ($u['boutique_id'] !== null && (Boutique::trouver((int) $u['boutique_id'])['statut'] ?? '') !== 'active') {
            flash('erreur', 'Cette boutique est suspendue. Contactez l\'administrateur de la plateforme.');
            rediriger(url('connexion'));
        }
        Limiteur::effacer('connexion', $cle);
        oublier_saisie();
        Utilisateur::connecter($u);
        Journal::noter('connexion', 'utilisateur', (int) $u['id']);
        rediriger(page_d_accueil());
    }

    public function deconnexion(): void {
        csrf_verifier();
        Utilisateur::deconnecter();
        flash('info', 'Vous êtes déconnecté.');
        rediriger(url('connexion'));
    }

    /** Mon compte : nom, numéro, e-mail et mot de passe de la personne connectée. */
    public function profil(): void {
        $s = exiger_connexion();
        $u = Utilisateur::trouver((int) $s['id']);
        if (!est_post()) {
            vue('compte/profil', ['compte' => $u], 'Mon compte');
            return;
        }
        csrf_verifier();
        $action = (string) ($_POST['action'] ?? 'profil');
        // Toute modification du compte redemande le mot de passe actuel (5 essais par 15 minutes).
        if (!Limiteur::essai('profil', (string) $u['id'], 5, 15)) {
            flash('erreur', 'Trop d\'essais. Patientez 15 minutes.');
            rediriger(url('profil'));
        }
        if (!Utilisateur::verifierMotDePasse($u, (string) ($_POST['mot_de_passe_actuel'] ?? ''))) {
            flash('erreur', 'Le mot de passe actuel est incorrect.');
            rediriger(url('profil'));
        }
        Limiteur::effacer('profil', (string) $u['id']);
        if ($action === 'mot_de_passe') {
            $nouveau = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
            if ($erreur = Utilisateur::erreurMotDePasse($nouveau, 8, $u['telephone'])) {
                flash('erreur', $erreur);
                rediriger(url('profil'));
            }
            if (!empty($u['mdp_provisoire']) && password_verify($nouveau, $u['mot_de_passe'])) {
                flash('erreur', 'Choisissez un mot de passe différent du mot de passe provisoire.');
                rediriger(url('profil'));
            }
            Utilisateur::changerMotDePasse((int) $u['id'], $nouveau);
            Utilisateur::connecter(Utilisateur::trouver((int) $u['id']));   // garde cette session, ferme les autres
            Journal::noter('compte.mot_de_passe', 'utilisateur', (int) $u['id']);
            flash('succes', 'Mot de passe modifié. Les autres appareils ont été déconnectés.');
            rediriger(url('profil'));
        }
        $nom = texte_saisi($_POST['nom'] ?? '', 120);
        $telephone = normaliser_telephone((string) ($_POST['telephone'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? ''))) ?: null;
        $erreurs = [];
        if (mb_strlen($nom) < 3) {
            $erreurs[] = 'Indiquez votre nom complet.';
        }
        if (!$telephone) {
            $erreurs[] = 'Le numéro de téléphone n\'est pas valide.';
        } elseif (Utilisateur::telephoneExiste($telephone, (int) $u['id'])) {
            $erreurs[] = 'Ce numéro est déjà utilisé par un autre compte.';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'L\'adresse e-mail n\'est pas valide.';
        } elseif ($email && Utilisateur::emailExiste($email, (int) $u['id'])) {
            $erreurs[] = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
        }
        if ($erreurs) {
            foreach ($erreurs as $m) {
                flash('erreur', $m);
            }
            rediriger(url('profil'));
        }
        Utilisateur::mettreAJourProfil((int) $u['id'], $nom, $telephone, $email);
        Journal::noter('compte.profil', 'utilisateur', (int) $u['id']);
        flash('succes', 'Votre compte est à jour.');
        rediriger(url('profil'));
    }

    public function horsLigne(): void {
        vue('hors_ligne', [], 'Hors connexion');
    }
}

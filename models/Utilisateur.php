<?php
class Utilisateur {
    /** Secondes sans activité au bout desquelles la session est fermée (aussi session.gc_maxlifetime dans index.php) : une journée de boutique. */
    const INACTIVITE = 28800;

    /** Mots de passe trop courants, refusés à la création et au changement (comparés en minuscules). */
    const MOTS_DE_PASSE_COURANTS = ['123456', '1234567', '12345678', '123456789', '1234567890', '0123456789', '654321',
        '987654321', '123123', '112233', '121212', '123321', 'abc123', 'azerty', 'azerty123', 'azertyuiop', 'qwerty',
        'qwerty123', 'password', 'motdepasse', 'iloveyou', 'bonjour', 'jesus', 'congo', 'bukavu', 'boutique', 'dukani'];

    /** Recherche par numéro de téléphone ou par e-mail (identifiants de connexion, uniques sur toute la plateforme). */
    public static function parIdentifiant(string $identifiant): ?array {
        $identifiant = trim($identifiant);
        if (str_contains($identifiant, '@')) {
            $st = bdd()->prepare('SELECT * FROM utilisateurs WHERE email = ?');
            $st->execute([strtolower($identifiant)]);
        } else {
            $st = bdd()->prepare('SELECT * FROM utilisateurs WHERE telephone = ?');
            $st->execute([normaliser_telephone($identifiant) ?? '']);
        }
        return $st->fetch() ?: null;
    }

    public static function telephoneExiste(string $telephone, int $sauf_id = 0): bool {
        $st = bdd()->prepare('SELECT 1 FROM utilisateurs WHERE telephone = ? AND id <> ?');
        $st->execute([$telephone, $sauf_id]);
        return (bool) $st->fetchColumn();
    }

    public static function emailExiste(string $email, int $sauf_id = 0): bool {
        $st = bdd()->prepare('SELECT 1 FROM utilisateurs WHERE email = ? AND id <> ?');
        $st->execute([$email, $sauf_id]);
        return (bool) $st->fetchColumn();
    }

    /**
     * $boutique_id null et $plateforme true : administrateur de la plateforme.
     * $provisoire = true : compte créé par un administrateur pour quelqu'un d'autre (mot de passe à changer à la première connexion).
     */
    public static function creer(?int $boutique_id, string $nom, string $telephone, ?string $email, string $mot_de_passe,
                                 array $roles, bool $plateforme = false, bool $provisoire = false): int {
        $st = bdd()->prepare('INSERT INTO utilisateurs (boutique_id, nom_complet, telephone, email, mot_de_passe, mdp_provisoire, roles, plateforme)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([$boutique_id, $nom, $telephone, $email ?: null, password_hash($mot_de_passe, PASSWORD_DEFAULT), (int) $provisoire,
                      implode(',', Permission::rolesValides($roles)), (int) $plateforme]);
        return (int) bdd()->lastInsertId();
    }

    /** Compte par identifiant, sans filtre de boutique : réservé à la session et aux scripts. */
    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM utilisateurs WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Compte de la boutique en cours (écrans Paramètres › Utilisateurs) : jamais celui d'une autre boutique. */
    public static function deLaBoutique(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM utilisateurs WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Comptes de la boutique en cours ; $role : seulement ceux qui ont ce rôle (ex. 'livreur'). */
    public static function tous(?string $role = null, bool $actifs_seulement = false): array {
        $sql = 'SELECT id, nom_complet, telephone, email, roles, actif, cree_le, derniere_connexion FROM utilisateurs WHERE boutique_id = ?';
        $valeurs = [boutique_id()];
        if ($role !== null) {
            $sql .= ' AND FIND_IN_SET(?, roles)';
            $valeurs[] = $role;
        }
        if ($actifs_seulement) {
            $sql .= ' AND actif = 1';
        }
        $st = bdd()->prepare($sql . ' ORDER BY actif DESC, nom_complet');
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    /** Livreurs actifs de la boutique (affectation d'une livraison). */
    public static function livreurs(): array {
        return self::tous('livreur', true);
    }

    public static function roles(array $u): array {
        return array_values(array_filter(explode(',', (string) ($u['roles'] ?? ''))));
    }

    public static function mettreAJour(int $id, string $nom, string $telephone, ?string $email, array $roles, bool $actif): void {
        bdd()->prepare('UPDATE utilisateurs SET nom_complet = ?, telephone = ?, email = ?, roles = ?, actif = ? WHERE id = ? AND boutique_id = ?')
             ->execute([$nom, $telephone, $email ?: null, implode(',', Permission::rolesValides($roles)), (int) $actif, $id, boutique_id()]);
    }

    public static function mettreAJourProfil(int $id, string $nom, string $telephone, ?string $email): void {
        bdd()->prepare('UPDATE utilisateurs SET nom_complet = ?, telephone = ?, email = ? WHERE id = ?')
             ->execute([$nom, $telephone, $email ?: null, $id]);
    }

    /** Nombre d'administrateurs actifs de la boutique : le dernier ne peut être ni désactivé ni rétrogradé. */
    public static function compterAdmins(): int {
        $st = bdd()->prepare("SELECT COUNT(*) FROM utilisateurs WHERE boutique_id = ? AND actif = 1 AND FIND_IN_SET('admin', roles)");
        $st->execute([boutique_id()]);
        return (int) $st->fetchColumn();
    }

    /** Message d'erreur si le mot de passe est trop faible, sinon null. */
    public static function erreurMotDePasse(string $mot_de_passe, int $minimum = 8, string $telephone = ''): ?string {
        $chiffres = preg_replace('/\D+/', '', $mot_de_passe);
        if (mb_strlen($mot_de_passe) < $minimum) {
            return "Le mot de passe doit contenir au moins $minimum caractères.";
        }
        if (strlen($mot_de_passe) > 72) {
            return 'Le mot de passe ne doit pas dépasser 72 caractères.';
        }
        if (in_array(mb_strtolower($mot_de_passe), self::MOTS_DE_PASSE_COURANTS, true)
            || preg_match('/^(.)\1+$/u', $mot_de_passe)
            || ($telephone !== '' && $chiffres === $mot_de_passe && str_contains($telephone, $chiffres))) {
            return 'Ce mot de passe est trop facile à deviner (suite de chiffres, numéro de téléphone…). Choisissez-en un autre.';
        }
        return null;
    }

    /** Vérifie le mot de passe ; sans compte, un calcul équivalent garde le même temps de réponse. */
    public static function verifierMotDePasse(?array $u, string $mot_de_passe): bool {
        if (!$u) {
            password_hash($mot_de_passe, PASSWORD_DEFAULT);
            return false;
        }
        if (!password_verify($mot_de_passe, $u['mot_de_passe'])) {
            return false;
        }
        if (password_needs_rehash($u['mot_de_passe'], PASSWORD_DEFAULT)) {
            // Même mot de passe, hachage plus récent : son caractère provisoire ne change pas.
            bdd()->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')
                 ->execute([password_hash($mot_de_passe, PASSWORD_DEFAULT), $u['id']]);
        }
        return true;
    }

    /**
     * $provisoire = true : mot de passe donné par un administrateur (réinitialisation). La personne devra le remplacer à
     * sa prochaine connexion, pour que personne d'autre qu'elle ne connaisse son mot de passe (le journal dit qui a fait quoi).
     */
    public static function changerMotDePasse(int $id, string $mot_de_passe, bool $provisoire = false): void {
        bdd()->prepare('UPDATE utilisateurs SET mot_de_passe = ?, mdp_provisoire = ? WHERE id = ?')
             ->execute([password_hash($mot_de_passe, PASSWORD_DEFAULT), (int) $provisoire, $id]);
    }

    /** Ouvre la session ; seules les données utiles à l'affichage et aux contrôles y sont gardées. */
    public static function connecter(array $u): void {
        session_regenerate_id(true);
        unset($_SESSION['csrf']);   // nouveau jeton CSRF pour la session connectée
        $_SESSION['utilisateur'] = [
            'id' => (int) $u['id'], 'nom' => $u['nom_complet'], 'telephone' => $u['telephone'], 'roles' => self::roles($u),
            'boutique_id' => $u['boutique_id'] !== null ? (int) $u['boutique_id'] : null, 'plateforme' => (bool) $u['plateforme'],
            'mdp_provisoire' => !empty($u['mdp_provisoire']), 'empreinte' => self::empreinte($u), 'actif_le' => time(),
        ];
        bdd()->prepare('UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = ?')->execute([$u['id']]);
    }

    public static function deconnecter(): void {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /**
     * À chaque requête : ferme la session après INACTIVITE secondes sans activité, si le compte n'existe plus, est
     * désactivé, a changé de mot de passe (les autres appareils sont alors déconnectés) ou si la boutique est suspendue.
     * Les rôles sont relus en base : un compte dont on retire un rôle perd ses accès tout de suite.
     */
    public static function verifierSession(): void {
        $s = $_SESSION['utilisateur'] ?? null;
        if (!$s) {
            return;
        }
        $u = time() - (int) ($s['actif_le'] ?? 0) <= self::INACTIVITE ? self::trouver((int) $s['id']) : null;
        $motif = 'Votre session a expiré. Reconnectez-vous pour continuer.';
        if ($u && !$u['actif']) {
            $u = null;
            $motif = 'Ce compte a été désactivé. Adressez-vous au propriétaire de la boutique.';
        }
        if ($u && $u['boutique_id'] !== null) {
            $boutique = Boutique::trouver((int) $u['boutique_id']);
            if (!$boutique || $boutique['statut'] !== 'active') {
                $u = null;
                $motif = 'Cette boutique est suspendue. Contactez l\'administrateur de la plateforme.';
            }
        }
        if (!$u || !hash_equals((string) ($s['empreinte'] ?? ''), self::empreinte($u))) {
            self::deconnecter();
            flash('info', $motif);
            return;
        }
        $_SESSION['utilisateur'] = ['nom' => $u['nom_complet'], 'telephone' => $u['telephone'], 'roles' => self::roles($u),
                                    'boutique_id' => $u['boutique_id'] !== null ? (int) $u['boutique_id'] : null,
                                    'plateforme' => (bool) $u['plateforme'], 'mdp_provisoire' => !empty($u['mdp_provisoire']),
                                    'actif_le' => time()] + $s;
    }

    /** Change dès que le mot de passe change (le hachage est salé) ; seule son empreinte va dans la session. */
    private static function empreinte(array $u): string {
        return hash('sha256', $u['mot_de_passe']);
    }
}

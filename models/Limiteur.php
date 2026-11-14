<?php
/**
 * Limite le nombre d'essais (connexion, inscription) par action et par valeur (adresse IP, numéro…)
 * sur une fenêtre de temps. Les valeurs ne sont gardées qu'en empreinte SHA-256, effacées après un jour.
 */
class Limiteur {
    /** Vrai si $valeur a déjà fait $maximum essais de $action dans les $minutes dernières minutes. */
    public static function depasse(string $action, string $valeur, int $maximum, int $minutes): bool {
        $st = bdd()->prepare('SELECT COUNT(*) FROM tentatives WHERE cle = ? AND cree_le > NOW() - INTERVAL ? MINUTE');
        $st->execute([self::cle($action, $valeur), $minutes]);
        return (int) $st->fetchColumn() >= $maximum;
    }

    /**
     * Compte un essai et dit s'il est permis, en un seul geste protégé par un verrou : des requêtes simultanées ne
     * peuvent pas toutes passer la vérification avant que la première soit notée. À appeler AVANT de vérifier le mot
     * de passe ou le code ; en cas de succès, effacer() remet le compteur à zéro. Renvoie false quand la limite est atteinte.
     */
    public static function essai(string $action, string $valeur, int $maximum, int $minutes): bool {
        $verrou = 'dukani-' . substr(self::cle($action, $valeur), 0, 48);
        bdd()->prepare('SELECT GET_LOCK(?, 10)')->execute([$verrou]);
        try {
            if (self::depasse($action, $valeur, $maximum, $minutes)) {
                return false;
            }
            self::noter($action, $valeur);
            return true;
        } finally {
            bdd()->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]);
        }
    }

    public static function noter(string $action, string $valeur): void {
        bdd()->prepare('INSERT INTO tentatives (cle) VALUES (?)')->execute([self::cle($action, $valeur)]);
        if (mt_rand(1, 50) === 1) {
            bdd()->exec('DELETE FROM tentatives WHERE cree_le < NOW() - INTERVAL 1 DAY');
            bdd()->exec('DELETE FROM jetons_operation WHERE cree_le < NOW() - INTERVAL 30 DAY');
        }
    }

    /** Oublie les essais de $valeur pour $action (ex. après une connexion réussie). */
    public static function effacer(string $action, string $valeur): void {
        bdd()->prepare('DELETE FROM tentatives WHERE cle = ?')->execute([self::cle($action, $valeur)]);
    }

    /** Adresse IP du visiteur (REMOTE_ADDR : X-Forwarded-For est choisi par le client, donc falsifiable). */
    public static function ip(): string {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue');
    }

    private static function cle(string $action, string $valeur): string {
        return hash('sha256', $action . ':' . $valeur);
    }
}

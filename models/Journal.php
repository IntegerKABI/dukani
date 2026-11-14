<?php
/**
 * Journal des modifications sensibles : qui a fait quoi, quand, sur quoi. Jamais modifié.
 * À appeler pour : prix modifiés, annulations, remboursements, ajustements de stock, clôtures, comptes et rôles,
 * réglages de la boutique, connexions.
 */
class Journal {
    /** $details : tableau libre (avant/après, motif, montants), enregistré en JSON. */
    public static function noter(string $action, string $objet = '', ?int $objet_id = null, array $details = []): void {
        $u = utilisateur();
        bdd()->prepare('INSERT INTO journal (boutique_id, utilisateur_id, action, objet, objet_id, details, ip) VALUES (?, ?, ?, ?, ?, ?, ?)')
             ->execute([$u['boutique_id'] ?? ($GLOBALS['boutique_cli'] ?? null), $u['id'] ?? null, $action, $objet, $objet_id,
                        $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, Limiteur::ip()]);
    }

    /** Entrées de la boutique en cours, les plus récentes d'abord. Filtres facultatifs : action (préfixe), utilisateur_id, objet, objet_id. */
    public static function lister(array $filtres = [], int $limite = 50, int $decalage = 0): array {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT j.*, u.nom_complet AS auteur FROM journal j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
                              WHERE $condition ORDER BY j.id DESC LIMIT " . (int) $limite . ' OFFSET ' . (int) $decalage);
        $st->execute($valeurs);
        return $st->fetchAll();
    }

    public static function compter(array $filtres = []): int {
        [$condition, $valeurs] = self::condition($filtres);
        $st = bdd()->prepare("SELECT COUNT(*) FROM journal j WHERE $condition");
        $st->execute($valeurs);
        return (int) $st->fetchColumn();
    }

    private static function condition(array $filtres): array {
        $parties = ['j.boutique_id = ?'];
        $valeurs = [boutique_id()];
        if (!empty($filtres['action'])) {
            $parties[] = 'j.action LIKE ?';
            $valeurs[] = addcslashes((string) $filtres['action'], '%_\\') . '%';
        }
        foreach (['utilisateur_id', 'objet', 'objet_id'] as $champ) {
            if (!empty($filtres[$champ])) {
                $parties[] = "j.$champ = ?";
                $valeurs[] = $filtres[$champ];
            }
        }
        return [implode(' AND ', $parties), $valeurs];
    }
}

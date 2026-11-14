<?php
/**
 * Fichiers déposés : photos d'articles et justificatifs (factures, reçus, preuves de remise).
 * Le format est reconnu au CONTENU (jamais à l'extension ni au type annoncé par le navigateur), le fichier est rangé
 * hors du web sous un nom aléatoire (dossier_prive()/b<boutique>/), et servi uniquement par index.php (?page=fichier)
 * aux personnes autorisées de la même boutique.
 */
class Depot {
    const IMAGES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    /** Nombre maximal de fichiers joints à un même objet (article, achat, dépense…). */
    const MAXIMUM_PAR_OBJET = 20;
    const DOCUMENTS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /** Permission exigée pour ouvrir une pièce, selon l'objet auquel elle est jointe. */
    const PERMISSIONS = [
        'article' => ['articles.voir'], 'appro' => ['appros.voir'], 'depense' => ['depenses.voir'], 'caisse' => ['caisse.voir'],
        'remuneration' => ['agents.voir'], 'avance' => ['agents.voir'], 'agent' => ['agents.voir'],
        'livraison' => ['livraisons.voir', 'livraisons.miennes'],
    ];

    /**
     * Enregistre un fichier envoyé ($_FILES['champ'] ou un élément d'un envoi multiple, voir Depot::envois()).
     * $types : Depot::IMAGES (photos) ou Depot::DOCUMENTS (justificatifs). Renvoie l'identifiant de la pièce.
     */
    public static function enregistrer(array $fichier, string $objet, int $objet_id, array $types = self::DOCUMENTS): int {
        if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'] ?? '')) {
            throw new ErreurMetier(in_array($fichier['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Ce fichier est trop lourd.' : 'Le fichier n\'a pas pu être envoyé. Réessayez.');
        }
        $taille = (int) filesize($fichier['tmp_name']);
        if ($taille <= 0 || $taille > (int) config('depot_taille_max')) {
            throw new ErreurMetier('Ce fichier est trop lourd (maximum ' . taille_fichier((int) config('depot_taille_max')) . ').');
        }
        // Espace de la boutique plafonné : une seule boutique ne doit pas pouvoir remplir le disque de toutes les autres.
        $st = bdd()->prepare('SELECT COALESCE(SUM(taille), 0) FROM pieces_jointes WHERE boutique_id = ?');
        $st->execute([boutique_id()]);
        if ((int) $st->fetchColumn() + $taille > (int) config('depot_quota_boutique')) {
            throw new ErreurMetier('L\'espace de stockage de la boutique est plein : supprimez des photos ou des pièces devenues inutiles, ou contactez l\'hébergeur.');
        }
        $st = bdd()->prepare('SELECT COUNT(*) FROM pieces_jointes WHERE boutique_id = ? AND objet = ? AND objet_id = ?');
        $st->execute([boutique_id(), $objet, $objet_id]);
        if ((int) $st->fetchColumn() >= self::MAXIMUM_PAR_OBJET) {
            throw new ErreurMetier('Trop de fichiers joints ici (maximum ' . self::MAXIMUM_PAR_OBJET . ') : supprimez-en avant d\'en ajouter.');
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        if (!isset($types[$mime])) {
            throw new ErreurMetier($types === self::IMAGES ? 'Format non accepté : envoyez une photo JPG, PNG ou WebP.'
                                                           : 'Format non accepté : envoyez une photo (JPG, PNG, WebP) ou un PDF.');
        }
        $dossier = self::dossier();
        $nom = bin2hex(random_bytes(16)) . '.' . $types[$mime];
        if (!move_uploaded_file($fichier['tmp_name'], $dossier . '/' . $nom)) {
            throw new ErreurMetier('Le fichier n\'a pas pu être enregistré. Réessayez.');
        }
        $st = bdd()->prepare('SELECT COALESCE(MAX(ordre), 0) + 1 FROM pieces_jointes WHERE boutique_id = ? AND objet = ? AND objet_id = ?');
        $st->execute([boutique_id(), $objet, $objet_id]);
        try {
            bdd()->prepare('INSERT INTO pieces_jointes (boutique_id, objet, objet_id, fichier, nom_origine, type_mime, taille, ordre, utilisateur_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([boutique_id(), $objet, $objet_id, $nom, mb_substr(basename((string) ($fichier['name'] ?? '')), 0, 200), $mime, $taille,
                            (int) $st->fetchColumn(), utilisateur_id()]);
        } catch (Throwable $e) {
            // Pas de fichier sans ligne en base : il occuperait le disque sans que personne puisse le voir ni le supprimer.
            @unlink($dossier . '/' . $nom);
            throw $e;
        }
        return (int) bdd()->lastInsertId();
    }

    /**
     * Fichiers réellement envoyés par un champ, simple (name="piece") ou multiple (name="pieces[]"), sous la forme
     * d'une liste de tableaux utilisables par enregistrer(). Les champs laissés vides sont ignorés.
     */
    public static function envois(string $champ): array {
        $f = $_FILES[$champ] ?? null;
        if (!$f) {
            return [];
        }
        $liste = [];
        if (is_array($f['name'])) {
            foreach ($f['name'] as $i => $nom) {
                $liste[] = ['name' => $nom, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
            }
        } else {
            $liste[] = $f;
        }
        return array_values(array_filter($liste, fn($x) => ($x['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
    }

    /** Enregistre tous les fichiers d'un champ ; renvoie le nombre de pièces ajoutées. */
    public static function enregistrerEnvois(string $champ, string $objet, int $objet_id, array $types = self::DOCUMENTS, int $maximum = 6): int {
        $n = 0;
        foreach (array_slice(self::envois($champ), 0, $maximum) as $fichier) {
            self::enregistrer($fichier, $objet, $objet_id, $types);
            $n++;
        }
        return $n;
    }

    public static function liste(string $objet, int $objet_id): array {
        $st = bdd()->prepare('SELECT * FROM pieces_jointes WHERE boutique_id = ? AND objet = ? AND objet_id = ? ORDER BY ordre, id');
        $st->execute([boutique_id(), $objet, $objet_id]);
        return $st->fetchAll();
    }

    /** Première pièce de chaque objet d'une liste (vignette des articles) : [objet_id => piece_id]. */
    public static function premieres(string $objet, array $objet_ids): array {
        $objet_ids = array_values(array_unique(array_map('intval', $objet_ids)));
        if (!$objet_ids) {
            return [];
        }
        $st = bdd()->prepare('SELECT objet_id, MIN(id) AS id FROM pieces_jointes WHERE boutique_id = ? AND objet = ? AND objet_id IN ('
                           . implode(',', array_fill(0, count($objet_ids), '?')) . ') GROUP BY objet_id');
        $st->execute([boutique_id(), $objet, ...$objet_ids]);
        return array_column($st->fetchAll(), 'id', 'objet_id');
    }

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM pieces_jointes WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Adresse d'une pièce pour une balise <img> ou un lien : url('fichier', ['id' => …]). */
    public static function url(int $id): string {
        return url('fichier', ['id' => $id]);
    }

    public static function supprimer(int $id): void {
        $piece = self::trouver($id);
        if ($piece) {
            @unlink(self::dossier() . '/' . $piece['fichier']);
            bdd()->prepare('DELETE FROM pieces_jointes WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
        }
    }

    /** Envoie le fichier au navigateur (affichage en ligne, sans exécution possible) puis termine la requête. */
    public static function envoyer(array $piece): void {
        $chemin = self::dossier() . '/' . $piece['fichier'];
        if (!is_file($chemin)) {
            page_introuvable();
        }
        header('Content-Type: ' . $piece['type_mime']);
        header('Content-Length: ' . filesize($chemin));
        header('Content-Disposition: inline; filename="piece-' . (int) $piece['id'] . '.' . pathinfo($piece['fichier'], PATHINFO_EXTENSION) . '"');
        // Photos d'articles : gardées un jour par le navigateur (listes rapides). Factures, reçus et preuves de remise :
        // jamais gardés, pour qu'un téléphone partagé ne les montre plus après la déconnexion.
        header($piece['objet'] === 'article' ? 'Cache-Control: private, max-age=86400' : 'Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($chemin);
        exit;
    }

    /** Dossier de la boutique en cours, créé au besoin et fermé au web. */
    public static function dossier(): string {
        $dossier = dossier_prive() . '/b' . boutique_id();
        if (!is_dir($dossier)) {
            mkdir($dossier, 0750, true);
            @file_put_contents(dossier_prive() . '/.htaccess', "Require all denied\n");
        }
        return $dossier;
    }
}

<?php
/** Catégories d'articles d'une boutique (« Chemises », « Robes »…). Une catégorie ne porte que son nom. */
class Categorie {
    /** Toutes les catégories de la boutique, avec leur nombre d'articles (archivés compris). */
    public static function toutes(): array {
        $st = bdd()->prepare('SELECT c.id, c.nom, (SELECT COUNT(*) FROM articles a WHERE a.categorie_id = c.id AND a.boutique_id = c.boutique_id) AS articles
                              FROM categories c WHERE c.boutique_id = ? ORDER BY c.nom');
        $st->execute([boutique_id()]);
        return $st->fetchAll();
    }

    public static function trouver(int $id): ?array {
        $st = bdd()->prepare('SELECT * FROM categories WHERE id = ? AND boutique_id = ?');
        $st->execute([$id, boutique_id()]);
        return $st->fetch() ?: null;
    }

    /** Ajoute ($id null) ou renomme une catégorie. Deux catégories d'une boutique ne portent pas le même nom. */
    public static function enregistrer(string $nom, ?int $id = null): int {
        $nom = texte_saisi($nom, 80);
        if ($id !== null && !self::trouver($id)) {
            throw new ErreurMetier('Catégorie introuvable.');
        }
        if (mb_strlen($nom) < 2) {
            throw new ErreurMetier('Indiquez le nom de la catégorie.');
        }
        $st = bdd()->prepare('SELECT id FROM categories WHERE boutique_id = ? AND nom = ? AND id <> ?');
        $st->execute([boutique_id(), $nom, (int) $id]);
        if ($st->fetchColumn()) {
            throw new ErreurMetier('La catégorie « ' . $nom . ' » existe déjà.');
        }
        if ($id === null) {
            bdd()->prepare('INSERT INTO categories (boutique_id, nom) VALUES (?, ?)')->execute([boutique_id(), $nom]);
            return (int) bdd()->lastInsertId();
        }
        bdd()->prepare('UPDATE categories SET nom = ? WHERE id = ? AND boutique_id = ?')->execute([$nom, $id, boutique_id()]);
        return $id;
    }

    /** Supprime la catégorie : ses articles gardent leur fiche, leur catégorie est remise à vide. */
    public static function supprimer(int $id): void {
        transaction(function () use ($id) {
            bdd()->prepare('UPDATE articles SET categorie_id = NULL WHERE categorie_id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
            bdd()->prepare('DELETE FROM categories WHERE id = ? AND boutique_id = ?')->execute([$id, boutique_id()]);
        });
    }
}

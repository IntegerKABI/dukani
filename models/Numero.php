<?php
/** Numérotation continue des pièces par boutique, série et année : V-2026-00012 (vente), A-… (approvisionnement), I-… (inventaire). */
class Numero {
    /** À appeler dans la transaction qui crée la pièce : le compteur est verrouillé jusqu'à sa fin (pas de doublon ni de trou visible). */
    public static function suivant(string $serie): string {
        $annee = (int) date('Y');
        return transaction(function () use ($serie, $annee) {
            bdd()->prepare('INSERT INTO compteurs (boutique_id, serie, annee, dernier) VALUES (?, ?, ?, 1)
                            ON DUPLICATE KEY UPDATE dernier = dernier + 1')->execute([boutique_id(), $serie, $annee]);
            $st = bdd()->prepare('SELECT dernier FROM compteurs WHERE boutique_id = ? AND serie = ? AND annee = ?');
            $st->execute([boutique_id(), $serie, $annee]);
            return sprintf('%s-%d-%05d', $serie, $annee, (int) $st->fetchColumn());
        });
    }
}

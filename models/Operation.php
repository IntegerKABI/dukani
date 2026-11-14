<?php
/**
 * Opérations à effet unique : chaque formulaire sensible porte un jeton (jeton_champ()) que le serveur n'accepte
 * qu'une fois. Un double clic, un rechargement de page ou une nouvelle tentative après une coupure réseau renvoie le
 * même jeton : l'opération n'est pas refaite, on renvoie la référence de ce qui a déjà été créé.
 *
 *   [$deja, $id] = Operation::unique('paiement', fn() => Vente::encaisser(...));
 *   if ($deja) { flash('info', 'Ce paiement était déjà enregistré.'); }
 */
class Operation {
    /**
     * Exécute $f une seule fois pour le jeton du formulaire (POST « jeton »), dans une transaction.
     * $f renvoie la référence de ce qu'elle crée (identifiant, ou null). Renvoie [bool $deja_traitee, ?string $reference].
     * Si $f lève une exception, rien n'est enregistré et le jeton reste utilisable (l'utilisateur peut corriger et renvoyer).
     */
    public static function unique(string $action, callable $f, ?string $jeton = null): array {
        $jeton = $jeton ?? (string) ($_POST['jeton'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) {
            throw new ErreurMetier('Formulaire incomplet : rechargez la page puis recommencez.');
        }
        return transaction(function () use ($action, $f, $jeton) {
            try {
                // Deux envois simultanés : le second attend ici la fin du premier, puis échoue sur la clé primaire.
                bdd()->prepare('INSERT INTO jetons_operation (jeton, boutique_id, utilisateur_id, action) VALUES (?, ?, ?, ?)')
                     ->execute([$jeton, boutique_id(), (int) utilisateur_id(), $action]);
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $st = bdd()->prepare('SELECT reference FROM jetons_operation WHERE jeton = ? AND boutique_id = ?');
                $st->execute([$jeton, boutique_id()]);
                $reference = $st->fetchColumn();
                return [true, $reference === false ? null : $reference];
            }
            $reference = $f();
            if ($reference !== null && is_scalar($reference)) {
                bdd()->prepare('UPDATE jetons_operation SET reference = ? WHERE jeton = ?')->execute([(string) $reference, $jeton]);
            }
            return [false, $reference === null ? null : (is_scalar($reference) ? (string) $reference : null)];
        });
    }
}

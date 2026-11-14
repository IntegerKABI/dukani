<?php
// Outils des tests automatisés (sans dépendance). Chaque fichier tests/test_<module>.php est lancé par tests/lancer.php
// sur une base jetable « dukani_test_<module> » contenant le schéma, une boutique d'essai et un compte par rôle.
//
//   php tests/lancer.php            tous les tests
//   php tests/lancer.php ventes     seulement tests/test_ventes.php
//
// Dans un test : connecter_comme('gerant'); verifier(...); egal(...); leve(fn() => …, 'Stock insuffisant');

$GLOBALS['tests'] = ['ok' => 0, 'echecs' => [], 'section' => ''];

/** Titre d'un groupe de vérifications (affiché dans le compte rendu). */
function section(string $titre): void {
    $GLOBALS['tests']['section'] = $titre;
    echo "\n  $titre\n";
}

function verifier(bool $condition, string $message): void {
    if ($condition) {
        $GLOBALS['tests']['ok']++;
        echo "    ok    $message\n";
    } else {
        $GLOBALS['tests']['echecs'][] = $GLOBALS['tests']['section'] . ' › ' . $message;
        echo "    ÉCHEC $message\n";
    }
}

/** Égalité souple pour les nombres (au centime), stricte sinon. */
function egal($attendu, $obtenu, string $message): void {
    $ok = (is_numeric($attendu) && is_numeric($obtenu)) ? abs((float) $attendu - (float) $obtenu) < 0.005 : $attendu === $obtenu;
    verifier($ok, $message . ($ok ? '' : ' (attendu : ' . var_export($attendu, true) . ', obtenu : ' . var_export($obtenu, true) . ')'));
}

/** Vérifie que $f lève une ErreurMetier dont le message contient $fragment (insensible à la casse). */
function leve(callable $f, string $fragment, string $message): void {
    try {
        $f();
        verifier(false, $message . ' (aucune erreur levée)');
    } catch (ErreurMetier $e) {
        if (bdd()->inTransaction()) {
            bdd()->rollBack();
        }
        $ok = $fragment === '' || mb_stripos($e->getMessage(), $fragment) !== false;
        verifier($ok, $message . ($ok ? '' : ' (message obtenu : ' . $e->getMessage() . ')'));
    }
}

/** Ouvre la session d'un compte d'essai : 'admin', 'gerant', 'vendeur', 'magasinier' ou 'livreur'. Renvoie son identifiant. */
function connecter_comme(string $role): int {
    $u = $GLOBALS['comptes_test'][$role];
    $_SESSION['utilisateur'] = ['id' => $u['id'], 'nom' => $u['nom'], 'telephone' => $u['telephone'], 'roles' => [$role],
                                'boutique_id' => $GLOBALS['boutique_test'], 'plateforme' => false];
    return $u['id'];
}

/** Session d'un compte d'une AUTRE boutique (tests d'étanchéité entre boutiques). */
function connecter_autre_boutique(): int {
    $_SESSION['utilisateur'] = ['id' => $GLOBALS['autre_admin_test'], 'nom' => 'Autre Boutique', 'telephone' => '243990001000',
                                'roles' => ['admin'], 'boutique_id' => $GLOBALS['autre_boutique_test'], 'plateforme' => false];
    return $GLOBALS['autre_admin_test'];
}

/** Jeton d'opération neuf, comme celui d'un formulaire (jeton_champ()). */
function jeton(): string {
    return bin2hex(random_bytes(16));
}

/** Valeur d'une colonne : valeur_sql('SELECT stock_physique FROM variantes WHERE id = ?', [$id]). */
function valeur_sql(string $sql, array $valeurs = []) {
    $st = bdd()->prepare($sql);
    $st->execute($valeurs);
    return $st->fetchColumn();
}

/**
 * Crée directement en base un article à une variante avec un stock de départ (entrée de stock régulière),
 * pour les tests qui n'ont pas besoin du module Articles. Renvoie l'identifiant de la variante.
 */
function variante_test(string $designation, int $stock = 0, float $prix_vente = 20, float $cout = 10, string $taille = 'M', string $couleur = ''): int {
    static $n = 0;
    $n++;
    bdd()->prepare('INSERT INTO articles (boutique_id, reference, designation) VALUES (?, ?, ?)')
         ->execute([boutique_id(), 'T' . $n . '-' . substr(md5($designation), 0, 5), $designation]);
    $article_id = (int) bdd()->lastInsertId();
    bdd()->prepare('INSERT INTO variantes (boutique_id, article_id, taille, couleur, prix_achat, prix_vente, seuil_alerte) VALUES (?, ?, ?, ?, ?, ?, 2)')
         ->execute([boutique_id(), $article_id, $taille, $couleur, $cout, $prix_vente]);
    $variante_id = (int) bdd()->lastInsertId();
    if ($stock > 0) {
        Stock::entrer($variante_id, $stock, $cout, ['motif' => 'Stock de départ du test', 'origine' => 'manuel']);
    }
    return $variante_id;
}

/** Caisse de la boutique d'essai dans une devise, alimentée au besoin par un apport : renvoie son identifiant. */
function caisse_test(string $devise = 'USD', float $solde = 0): int {
    $id = (int) valeur_sql("SELECT id FROM caisses WHERE boutique_id = ? AND devise = ? AND type = 'caisse' ORDER BY id LIMIT 1", [boutique_id(), $devise]);
    if ($solde > 0) {
        Tresorerie::mouvement($id, 'entree', $solde, 'apport', ['motif' => 'Fonds de départ du test']);
    }
    return $id;
}

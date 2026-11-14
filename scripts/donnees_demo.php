<?php
// Boutique de démonstration : données FICTIVES, séparées des données réelles (boutiques.demo = 1, numéros 099 000 00 0x).
// Appelé par scripts/installer.php --demo. Les mots de passe sont tirés au hasard à chaque création et écrits dans
// config/comptes_demo.local.txt (non versionné).
// Chaque module ajoute ses données dans scripts/demo/<module>.php : un fichier qui renvoie function (array $ctx): void,
// exécuté ici dans l'ordre des noms de fichiers, avec la session du propriétaire de la boutique de démonstration.

const COMPTES_DEMO = [
    'admin' => ['Aline Mapendo', '243990000001', ['admin']],
    'gerant' => ['Bruno Kasereka', '243990000002', ['gerant']],
    'vendeur' => ['Chantal Furaha', '243990000003', ['vendeur']],
    'magasinier' => ['Daniel Mugisho', '243990000004', ['magasinier']],
    'livreur' => ['Eric Bahati', '243990000005', ['livreur']],
];

function charger_demo(): void {
    $st = bdd()->query('SELECT id FROM boutiques WHERE demo = 1 ORDER BY id LIMIT 1');
    if ($st->fetchColumn()) {
        echo "La boutique de démonstration existe déjà (comptes : config/comptes_demo.local.txt).\n";
        return;
    }
    $mdp = 'demo-' . bin2hex(random_bytes(4));
    [$nom, $telephone] = COMPTES_DEMO['admin'];
    [$boutique_id, $admin_id] = Boutique::creer('Boutique Démo', 'Bukavu', 'USD', $nom, $telephone, null, $mdp, true);
    bdd()->prepare("UPDATE boutiques SET adresse = 'Avenue de démonstration, Ibanda', taux_usd_cdf = 2850, remise_max_vendeur = 5,
                    mentions_recu = 'Données de démonstration — aucune valeur commerciale' WHERE id = ?")->execute([$boutique_id]);

    $ids = ['admin' => $admin_id];
    $lignes = ["# Comptes de la boutique de démonstration (données fictives). Fichier non versionné.",
               "# role;telephone;mot_de_passe", "admin;$telephone;$mdp"];
    foreach (COMPTES_DEMO as $cle => [$nom, $telephone, $roles]) {
        if ($cle === 'admin') {
            continue;
        }
        $ids[$cle] = Utilisateur::creer($boutique_id, $nom, $telephone, null, $mdp, $roles);
        $lignes[] = "$cle;$telephone;$mdp";
    }
    file_put_contents(dirname(__DIR__) . '/config/comptes_demo.local.txt', implode("\n", $lignes) . "\n");
    echo "Boutique de démonstration créée. Comptes et mot de passe : config/comptes_demo.local.txt\n";

    // Les modules remplissent la boutique en agissant comme son propriétaire (mêmes règles de gestion que l'application).
    $_SESSION['utilisateur'] = ['id' => $admin_id, 'nom' => COMPTES_DEMO['admin'][0], 'telephone' => COMPTES_DEMO['admin'][1],
                                'roles' => ['admin'], 'boutique_id' => $boutique_id, 'plateforme' => false];
    $ctx = ['boutique_id' => $boutique_id, 'utilisateurs' => $ids];
    foreach (glob(__DIR__ . '/demo/*.php') as $fichier) {
        $remplir = require $fichier;
        if (is_callable($remplir)) {
            $remplir($ctx);
            echo '  + ' . basename($fichier, '.php') . "\n";
        }
    }
    unset($_SESSION['utilisateur']);
}

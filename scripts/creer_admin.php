<?php
// Crée (ou promeut) un administrateur de la PLATEFORME : il voit la liste des boutiques et peut en suspendre une.
// Il n'appartient à aucune boutique. Les propriétaires créent eux-mêmes leur boutique sur la page « Créer ma boutique ».
// Usage : php scripts/creer_admin.php "Nom complet" 0970000000 "mot de passe" [e-mail]
if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}
require dirname(__DIR__) . '/core/fonctions.php';
require dirname(__DIR__) . '/config/Connexion.php';
require dirname(__DIR__) . '/models/Permission.php';
require dirname(__DIR__) . '/models/Utilisateur.php';

[, $nom, $telephone, $mdp, $email] = array_pad($argv, 5, '');
$tel = normaliser_telephone($telephone);
$email = strtolower(trim($email));
if (strlen($nom) < 3 || !$tel || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    exit("Usage : creer_admin.php \"Nom complet\" telephone \"mot de passe (10 caractères minimum)\" [e-mail]\n");
}
if ($erreur = Utilisateur::erreurMotDePasse($mdp, 10, $tel)) {
    exit($erreur . "\n");
}

$existant = Utilisateur::parIdentifiant($tel);
if ($existant && $existant['boutique_id'] !== null) {
    exit("Ce numéro appartient déjà au compte d'une boutique : utilisez un autre numéro pour l'administrateur de la plateforme.\n");
}
if ($existant) {
    bdd()->prepare('UPDATE utilisateurs SET nom_complet = ?, mot_de_passe = ?, plateforme = 1, actif = 1 WHERE id = ?')
         ->execute([$nom, password_hash($mdp, PASSWORD_DEFAULT), $existant['id']]);
    echo "Administrateur de la plateforme mis à jour : " . telephone_affiche($tel) . "\n";
} else {
    Utilisateur::creer(null, $nom, $tel, $email ?: null, $mdp, [], true);
    echo "Administrateur de la plateforme créé : " . telephone_affiche($tel) . "\n";
}

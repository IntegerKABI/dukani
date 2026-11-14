<?php
// Paramètres, exploitation : réglages de la boutique, caisses et comptes, comptes des utilisateurs et garde-fous,
// journal, export des données d'une boutique, sauvegarde complète et restauration (aller-retour sur la base jetable),
// puis essais par HTTP (pages, refus par rôle, formulaires, fichiers interdits au web).
//
// Les essais HTTP parlent au vrai site (http://localhost/boutiques/, base « dukani ») : les lectures utilisent les
// comptes de démonstration (config/comptes_demo.local.txt) ; les écritures se font dans une boutique d'essai créée pour
// l'occasion (« Essai Paramètres », 099 000 88 01) puis supprimée. Sans serveur ou sans comptes de démonstration, ces
// essais sont annoncés « non exécutés » : ils ne comptent ni comme réussis ni comme ratés.

/** Dernière entrée du journal de la boutique en cours pour une action, détails décodés, ou null. */
function journal_dernier(string $action): ?array {
    $st = bdd()->prepare('SELECT * FROM journal WHERE boutique_id = ? AND action = ? ORDER BY id DESC LIMIT 1');
    $st->execute([boutique_id(), $action]);
    $ligne = $st->fetch();
    if ($ligne) {
        $ligne['details'] = json_decode((string) $ligne['details'], true) ?: [];
    }
    return $ligne ?: null;
}

function journal_nombre(string $action): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = ?', [boutique_id(), $action]);
}

function supprimer_dossier(string $dossier): void {
    if (!is_dir($dossier)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $element) {
        $element->isDir() ? @rmdir($element->getPathname()) : @unlink($element->getPathname());
    }
    @rmdir($dossier);
}

$admin = $GLOBALS['comptes_test']['admin']['id'];
$vendeur = $GLOBALS['comptes_test']['vendeur']['id'];
$gerant = $GLOBALS['comptes_test']['gerant']['id'];

// ====================================================================== Réglages
section('Réglages de la boutique : enregistrés et journalisés');
connecter_comme('admin');
$modifies = ParametreControleur::reglerBoutique(['nom' => 'Boutique Élégance', 'telephone' => '097 65 26 633', 'email' => 'Contact@Exemple.test',
    'adresse' => '12, avenue Lumumba', 'ville' => 'Bukavu', 'mentions_recu' => 'RCCM CD/BKV/1234 — Merci de votre confiance', 'devise_principale' => 'CDF']);
$b = boutique(true);
verifier($b['nom'] === 'Boutique Élégance' && $b['telephone'] === '243976526633' && $b['email'] === 'contact@exemple.test'
    && $b['adresse'] === '12, avenue Lumumba' && str_starts_with($b['mentions_recu'], 'RCCM'), 'Nom, téléphone normalisé, e-mail, adresse et mentions du reçu enregistrés');
egal('USD', $b['devise_principale'], 'La devise principale ne change pas, même si le formulaire en envoie une autre');
$j = journal_dernier('parametres.boutique');
verifier($j !== null && ($j['details']['avant']['nom'] ?? '') === 'Boutique Test' && ($j['details']['apres']['nom'] ?? '') === 'Boutique Élégance'
    && (int) $j['utilisateur_id'] === $admin, 'Journal : avant « Boutique Test », après « Boutique Élégance », auteur l\'administrateur');
verifier(!array_key_exists('ville', $j['details']['apres']), 'Journal : seuls les champs modifiés y figurent (la ville n\'a pas changé)');
$avant = journal_nombre('parametres.boutique');
egal([], ParametreControleur::reglerBoutique(['nom' => 'Boutique Élégance', 'telephone' => '0976526633', 'email' => 'contact@exemple.test',
    'adresse' => '12, avenue Lumumba', 'ville' => 'Bukavu', 'mentions_recu' => 'RCCM CD/BKV/1234 — Merci de votre confiance']), 'Renvoyer les mêmes valeurs ne modifie rien');
egal($avant, journal_nombre('parametres.boutique'), '… et n\'ajoute pas d\'entrée au journal');
leve(fn() => ParametreControleur::reglerBoutique(['nom' => ' ']), 'nom de la boutique', 'Un nom vide est refusé');
leve(fn() => ParametreControleur::reglerBoutique(['nom' => 'X Y', 'email' => 'pas-un-email']), 'e-mail', 'Un e-mail invalide est refusé');
leve(fn() => ParametreControleur::reglerBoutique(['nom' => 'X Y', 'telephone' => '12']), 'téléphone', 'Un téléphone invalide est refusé');

ParametreControleur::reglerDevises(['taux_usd_cdf' => '2 950,5']);
egal(2950.5, taux_du_jour(), 'Taux du jour « 2 950,5 » enregistré');
$j = journal_dernier('parametres.devises');
verifier($j !== null && abs((float) $j['details']['avant']['taux_usd_cdf'] - 2800) < 0.001 && abs((float) $j['details']['apres']['taux_usd_cdf'] - 2950.5) < 0.001,
    'Journal : taux avant 2 800, après 2 950,5');
leve(fn() => ParametreControleur::reglerDevises(['taux_usd_cdf' => '0']), 'taux', 'Un taux nul est refusé');
leve(fn() => ParametreControleur::reglerDevises(['taux_usd_cdf' => 'abc']), 'taux', 'Un taux non numérique est refusé');

ParametreControleur::reglerRegles(['remise_max_vendeur' => '7,5', 'repartition_frais' => 'quantite']);
$b = boutique(true);
verifier(abs((float) $b['remise_max_vendeur'] - 7.5) < 0.001 && $b['repartition_frais'] === 'quantite', 'Remise maximale 7,5 % et répartition à la quantité enregistrées');
$j = journal_dernier('parametres.regles');
verifier($j !== null && ($j['details']['avant']['repartition_frais'] ?? '') === 'valeur' && ($j['details']['apres']['repartition_frais'] ?? '') === 'quantite', 'Journal : répartition valeur → quantité');
leve(fn() => ParametreControleur::reglerRegles(['remise_max_vendeur' => '120', 'repartition_frais' => 'valeur']), 'entre 0 et 100', 'Une remise de 120 % est refusée');
leve(fn() => ParametreControleur::reglerRegles(['remise_max_vendeur' => '5', 'repartition_frais' => 'au-hasard']), 'répartition', 'Une méthode de répartition inconnue est refusée');
egal('cmup', $b['methode_cout'], 'Méthode de coût : coût moyen pondéré, non modifiable');

// ====================================================================== Caisses et comptes
section('Caisses et comptes : ajout, solde initial unique, renommage, désactivation');
$banque = Compte::creer('Banque Test USD', 'banque', 'USD', 250);
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ? AND nature = 'solde_initial' AND cle = ?", [$banque, "solde-initial:$banque"]),
     'Création avec solde initial : un mouvement « solde_initial », clé solde-initial:<id>');
egal(250, Tresorerie::solde($banque), 'Solde du nouveau compte = 250 $');
verifier(Compte::soldeInitial($banque, 250) === false, 'Solde initial rejoué : rien n\'est écrit');
egal(1, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ?', [$banque]), 'Toujours un seul mouvement : pas de doublon');
egal(250, Tresorerie::solde($banque), 'Solde inchangé après le rejeu');
verifier(journal_dernier('parametres.caisse.creer') !== null && journal_nombre('parametres.caisse.solde_initial') === 1, 'Journal : création du compte et solde initial (une seule fois)');

$jeton = jeton();
[$deja, $ref] = Operation::unique('caisse-ajouter', fn() => Compte::creer('Mobile Test CDF', 'mobile_money', 'CDF', 50000), $jeton);
[$deja2, $ref2] = Operation::unique('caisse-ajouter', fn() => Compte::creer('Mobile Test CDF', 'mobile_money', 'CDF', 50000), $jeton);
verifier(!$deja && $deja2 && $ref === $ref2, 'Formulaire d\'ajout envoyé deux fois (même jeton) : un seul compte');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM caisses WHERE boutique_id = ? AND nom = 'Mobile Test CDF'", [boutique_id()]), 'Un seul compte « Mobile Test CDF »');
egal(50000, Tresorerie::solde((int) $ref), 'Son solde initial n\'est compté qu\'une fois');

leve(fn() => Compte::creer('Banque Test USD', 'banque', 'USD'), 'déjà', 'Un nom de compte déjà pris est refusé');
leve(fn() => Compte::creer('Coffre', 'coffre-fort', 'USD'), 'type', 'Un type inconnu est refusé');
leve(fn() => Compte::creer('Compte euros', 'banque', 'EUR'), 'devise', 'Une devise inconnue est refusée');
$vide = Compte::creer('Caisse annexe', 'caisse', 'USD');
egal(0, (int) valeur_sql('SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ?', [$vide]), 'Sans solde initial : aucun mouvement');

Compte::modifier($banque, 'Banque Equity USD');
egal('Banque Equity USD', Tresorerie::trouver($banque)['nom'], 'Renommage enregistré');
$j = journal_dernier('parametres.caisse.modifier');
verifier(($j['details']['avant']['nom'] ?? '') === 'Banque Test USD' && ($j['details']['apres']['nom'] ?? '') === 'Banque Equity USD', 'Journal : ancien et nouveau nom');
leve(fn() => Compte::modifier($banque, 'Banque Equity USD', 'banque', 'CDF'), 'devise', 'La devise d\'un compte qui a des mouvements ne change pas');
leve(fn() => Compte::modifier($banque, 'Banque Equity USD', 'caisse', 'USD'), 'type', 'Le type d\'un compte qui a des mouvements ne change pas');
egal('USD', Tresorerie::trouver($banque)['devise'], 'Devise toujours USD');
Compte::modifier($vide, 'Caisse annexe', 'caisse', 'CDF');
egal('CDF', Tresorerie::trouver($vide)['devise'], 'Un compte qui n\'a jamais servi peut encore changer de devise');
leve(fn() => Compte::modifier($vide, 'Banque Equity USD'), 'déjà', 'Renommer vers un nom déjà pris est refusé');

leve(fn() => Compte::activer($banque, false), 'contient encore', 'Désactivation refusée : le solde n\'est pas nul');
egal(1, (int) Tresorerie::trouver($banque)['actif'], 'Le compte reste actif');
Tresorerie::mouvement($banque, 'sortie', 250, 'retrait', ['motif' => 'Vidage du compte (test)']);
leve(fn() => Compte::soldeInitial($banque, 10), 'déjà des mouvements', 'Solde de départ refusé quand le compte a d\'autres mouvements');
Compte::activer($banque, false);
egal(0, (int) Tresorerie::trouver($banque)['actif'], 'Solde nul : le compte est désactivé');
verifier(journal_dernier('parametres.caisse.desactiver') !== null, 'Journal : désactivation');
leve(fn() => Tresorerie::mouvement($banque, 'entree', 5, 'apport'), 'désactivée', 'Un compte désactivé ne reçoit plus de mouvement');
Compte::activer($banque, true);
egal(1, (int) Tresorerie::trouver($banque)['actif'], 'Réactivation');
$liste = array_column(Compte::tous(), null, 'id');
verifier(isset($liste[$banque]) && (int) $liste[$banque]['mouvements'] === 2 && abs((float) $liste[$banque]['solde']) < 0.005, 'La liste donne solde et nombre de mouvements de chaque compte');

// ====================================================================== Comptes des utilisateurs
section('Comptes : création, numéro unique sur toute la plateforme');
$mdp_provisoire = 'Provisoire-7421';
$nouveau = ParametreControleur::enregistrerCompte(null, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990000201', 'email' => '', 'roles' => ['vendeur', 'livreur', 'inconnu'],
                                                         'mot_de_passe' => $mdp_provisoire]);
$u = Utilisateur::deLaBoutique($nouveau);
verifier($u !== null && $u['telephone'] === '243990000201' && Utilisateur::roles($u) === ['vendeur', 'livreur'] && (int) $u['actif'] === 1,
    'Compte créé dans la boutique, rôles cumulés vendeur + livreur (le rôle inconnu est écarté)');
verifier(password_verify($mdp_provisoire, $u['mot_de_passe']) && $u['mot_de_passe'] !== $mdp_provisoire, 'Mot de passe provisoire enregistré haché');
egal(1, (int) $u['mdp_provisoire'], 'Compte créé par un administrateur : mot de passe marqué provisoire (mdp_provisoire = 1)');
egal(0, (int) valeur_sql('SELECT COUNT(*) FROM utilisateurs WHERE mdp_provisoire = 1 AND id <> ?', [$nouveau]),
     'Les comptes créés hors de cet écran (inscription, tests/lancer.php) ne sont pas provisoires');
$j = journal_dernier('utilisateurs.creer');
verifier($j !== null && (int) $j['objet_id'] === $nouveau && ($j['details']['apres']['roles'] ?? null) === ['vendeur', 'livreur'], 'Journal : création et rôles');
egal(0, (int) valeur_sql('SELECT COUNT(*) FROM journal WHERE details LIKE ? OR details LIKE ?', ['%' . $mdp_provisoire . '%', '%$2y$%']), 'Le journal ne contient ni le mot de passe ni son empreinte');

leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Doublon Local', 'telephone' => '099 000 02 01', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1'.'234']),
     'déjà un compte', 'Numéro déjà pris dans la boutique : refusé');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Doublon Ailleurs', 'telephone' => '+243 990 001 000', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']),
     'déjà un compte', 'Numéro déjà pris dans une AUTRE boutique : refusé aussi');
egal(0, (int) valeur_sql("SELECT COUNT(*) FROM utilisateurs WHERE nom_complet LIKE 'Doublon%'"), 'Aucun compte en double n\'a été créé');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Sans Role', 'telephone' => '0990000202', 'roles' => [], 'mot_de_passe' => 'Provisoire-1234']), 'au moins un rôle', 'Compte sans rôle refusé');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Mot Faible', 'telephone' => '0990000202', 'roles' => ['vendeur'], 'mot_de_passe' => '12345678']), 'facile à deviner', 'Mot de passe provisoire trop faible refusé');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Mot Court', 'telephone' => '0990000202', 'roles' => ['vendeur'], 'mot_de_passe' => 'abc']), '8 caractères', 'Mot de passe provisoire trop court refusé');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Numero Faux', 'telephone' => '12', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']), 'téléphone', 'Numéro invalide refusé');

section('Comptes : modification, désactivation, mot de passe');
ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990000201', 'email' => 'fatuma@exemple.test', 'roles' => ['magasinier']]);
$u = Utilisateur::deLaBoutique($nouveau);
verifier(Utilisateur::roles($u) === ['magasinier'] && $u['email'] === 'fatuma@exemple.test', 'Rôles et e-mail modifiés par l\'administrateur');
$j = journal_dernier('utilisateurs.modifier');
verifier(($j['details']['avant']['roles'] ?? '') === 'vendeur,livreur' && ($j['details']['apres']['roles'] ?? '') === 'magasinier' && !isset($j['details']['apres']['nom']),
    'Journal : rôles avant / après, sans les champs inchangés');
leve(fn() => ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990000103', 'roles' => ['magasinier']]), 'déjà un compte', 'Prendre le numéro d\'un collègue est refusé');

ParametreControleur::activerCompte($nouveau, false);
egal(0, (int) Utilisateur::deLaBoutique($nouveau)['actif'], 'Compte désactivé');
verifier(journal_dernier('utilisateurs.desactiver') !== null, 'Journal : désactivation');
verifier(!in_array($nouveau, array_column(Utilisateur::tous(null, true), 'id')), 'Un compte désactivé n\'apparaît plus parmi les comptes actifs');
ParametreControleur::activerCompte($nouveau, true);
egal(1, (int) Utilisateur::deLaBoutique($nouveau)['actif'], 'Compte réactivé');

$empreinte = $u['mot_de_passe'];
ParametreControleur::reinitialiserMotDePasse($nouveau, 'Nouveau-Secret-58');
$u = Utilisateur::deLaBoutique($nouveau);
verifier($u['mot_de_passe'] !== $empreinte && password_verify('Nouveau-Secret-58', $u['mot_de_passe']) && !password_verify($mdp_provisoire, $u['mot_de_passe']),
    'Mot de passe réinitialisé : l\'ancien ne marche plus (l\'empreinte de session change : déconnexion partout)');
egal(0, (int) valeur_sql('SELECT COUNT(*) FROM journal WHERE details LIKE ?', ['%Nouveau-Secret-58%']), 'Le nouveau mot de passe n\'est pas dans le journal');
verifier(journal_dernier('utilisateurs.mot_de_passe') !== null, 'Journal : réinitialisation notée');
// La personne choisit le sien (« Mon compte » appelle changerMotDePasse sans le drapeau), puis l'administrateur le réinitialise.
Utilisateur::changerMotDePasse($nouveau, 'Choisi-Par-Elle-93');
egal(0, (int) Utilisateur::deLaBoutique($nouveau)['mdp_provisoire'], 'Mot de passe choisi par la personne : plus provisoire (0)');
ParametreControleur::reinitialiserMotDePasse($nouveau, 'Nouveau-Secret-59');
egal(1, (int) Utilisateur::deLaBoutique($nouveau)['mdp_provisoire'], 'Réinitialisé par l\'administrateur : de nouveau provisoire (1)');
leve(fn() => ParametreControleur::reinitialiserMotDePasse($nouveau, '11111111'), 'facile à deviner', 'Réinitialisation avec un mot de passe faible refusée');

section('Comptes : pas de recherche de numéros en masse (20 essais par heure et par boutique)');
// « Ce numéro a déjà un compte Dukani » répond pour TOUTE la plateforme : les essais sont comptés avant le contrôle d'unicité.
Limiteur::effacer('compte-unicite', (string) boutique_id());
$reponses = [];
for ($i = 0; $i < 20; $i++) {
    try {
        ParametreControleur::enregistrerCompte(null, ['nom' => 'Sonde Numero', 'telephone' => '+243 990 001 000', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']);
        $reponses[] = 'créé';
    } catch (ErreurMetier $e) {
        $reponses[] = str_contains($e->getMessage(), 'déjà un compte') ? 'pris' : $e->getMessage();
    }
}
egal(array_fill(0, 20, 'pris'), $reponses, 'Les 20 premiers essais de l\'heure reçoivent la réponse « déjà un compte »');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Sonde Numero', 'telephone' => '+243 990 001 000', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']),
     'Trop de créations', '21e essai : refusé sans dire si le numéro existe');
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Numero Libre', 'telephone' => '0990000299', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']),
     'Trop de créations', 'Limite atteinte : même un numéro libre est refusé pendant l\'heure');
leve(fn() => ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990001000', 'email' => 'fatuma@exemple.test', 'roles' => ['magasinier']]),
     'Trop de créations', 'Limite atteinte : un changement de numéro est refusé aussi');
leve(fn() => ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990000201', 'email' => 'autre@exemple.test', 'roles' => ['magasinier']]),
     'Trop de créations', '… et un changement d\'e-mail');
egal(0, (int) valeur_sql("SELECT COUNT(*) FROM utilisateurs WHERE nom_complet IN ('Sonde Numero', 'Numero Libre')"), 'Aucun compte créé par ces essais');
egal($nouveau, ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Z.', 'telephone' => '0990000201', 'email' => 'fatuma@exemple.test', 'roles' => ['magasinier']]),
     'Modifier un compte sans toucher à son numéro ni à son e-mail reste possible : rien à sonder, rien de compté');
ParametreControleur::enregistrerCompte($nouveau, ['nom' => 'Fatuma Zawadi', 'telephone' => '0990000201', 'email' => 'fatuma@exemple.test', 'roles' => ['magasinier']]);
connecter_autre_boutique();
leve(fn() => ParametreControleur::enregistrerCompte(null, ['nom' => 'Sonde Ailleurs', 'telephone' => '0990000201', 'roles' => ['vendeur'], 'mot_de_passe' => 'Provisoire-1234']),
     'déjà un compte', 'Le compteur est par boutique : une autre boutique n\'est pas bloquée par celle-ci');
Limiteur::effacer('compte-unicite', (string) boutique_id());
connecter_comme('admin');
Limiteur::effacer('compte-unicite', (string) boutique_id());

section('Garde-fous : dernier administrateur, soi-même');
egal(1, Utilisateur::compterAdmins(), 'La boutique d\'essai n\'a qu\'un administrateur actif');
leve(fn() => ParametreControleur::enregistrerCompte($admin, ['nom' => 'Admin Test', 'telephone' => '0990000101', 'roles' => ['gerant']]),
     'dernier administrateur', 'Le dernier administrateur ne peut pas se retirer le rôle Administrateur');
leve(fn() => ParametreControleur::activerCompte($admin, false), 'dernier administrateur', 'Le dernier administrateur ne peut pas être désactivé');
// Même garde-fou quand la demande vient d'un autre compte (cas d'une matrice de permissions élargie).
connecter_comme('gerant');
leve(fn() => ParametreControleur::enregistrerCompte($admin, ['nom' => 'Admin Test', 'telephone' => '0990000101', 'roles' => ['vendeur']]),
     'dernier administrateur', 'Un autre compte ne peut pas rétrograder le dernier administrateur');
leve(fn() => ParametreControleur::activerCompte($admin, false), 'dernier administrateur', 'Ni le désactiver');
connecter_comme('admin');
verifier(Utilisateur::roles(Utilisateur::trouver($admin)) === ['admin'] && (int) Utilisateur::trouver($admin)['actif'] === 1, 'L\'administrateur est intact');

// Avec un second administrateur, le premier pourrait être rétrogradé… mais pas par lui-même.
ParametreControleur::enregistrerCompte($gerant, ['nom' => 'Gerant Test', 'telephone' => '0990000102', 'roles' => ['admin', 'gerant']]);
egal(2, Utilisateur::compterAdmins(), 'Second administrateur nommé');
leve(fn() => ParametreControleur::enregistrerCompte($admin, ['nom' => 'Admin Test', 'telephone' => '0990000101', 'roles' => ['admin', 'vendeur']]),
     'propre compte', 'On ne modifie pas ses propres rôles');
leve(fn() => ParametreControleur::enregistrerCompte($admin, ['nom' => 'Admin Test', 'telephone' => '0990000101', 'roles' => ['vendeur']]),
     'propre compte', 'Ni pour se rétrograder, même s\'il reste un autre administrateur');
leve(fn() => ParametreControleur::activerCompte($admin, false), 'propre compte', 'On ne se désactive pas soi-même');
leve(fn() => ParametreControleur::reinitialiserMotDePasse($admin, 'Nouveau-Secret-58'), 'Mon compte', 'Son propre mot de passe se change dans « Mon compte »');
verifier(Utilisateur::roles(Utilisateur::trouver($admin)) === ['admin'], 'Les rôles de la personne connectée n\'ont pas bougé');
// L'autre administrateur, lui, peut être rétrogradé par le premier.
ParametreControleur::enregistrerCompte($gerant, ['nom' => 'Gerant Test', 'telephone' => '0990000102', 'roles' => ['gerant']]);
egal(1, Utilisateur::compterAdmins(), 'Le second administrateur est redevenu gérant : il en reste un');

section('Étanchéité : comptes et caisses d\'une autre boutique');
$autre = $GLOBALS['autre_admin_test'];
leve(fn() => ParametreControleur::enregistrerCompte($autre, ['nom' => 'Pirate', 'telephone' => '0990001000', 'roles' => ['vendeur']]), 'introuvable', 'Modifier un compte d\'une autre boutique : « introuvable »');
leve(fn() => ParametreControleur::activerCompte($autre, false), 'introuvable', 'Le désactiver : « introuvable »');
leve(fn() => ParametreControleur::reinitialiserMotDePasse($autre, 'Nouveau-Secret-58'), 'introuvable', 'Changer son mot de passe : « introuvable »');
$u_autre = Utilisateur::trouver($autre);
verifier($u_autre['nom_complet'] === 'Autre Admin' && (int) $u_autre['actif'] === 1 && password_verify('mot-de-passe-test', $u_autre['mot_de_passe']), 'Le compte de l\'autre boutique est intact');
connecter_autre_boutique();
leve(fn() => Compte::modifier($banque, 'Volée'), 'introuvable', 'Renommer la caisse d\'une autre boutique : « introuvable »');
leve(fn() => Compte::activer($banque, false), 'introuvable', 'La désactiver : « introuvable »');
leve(fn() => Compte::soldeInitial($vide, 100), 'introuvable', 'Y inscrire un solde initial : « introuvable »');
verifier(!in_array($banque, array_column(Compte::tous(), 'id')), 'Sa liste de comptes ne montre pas ceux de la première boutique');
Compte::creer('Banque Test USD', 'banque', 'USD');
verifier(true, 'Le même nom de compte peut exister dans deux boutiques différentes');
egal('Autre Boutique', boutique(true)['nom'], 'Les réglages de l\'autre boutique n\'ont pas été touchés');
egal(0, ParametreControleur::journalCompter(['action' => 'parametres']) - 1, 'Son journal ne contient que sa propre action (la création du compte ci-dessus)');
connecter_comme('admin');

// ====================================================================== Journal
section('Journal : filtres et lecture');
$tout = ParametreControleur::journalCompter();
verifier($tout >= 15, "Le journal de la boutique a enregistré les modifications de ce test ($tout entrées)");
$reglages = ParametreControleur::journalLignes(['action' => 'parametres'], 200);
verifier($reglages && !array_filter($reglages, fn($l) => !str_starts_with($l['action'], 'parametres.')), 'Filtre par type « parametres » : rien d\'autre');
$par_personne = ParametreControleur::journalLignes(['utilisateur_id' => $vendeur], 200);
egal([], $par_personne, 'Filtre par personne : le vendeur n\'a rien fait');
egal($tout, ParametreControleur::journalCompter(['du' => date('Y-m-d'), 'au' => date('Y-m-d')]), 'Filtre par période : tout est d\'aujourd\'hui');
egal(0, ParametreControleur::journalCompter(['du' => '2020-01-01', 'au' => '2020-12-31']), 'Rien en 2020');
egal(0, ParametreControleur::journalCompter(['action' => 'parametre']), 'Le préfixe s\'arrête au point : « parametre » ne retient pas « parametres.… »');
$lisible = ParametreControleur::detailsLisibles(json_encode(['avant' => ['taux_usd_cdf' => 2800.0, 'roles' => 'vendeur,livreur'], 'apres' => ['taux_usd_cdf' => 2950.5, 'roles' => 'magasinier']]));
verifier(count($lisible) === 2 && $lisible[0]['libelle'] === 'Taux (FC pour 1 $)' && str_contains($lisible[0]['apres'], '950,5')
    && $lisible[1]['avant'] === 'Vendeur, Livreur' && $lisible[1]['apres'] === 'Magasinier', 'Détails lisibles : libellés, nombres et rôles en clair, avant → après');
egal('Compte modifié', ParametreControleur::libelleAction('utilisateurs.modifier'), 'Libellé d\'une action connue');
egal('Module inconnu › faire', ParametreControleur::libelleAction('module_inconnu.faire'), 'Une action inconnue reste lisible');

// ====================================================================== Export des données de la boutique
section('Export des données de la boutique : ni autre boutique, ni mot de passe');
// Des données dans les deux boutiques, y compris dans une table fille sans boutique_id (livraison_evenements).
$semer = function (string $marque) {
    bdd()->prepare('INSERT INTO clients (boutique_id, nom, telephone, notes) VALUES (?, ?, ?, ?)')
         ->execute([boutique_id(), "Client $marque", '243970000000', "Note de $marque : l'été « chaud »\nseconde ligne 😀 \\ fin"]);
    bdd()->prepare("INSERT INTO ventes (boutique_id, numero, devise, taux, total) VALUES (?, 'V-2026-00001', 'USD', 2800, 20)")->execute([boutique_id()]);
    $vente = (int) bdd()->lastInsertId();
    bdd()->prepare("INSERT INTO livraisons (boutique_id, vente_id, client_nom, telephone, devise) VALUES (?, ?, ?, '243970000000', 'USD')")
         ->execute([boutique_id(), $vente, "Client $marque"]);
    bdd()->prepare("INSERT INTO livraison_evenements (livraison_id, statut, note) VALUES (?, 'a_preparer', ?)")->execute([(int) bdd()->lastInsertId(), "Événement $marque"]);
};
$semer('MIENNE');
connecter_autre_boutique();
$semer('SECRET-AUTRE');
connecter_comme('admin');

$flux = fopen('php://memory', 'w+');
$comptes = Sauvegarde::exporterBoutique($flux);
rewind($flux);
$brut = stream_get_contents($flux);
fclose($flux);
$export = json_decode($brut, true);
verifier(is_array($export) && ($export['format'] ?? '') === 'dukani-boutique-1' && (int) $export['boutique']['id'] === boutique_id(), 'Le fichier est un JSON valide, au nom de la boutique');
$etrangeres = 0;
$secrets = 0;
foreach ($export['tables'] as $table => $lignes) {
    foreach ($lignes as $ligne) {
        if (array_key_exists('boutique_id', $ligne) && (int) $ligne['boutique_id'] !== boutique_id()) {
            $etrangeres++;
        }
        if (array_key_exists('mot_de_passe', $ligne)) {
            $secrets++;
        }
    }
}
egal(0, $etrangeres, 'Aucune ligne ne porte le boutique_id d\'une autre boutique');
egal(0, $secrets, 'Aucune colonne « mot_de_passe »');
verifier(!str_contains($brut, '$2y$') && !str_contains($brut, 'mot-de-passe-test'), 'Aucune empreinte de mot de passe dans le fichier');
verifier(!str_contains($brut, 'SECRET-AUTRE') && !str_contains($brut, 'Autre Boutique') && !str_contains($brut, 'Autre Admin') && !str_contains($brut, '243990001000'),
    'Rien de l\'autre boutique : ni client, ni événement de livraison, ni nom, ni numéro');
verifier(count($export['tables']['boutiques']) === 1 && (int) $export['tables']['boutiques'][0]['id'] === boutique_id(), 'Table boutiques : la seule ligne de cette boutique');
egal(6, count($export['tables']['utilisateurs']), 'Les 6 comptes de la boutique y sont (sans mot de passe)');
verifier(count($export['tables']['livraison_evenements']) === 1 && $export['tables']['livraison_evenements'][0]['note'] === 'Événement MIENNE',
    'Table fille sans boutique_id (livraison_evenements) : rattachée par ses clés étrangères, la sienne seulement');
verifier(str_contains($export['tables']['clients'][0]['notes'], "« chaud »\nseconde ligne 😀 \\ fin"), 'Accents, guillemets, retour à la ligne et émoji conservés');
verifier(!isset($export['tables']['tentatives']), 'La table des essais de connexion (sans lien avec une boutique) n\'est pas exportée');
verifier(isset($export['tables']['caisse_mouvements'], $export['tables']['journal'], $export['tables']['caisses']) && $comptes === $export['lignes'], 'Caisses, mouvements et journal présents ; le décompte annoncé correspond');
connecter_autre_boutique();
$flux = fopen('php://memory', 'w+');
Sauvegarde::exporterBoutique($flux);
rewind($flux);
$brut_autre = stream_get_contents($flux);
fclose($flux);
verifier(str_contains($brut_autre, 'SECRET-AUTRE') && !str_contains($brut_autre, 'MIENNE') && !str_contains($brut_autre, 'Boutique Élégance'), 'Et l\'export de l\'autre boutique ne contient que les siennes');
connecter_comme('admin');

// ====================================================================== Sauvegarde complète et restauration
section('Sauvegarde complète → restauration (aller-retour sur la base jetable)');
$base = (string) config('db')['nom'];
$copie = $base . '_copie';
$dossier = sys_get_temp_dir() . '/dukani_test_' . bin2hex(random_bytes(4));
$db = config('db');
$serveur = new PDO("mysql:host={$db['hote']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sommes = function (string $nom_base) use ($serveur): array {
    $resultat = [];
    foreach ($serveur->query("SHOW FULL TABLES FROM `$nom_base` WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0) as $table) {
        $resultat[$table] = (string) $serveur->query("CHECKSUM TABLE `$nom_base`.`$table`")->fetch(PDO::FETCH_NUM)[1];
    }
    ksort($resultat);
    return $resultat;
};
try {
    $reference = $sommes($base);
    foreach (['mysqldump' => false, 'php' => true] as $methode => $php) {
        if (!$php && Sauvegarde::programme('mysqldump') === null) {
            echo "    (non exécuté : mysqldump introuvable sur ce poste — seul l'export PHP est essayé)\n";
            continue;
        }
        $serveur->exec("DROP DATABASE IF EXISTS `$copie`");
        $r = Sauvegarde::creer(['dossier' => $dossier, 'php' => $php, 'sans_fichiers' => true, 'garder' => 0]);
        verifier($r['methode'] === $methode && is_file($r['base']) && filesize($r['base']) > 500 && !is_file($r['base'] . '.partiel'), "Export $methode : fichier .sql.gz écrit, rien de partiel");
        egal(Sauvegarde::compterLignes($base), $r['tables'], "Export $methode : le nombre de lignes annoncé par table est celui de la base");
        $contenu = (string) gzdecode((string) file_get_contents($r['base']));
        verifier(!str_contains($contenu, 'CREATE DATABASE') && !preg_match('/^USE /m', $contenu), "Export $methode : restaurable dans une base d'un autre nom (ni CREATE DATABASE ni USE)");
        verifier(is_file($dossier . '/.htaccess'), "Export $methode : dossier fermé au web par un .htaccess");
        $v = Sauvegarde::restaurer($r['base'], $copie, ['php' => $php]);
        verifier($v['conforme'] === true && !$v['ecarts'], "Restauration ($v[methode]) : conforme, aucune table en écart");
        egal(count($reference), count($v['tables']), "Restauration ($v[methode]) : les " . count($reference) . ' tables sont là');
        egal($reference, $sommes($copie), "Restauration ($v[methode]) : contenu identique table par table (sommes de contrôle)");
        sleep(1);   // l'horodatage du nom de fichier est à la seconde
    }
    // Détection d'un écart : une ligne retirée de la copie après coup.
    $serveur->exec("DELETE FROM `$copie`.`livraison_evenements` LIMIT 1");
    $attendu = ['tables' => Sauvegarde::compterLignes($base)];
    $v = Sauvegarde::verifier($copie, $attendu);
    verifier($v['conforme'] === false && array_keys($v['ecarts']) === ['livraison_evenements'], 'La vérification signale la table où il manque une ligne');
    // Restauration croisée : sauvegarde mysqldump relue en PHP (hébergement sans client mysql).
    $jeux = Sauvegarde::liste($dossier, $base);
    $par_mysqldump = end($jeux);
    if (count($jeux) === 2) {
        $serveur->exec("DROP DATABASE IF EXISTS `$copie`");
        $v = Sauvegarde::restaurer($par_mysqldump['base'], $copie, ['php' => true]);
        verifier($v['conforme'] === true && $sommes($copie) === $reference, 'Une sauvegarde mysqldump se restaure aussi en PHP pur, contenu identique');
    }
    leve_runtime(fn() => Sauvegarde::restaurer($dossier . '/absent.sql.gz', $copie), 'introuvable', 'Fichier de sauvegarde absent : refusé');
    leve_runtime(fn() => Sauvegarde::restaurer($par_mysqldump['base'], 'nom; DROP'), 'invalide', 'Nom de base invalide : refusé');

    section('Rotation des sauvegardes');
    foreach (['20260101-010000', '20260102-010000', '20260103-010000', '20260104-010000'] as $h) {
        file_put_contents("$dossier/{$base}_$h.sql.gz", 'x');
        file_put_contents("$dossier/{$base}_{$h}_fichiers.tar.gz", 'x');
    }
    file_put_contents("$dossier/autre_base_20260101-010000.sql.gz", 'x');
    file_put_contents("$dossier/notes.txt", 'x');
    $avant = array_column(Sauvegarde::liste($dossier, $base), 'horodatage');
    $supprimes = Sauvegarde::roter(3, $dossier, $base);
    $restants = array_column(Sauvegarde::liste($dossier, $base), 'horodatage');
    verifier(count($restants) === 3 && count($avant) - 3 === count(array_unique(array_map(fn($f) => substr(basename($f), strlen($base) + 1, 15), $supprimes))),
        'Rotation à 3 : ' . count($avant) . ' sauvegardes avant, 3 après');
    egal(array_slice($avant, 0, 3), $restants, 'Ce sont les trois plus récentes qui restent');
    verifier(!is_file("$dossier/{$base}_20260101-010000.sql.gz") && !is_file("$dossier/{$base}_20260101-010000_fichiers.tar.gz"), 'La plus ancienne est supprimée, base et fichiers');
    verifier(is_file("$dossier/autre_base_20260101-010000.sql.gz") && is_file("$dossier/notes.txt"), 'Les fichiers d\'une autre base ou étrangers aux sauvegardes ne sont jamais touchés');

    section('Archive des fichiers déposés (tar.gz) : aller-retour');
    $source = "$dossier/source";
    mkdir("$source/b1", 0777, true);
    mkdir("$source/b2/" . str_repeat('sous-dossier-long/', 6), 0777, true);
    // Fichiers tels que l'application les dépose : b<boutique>/<32 caractères hexadécimaux>.<jpg|png|webp|pdf>, et le .htaccess de la racine.
    $deposes = ['.htaccess' => "Require all denied\n", 'b1/' . str_repeat('0a', 16) . '.jpg' => random_bytes(70000), 'b1/' . str_repeat('1b', 16) . '.pdf' => '',
                'b1/' . str_repeat('2c', 16) . '.png' => str_repeat('A', 1024), 'b2/' . str_repeat('3d', 16) . '.webp' => 'RIFF' . random_bytes(300)];
    // Noms que l'application n'écrit jamais : archivés tels quels, mais jamais restaurés.
    $etrangers = ['b1/pile-512.bin' => str_repeat('A', 1024), 'b1/coquille.php' => '<?php echo 1;', 'b1/.htaccess' => "Require all granted\n",
                  'b1/' . str_repeat('4e', 16) . '.gif' => 'x', 'photo.jpg' => 'x', 'b1/' . str_repeat('5f', 16) . '.jpg.php' => 'x',
                  'b2/' . str_repeat('sous-dossier-long/', 6) . 'facture-avec-un-nom-de-fichier-assez-long.pdf' => "%PDF-1.4\n" . random_bytes(300)];
    foreach ($deposes + $etrangers as $nom => $contenu) {
        file_put_contents("$source/$nom", $contenu);
    }
    $archive = "$dossier/essai_fichiers.tar.gz";
    egal(12, Sauvegarde::archiverDossier($source, $archive), 'Archivage : 12 fichiers (5 déposés par l\'application, 7 étrangers)');
    $ignores = null;
    egal(5, Sauvegarde::extraireArchive($archive, "$dossier/extrait", $ignores), 'Extraction : les 5 fichiers déposés par l\'application');
    egal(7, $ignores, 'Les 7 autres noms sont ignorés et comptés pour le compte rendu');
    $identiques = true;
    foreach ($deposes as $nom => $contenu) {
        $identiques = $identiques && is_file("$dossier/extrait/$nom") && md5_file("$source/$nom") === md5_file("$dossier/extrait/$nom");
    }
    verifier($identiques, 'Chaque fichier extrait est identique à l\'original (binaire, vide, multiple de 512 octets)');
    $restaures = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dossier/extrait", FilesystemIterator::SKIP_DOTS)) as $f) {
        $restaures += $f->isFile() ? 1 : 0;
    }
    $absents = !array_filter(array_keys($etrangers), fn($nom) => file_exists("$dossier/extrait/$nom"));
    verifier($restaures === 5 && $absents && !is_dir("$dossier/extrait/b2/sous-dossier-long"),
             'Rien d\'autre n\'est écrit : ni script, ni .htaccess de sous-dossier, ni autre extension, ni fichier hors d\'un dossier de boutique, ni sous-dossier');
    $tar = trim((string) @shell_exec('tar --version 2>&1'));
    if ($tar !== '' && stripos($tar, 'tar') !== false) {
        $ici = getcwd();
        chdir($dossier);   // nom relatif : GNU tar prendrait « C: » pour un hôte distant
        $liste = array_filter(array_map('trim', explode("\n", (string) shell_exec('tar -tzf essai_fichiers.tar.gz 2>&1'))));
        chdir($ici);
        verifier(in_array('b1/pile-512.bin', $liste, true) && count($liste) === 12, 'L\'archive est lisible par la commande tar du système (12 entrées, chemin long compris)');
    } else {
        echo "    (non exécuté : commande tar absente de ce poste)\n";
    }
    // Archive piégée : un chemin qui sortirait du dossier de destination.
    $entete = new ReflectionMethod('Sauvegarde', 'enteteTar');
    $entete->setAccessible(true);
    $piege = gzopen("$dossier/piege.tar.gz", 'wb');
    gzwrite($piege, $entete->invoke(null, '../evasion.txt', 5, time()) . str_pad('pirat', 512, "\0") . str_repeat("\0", 1024));
    gzclose($piege);
    leve_runtime(fn() => Sauvegarde::extraireArchive("$dossier/piege.tar.gz", "$dossier/extrait2"), 'refusé', 'Un chemin « ../ » dans une archive est refusé');
    verifier(!is_file("$dossier/evasion.txt"), '… et rien n\'est écrit hors du dossier de destination');
    file_put_contents("$dossier/abime.tar.gz", gzencode(str_repeat('Z', 600)));
    leve_runtime(fn() => Sauvegarde::extraireArchive("$dossier/abime.tar.gz", "$dossier/extrait3"), 'endommagée', 'Une archive endommagée est refusée');
} finally {
    $serveur->exec("DROP DATABASE IF EXISTS `$copie`");
    supprimer_dossier($dossier);
}

/** Comme leve(), pour les erreurs d'exploitation (RuntimeException) des sauvegardes. */
function leve_runtime(callable $f, string $fragment, string $message): void {
    try {
        $f();
        verifier(false, $message . ' (aucune erreur levée)');
    } catch (RuntimeException $e) {
        $ok = mb_stripos($e->getMessage(), $fragment) !== false;
        verifier($ok, $message . ($ok ? '' : ' (message obtenu : ' . $e->getMessage() . ')'));
    }
}

// ====================================================================== Par HTTP (vrai site, base « dukani »)
require_once __DIR__ . '/http.php';

/** GET sans session ni redirection : code HTTP d'une adresse du site. */
function code_http(string $chemin): int {
    $ch = curl_init('http://localhost/boutiques/' . $chemin);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => false, CURLOPT_TIMEOUT => 15]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return $code;
}

/** Vrai si la page reçue est la page attendue, sans erreur PHP visible. */
function page_saine(array $r, int $code, string $titre = ''): bool {
    return $r['code'] === $code && !ClientHttp::erreursPhp($r['corps']) && ($titre === '' || str_contains($r['corps'], '<title>' . $titre));
}

section('HTTP : fichiers interdits au web (.htaccess)');
if (code_http('connexion') !== 200) {
    echo "    (non exécuté : http://localhost/boutiques/ ne répond pas — essais HTTP sautés)\n";
    return;
}
foreach (['config/config.php', 'sql/schema.sql', 'sauvegardes/', 'tests/http.php', 'CLAUDE.md', 'README.md', 'scripts/sauvegarder.php', 'bureau/main.js',
          'models/Sauvegarde.php', 'config/comptes_demo.local.txt', '.gitignore', 'docs/SAUVEGARDE.md'] as $chemin) {
    egal(403, code_http($chemin), "/$chemin → 403");
}
egal(200, code_http('assets/css/parametres.css'), '/assets/css/parametres.css → 200 (les ressources publiques restent servies)');
egal(200, code_http('confidentialite'), 'Page publique « Confidentialité » → 200 sans connexion');

section('HTTP : adresses propres');
$ch = curl_init('http://localhost/boutiques/?page=confidentialite&x=1');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 15]);
$entetes = (string) curl_exec($ch);
$code_ancien = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
verifier($code_ancien === 301 && preg_match('#^Location: /boutiques/confidentialite\?x=1\s*$#mi', $entetes),
    'Ancienne adresse ?page=confidentialite&x=1 → 301 vers /boutiques/confidentialite?x=1');
egal(404, code_http('page-inexistante'), '/page-inexistante → 404 (page introuvable de l\'application)');
egal(302, code_http('sauvegarde'), '/sauvegarde → la page (renvoi à la connexion), à côté du dossier protégé sauvegardes/');
egal(403, code_http('sauvegardes/x.json'), '/sauvegardes/x.json → 403 (le dossier reste fermé)');

section('HTTP : pages et refus par rôle (comptes de démonstration)');
$demo = ClientHttp::comptesDemo();
if (!isset($demo['admin'], $demo['gerant'], $demo['vendeur'], $demo['livreur'])) {
    echo "    (non exécuté : config/comptes_demo.local.txt absent — lancez php scripts/installer.php --demo)\n";
} else {
    $c = new ClientHttp();
    $c->connecter(...$demo['admin']);
    foreach (['parametres' => 'Paramètres', 'utilisateurs' => 'Utilisateurs', 'utilisateur' => 'Nouveau compte', 'journal' => 'Journal', 'sauvegarde' => 'Sauvegarde', 'profil' => 'Mon compte'] as $page => $titre) {
        verifier(page_saine($c->get($page), 200, $titre), "Administrateur : « $page » s'ouvre (200, sans erreur PHP)");
    }
    foreach (['devises', 'regles', 'caisses'] as $onglet) {
        verifier(page_saine($c->get('parametres', ['onglet' => $onglet]), 200, 'Paramètres'), "Administrateur : onglet « $onglet » (200, sans erreur PHP)");
    }
    verifier(page_saine($c->get('journal', ['periode' => 'tout', 'type' => 'connexion']), 200, 'Journal'), 'Administrateur : journal filtré (200, sans erreur PHP)');
    egal(403, $c->get('plateforme')['code'], 'Administrateur d\'une boutique : « plateforme » → 403');
    egal(404, $c->get('utilisateur', ['id' => 99999999])['code'], 'Fiche d\'un compte inexistant ou d\'une autre boutique → 404');
    foreach (['gerant', 'vendeur', 'livreur'] as $role) {
        $c = new ClientHttp();
        $c->connecter(...$demo[$role]);
        foreach (['parametres', 'utilisateurs', 'utilisateur', 'journal', 'sauvegarde'] as $page) {
            egal(403, $c->get($page)['code'], ucfirst($role) . " : « $page » → 403");
        }
        verifier(page_saine($c->get('profil'), 200, 'Mon compte'), ucfirst($role) . ' : « profil » s\'ouvre (200, sans erreur PHP)');
        $r = $c->post('parametres', ['action' => 'devises', 'taux_usd_cdf' => '1']);
        egal(403, $r['code'], ucfirst($role) . ' : POST sur « parametres » → 403');
    }
    if (isset($demo['plateforme'])) {
        $c = new ClientHttp();
        $c->connecter(...$demo['plateforme']);
        verifier(page_saine($c->get('plateforme'), 200, 'Plateforme'), 'Compte de plateforme : « plateforme » s\'ouvre (200, sans erreur PHP)');
        verifier(page_saine($c->get('profil'), 200, 'Mon compte'), 'Compte de plateforme : « profil » s\'ouvre (200, sans erreur PHP)');
        $r = $c->get('parametres');
        verifier(str_contains($r['adresse'], '/plateforme'), 'Compte de plateforme : « parametres » le renvoie vers la plateforme (il n\'a pas de boutique)');
    } else {
        echo "    (non exécuté : pas de ligne « plateforme » dans config/comptes_demo.local.txt)\n";
    }
}

section('HTTP : formulaires (boutique d\'essai créée puis supprimée dans « dukani »)');
// Connexion directe à la vraie base (le test, lui, tourne sur sa base jetable).
$jetable = getenv('DUKANI_BDD');
putenv('DUKANI_BDD');
$reel = (require dirname(__DIR__) . '/config/config.php')['db'];
putenv('DUKANI_BDD=' . $jetable);
$vraie = new PDO("mysql:host={$reel['hote']};dbname={$reel['nom']};charset=utf8mb4", $reel['utilisateur'], $reel['mot_de_passe'],
                 [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$un = function (string $sql, array $valeurs = []) use ($vraie) {
    $st = $vraie->prepare($sql);
    $st->execute($valeurs);
    return $st->fetchColumn();
};
$tel_essai = '243990008801';
$tel_employe = '243990008802';
/** Supprime la boutique d'essai (reconnue à son numéro ET à son nom) et tout ce qui lui appartient. */
$eid = 0;
$nettoyer = function () use ($vraie, $tel_essai, $tel_employe, &$eid) {
    $st = $vraie->prepare("SELECT b.id FROM boutiques b JOIN utilisateurs u ON u.boutique_id = b.id WHERE u.telephone = ? AND b.nom LIKE 'Essai Paramètres%'");
    $st->execute([$tel_essai]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN, 0) as $id) {
        foreach (['caisse_mouvements', 'journal', 'jetons_operation'] as $table) {
            $vraie->prepare("DELETE FROM $table WHERE boutique_id = ?")->execute([$id]);
        }
        $vraie->prepare("DELETE FROM journal WHERE boutique_id IS NULL AND objet = 'boutique' AND objet_id = ? AND action LIKE 'plateforme.boutique.%'")->execute([$id]);
        $vraie->prepare("DELETE FROM boutiques WHERE id = ? AND nom LIKE 'Essai Paramètres%'")->execute([$id]);
        $vraie->prepare('DELETE FROM tentatives WHERE cle = ?')->execute([hash('sha256', 'compte-unicite:' . $id)]);
    }
    $vraie->prepare('DELETE FROM tentatives WHERE cle IN (?, ?, ?)')->execute([
        hash('sha256', 'connexion:' . $tel_essai), hash('sha256', 'connexion:' . $tel_employe), hash('sha256', 'profil:' . $eid)]);
};
$nettoyer();
$mdp_essai = 'Essai-' . bin2hex(random_bytes(6));
try {
    $vraie->prepare("INSERT INTO boutiques (nom, ville, telephone, devise_principale) VALUES ('Essai Paramètres (test automatique)', 'Bukavu', ?, 'USD')")->execute([$tel_essai]);
    $bid = (int) $vraie->lastInsertId();
    $vraie->prepare("INSERT INTO utilisateurs (boutique_id, nom_complet, telephone, mot_de_passe, roles) VALUES (?, 'Essai Proprietaire', ?, ?, 'admin')")
          ->execute([$bid, $tel_essai, password_hash($mdp_essai, PASSWORD_DEFAULT)]);
    $uid = (int) $vraie->lastInsertId();
    $vraie->prepare("INSERT INTO caisses (boutique_id, nom, type, devise) VALUES (?, 'Caisse USD', 'caisse', 'USD')")->execute([$bid]);

    $c = new ClientHttp();
    $r = $c->connecter($tel_essai, $mdp_essai);
    verifier($r['code'] === 200 && !str_contains($r['adresse'], '/connexion'), 'Le propriétaire de la boutique d\'essai se connecte');

    // --- Réglages
    $c->get('parametres');
    $r = $c->post('parametres', ['action' => 'boutique', 'nom' => 'Essai Paramètres (renommée)', 'telephone' => '0990008801', 'email' => '', 'adresse' => 'Avenue du test', 'ville' => 'Goma', 'mentions_recu' => 'Merci']);
    verifier(page_saine($r, 200) && in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && $un('SELECT ville FROM boutiques WHERE id = ?', [$bid]) === 'Goma',
        'POST « boutique » : flash de succès, ville enregistrée');
    $r = $c->post('parametres', ['action' => 'boutique', 'nom' => '']);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && $un('SELECT nom FROM boutiques WHERE id = ?', [$bid]) === 'Essai Paramètres (renommée)',
        'POST « boutique » avec un nom vide : message d\'erreur, rien n\'est modifié');
    $r = $c->post('parametres', ['action' => 'devises', 'taux_usd_cdf' => '3 000']);
    verifier(str_contains($r['adresse'], 'onglet=devises') && abs((float) $un('SELECT taux_usd_cdf FROM boutiques WHERE id = ?', [$bid]) - 3000) < 0.001, 'POST « devises » : taux 3 000 enregistré, retour sur l\'onglet Devises');
    $r = $c->post('parametres', ['action' => 'regles', 'remise_max_vendeur' => '10', 'repartition_frais' => 'quantite']);
    verifier($un('SELECT repartition_frais FROM boutiques WHERE id = ?', [$bid]) === 'quantite' && str_contains($r['adresse'], 'onglet=regles'), 'POST « regles » : répartition à la quantité enregistrée');
    $r = $c->post('parametres', ['action' => 'devises', 'taux_usd_cdf' => '9999', 'csrf' => str_repeat('0', 64)]);
    verifier(abs((float) $un('SELECT taux_usd_cdf FROM boutiques WHERE id = ?', [$bid]) - 3000) < 0.001, 'POST sans le bon jeton CSRF : rien n\'est modifié');

    // --- Caisses
    $r = $c->get('parametres', ['onglet' => 'caisses']);
    $jeton_ajout = $c->jeton($r['corps']);
    $champs = ['action' => 'caisse-ajouter', 'nom' => 'Banque essai', 'type' => 'banque', 'devise' => 'USD', 'solde_initial' => '100', 'jeton' => $jeton_ajout];
    $r = $c->post('parametres', $champs);
    $caisse_essai = (int) $un("SELECT id FROM caisses WHERE boutique_id = ? AND nom = 'Banque essai'", [$bid]);
    verifier($caisse_essai > 0 && str_contains($r['corps'], 'Banque essai') && in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true), 'POST « caisse-ajouter » : compte créé et affiché');
    $r = $c->post('parametres', $champs);
    verifier(in_array('info', array_column(ClientHttp::flashs($r['corps']), 'type'), true)
        && (int) $un('SELECT COUNT(*) FROM caisse_mouvements WHERE caisse_id = ?', [$caisse_essai]) === 1
        && (int) $un("SELECT COUNT(*) FROM caisses WHERE boutique_id = ? AND nom = 'Banque essai'", [$bid]) === 1, 'Même formulaire renvoyé (double clic) : « déjà enregistré », un seul compte, un seul mouvement');
    verifier(page_saine($c->get('parametres', ['onglet' => 'caisses', 'compte' => $caisse_essai]), 200, 'Paramètres'), 'Fiche du compte (onglet caisses, ?compte=) : 200 sans erreur PHP');
    $r = $c->post('parametres', ['action' => 'caisse-desactiver', 'id' => $caisse_essai]);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && (int) $un('SELECT actif FROM caisses WHERE id = ?', [$caisse_essai]) === 1, 'POST « caisse-desactiver » avec un solde de 100 $ : refusé');
    $c->post('parametres', ['action' => 'caisse-modifier', 'id' => $caisse_essai, 'nom' => 'Banque essai renommée']);
    egal('Banque essai renommée', $un('SELECT nom FROM caisses WHERE id = ?', [$caisse_essai]), 'POST « caisse-modifier » : renommage enregistré');

    // --- Comptes
    $mdp_employe = 'Employe-' . bin2hex(random_bytes(5));
    $r = $c->post('utilisateur', ['action' => 'enregistrer', 'nom' => 'Essai Employe', 'telephone' => '0990008802', 'email' => '', 'roles' => ['vendeur'], 'mot_de_passe' => $mdp_employe]);
    $eid = (int) $un('SELECT id FROM utilisateurs WHERE telephone = ? AND boutique_id = ?', [$tel_employe, $bid]);
    verifier($eid > 0 && str_contains($r['adresse'], '/utilisateurs') && str_contains($r['corps'], 'Essai Employe'), 'POST « utilisateur » : compte créé, retour à la liste où il figure');
    $tel_pris = $un('SELECT telephone FROM utilisateurs WHERE boutique_id IS NULL OR boutique_id <> ? ORDER BY id LIMIT 1', [$bid]) ?: $tel_essai;
    $r = $c->post('utilisateur', ['action' => 'enregistrer', 'nom' => 'Essai Doublon', 'telephone' => '+' . $tel_pris, 'roles' => ['vendeur'], 'mot_de_passe' => $mdp_employe]);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && str_contains($r['corps'], 'value="Essai Doublon"') && !str_contains($r['corps'], $mdp_employe),
        'Numéro d\'un compte d\'une autre boutique : refusé, la saisie revient dans le formulaire (sans le mot de passe)');
    verifier(page_saine($c->get('utilisateur', ['id' => $eid]), 200, 'Essai Employe'), 'Fiche du nouveau compte : 200 sans erreur PHP');
    verifier(page_saine($c->get('utilisateur', ['id' => $uid]), 200, 'Essai Proprietaire'), 'Fiche de son propre compte : 200 sans erreur PHP');
    $etranger = (int) $un('SELECT id FROM utilisateurs WHERE boutique_id IS NOT NULL AND boutique_id <> ? ORDER BY id LIMIT 1', [$bid]);
    if ($etranger) {
        egal(404, $c->get('utilisateur', ['id' => $etranger])['code'], 'Fiche d\'un compte d\'une autre boutique → 404');
        $r = $c->post('utilisateur', ['action' => 'desactiver', 'id' => $etranger]);
        verifier($r['code'] === 404 && (int) $un('SELECT actif FROM utilisateurs WHERE id = ?', [$etranger]) === 1, 'POST de désactivation sur un compte d\'une autre boutique → 404, compte intact');
    }
    $r = $c->post('utilisateur', ['action' => 'enregistrer', 'id' => $uid, 'nom' => 'Essai Proprietaire', 'telephone' => '0990008801', 'roles' => ['vendeur']], ['id' => $uid]);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && $un('SELECT roles FROM utilisateurs WHERE id = ?', [$uid]) === 'admin', 'Se retirer le rôle Administrateur : refusé');

    $e = new ClientHttp();
    $r = $e->connecter($tel_employe, $mdp_employe);
    verifier(!str_contains($r['adresse'], '/connexion'), 'Le nouveau compte se connecte avec son mot de passe provisoire');
    // Mot de passe provisoire : tant qu'il n'est pas remplacé, toute page renvoie à « Mon compte ».
    egal(1, (int) $un('SELECT mdp_provisoire FROM utilisateurs WHERE id = ?', [$eid]), 'Compte créé par l\'écran Utilisateurs : mdp_provisoire = 1');
    verifier(str_contains($r['adresse'], '/profil') && page_saine($r, 200, 'Mon compte'), 'À la connexion, il arrive sur « Mon compte » (200 sans erreur PHP)');
    verifier(str_contains($r['corps'], 'Votre mot de passe est provisoire.') && strpos($r['corps'], 'Changer mon mot de passe') < strpos($r['corps'], 'Mes coordonnées'),
        '« Mon compte » l\'annonce en tête et présente d\'abord le changement de mot de passe');
    foreach (['tableau', 'ventes', 'vente-nouvelle', 'articles', 'clients', 'parametres'] as $page_fermee) {
        $r = $e->get($page_fermee);
        verifier(str_contains($r['adresse'], '/profil') && in_array('alerte', array_column(ClientHttp::flashs($r['corps']), 'type'), true),
            "Mot de passe provisoire : « $page_fermee » renvoie à « Mon compte » avec un avertissement");
    }
    $r = $e->post('profil', ['action' => 'mot_de_passe', 'mot_de_passe_actuel' => $mdp_employe, 'nouveau_mot_de_passe' => $mdp_employe]);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && (int) $un('SELECT mdp_provisoire FROM utilisateurs WHERE id = ?', [$eid]) === 1,
        'Reprendre le mot de passe provisoire comme mot de passe : refusé, toujours provisoire');
    $mdp_provisoire_http = $mdp_employe;
    $mdp_employe = 'Choisi-' . bin2hex(random_bytes(5));
    $r = $e->post('profil', ['action' => 'mot_de_passe', 'mot_de_passe_actuel' => $mdp_provisoire_http, 'nouveau_mot_de_passe' => $mdp_employe]);
    verifier(in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && (int) $un('SELECT mdp_provisoire FROM utilisateurs WHERE id = ?', [$eid]) === 0,
        'Il choisit son mot de passe : mdp_provisoire = 0');
    verifier(!str_contains($r['corps'], 'Votre mot de passe est provisoire.'), '« Mon compte » n\'affiche plus l\'avertissement');
    $r = $e->get('ventes');
    verifier($r['code'] === 200 && str_contains($r['adresse'], '/ventes'), 'Accès normal ensuite : « ventes » s\'ouvre (200)');
    egal(403, $e->get('parametres')['code'], '… et, vendeur, n\'ouvre pas les paramètres (403)');
    $r = $e->post('profil', ['nom' => 'Essai Employe Modifie', 'telephone' => '0990008802', 'email' => '', 'mot_de_passe_actuel' => 'mauvais-mot-de-passe']);
    verifier(in_array('erreur', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && $un('SELECT nom_complet FROM utilisateurs WHERE id = ?', [$eid]) === 'Essai Employe', '« Mon compte » avec un mauvais mot de passe actuel : refusé');
    $r = $e->post('profil', ['nom' => 'Essai Employe Modifie', 'telephone' => '0990008802', 'email' => '', 'mot_de_passe_actuel' => $mdp_employe]);
    verifier(in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true) && $un('SELECT nom_complet FROM utilisateurs WHERE id = ?', [$eid]) === 'Essai Employe Modifie', '« Mon compte » avec le bon mot de passe : nom enregistré');

    $mdp_reinit = 'Reinit-' . bin2hex(random_bytes(5));
    $r = $c->post('utilisateur', ['action' => 'mot_de_passe', 'id' => $eid, 'mot_de_passe' => $mdp_reinit], ['id' => $eid]);
    verifier(in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true), 'POST « mot_de_passe » : réinitialisé');
    $r = $e->get('profil');
    verifier(str_contains($r['adresse'], '/connexion'), 'La session ouverte de cette personne est fermée (renvoi à la connexion)');
    $e = new ClientHttp();
    $r = $e->connecter($tel_employe, $mdp_reinit);
    verifier(!str_contains($r['adresse'], '/connexion'), 'Elle se reconnecte avec le nouveau mot de passe');
    verifier((int) $un('SELECT mdp_provisoire FROM utilisateurs WHERE id = ?', [$eid]) === 1 && str_contains($e->get('ventes')['adresse'], '/profil'),
        'Mot de passe réinitialisé par l\'administrateur : de nouveau provisoire, renvoi à « Mon compte »');
    $c->post('utilisateur', ['action' => 'desactiver', 'id' => $eid], ['id' => $eid]);
    egal(0, (int) $un('SELECT actif FROM utilisateurs WHERE id = ?', [$eid]), 'POST « desactiver » : compte désactivé');
    verifier(str_contains($e->get('profil')['adresse'], '/connexion'), 'Sa session est fermée à la requête suivante');
    $e = new ClientHttp();
    $r = $e->connecter($tel_employe, $mdp_reinit);
    verifier(str_contains($r['adresse'], '/connexion') && str_contains($r['corps'], 'désactivé'), 'Un compte désactivé ne peut plus se connecter');

    // --- Journal et export
    $r = $c->get('journal', ['periode' => 'jour']);
    verifier(page_saine($r, 200, 'Journal') && str_contains($r['corps'], 'Compte créé') && str_contains($r['corps'], 'Mot de passe réinitialisé') && str_contains($r['corps'], 'Taux du jour modifié')
        && !str_contains($r['corps'], $mdp_reinit) && !str_contains($r['corps'], $mdp_employe) && !str_contains($r['corps'], $mdp_provisoire_http), 'Journal : créations, réinitialisation et taux y figurent en clair, jamais les mots de passe');
    $r = $c->get('journal', ['periode' => 'jour', 'export' => 'csv']);
    verifier($r['code'] === 200 && str_starts_with($r['type'], 'text/csv') && str_contains($r['corps'], 'Compte créé') && str_contains($r['corps'], 'utilisateurs.creer'), 'Export CSV du journal : fichier text/csv avec les actions');
    $c->get('sauvegarde');
    $r = $c->post('sauvegarde');
    $json = json_decode($r['corps'], true);
    verifier($r['code'] === 200 && str_starts_with($r['type'], 'application/json') && is_array($json) && (int) ($json['boutique']['id'] ?? 0) === $bid, 'POST « sauvegarde » : un fichier JSON au nom de la boutique d\'essai');
    verifier(is_array($json) && count($json['tables']['boutiques']) === 1 && count($json['tables']['utilisateurs']) === 2 && !str_contains($r['corps'], '$2y$') && !str_contains($r['corps'], 'Boutique Démo'),
        'Son contenu : 1 boutique, ses 2 comptes, aucun mot de passe, rien de la boutique de démonstration');
    // En-tête Content-Disposition : requête à la main avec la session du client.
    $prive = fn(string $nom) => (function () use ($nom) { return $this->$nom; })->call($c);
    $c->get('sauvegarde');   // rafraîchit le jeton CSRF ; les témoins sont déjà sur le disque
    $ch = curl_init('http://localhost/boutiques/sauvegarde');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $prive('temoins'),
                            CURLOPT_POSTFIELDS => http_build_query(['csrf' => $prive('csrf')]), CURLOPT_TIMEOUT => 30]);
    $brute = (string) curl_exec($ch);
    curl_close($ch);
    verifier((bool) preg_match('/^Content-Disposition: attachment; filename="dukani_essai-parametres-renommee_[0-9_-]+\.json"/mi', $brute), 'Téléchargement : Content-Disposition: attachment, nom de fichier dukani_<boutique>_<date>.json');
    verifier((int) $un("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'sauvegarde.exporter'", [$bid]) >= 1, 'Le téléchargement est inscrit au journal');

    // --- Plateforme : suspension de la boutique d'essai
    if (isset($demo['plateforme'])) {
        $p = new ClientHttp();
        $p->connecter(...$demo['plateforme']);
        $r = $p->get('plateforme', ['q' => 'Essai Paramètres']);
        verifier(page_saine($r, 200, 'Plateforme') && str_contains($r['corps'], 'Essai Paramètres (renommée)'), 'Plateforme : la recherche trouve la boutique d\'essai');
        $r = $p->post('plateforme', ['boutique_id' => $bid, 'statut' => 'suspendue']);
        verifier($un('SELECT statut FROM boutiques WHERE id = ?', [$bid]) === 'suspendue' && in_array('succes', array_column(ClientHttp::flashs($r['corps']), 'type'), true), 'Plateforme : boutique d\'essai suspendue');
        verifier(str_contains($c->get('parametres')['adresse'], '/connexion'), 'Son propriétaire est déconnecté à la requête suivante');
        $p->post('plateforme', ['boutique_id' => $bid, 'statut' => 'active']);
        egal('active', $un('SELECT statut FROM boutiques WHERE id = ?', [$bid]), 'Plateforme : boutique d\'essai réactivée');
    } else {
        echo "    (non exécuté : suspension par la plateforme — pas de compte « plateforme » dans config/comptes_demo.local.txt)\n";
    }
} finally {
    $nettoyer();
}
egal(0, (int) $un("SELECT COUNT(*) FROM boutiques WHERE nom LIKE 'Essai Paramètres%'"), 'La boutique d\'essai a été retirée de la base « dukani »');
egal(0, (int) $un('SELECT COUNT(*) FROM utilisateurs WHERE telephone IN (?, ?)', [$tel_essai, $tel_employe]), '… ainsi que ses deux comptes');

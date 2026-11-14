<?php
// Catalogue : articles et variantes, catégories, clients, fournisseurs.
// Scénarios métier sur la base jetable, puis essais par HTTP sur le site local (boutique de démonstration).

/** Trois lignes de variantes telles qu'un formulaire les envoie. */
function variantes_saisies(array $tailles, string $prix_vente = '15,50', string $prix_achat = '8', array $codes = []): array {
    $lignes = [];
    foreach ($tailles as $i => $taille) {
        $lignes[] = ['taille' => $taille, 'couleur' => 'Blanc', 'code_barres' => $codes[$i] ?? '', 'prix_achat' => $prix_achat,
                     'prix_vente' => $prix_vente, 'seuil_alerte' => '2'];
    }
    return $lignes;
}

/** Ligne de formulaire d'une variante existante, à partir de sa ligne en base. */
function ligne_existante(array $v, array $changements = []): array {
    return $changements + ['id' => $v['id'], 'taille' => $v['taille'], 'couleur' => $v['couleur'], 'code_barres' => (string) $v['code_barres'],
                           'prix_achat' => (string) $v['prix_achat'], 'prix_vente' => (string) $v['prix_vente'], 'seuil_alerte' => (string) $v['seuil_alerte']];
}

function journal_compte(string $action, int $objet_id): int {
    return (int) valeur_sql('SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = ? AND objet_id = ?', [boutique_id(), $action, $objet_id]);
}

// ---------------------------------------------------------------------------------------------------------------------
section('Article : création avec trois variantes');
connecter_comme('magasinier');   // articles.gerer et couts.voir, sans prix.modifier
$categorie = Categorie::enregistrer('Chemises');
$chemise = Article::enregistrer(
    ['designation' => 'Chemise blanche', 'reference' => '', 'categorie_id' => $categorie, 'modele' => 'Slim', 'description' => 'Manches longues'],
    array_merge(variantes_saisies(['S', 'M', 'L'], '15,50', '8', ['6001000000011', '6001000000012']),
                [['taille' => '', 'couleur' => '', 'code_barres' => '', 'prix_achat' => '', 'prix_vente' => '', 'seuil_alerte' => '']]));
$article = Article::trouver($chemise);
egal('CHE-001', $article['reference'], 'Référence laissée vide : proposée automatiquement (CHE-001)');
egal('Chemises', $article['categorie'], 'Article::trouver donne le nom de la catégorie');
$v = Article::variantes($chemise);
egal(3, count($v), 'Trois variantes créées, la ligne laissée vide est ignorée');
egal(['S', 'M', 'L'], array_column($v, 'taille'), 'Variantes dans l\'ordre de saisie');
egal(15.5, $v[0]['prix_vente'], 'Prix de vente saisi à la création (« 15,50 ») enregistré sans prix.modifier');
egal(8, $v[0]['prix_achat'], 'Prix d\'achat enregistré (couts.voir)');
verifier($v[2]['code_barres'] === null && $v[0]['code_barres'] === '6001000000011', 'Code-barres facultatif : vide = aucun');
egal(0, (int) valeur_sql('SELECT SUM(stock_physique) + SUM(stock_reserve) + SUM(cout_revient) FROM variantes WHERE article_id = ?', [$chemise]),
     'Une variante naît avec un stock et un coût de revient à zéro');
[$vs, $vm, $vl] = array_map('intval', array_column($v, 'id'));

$bleue = Article::enregistrer(['designation' => 'Chemise bleue', 'reference' => ''], variantes_saisies(['M', 'L'], '17'));
egal('CHE-002', Article::trouver($bleue)['reference'], 'Deuxième article du même préfixe : CHE-002');
$ceinture = Article::enregistrer(['designation' => 'Ceinture cuir', 'reference' => 'CEIN-1'],
    [['taille' => '', 'couleur' => '', 'code_barres' => '', 'prix_achat' => '', 'prix_vente' => '12', 'seuil_alerte' => '']]);
egal(1, count(Article::variantes($ceinture)), 'Article sans taille ni couleur : une seule variante, le prix suffit');

leve(fn() => Article::enregistrer(['designation' => 'Robe wax'], []), 'au moins une variante', 'Article sans variante refusé');
leve(fn() => Article::enregistrer(['designation' => ''], variantes_saisies(['M'])), 'désignation', 'Article sans désignation refusé');
leve(fn() => Article::enregistrer(['designation' => 'Robe wax'], variantes_saisies(['M'], 'abc')), 'prix de vente', 'Prix de vente non numérique refusé');
leve(fn() => Article::enregistrer(['designation' => 'Robe wax'], variantes_saisies(['M'], '')), 'prix de vente', 'Nouvelle variante sans prix de vente refusée');

// ---------------------------------------------------------------------------------------------------------------------
section('Article : référence et code-barres uniques dans la boutique');
$avant = (int) valeur_sql('SELECT COUNT(*) FROM articles WHERE boutique_id = ?', [boutique_id()]);
leve(fn() => Article::enregistrer(['designation' => 'Chemise grise', 'reference' => 'che-001'], variantes_saisies(['M'])),
     'déjà celle de', 'Référence en double refusée (sans tenir compte de la casse)');
leve(fn() => Article::enregistrer(['designation' => 'Chemise grise'], variantes_saisies(['M'], '15', '8', ['6001000000011'])),
     'déjà celui de', 'Code-barres déjà porté par une autre variante refusé');
leve(fn() => Article::enregistrer(['designation' => 'Chemise grise'], variantes_saisies(['M', 'L'], '15', '8', ['777', '777'])),
     'saisi deux fois', 'Même code-barres saisi deux fois dans le formulaire refusé');
leve(fn() => Article::enregistrer(['designation' => 'Chemise grise'], variantes_saisies(['M', 'm'])),
     'déjà une variante', 'Deux variantes de même taille et couleur refusées');
leve(fn() => Article::enregistrer(['designation' => 'Chemise bleue', 'reference' => 'CHE-001'], [], $bleue),
     'déjà celle de', 'Modification : prendre la référence d\'un autre article est refusé');
leve(fn() => Article::enregistrer(['designation' => 'Chemise blanche'], [ligne_existante($v[1], ['code_barres' => '6001000000011'])], $chemise),
     'déjà celui de', 'Modification : donner à M le code-barres de S est refusé');
egal($avant, (int) valeur_sql('SELECT COUNT(*) FROM articles WHERE boutique_id = ?', [boutique_id()]), 'Aucun article créé par les saisies refusées');
egal(6, (int) valeur_sql('SELECT COUNT(*) FROM variantes WHERE boutique_id = ?', [boutique_id()]), 'Aucune variante créée par les saisies refusées');

// ---------------------------------------------------------------------------------------------------------------------
section('Prix : prix de vente protégé par prix.modifier, changements journalisés');
verifier(peut('articles.gerer') && peut('couts.voir') && !peut('prix.modifier'), 'Magasinier : gère les articles, voit les coûts, ne modifie pas les prix de vente');
Article::enregistrer(['designation' => 'Chemise blanche', 'reference' => '', 'categorie_id' => $categorie, 'modele' => 'Slim'],
    [ligne_existante($v[0], ['prix_vente' => '99', 'prix_achat' => '9', 'seuil_alerte' => '5'])], $chemise);
$s = Article::variante($vs);
egal(15.5, $s['prix_vente'], 'Sans prix.modifier, le prix de vente posté (99) est ignoré');
egal(0, journal_compte('prix.modifier', $vs), 'Rien n\'est journalisé pour un changement ignoré');
egal(9, $s['prix_achat'], 'Prix d\'achat modifié avec couts.voir');
egal(1, journal_compte('prix_achat.modifier', $vs), 'Changement de prix d\'achat journalisé');
egal(5, $s['seuil_alerte'], 'Les autres champs de la variante sont bien enregistrés');
egal('CHE-001', Article::trouver($chemise)['reference'], 'Référence laissée vide en modification : la référence en place est gardée');
egal(3, count(Article::variantes($chemise)), 'Les variantes absentes de la saisie ne sont pas touchées');

Article::enregistrer(['designation' => 'Chemise blanche', 'categorie_id' => $categorie, 'modele' => 'Slim'],
    [['taille' => 'XL', 'couleur' => 'Blanc', 'code_barres' => '', 'prix_achat' => '8', 'prix_vente' => '16', 'seuil_alerte' => '1']], $chemise);
$vxl = (int) valeur_sql("SELECT id FROM variantes WHERE article_id = ? AND taille = 'XL'", [$chemise]);
egal(16, Article::variante($vxl)['prix_vente'], 'Variante ajoutée à un article existant : son prix de vente est accepté (création)');
// Le magasinier fixe ainsi un prix de vente sans prix.modifier : le propriétaire doit le voir dans le journal.
egal(1, journal_compte('prix.creer', $vxl), 'Ce prix initial est journalisé (prix.creer, objet variante)');
$details = json_decode((string) valeur_sql("SELECT details FROM journal WHERE boutique_id = ? AND action = 'prix.creer' AND objet = 'variante' AND objet_id = ?", [boutique_id(), $vxl]), true);
verifier(abs(($details['prix_vente'] ?? 0) - 16) < 0.005 && str_contains((string) ($details['article'] ?? ''), 'Chemise blanche') && str_contains((string) ($details['article'] ?? ''), 'XL'),
         'Le journal garde le prix (16) et l\'article avec sa déclinaison');
egal(utilisateur_id(), (int) valeur_sql("SELECT utilisateur_id FROM journal WHERE boutique_id = ? AND action = 'prix.creer' AND objet_id = ?", [boutique_id(), $vxl]), 'Le journal nomme le magasinier');
egal(1, (int) valeur_sql("SELECT COUNT(*) FROM journal WHERE boutique_id = ? AND action = 'prix.creer'", [boutique_id()]),
     'Les variantes créées AVEC leur article (article nouveau) ne sont pas journalisées : rien d\'autre au journal');
egal('Prix de vente fixé sur une nouvelle variante', ParametreControleur::libelleAction('prix.creer'), 'L\'action a son libellé dans le journal');

connecter_comme('vendeur');
verifier(!peut('articles.gerer') && !peut('couts.voir') && !peut('prix.modifier'), 'Vendeur : ni gestion des articles, ni coûts, ni prix');
Article::enregistrer(['designation' => 'Chemise blanche', 'categorie_id' => $categorie, 'modele' => 'Slim'],
    [ligne_existante($s, ['prix_vente' => '1', 'prix_achat' => '1'])], $chemise);
$s = Article::variante($vs);
verifier(abs($s['prix_vente'] - 15.5) < 0.005 && abs($s['prix_achat'] - 9) < 0.005, 'Sans couts.voir ni prix.modifier, ni le prix d\'achat ni le prix de vente postés ne passent');
connecter_comme('gerant');
verifier(!peut('prix.modifier'), 'Gérant : pas de prix.modifier dans la matrice actuelle');

connecter_comme('admin');
Article::enregistrer(['designation' => 'Chemise blanche', 'categorie_id' => $categorie, 'modele' => 'Slim'], [ligne_existante($s, ['prix_vente' => '18'])], $chemise);
egal(18, Article::variante($vs)['prix_vente'], 'Avec prix.modifier, le prix de vente passe à 18');
egal(1, journal_compte('prix.modifier', $vs), 'Le changement est journalisé (prix.modifier, objet variante)');
$details = json_decode((string) valeur_sql("SELECT details FROM journal WHERE boutique_id = ? AND action = 'prix.modifier' AND objet = 'variante' AND objet_id = ?", [boutique_id(), $vs]), true);
verifier(abs(($details['avant'] ?? 0) - 15.5) < 0.005 && abs(($details['apres'] ?? 0) - 18) < 0.005, 'Le journal garde l\'ancien prix (15,50) et le nouveau (18)');
egal(utilisateur_id(), (int) valeur_sql("SELECT utilisateur_id FROM journal WHERE boutique_id = ? AND action = 'prix.modifier' AND objet_id = ?", [boutique_id(), $vs]), 'Le journal nomme l\'auteur');
Article::enregistrer(['designation' => 'Chemise blanche', 'categorie_id' => $categorie, 'modele' => 'Slim'], [ligne_existante(Article::variante($vs))], $chemise);
egal(1, journal_compte('prix.modifier', $vs), 'Réenregistrer sans changer le prix n\'ajoute rien au journal');

// ---------------------------------------------------------------------------------------------------------------------
section('Stock : jamais modifié par le catalogue ; liste des articles');
Stock::entrer($vs, 5, 8, ['cle' => 'reception-ligne:1', 'origine' => 'reception', 'origine_id' => 1]);
Stock::entrer($vm, 4, 10, ['cle' => 'reception-ligne:2', 'origine' => 'reception', 'origine_id' => 1]);
Stock::reserver($vm, 3, ['cle' => 'vente-ligne:1:reservation']);
Article::enregistrer(['designation' => 'Chemise blanche', 'categorie_id' => $categorie, 'modele' => 'Slim'],
    [ligne_existante(Article::variante($vm), ['seuil_alerte' => '2', 'stock_physique' => '50', 'stock_reserve' => '0', 'cout_revient' => '1'])], $chemise);
$m = Article::variante($vm);
verifier((int) $m['stock_physique'] === 4 && (int) $m['stock_reserve'] === 3 && abs($m['cout_revient'] - 10) < 0.005,
         'Modifier l\'article ne touche ni au stock physique, ni au réservé, ni au coût de revient (même postés)');
egal(2, (int) valeur_sql('SELECT COUNT(*) FROM stock_mouvements WHERE boutique_id = ? AND type = ?', [boutique_id(), 'entree']), 'Aucun mouvement de stock écrit par le catalogue');

$liste = array_column(Article::lister(false), null, 'id');
egal(3, count($liste), 'Liste : trois articles actifs');
$l = $liste[$chemise];
verifier((int) $l['variantes'] === 4 && (int) $l['physique'] === 9 && (int) $l['disponible'] === 6, 'Liste : 4 variantes, 9 en boutique, 6 disponibles');
verifier(abs($l['prix_min'] - 15.5) < 0.005 && abs($l['prix_max'] - 18) < 0.005, 'Liste : fourchette de prix de vente 15,50 – 18');
egal(4, (int) $l['sous_seuil'], 'Liste : les 4 variantes ont atteint leur seuil d\'alerte (S : 5 disponibles pour un seuil de 5 ; M : 1 pour 2 ; L et XL : 0)');
egal(0, (int) $liste[$ceinture]['sous_seuil'], 'Liste : un seuil à zéro ne déclenche pas d\'alerte, même sans stock');
egal(['actifs' => 3, 'archives' => 0], Article::compterParEtat(), 'Compteurs des onglets : 3 actifs, 0 archivé');
egal([$chemise], array_map('intval', array_column(Article::lister(false, '6001000000012'), 'id')), 'Recherche par code-barres');
egal([$ceinture], array_map('intval', array_column(Article::lister(false, 'CEIN'), 'id')), 'Recherche par référence');
egal([$chemise], array_map('intval', array_column(Article::lister(false, 'slim'), 'id')), 'Recherche par modèle');
egal(2, count(Article::lister(false, 'chemise')), 'Recherche par nom');
egal([$chemise], array_map('intval', array_column(Article::lister(false, '', $categorie), 'id')), 'Filtre par catégorie');

// ---------------------------------------------------------------------------------------------------------------------
section('Archiver plutôt que supprimer');
leve(fn() => Article::archiverVariante($vs), 'encore du stock', 'Variante avec du stock physique : archivage refusé');
leve(fn() => Article::archiverVariante($vm), 'réservé', 'Variante avec du stock réservé : archivage refusé, le message le dit');
leve(fn() => Article::archiver($chemise), 'encore du stock', 'Article dont une variante a du stock : archivage refusé');
leve(fn() => Article::supprimer($chemise), 'déjà servi', 'Article qui a servi : suppression refusée');
leve(fn() => Article::supprimerVariante($vs), 'déjà servi', 'Variante qui a servi : suppression refusée');
$utilisees = Article::utilisations([$vs, $vm, $vl, $vxl]);
ksort($utilisees);
egal([$vs => true, $vm => true], $utilisees, 'Seules S et M ont servi (mouvements de stock)');

Article::supprimerVariante($vxl);
egal(3, count(Article::variantes($chemise)), 'Variante jamais utilisée (XL) : suppression définitive permise');

// Tout le stock sort : l'article a servi, mais n'a plus de stock.
Stock::sortir($vs, 5, ['cle' => 'vente-ligne:2:sortie'], false);
Stock::sortir($vm, 3, ['cle' => 'vente-ligne:1:sortie']);
Stock::sortir($vm, 1, ['cle' => 'vente-ligne:3:sortie'], false);
egal($chemise, Article::archiverVariante($vs), 'Stock revenu à zéro : la variante S s\'archive');
egal(2, count(Stock::rechercher('Chemise blanche')), 'La variante archivée n\'est plus proposée par la recherche d\'articles (M et L restent)');
egal(['M', 'L', 'S'], array_column(Article::variantes($chemise), 'taille'), 'Article::variantes garde la variante archivée, en fin de liste');
Article::archiverVariante($vs, false);
egal(3, count(Stock::rechercher('Chemise blanche')), 'Variante remise en service');

Article::archiver($chemise);
egal(1, (int) Article::trouver($chemise)['archive'], 'Article utilisé, sans stock : archivé');
egal(0, count(Stock::rechercher('Chemise blanche')), 'Un article archivé n\'est plus proposé à la vente ni à l\'achat');
egal(['actifs' => 2, 'archives' => 1], Article::compterParEtat(), 'Il passe dans l\'onglet « Archivés »');
egal([$chemise], array_map('intval', array_column(Article::lister(true), 'id')), 'Liste des archivés');
egal(1, journal_compte('article.archiver', $chemise), 'Archivage journalisé');
leve(fn() => Article::supprimer($chemise), 'déjà servi', 'Archivé ou non, un article qui a servi ne se supprime pas');
verifier(Article::trouver($chemise) !== null && count(Article::variantes($chemise)) === 3, 'Sa fiche et ses variantes sont conservées');
Article::archiver($chemise, false);
egal(0, (int) Article::trouver($chemise)['archive'], 'Article remis en service');

// Utilisé par une ligne d'achat seulement (pas encore reçu) : déjà « servi ».
$fournisseur = Fournisseur::enregistrer(['nom' => 'Maison Kivu Textile', 'telephone' => '+256 772 123 456', 'adresse' => 'Kampala']);
$inserer_appro = bdd()->prepare('INSERT INTO appros (boutique_id, numero, date_achat, fournisseur_id, devise, taux, statut, total_articles, total_frais, montant_paye)
                                 VALUES (?, ?, CURDATE(), ?, ?, 2800, ?, ?, ?, ?)');
$inserer_appro->execute([boutique_id(), 'A-TEST-1', $fournisseur, 'USD', 'achete', 200, 20, 100]);
$appro = (int) bdd()->lastInsertId();
$vc = (int) Article::variantes($ceinture)[0]['id'];
bdd()->prepare('INSERT INTO appro_lignes (boutique_id, appro_id, variante_id, quantite, prix_unitaire) VALUES (?, ?, ?, 10, 20)')->execute([boutique_id(), $appro, $vc]);
verifier(Article::aServi($ceinture), 'Article présent dans une ligne d\'achat : il a servi');
leve(fn() => Article::supprimer($ceinture), 'déjà servi', 'Sa suppression est refusée');
leve(fn() => Article::archiverVariante($vc), 'dernière variante', 'Dernière variante active : on archive l\'article, pas la variante');

verifier(!Article::aServi($bleue), 'Chemise bleue n\'a jamais servi');
$vb = array_map('intval', array_column(Article::variantes($bleue), 'id'));
Article::supprimerVariante($vb[0]);
leve(fn() => Article::supprimerVariante($vb[1]), 'au moins une variante', 'Un article garde au moins une variante');
Article::supprimer($bleue);
verifier(Article::trouver($bleue) === null && (int) valeur_sql('SELECT COUNT(*) FROM variantes WHERE article_id = ?', [$bleue]) === 0,
         'Article jamais utilisé : suppression définitive, variantes comprises');
egal(1, journal_compte('article.supprimer', $bleue), 'Suppression journalisée');

// ---------------------------------------------------------------------------------------------------------------------
section('Catégories');
leve(fn() => Categorie::enregistrer('chemises'), 'existe déjà', 'Deux catégories du même nom refusées');
leve(fn() => Categorie::enregistrer(' '), 'nom', 'Catégorie sans nom refusée');
Categorie::enregistrer('Chemises et polos', $categorie);
egal('Chemises et polos', Article::trouver($chemise)['categorie'], 'Renommage visible sur les articles');
egal(1, (int) array_column(Categorie::toutes(), 'articles', 'id')[$categorie], 'Nombre d\'articles par catégorie');
Categorie::supprimer($categorie);
$article = Article::trouver($chemise);
verifier($article !== null && $article['categorie_id'] === null && Categorie::trouver($categorie) === null,
         'Catégorie supprimée : l\'article garde sa fiche, sa catégorie est remise à vide');

// ---------------------------------------------------------------------------------------------------------------------
section('Clients : enregistrement, recherche, solde dû');
connecter_comme('vendeur');
$aline = Client::enregistrer(['nom' => '  Aline   Bahati ', 'telephone' => '097 65 26 633', 'commune' => 'Ibanda', 'quartier' => 'Ndendere', 'repere' => 'Portail bleu']);
$c = Client::trouver($aline);
egal('Aline Bahati', $c['nom'], 'Nom nettoyé');
egal('243976526633', $c['telephone'], 'Téléphone « 097 65 26 633 » rangé au format 243…');
leve(fn() => Client::enregistrer(['nom' => 'Bruno', 'telephone' => '12']), 'téléphone', 'Téléphone donné mais invalide : refusé');
leve(fn() => Client::enregistrer(['nom' => '', 'telephone' => '0970000001']), 'nom', 'Client sans nom refusé');
leve(fn() => Client::enregistrer(['nom' => 'Bruno', 'email' => 'pas-un-mail']), 'e-mail', 'E-mail invalide refusé');
$comptoir = Client::enregistrer(['nom' => 'Client de passage']);
egal('', Client::trouver($comptoir)['telephone'], 'Téléphone facultatif');

egal([$aline], array_map('intval', array_column(Client::rechercher('aline'), 'id')), 'Recherche par nom');
egal([$aline], array_map('intval', array_column(Client::rechercher('0976526633'), 'id')), 'Recherche par numéro saisi « 0976526633 »');
egal([$aline], array_map('intval', array_column(Client::rechercher('097 65 26'), 'id')), 'Recherche par début de numéro « 097 65 26 »');
egal([$aline], array_map('intval', array_column(Client::rechercher('+243 976 526 633'), 'id')), 'Recherche par numéro international');
egal(0, count(Client::rechercher('zzz')), 'Recherche sans résultat');
egal(2, count(Client::rechercher('')), 'Sans saisie : les premiers clients');
egal(1, count(Client::rechercher('', 1)), 'La limite est respectée');
verifier(array_key_exists('repere', Client::rechercher('aline')[0]) && array_key_exists('quartier', Client::rechercher('aline')[0]), 'La recherche renvoie les coordonnées de livraison');

$soeur = Client::enregistrer(['nom' => 'Furaha Bahati', 'telephone' => '+243 97 65 26 633']);
verifier($soeur > 0 && $soeur !== $aline, 'Numéro déjà porté par un autre client : enregistré quand même (non bloquant)');
egal($aline, (int) (Client::parTelephone('0976526633', $soeur)['id'] ?? 0), 'Le doublon de numéro est signalé (Client::parTelephone)');
verifier(Client::parTelephone('0970000009') === null, 'Pas de signalement pour un numéro inconnu');

Client::enregistrer(['quartier' => 'Nyalukemba'], $aline);
$c = Client::trouver($aline);
verifier($c['quartier'] === 'Nyalukemba' && $c['nom'] === 'Aline Bahati' && $c['telephone'] === '243976526633', 'Modification partielle : les clés absentes gardent leur valeur');
leve(fn() => Client::enregistrer(['nom' => 'X'], 999999), 'introuvable', 'Modifier un client inexistant est refusé');

$inserer_vente = bdd()->prepare('INSERT INTO ventes (boutique_id, numero, client_id, client_nom, devise, taux, total, total_retours, montant_encaisse, montant_rembourse, statut)
                                 VALUES (?, ?, ?, ?, ?, 2800, ?, ?, ?, ?, ?)');
$inserer_vente->execute([boutique_id(), 'V-TEST-1', $aline, 'Aline Bahati', 'USD', 100, 10, 50, 0, 'confirmee']);
$inserer_vente->execute([boutique_id(), 'V-TEST-2', $aline, 'Aline Bahati', 'USD', 30, 0, 0, 0, 'annulee']);
$inserer_vente->execute([boutique_id(), 'V-TEST-3', $aline, 'Aline Bahati', 'CDF', 50000, 0, 50000, 0, 'cloturee']);
$inserer_vente->execute([boutique_id(), 'V-TEST-4', $aline, 'Aline Bahati', 'USD', 20, 0, 25, 5, 'cloturee']);
egal([$aline => ['USD' => 40.0]], Client::soldes([$aline, $comptoir]), 'Solde dû : (100 − 10) − 50 = 40 $ ; vente annulée et devise soldée écartées');
$resume = Client::resume($aline);
verifier($resume['USD']['ventes'] === 2 && abs($resume['USD']['total'] - 110) < 0.005 && abs($resume['USD']['encaisse'] - 70) < 0.005 && abs($resume['USD']['reste'] - 40) < 0.005,
         'Résumé USD : 2 ventes, 110 $ vendus nets, 70 $ encaissés nets, 40 $ dus');
verifier(abs($resume['CDF']['reste']) < 0.005 && abs($resume['CDF']['total'] - 50000) < 0.005, 'Résumé CDF : 50 000 FC, soldé');
egal(4, Client::compterVentes($aline), 'La fiche liste toutes ses ventes, annulées comprises');
egal(40, array_column(Client::ventes($aline), 'reste', 'numero')['V-TEST-1'], 'Reste à payer calculé pour chaque vente');
egal(3, (int) array_column(Client::lister(false), 'ventes', 'id')[$aline], 'Liste : nombre de ventes non annulées (3)');

leve(fn() => Client::supprimer($aline), 'a des ventes', 'Client qui a des ventes : suppression refusée');
Client::archiver($aline);
egal(0, count(Client::rechercher('aline')), 'Client archivé : plus proposé dans les ventes');
egal(['actifs' => 2, 'archives' => 1], Client::compterParEtat(), 'Onglets : 2 actifs, 1 archivé');
verifier(Client::trouver($aline) !== null && Client::compterVentes($aline) === 4, 'Sa fiche et ses ventes sont conservées');
Client::archiver($aline, false);
Client::supprimer($comptoir);
verifier(Client::trouver($comptoir) === null, 'Client sans vente : suppression définitive permise');

// ---------------------------------------------------------------------------------------------------------------------
section('Fournisseurs : enregistrement, liste des actifs, dette');
connecter_comme('magasinier');
egal('256772123456', Fournisseur::trouver($fournisseur)['telephone'], 'Numéro étranger avec indicatif accepté');
leve(fn() => Fournisseur::enregistrer(['nom' => '']), 'nom', 'Fournisseur sans nom refusé');
leve(fn() => Fournisseur::enregistrer(['nom' => 'Chez Papa', 'telephone' => 'abc']), 'téléphone', 'Téléphone invalide refusé');
$ancien = Fournisseur::enregistrer(['nom' => 'Ancien grossiste']);
egal([['id' => $ancien, 'nom' => 'Ancien grossiste'], ['id' => $fournisseur, 'nom' => 'Maison Kivu Textile']],
     array_map(fn($f) => ['id' => (int) $f['id'], 'nom' => $f['nom']], Fournisseur::actifs()), 'Fournisseur::actifs : id et nom, par ordre alphabétique');
egal(['id', 'nom'], array_keys(Fournisseur::actifs()[0]), 'Fournisseur::actifs ne renvoie que id et nom');
Fournisseur::archiver($ancien);
egal([$fournisseur], array_map('intval', array_column(Fournisseur::actifs(), 'id')), 'Fournisseur archivé : absent des actifs');
egal([$ancien], array_map('intval', array_column(Fournisseur::lister(true), 'id')), 'Il reste dans l\'onglet « Archivés »');
verifier(Fournisseur::parNom('maison kivu textile') !== null && Fournisseur::parNom('Maison Kivu Textile', $fournisseur) === null, 'Doublon de nom signalé, sauf avec soi-même');

$inserer_appro->execute([boutique_id(), 'A-TEST-2', $fournisseur, 'USD', 'brouillon', 500, 0, 0]);
$inserer_appro->execute([boutique_id(), 'A-TEST-3', $fournisseur, 'USD', 'annule', 300, 0, 0]);
$inserer_appro->execute([boutique_id(), 'A-TEST-4', $fournisseur, 'CDF', 'recu_total', 280000, 0, 280000]);
$inserer_appro->execute([boutique_id(), 'A-TEST-5', $fournisseur, 'USD', 'recu_partiel', 50, 5, 0]);
egal([$fournisseur => ['USD' => 175.0]], Fournisseur::dettes([$fournisseur, $ancien]), 'Dette : (200 + 20 − 100) + (50 + 5) = 175 $ ; brouillon, annulé et devise soldée écartés');
$resume = Fournisseur::resume($fournisseur);
verifier($resume['USD']['appros'] === 2 && abs($resume['USD']['total'] - 275) < 0.005 && abs($resume['USD']['paye'] - 100) < 0.005 && abs($resume['USD']['reste'] - 175) < 0.005,
         'Résumé USD : 2 achats engagés, 275 $ frais compris, 100 $ payés, 175 $ dus');
egal(5, Fournisseur::compterAppros($fournisseur), 'La fiche liste tous ses approvisionnements, brouillons et annulés compris');
egal(120, array_column(Fournisseur::appros($fournisseur), 'reste', 'numero')['A-TEST-1'], 'Reste dû calculé pour chaque approvisionnement');
egal(3, (int) array_column(Fournisseur::lister(false), 'appros', 'id')[$fournisseur], 'Liste : nombre d\'achats engagés (3)');
leve(fn() => Fournisseur::supprimer($fournisseur), 'a des approvisionnements', 'Fournisseur qui a des approvisionnements : suppression refusée');
Fournisseur::supprimer($ancien);
verifier(Fournisseur::trouver($ancien) === null, 'Fournisseur sans approvisionnement : suppression définitive permise');

// ---------------------------------------------------------------------------------------------------------------------
section('Permissions par rôle');
connecter_comme('livreur');
verifier(!peut('articles.voir') && !peut('clients.voir') && !peut('fournisseurs.voir'), 'Livreur : ni articles, ni clients, ni fournisseurs');
connecter_comme('vendeur');
verifier(peut('articles.voir') && peut('clients.gerer') && !peut('fournisseurs.voir') && !peut('articles.gerer'), 'Vendeur : consulte les articles, gère les clients, pas les fournisseurs');
connecter_comme('magasinier');
verifier(peut('articles.gerer') && peut('fournisseurs.gerer') && !peut('clients.voir'), 'Magasinier : articles et fournisseurs, pas les clients');

// ---------------------------------------------------------------------------------------------------------------------
section('Étanchéité entre boutiques');
connecter_comme('admin');
$categorie2 = Categorie::enregistrer('Pantalons');
connecter_autre_boutique();
verifier(Article::trouver($chemise) === null, 'Article d\'une autre boutique : introuvable');
egal([], Article::variantes($chemise), 'Ses variantes aussi');
verifier(Article::variante($vs) === null, 'Une variante d\'une autre boutique : introuvable');
egal(0, count(Article::lister(false)) + count(Article::lister(true)), 'La liste des articles ne traverse pas les boutiques');
egal([], Article::utilisations([$vs, $vm]), 'Les utilisations non plus');
leve(fn() => Article::enregistrer(['designation' => 'Piratage'], [], $chemise), 'introuvable', 'Modifier l\'article d\'une autre boutique est refusé');
leve(fn() => Article::archiver($chemise), 'introuvable', 'L\'archiver aussi');
leve(fn() => Article::supprimer($ceinture), 'introuvable', 'Le supprimer aussi');
leve(fn() => Article::archiverVariante($vl), 'introuvable', 'Archiver une variante d\'une autre boutique est refusé');
leve(fn() => Article::supprimerVariante($vl), 'introuvable', 'La supprimer aussi');
leve(fn() => Article::enregistrer(['designation' => 'Jean', 'categorie_id' => $categorie2], variantes_saisies(['32'])), 'catégorie', 'La catégorie d\'une autre boutique est refusée');
verifier(Categorie::trouver($categorie2) === null && Categorie::toutes() === [], 'Catégories : chacun les siennes');
$autre_article = Article::enregistrer(['designation' => 'Chemise blanche', 'reference' => 'CHE-001'], variantes_saisies(['S'], '20', '8', ['6001000000011']));
verifier($autre_article > 0, 'Même référence et même code-barres dans une autre boutique : acceptés (unicité par boutique)');
verifier(Client::trouver($aline) === null && Client::rechercher('aline') === [] && Client::soldes([$aline]) === [], 'Clients : introuvables, absents de la recherche, sans solde visible');
verifier(Client::parTelephone('0976526633') === null, 'Le signalement de doublon ne traverse pas les boutiques');
leve(fn() => Client::enregistrer(['nom' => 'Piratage'], $aline), 'introuvable', 'Modifier le client d\'une autre boutique est refusé');
leve(fn() => Client::supprimer($aline), 'introuvable', 'Le supprimer aussi');
verifier(Client::ventes($aline) === [] && Client::compterVentes($aline) === 0, 'Ses ventes ne se lisent pas depuis une autre boutique');
verifier(Fournisseur::trouver($fournisseur) === null && Fournisseur::actifs() === [] && Fournisseur::dettes([$fournisseur]) === [], 'Fournisseurs : introuvables, sans dette visible');
leve(fn() => Fournisseur::enregistrer(['nom' => 'Piratage'], $fournisseur), 'introuvable', 'Modifier le fournisseur d\'une autre boutique est refusé');
verifier(Fournisseur::appros($fournisseur) === [], 'Ses approvisionnements ne se lisent pas depuis une autre boutique');
connecter_comme('admin');
verifier(Article::trouver($chemise)['designation'] === 'Chemise blanche' && Client::trouver($aline)['nom'] === 'Aline Bahati'
         && Fournisseur::trouver($fournisseur)['nom'] === 'Maison Kivu Textile', 'La boutique d\'origine retrouve ses fiches intactes');

// ---------------------------------------------------------------------------------------------------------------------
// Par HTTP, sur le site local et les comptes de la boutique de démonstration (base « dukani », pas la base jetable).
// Le test crée par les formulaires un article, un client et un fournisseur « Essai HTTP … », les ouvrent avec chaque rôle,
// puis les supprime définitivement (ils n'ont jamais servi) : la boutique de démonstration retrouve son état de départ.
section('HTTP : formulaires, pages et accès par rôle (boutique de démonstration)');
require_once __DIR__ . '/http.php';
$comptes = ClientHttp::comptesDemo();
$sonde = function_exists('curl_init') && $comptes ? (new ClientHttp())->get('connexion') : ['code' => 0];
if ($sonde['code'] !== 200) {
    verifier(false, 'Site local ou comptes de démonstration indisponibles : les vérifications HTTP n\'ont PAS été faites');
    return;
}
$http = [];
foreach (['admin', 'magasinier', 'vendeur', 'livreur'] as $role) {
    $http[$role] = new ClientHttp();
    $http[$role]->connecter(...$comptes[$role]);
}
/** Page ouverte sans erreur : code 200, un titre, aucun avertissement PHP. Renvoie le HTML. */
$page_saine = function (string $role, string $page, array $params = []) use ($http): string {
    $r = $http[$role]->get($page, $params);
    $erreurs = ClientHttp::erreursPhp($r['corps']);
    verifier($r['code'] === 200 && str_contains($r['corps'], '<h1') && !$erreurs,
             "$role : ?page=$page" . ($params ? '&' . http_build_query($params) : '') . ' → 200 sans erreur PHP'
             . ($r['code'] !== 200 ? " (code {$r['code']})" : '') . ($erreurs ? ' (' . $erreurs[0] . ')' : ''));
    return $r['corps'];
};
$refuse = function (string $role, string $page, array $params = []) use ($http): void {
    $r = $http[$role]->get($page, $params);
    verifier($r['code'] === 403, "$role : ?page=$page → 403" . ($r['code'] !== 403 ? " (code {$r['code']})" : ''));
};
$flash = fn(array $r, string $type) => implode(' | ', array_column(array_filter(ClientHttp::flashs($r['corps']), fn($f) => $f['type'] === $type), 'message'));
$identifiant = fn(array $r, string $page) => preg_match('/[?&]page=' . $page . '&id=(\d+)/', $r['adresse'], $m) ? (int) $m[1] : 0;

$marque = 'Essai HTTP ' . strtoupper(bin2hex(random_bytes(3)));
$code_barres = '99' . random_int(10000000000, 99999999999);
$article_id = $client_id = $fournisseur_id = 0;
$image = tempnam(sys_get_temp_dir(), 'dkn');
$faux = tempnam(sys_get_temp_dir(), 'dkn');
file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
file_put_contents($faux, 'Ceci n\'est pas une photo.');
try {
    // --- Article : création par le formulaire, rejeu du même jeton, saisie refusée.
    $formulaire = $page_saine('admin', 'article-nouveau');
    $jeton = $http['admin']->jeton($formulaire);
    $saisie = ['formulaire' => 'article-nouveau', 'jeton' => $jeton, 'designation' => $marque, 'reference' => '', 'categorie_id' => '', 'modele' => 'Test', 'description' => '',
               'variantes' => [['taille' => 'M', 'couleur' => 'Noir', 'code_barres' => $code_barres, 'prix_achat' => '7,25', 'prix_vente' => '13,75', 'seuil_alerte' => '3'],
                               ['taille' => 'L', 'couleur' => 'Noir', 'code_barres' => '', 'prix_achat' => '7,25', 'prix_vente' => '14', 'seuil_alerte' => '3']]];
    $r = $http['admin']->post('article-nouveau', $saisie);
    $article_id = $identifiant($r, 'article');
    verifier($article_id > 0 && str_contains($flash($r, 'succes'), $marque) && !ClientHttp::erreursPhp($r['corps']), 'admin : article créé par le formulaire, redirigé vers sa fiche');
    $r = $http['admin']->post('article-nouveau', $saisie);
    verifier(str_contains($flash($r, 'info'), 'déjà enregistré') && $identifiant($r, 'article') === $article_id, 'Même jeton renvoyé (double clic) : aucun second article, retour à la même fiche');
    egal(1, substr_count($http['admin']->get('articles', ['q' => $marque])['corps'], 'page=article&amp;id='), 'Un seul article de ce nom dans la liste');

    $r = $http['admin']->post('article-nouveau', ['jeton' => $http['admin']->jeton($page_saine('admin', 'article-nouveau')), 'designation' => $marque . ' bis'] + ['variantes' => [['taille' => 'S', 'couleur' => '', 'code_barres' => $code_barres, 'prix_achat' => '', 'prix_vente' => '9', 'seuil_alerte' => '']]] + $saisie);
    verifier(str_contains($flash($r, 'erreur'), 'déjà celui de') && str_contains($r['corps'], 'value="' . $marque . ' bis"') && !ClientHttp::erreursPhp($r['corps']),
             'Code-barres en double : refusé, retour au formulaire avec la saisie conservée');
    verifier(!str_contains($http['admin']->get('article-nouveau')['corps'], $marque . ' bis'), 'La saisie refusée n\'est réaffichée qu\'une fois');

    // --- Photos : une vraie image est gardée, un faux fichier est refusé sans perdre l'article.
    $champs_modif = ['formulaire' => 'article-' . $article_id, 'designation' => $marque, 'reference' => '', 'categorie_id' => '', 'modele' => 'Test', 'description' => 'Avec photo'];
    $r = $http['admin']->post('article-modifier', ['jeton' => $http['admin']->jeton($page_saine('admin', 'article-modifier', ['id' => $article_id]))] + $champs_modif, ['id' => $article_id], ['photos[]' => $image]);
    $photo_id = preg_match('/page=fichier&amp;id=(\d+)/', $r['corps'], $m) ? (int) $m[1] : 0;
    verifier($photo_id > 0 && $flash($r, 'succes') !== '' && $flash($r, 'alerte') === '', 'admin : photo envoyée avec le formulaire, visible sur la fiche');
    $r = $http['admin']->get('fichier', ['id' => $photo_id]);
    verifier($r['code'] === 200 && $r['type'] === 'image/png', 'La photo est servie par ?page=fichier (image/png)');
    verifier(str_contains($http['admin']->get('articles', ['q' => $marque])['corps'], 'page=fichier&amp;id=' . $photo_id), 'Vignette de la première photo dans la liste');
    verifier($http['livreur']->get('fichier', ['id' => $photo_id])['code'] === 403, 'livreur : la photo d\'un article lui est refusée (403)');
    $r = $http['admin']->post('article-modifier', ['jeton' => $http['admin']->jeton($http['admin']->get('article-modifier', ['id' => $article_id])['corps'])] + $champs_modif, ['id' => $article_id], ['photos[]' => $faux]);
    verifier(str_contains($flash($r, 'alerte'), 'Format non accepté') && $flash($r, 'succes') !== '' && substr_count($r['corps'], 'page=fichier&amp;id=') === 2,
             'Fichier qui n\'est pas une image : refusé, l\'article reste enregistré avec sa seule vraie photo');

    // --- Prix par HTTP : ignoré pour le magasinier (champ en lecture seule), accepté et affiché pour le propriétaire.
    $formulaire = $page_saine('magasinier', 'article-modifier', ['id' => $article_id]);
    preg_match_all('/name="variantes\[(\d+)\]\[id\]" value="(\d+)"/', $formulaire, $m);
    $variante_ids = array_map('intval', $m[2]);
    verifier(count($variante_ids) === 2 && substr_count($formulaire, 'readonly') === 2, 'magasinier : les deux prix de vente existants sont en lecture seule dans le formulaire');
    $lignes = fn(string $prix_m) => ['variantes' => [
        ['id' => $variante_ids[0], 'taille' => 'M', 'couleur' => 'Noir', 'code_barres' => $code_barres, 'prix_achat' => '7,25', 'prix_vente' => $prix_m, 'seuil_alerte' => '3'],
        ['id' => $variante_ids[1], 'taille' => 'L', 'couleur' => 'Noir', 'code_barres' => '', 'prix_achat' => '7,25', 'prix_vente' => '14', 'seuil_alerte' => '3']]];
    $r = $http['magasinier']->post('article-modifier', ['jeton' => $http['magasinier']->jeton($formulaire)] + $champs_modif + $lignes('99,99'), ['id' => $article_id]);
    verifier($flash($r, 'succes') !== '' && !str_contains($r['corps'], '99,99') && str_contains($r['corps'], '13,75'), 'magasinier : le prix de vente posté (99,99) est ignoré, 13,75 reste affiché');
    $r = $http['admin']->post('article-modifier', ['jeton' => $http['admin']->jeton($page_saine('admin', 'article-modifier', ['id' => $article_id]))] + $champs_modif + $lignes('15,25'), ['id' => $article_id]);
    verifier($flash($r, 'succes') !== '' && str_contains($r['corps'], '15,25') && !str_contains($r['corps'], '13,75'), 'admin : le prix de vente passe à 15,25');

    // --- Client et fournisseur par leurs formulaires.
    $r = $http['vendeur']->post('client-nouveau', ['formulaire' => 'client-nouveau', 'jeton' => $http['vendeur']->jeton($page_saine('vendeur', 'client-nouveau')),
        'nom' => $marque . ' Cliente', 'telephone' => '12', 'commune' => 'Ibanda']);
    verifier(str_contains($flash($r, 'erreur'), 'téléphone') && str_contains($r['corps'], 'value="' . $marque . ' Cliente"'), 'vendeur : téléphone invalide refusé, saisie conservée');
    $r = $http['vendeur']->post('client-nouveau', ['formulaire' => 'client-nouveau', 'jeton' => $http['vendeur']->jeton($r['corps']),
        'nom' => $marque . ' Cliente', 'telephone' => '', 'commune' => 'Ibanda', 'quartier' => 'Ndendere', 'repere' => 'Portail vert']);
    $client_id = $identifiant($r, 'client');
    verifier($client_id > 0 && $flash($r, 'succes') !== '' && str_contains($r['corps'], 'Portail vert'), 'vendeur : client créé, fiche affichée avec ses coordonnées de livraison');
    $r = $http['vendeur']->get('clients-recherche', ['q' => $marque]);
    $json = json_decode($r['corps'], true);
    verifier($r['code'] === 200 && str_starts_with($r['type'], 'application/json') && count($json['resultats'] ?? []) === 1
             && array_keys($json['resultats'][0]) === ['id', 'nom', 'telephone', 'telephone_affiche', 'adresse', 'commune', 'quartier', 'repere']
             && $json['resultats'][0]['id'] === $client_id, 'vendeur : clients-recherche renvoie le client en JSON, avec les clés du contrat');

    $r = $http['magasinier']->post('fournisseur-nouveau', ['formulaire' => 'fournisseur-nouveau', 'jeton' => $http['magasinier']->jeton($page_saine('magasinier', 'fournisseur-nouveau')),
        'nom' => $marque . ' Fournisseur', 'telephone' => '+256 772 123 456', 'adresse' => 'Kampala']);
    $fournisseur_id = $identifiant($r, 'fournisseur');
    verifier($fournisseur_id > 0 && $flash($r, 'succes') !== '' && str_contains($r['corps'], 'Kampala'), 'magasinier : fournisseur créé, fiche affichée');

    // --- Chaque page, pour l'administrateur et le magasinier (qui n'a pas accès aux clients).
    $pages_articles = [['articles', []], ['articles', ['etat' => 'archives']], ['articles', ['q' => $marque]], ['article', ['id' => $article_id]],
                       ['article-nouveau', []], ['article-modifier', ['id' => $article_id]], ['categories', []]];
    $pages_fournisseurs = [['fournisseurs', []], ['fournisseurs', ['etat' => 'archives', 'q' => 'x']], ['fournisseur', ['id' => $fournisseur_id]],
                           ['fournisseur-nouveau', []], ['fournisseur-modifier', ['id' => $fournisseur_id]]];
    $pages_clients = [['clients', []], ['clients', ['etat' => 'archives', 'q' => '097']], ['client', ['id' => $client_id]], ['client-nouveau', []], ['client-modifier', ['id' => $client_id]]];
    foreach (array_merge($pages_articles, $pages_fournisseurs, $pages_clients) as [$page, $params]) {
        $page_saine('admin', $page, $params);
    }
    foreach (array_merge($pages_articles, $pages_fournisseurs) as [$page, $params]) {
        $page_saine('magasinier', $page, $params);
    }
    foreach ($pages_clients as [$page, $params]) {
        $refuse('magasinier', $page, $params);
    }
    foreach ($pages_clients as [$page, $params]) {
        $page_saine('vendeur', $page, $params);
    }

    // --- Accès par rôle.
    foreach ([['articles', []], ['article', ['id' => $article_id]], ['article-nouveau', []], ['categories', []], ['clients', []], ['client', ['id' => $client_id]],
              ['clients-recherche', ['q' => 'a']], ['fournisseurs', []], ['fournisseur', ['id' => $fournisseur_id]]] as [$page, $params]) {
        $refuse('livreur', $page, $params);
    }
    foreach ([['article-nouveau', []], ['article-modifier', ['id' => $article_id]], ['categories', []], ['fournisseurs', []], ['fournisseur', ['id' => $fournisseur_id]]] as [$page, $params]) {
        $refuse('vendeur', $page, $params);
    }
    $page_saine('vendeur', 'articles');
    $fiche_admin = $page_saine('admin', 'article', ['id' => $article_id]);
    $fiche_vendeur = $page_saine('vendeur', 'article', ['id' => $article_id]);
    verifier(str_contains($fiche_admin, 'Prix d\'achat') && str_contains($fiche_admin, '7,25') && str_contains($fiche_admin, 'Coût de revient'), 'admin : la fiche montre prix d\'achat et coût de revient');
    verifier(!str_contains($fiche_vendeur, 'Prix d\'achat') && !str_contains($fiche_vendeur, '7,25') && !str_contains($fiche_vendeur, 'Coût de revient') && str_contains($fiche_vendeur, '15,25'),
             'vendeur : la fiche montre le prix de vente, ni le prix d\'achat ni le coût de revient');
    verifier(!str_contains($fiche_vendeur, 'article-action') && !str_contains($fiche_vendeur, 'article-modifier'), 'vendeur : aucun bouton de modification, d\'archivage ou de suppression');
    $http['vendeur']->get('articles');   // rafraîchit son jeton CSRF avant l'envoi
    $r = $http['vendeur']->post('article-action', ['action' => 'supprimer', 'id' => $article_id]);
    verifier($r['code'] === 403 && $http['admin']->get('article', ['id' => $article_id])['code'] === 200, 'vendeur : POST article-action refusé (403), l\'article est toujours là');
    verifier($http['admin']->get('article', ['id' => 999999999])['code'] === 404 && $http['admin']->get('client', ['id' => 999999999])['code'] === 404
             && $http['admin']->get('fournisseur', ['id' => 999999999])['code'] === 404, 'Identifiant inconnu : 404 sur les trois fiches');

    // --- Actions : archiver, remettre en service, supprimer une photo.
    $http['admin']->get('article', ['id' => $article_id]);
    $r = $http['admin']->post('article-action', ['action' => 'archiver', 'id' => $article_id]);
    verifier(str_contains($flash($r, 'succes'), 'archivé') && str_contains($r['corps'], 'Article archivé'), 'admin : article archivé depuis sa fiche');
    verifier(str_contains($http['admin']->get('articles', ['etat' => 'archives', 'q' => $marque])['corps'], 'page=article&amp;id=' . $article_id)
             && !str_contains($http['admin']->get('articles', ['q' => $marque])['corps'], 'page=article&amp;id=' . $article_id), 'Il passe de l\'onglet « Actifs » à l\'onglet « Archivés »');
    $r = $http['admin']->post('article-action', ['action' => 'desarchiver', 'id' => $article_id]);
    verifier($flash($r, 'succes') !== '' && !str_contains($r['corps'], 'Article archivé'), 'admin : article remis en service');
    $r = $http['admin']->post('article-action', ['action' => 'archiver-variante', 'id' => $article_id, 'variante_id' => $variante_ids[1]]);
    verifier(str_contains($flash($r, 'succes'), 'Variante archivée') && str_contains($r['corps'], 'Archivée'), 'admin : variante L archivée');
    $r = $http['admin']->post('article-action', ['action' => 'archiver-variante', 'id' => $article_id, 'variante_id' => $variante_ids[0]]);
    verifier(str_contains($flash($r, 'erreur'), 'dernière variante'), 'admin : archiver la dernière variante active est refusé avec un message clair');
    $r = $http['admin']->post('article-action', ['action' => 'supprimer-photo', 'id' => $article_id, 'photo_id' => $photo_id]);
    verifier(str_contains($flash($r, 'succes'), 'Photo supprimée') && $http['admin']->get('fichier', ['id' => $photo_id])['code'] === 404, 'admin : photo supprimée, son adresse répond 404');

    // --- Catégories : ajout, renommage, suppression.
    $http['admin']->get('categories');
    $r = $http['admin']->post('categories', ['action' => 'ajouter', 'nom' => $marque . ' cat']);
    $categorie_http = preg_match('/name="id" value="(\d+)">\s*<input type="text" name="nom" value="' . preg_quote($marque . ' cat', '/') . '"/', $r['corps'], $m) ? (int) $m[1] : 0;
    verifier($categorie_http > 0 && $flash($r, 'succes') !== '', 'admin : catégorie ajoutée');
    $r = $http['admin']->post('categories', ['action' => 'renommer', 'id' => $categorie_http, 'nom' => $marque . ' renommée']);
    verifier($flash($r, 'succes') !== '' && str_contains($r['corps'], $marque . ' renommée'), 'admin : catégorie renommée');
    $r = $http['admin']->post('categories', ['action' => 'supprimer', 'id' => $categorie_http]);
    verifier(str_contains($flash($r, 'succes'), 'supprimée') && !str_contains($r['corps'], 'value="' . $marque . ' renommée"'), 'admin : catégorie supprimée');
    $categorie_http = 0;
} finally {
    // Nettoyage : rien de tout cela n'a servi, la suppression définitive est donc permise.
    @unlink($image);
    @unlink($faux);
    $http['admin']->get('articles');
    if ($article_id) {
        $r = $http['admin']->post('article-action', ['action' => 'supprimer', 'id' => $article_id]);
        verifier(str_contains($flash($r, 'succes'), 'supprimé') && $http['admin']->get('article', ['id' => $article_id])['code'] === 404, 'Nettoyage : article d\'essai supprimé définitivement (jamais utilisé)');
    }
    if ($client_id) {
        $r = $http['admin']->post('client-action', ['action' => 'supprimer', 'id' => $client_id]);
        verifier(str_contains($flash($r, 'succes'), 'supprimée') && $http['admin']->get('client', ['id' => $client_id])['code'] === 404, 'Nettoyage : client d\'essai supprimé');
    }
    if ($fournisseur_id) {
        $r = $http['admin']->post('fournisseur-action', ['action' => 'supprimer', 'id' => $fournisseur_id]);
        verifier(str_contains($flash($r, 'succes'), 'supprimée') && $http['admin']->get('fournisseur', ['id' => $fournisseur_id])['code'] === 404, 'Nettoyage : fournisseur d\'essai supprimé');
    }
    if (!empty($categorie_http)) {
        $http['admin']->post('categories', ['action' => 'supprimer', 'id' => $categorie_http]);
    }
}

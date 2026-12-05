<?php
/**
 * Page d'accueil publique de Dukani (gabarit « public »). Aucune variable attendue.
 * Règle de rédaction : rien que des faits sur le logiciel. Pas de témoignage, pas de chiffre de clientèle, pas de logo
 * de partenaire. L'aperçu d'écran est composé avec les vrais composants et annoncé comme un exemple.
 * Les photos du carrousel illustrent le commerce de vêtements : ce ne sont ni des clients ni des utilisateurs du
 * logiciel, et rien dans la page ne le laisse entendre (crédits sur chaque photo, détail dans docs/CREDITS.md).
 * Ancres : #fonctions, #debuter, #libre (liens de l'en-tête et du pied de page).
 */
$accueil_ouvert = (bool) config('inscriptions_ouvertes');
$accueil_nom = (string) config('app_nom');
$accueil_action = $accueil_ouvert ? ['url' => url('inscription'), 'libelle' => 'Créer ma boutique'] : ['url' => url('connexion'), 'libelle' => 'Se connecter'];
$accueil_fonctions = [
    ['stock', 'Stock par taille et par couleur', 'Chaque variante d\'un article a son propre stock. Vous voyez ce qui reste, ce qui est réservé pour une commande et ce qui manque.'],
    ['appros', 'Achats reçus en plusieurs fois', 'Une commande fournisseur arrive par morceaux ? Réceptionnez ce qui est là : le reste à recevoir est suivi, les frais de transport entrent dans le coût de revient.'],
    ['ventes', 'Ventes, commandes et acomptes', 'Vente au comptoir ou commande par téléphone, payée d\'un coup ou en plusieurs acomptes : le reste à payer est toujours à jour et le reçu s\'imprime.'],
    ['camion', 'Livraisons et reversements', 'Affectez une livraison à un livreur, suivez-la jusqu\'à la remise, puis contrôlez l\'argent qu\'il doit reverser à la caisse.'],
    ['caisse', 'Caisse et clôture du soir', 'Espèces, mobile money, banque : chaque entrée et chaque sortie est tracée. Le soir, comptez la caisse et constatez l\'écart.'],
    ['rapports', 'Rapports en dollars et en francs', 'Ventes, marges, dépenses et valeur du stock, en USD ou en CDF, au taux enregistré le jour de chaque opération.'],
    ['cadenas', 'Un rôle par personne', 'Propriétaire, gérant, vendeur, magasinier, livreur : chacun ne voit et ne fait que ce que son rôle permet. Les modifications sont journalisées.'],
    ['telephone', 'Fait pour le téléphone', 'S\'installe sur l\'écran d\'accueil, pages légères pour économiser les données. Sans connexion, la saisie en cours est gardée en brouillon sur l\'appareil.'],
];
// Carrousel : une diapositive par grand usage. Le premier titre est le <h1> de la page.
$accueil_diapos = [
    ['photo' => 'marchande-pagnes', 'titre_fort' => 'Votre boutique,', 'titre' => 'bien tenue.',
     'texte' => $accueil_nom . ' suit votre stock, vos ventes, vos livraisons et votre caisse, en dollars comme en francs congolais, depuis un simple téléphone.',
     'boutons' => array_merge([$accueil_action], $accueil_ouvert ? [['url' => url('connexion'), 'libelle' => 'Se connecter', 'classe' => 'bouton-clair']] : [])],
    ['photo' => 'vetements-portant', 'titre_fort' => 'Le stock,', 'titre' => 'par taille et par couleur.',
     'texte' => 'Chaque variante d\'un article a son propre stock : ce qui reste, ce qui est réservé pour une commande, ce qui manque.',
     'boutons' => [['url' => '#fonctions', 'libelle' => 'Voir les fonctions', 'classe' => 'bouton-clair']]],
    ['photo' => 'vendeuse-marche', 'titre_fort' => 'Ventes, commandes', 'titre' => 'et acomptes.',
     'texte' => 'Au comptoir ou par téléphone, payée d\'un coup ou en plusieurs fois : le reste à payer de chaque vente est toujours à jour.',
     'boutons' => [['url' => '#fonctions', 'libelle' => 'Voir les fonctions', 'classe' => 'bouton-clair']]],
    ['photo' => 'livreur-moto', 'titre_fort' => 'Livraisons', 'titre' => 'et reversements.',
     'texte' => 'Confiez une livraison à un livreur, suivez-la jusqu\'à la remise, puis contrôlez l\'argent qu\'il reverse à la caisse.',
     'boutons' => [['url' => '#fonctions', 'libelle' => 'Voir les fonctions', 'classe' => 'bouton-clair']]],
    ['photo' => 'tissus-batik', 'titre_fort' => 'Logiciel libre,', 'titre' => 'gratuit à auto-héberger.',
     'texte' => 'Le code est ouvert. Installé sur votre propre hébergement, il ne demande ni abonnement ni service extérieur.',
     'boutons' => [['url' => '#libre', 'libelle' => 'En savoir plus', 'classe' => 'bouton-clair']]],
];
// Tuiles d'accès rapide : [icône, titre, phrase, adresse].
$accueil_raccourcis = array_merge(
    $accueil_ouvert ? [['boutique', 'Créer ma boutique', 'Son nom, sa ville, sa devise : c\'est parti.', url('inscription')]] : [],
    [
        ['cadenas', 'Se connecter', 'Avec votre numéro ou votre e-mail.', url('connexion')],
        ['etiquette', 'Les fonctions', 'Stock, ventes, livraisons, caisse.', '#fonctions'],
        ['piece', 'Logiciel libre', 'Code ouvert, à héberger chez vous.', '#libre'],
    ]
);
?>
<?php partiel('_carrousel', ['carrousel_nom' => $accueil_nom . ' en images', 'carrousel_diapos' => $accueil_diapos, 'carrousel_classe' => 'carrousel-hero',
                             'carrousel_h1' => true, 'carrousel_id' => 'accueil-carrousel']); ?>

<nav class="raccourcis" aria-label="Accès rapide">
    <div class="conteneur">
        <ul class="raccourcis-liste">
            <?php foreach ($accueil_raccourcis as [$accueil_icone, $accueil_titre, $accueil_texte, $accueil_lien]): ?>
            <li>
                <a href="<?= e($accueil_lien) ?>" class="raccourci">
                    <?= icone($accueil_icone, 30) ?>
                    <strong><?= e($accueil_titre) ?></strong>
                    <span><?= e($accueil_texte) ?></span>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</nav>

<section class="section">
    <div class="conteneur vitrine">
        <div>
            <div class="section-tete">
                <span class="surtitre">Gestion de boutique · logiciel libre</span>
                <h2><strong>Vendu, encaissé, en stock :</strong> la journée en un écran</h2>
            </div>
            <p class="vitrine-texte">Ce qui est vendu et ce qui est encaissé ne se confondent pas : <?= e($accueil_nom) ?> montre les deux, avec ce qui reste à encaisser et le stock à réapprovisionner.</p>
            <ul class="points-forts">
                <li><?= icone('coche', 18) ?> Open source</li>
                <li><?= icone('coche', 18) ?> Gratuit à auto-héberger</li>
                <li><?= icone('coche', 18) ?> USD et CDF</li>
            </ul>
        </div>
        <div>
            <div class="apercu" role="img" aria-label="Exemple d'écran : tableau de bord d'une boutique avec les ventes du jour, les encaissements, le stock bas et les dernières ventes">
                <div class="apercu-barre" aria-hidden="true">
                    <img src="<?= asset('img/icone.svg') ?>" alt="" width="22" height="22">
                    <span>Tableau de bord</span>
                    <span>Exemple</span>
                </div>
                <div class="apercu-corps" aria-hidden="true">
                    <div class="tuiles">
                        <div class="tuile tuile-accent">
                            <span class="tuile-libelle">Ventes du jour</span>
                            <span class="tuile-valeur"><?= argent(486, 'USD') ?></span>
                            <span class="tuile-detail">12 ventes</span>
                        </div>
                        <div class="tuile">
                            <span class="tuile-libelle">Encaissé</span>
                            <span class="tuile-valeur"><?= argent(412, 'USD') ?></span>
                            <span class="tuile-detail">dont <?= argent(140000, 'CDF') ?></span>
                        </div>
                        <div class="tuile">
                            <span class="tuile-libelle">Reste à encaisser</span>
                            <span class="tuile-valeur"><?= argent(74, 'USD') ?></span>
                            <span class="tuile-detail">3 acomptes en cours</span>
                        </div>
                        <div class="tuile tuile-alerte">
                            <span class="tuile-libelle">Stock bas</span>
                            <span class="tuile-valeur">4</span>
                            <span class="tuile-detail">variantes à réapprovisionner</span>
                        </div>
                    </div>
                    <div class="carte">
                        <ul class="liste-lignes">
                            <li>
                                <span class="vignette">C</span>
                                <span class="ligne-texte"><strong>Chemise blanche — M</strong><span>Comptoir · il y a 5 min</span></span>
                                <span class="etiquette etiquette-succes">Payé</span>
                            </li>
                            <li>
                                <span class="vignette">R</span>
                                <span class="ligne-texte"><strong>Robe wax — L / Bleu</strong><span>Commande · acompte de <?= argent(20, 'USD') ?></span></span>
                                <span class="etiquette etiquette-alerte">Partiel</span>
                            </li>
                            <li>
                                <span class="vignette">J</span>
                                <span class="ligne-texte"><strong>Jean slim — 32</strong><span>Livraison · quartier Ndendere</span></span>
                                <span class="etiquette etiquette-accent">En cours</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <p class="apercu-legende">Écran d'exemple, données fictives.</p>
        </div>
    </div>
</section>

<section class="section section-claire" id="fonctions">
    <div class="conteneur">
        <div class="section-tete">
            <span class="surtitre">Ce que fait Dukani</span>
            <h2><strong>Tout le quotidien</strong> d'une boutique, au même endroit</h2>
            <p>Pensé pour le commerce de vêtements, de l'achat chez le fournisseur jusqu'à la clôture de la caisse.</p>
        </div>
        <ul class="fonctions">
            <?php foreach ($accueil_fonctions as [$accueil_icone, $accueil_titre, $accueil_texte]): ?>
            <li class="fonction">
                <span class="fonction-icone"><?= icone($accueil_icone, 26) ?></span>
                <h3><?= e($accueil_titre) ?></h3>
                <p><?= e($accueil_texte) ?></p>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<section class="section" id="debuter">
    <div class="conteneur">
        <div class="section-tete">
            <span class="surtitre">Pour commencer</span>
            <h2><strong>Trois étapes,</strong> sans formation</h2>
        </div>
        <ol class="etapes">
            <li>
                <h3>Créez votre boutique</h3>
                <p>Son nom, sa ville, sa devise principale et votre numéro de téléphone : c'est tout.</p>
            </li>
            <li>
                <h3>Ajoutez vos articles</h3>
                <p>Tailles, couleurs, prix de vente et stock de départ. Une photo si vous voulez.</p>
            </li>
            <li>
                <h3>Vendez et suivez</h3>
                <p>Enregistrez les ventes, confiez les livraisons, clôturez la caisse chaque soir.</p>
            </li>
        </ol>
    </div>
</section>

<section class="section bandeau-nuit" id="libre">
    <div class="conteneur">
        <div class="section-tete">
            <span class="surtitre">Logiciel libre</span>
            <h2><strong>Open source,</strong> et gratuit à auto-héberger</h2>
            <p>Le code de <?= e($accueil_nom) ?> est ouvert. Installez-le sur votre propre hébergement : il n'y a ni abonnement ni service extérieur à payer.</p>
        </div>
        <ul class="atouts">
            <li>
                <strong><?= icone('parametres') ?> PHP et MySQL, rien d'autre</strong>
                Aucune dépendance à installer, aucune ressource chargée depuis un autre site : un hébergement mutualisé courant suffit.
            </li>
            <li>
                <strong><?= icone('cadenas') ?> Vos données chez vous</strong>
                La base reste sur votre serveur. Vous exportez et sauvegardez les données de la boutique quand vous le voulez.
            </li>
            <li>
                <strong><?= icone('boutique') ?> Une ou plusieurs boutiques</strong>
                Une même installation peut accueillir plusieurs boutiques : chacune a ses comptes et ses données, séparés des autres.
            </li>
        </ul>
        <?php if ($depot = (string) config('depot_source')): ?>
        <p class="centre espace-haut-grand"><a href="<?= e($depot) ?>" rel="noopener"><?= str_contains($depot, 'github.com') ? 'Voir le projet sur GitHub' : 'Voir le code source' ?> <?= icone('fleche-droite', 18) ?></a></p>
        <?php endif; ?>
    </div>
</section>

<section class="appel">
    <div class="conteneur">
        <h2><strong>Prêt à tenir</strong> votre boutique ?</h2>
        <?php if ($accueil_ouvert): ?>
            <p>Créez votre boutique maintenant : le temps de saisir son nom et votre numéro, et vous enregistrez votre premier article.</p>
            <div class="boutons">
                <a href="<?= e(url('inscription')) ?>" class="bouton bouton-grand bouton-bleu">Créer ma boutique <?= icone('fleche-droite', 20) ?></a>
            </div>
        <?php else: ?>
            <p>Cette installation est réservée à une boutique : demandez votre compte à son propriétaire, puis connectez-vous.</p>
            <div class="boutons">
                <a href="<?= e(url('connexion')) ?>" class="bouton bouton-grand bouton-bleu">Se connecter <?= icone('fleche-droite', 20) ?></a>
            </div>
        <?php endif; ?>
    </div>
</section>

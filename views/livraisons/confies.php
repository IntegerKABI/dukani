<?php
/**
 * Articles en cours de livraison : sortis du stock au départ, ni remis au client ni rapportés à la boutique, par livreur.
 * Variable : $groupes (Livraison::articlesConfies()) :
 * [['livreur_id', 'livreur_nom', 'pieces', 'livraisons' => [['id', 'vente_numero', 'client_nom', 'statut', 'articles' => [['designation', 'quantite']]]]]].
 */
$onglet = 'confies';
$pieces = array_sum(array_column($groupes, 'pieces'));
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Articles en cours de livraison</h1>
        <p class="page-sous-titre"><?= e(pluriel($pieces, 'pièce confiée', 'pièces confiées')) ?> aux livreurs : sorties du stock, pas encore remises ni rapportées.</p>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<?php if (!$groupes): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucun article chez les livreurs', 'vide_texte' => 'Les articles d\'une livraison apparaissent ici de son départ jusqu\'à la remise au client ou au retour en boutique.', 'vide_icone' => 'camion']); ?>
<?php else: ?>
<div class="grille grille-2">
    <?php foreach ($groupes as $groupe): ?>
    <div class="carte">
        <div class="carte-tete">
            <h2><?= e($groupe['livreur_nom']) ?></h2>
            <span class="compteur"><?= e(pluriel($groupe['pieces'], 'pièce', 'pièces')) ?></span>
        </div>
        <div class="pile">
            <?php foreach ($groupe['livraisons'] as $l): ?>
            <div>
                <p class="sans-marge"><a href="<?= e(url('livraison', ['id' => $l['id']])) ?>" class="gras"><?= e($l['vente_numero']) ?></a>
                    · <?= e($l['client_nom']) ?> <?= etiquette_statut('livraison', $l['statut']) ?></p>
                <ul class="liste-lignes">
                    <?php foreach ($l['articles'] as $article): ?>
                    <li><span class="ligne-texte"><?= e($article['designation']) ?></span><span class="ligne-valeur">× <?= nombre($article['quantite']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
/**
 * Fiche de stock d'une variante : physique, réservé, disponible, seuil, et tous ses mouvements.
 * Variables : $variante (Stock::variante : id, article_id, reference, designation, taille, couleur, stock_physique, stock_reserve,
 *             disponible, seuil_alerte, prix_vente, prix_achat, cout_revient, archive, article_archive), $mouvements
 *             (StockEtat::mouvements), $pagination, $couts (bool : couts.voir).
 */
$nom_variante = designation_variante($variante);
$disponible = (int) $variante['disponible'];
$seuil = (int) $variante['seuil_alerte'];
$niveau = $disponible <= 0 ? 'rupture' : ($disponible <= $seuil ? 'faible' : 'normal');
$principale = devise_principale();
$avec_article = false;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('stock')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Stock</a>
        <h1><?= e($nom_variante) ?> <?= $niveau === 'rupture' ? etiquette('Rupture', 'danger') : ($niveau === 'faible' ? etiquette('Stock faible', 'alerte') : '') ?></h1>
        <p class="page-sous-titre">Réf. <?= e($variante['reference']) ?><?= !empty($variante['code_barres']) ? ' · code-barres ' . e($variante['code_barres']) : '' ?><?= ($variante['archive'] || $variante['article_archive']) ? ' · archivé' : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if (peut('articles.voir')): ?>
        <a href="<?= e(url('article', ['id' => $variante['article_id']])) ?>" class="bouton bouton-contour"><?= icone('articles', 18) ?> Fiche de l'article</a>
        <?php endif; ?>
        <?php if (peut('stock.ajuster')): ?>
        <a href="<?= e(url('stock-ajuster', ['id' => $variante['id']])) ?>" class="bouton bouton-contour"><?= icone('moins', 18) ?> Perte ou ajustement</a>
        <?php endif; ?>
    </div>
</div>

<div class="tuiles">
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('stock', 16) ?> Physique</span>
        <span class="tuile-valeur"><?= nombre($variante['stock_physique']) ?></span>
        <span class="tuile-detail">dans la boutique</span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('cadenas', 16) ?> Réservé</span>
        <span class="tuile-valeur"><?= nombre($variante['stock_reserve']) ?></span>
        <span class="tuile-detail">commandes confirmées, pas encore sorties</span>
    </div>
    <div class="tuile<?= $niveau === 'rupture' ? ' tuile-danger' : ($niveau === 'faible' ? ' tuile-alerte' : ' tuile-accent') ?>">
        <span class="tuile-libelle"><?= icone('coche', 16) ?> Disponible</span>
        <span class="tuile-valeur"><?= nombre($disponible) ?></span>
        <span class="tuile-detail">seuil d'alerte : <?= nombre($seuil) ?></span>
    </div>
    <?php if ($couts): ?>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Coût de revient</span>
        <span class="tuile-valeur"><?= argent(round((float) $variante['cout_revient'], 2), $principale) ?></span>
        <span class="tuile-detail">valeur en stock : <?= argent(round((int) $variante['stock_physique'] * (float) $variante['cout_revient'], 2), $principale) ?></span>
    </div>
    <?php endif; ?>
</div>

<div class="section-titre"><h2>Mouvements</h2><span class="discret petit"><?= e(pluriel($pagination['total'], 'mouvement', 'mouvements')) ?></span></div>
<?php if (!$mouvements): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucun mouvement', 'vide_icone' => 'stock',
                            'vide_texte' => 'Cet article n\'est encore jamais entré en stock. Il y entrera à la réception d\'un approvisionnement.']); ?>
<?php else: ?>
    <?php require __DIR__ . '/_mouvements.php'; ?>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

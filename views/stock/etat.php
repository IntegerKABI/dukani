<?php
/**
 * État du stock par variante.
 * Variables : $variantes (StockEtat::etat : id, libelle, reference, categorie, stock_physique, stock_reserve, disponible,
 *             seuil_alerte, niveau, cout_revient, valeur), $comptes (['tous', 'faible', 'rupture']), $totaux (StockEtat::valeur),
 *             $categories (id, nom), $recherche (string), $niveau (?string), $categorie_id (?int), $pagination, $couts (bool : couts.voir).
 */
$onglet_actif = 'stock';
$params = array_filter(['q' => $recherche, 'categorie' => $categorie_id]);
$filtre_en_cours = $recherche !== '' || $niveau !== null || $categorie_id !== null;
$principale = devise_principale();
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Stock</h1>
        <p class="page-sous-titre">Physique, réservé et disponible de chaque article. Disponible = physique − réservé.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('stock', array_filter(['niveau' => $niveau]) + $params + ['export' => 'csv'])) ?>" class="bouton bouton-contour" data-sans-chargement><?= icone('export', 18) ?> Exporter</a>
        <?php if (peut('stock.ajuster')): ?>
        <a href="<?= e(url('stock-ajuster')) ?>" class="bouton bouton-contour"><?= icone('moins', 18) ?> Perte ou ajustement</a>
        <?php endif; ?>
        <?php if (peut('stock.inventorier')): ?>
        <a href="<?= e(url('inventaires')) ?>" class="bouton"><?= icone('coche', 18) ?> Inventaire</a>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<div class="tuiles">
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('stock', 16) ?> En boutique</span>
        <span class="tuile-valeur"><?= e(pluriel($totaux['pieces'], 'pièce', 'pièces')) ?></span>
        <span class="tuile-detail"><?= e(pluriel($totaux['variantes'], 'article', 'articles')) ?> · <?= nombre($totaux['reservees']) ?> <?= $totaux['reservees'] > 1 ? 'réservées' : 'réservée' ?></span>
    </div>
    <a href="<?= e(url('stock', ['niveau' => 'faible'])) ?>" class="tuile<?= $comptes['faible'] > 0 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone('alerte', 16) ?> Stock faible</span>
        <span class="tuile-valeur"><?= nombre($comptes['faible']) ?></span>
        <span class="tuile-detail">dont <?= nombre($comptes['rupture']) ?> en rupture</span>
    </a>
    <?php if ($couts): ?>
    <div class="tuile tuile-large">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Valeur du stock<?= $filtre_en_cours ? ' affiché' : '' ?></span>
        <span class="tuile-valeur"><?= argent($totaux['valeur'], $principale) ?></span>
        <span class="tuile-detail">au coût de revient · <?= argent($totaux['valeur_vente'], $principale) ?> au prix de vente</span>
    </div>
    <?php endif; ?>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'stock', 'recherche' => $recherche, 'placeholder' => 'Nom, référence ou code-barres',
                                 'params' => ['niveau' => $niveau, 'categorie' => $categorie_id]]); ?>
    <?php if ($categories): ?>
    <form method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="page" value="stock">
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <?php if ($niveau !== null): ?><input type="hidden" name="niveau" value="<?= e($niveau) ?>"><?php endif; ?>
        <select class="outils-filtre" name="categorie" aria-label="Catégorie" data-envoi-auto>
            <option value="">Toutes les catégories</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= $categorie_id === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
    <?php partiel('_filtres', ['filtres' => StockEtat::NIVEAUX, 'comptes' => $comptes, 'filtre_actif' => $niveau, 'filtres_total' => $comptes['tous'],
                               'lien_filtre' => fn(?string $cle) => url('stock', array_filter(['niveau' => $cle]) + $params)]); ?>
</div>

<?php if (!$variantes): ?>
    <?php if ($filtre_en_cours): ?>
        <?php partiel('_vide', ['vide_titre' => $niveau === 'rupture' ? 'Aucune rupture' : ($niveau === 'faible' ? 'Aucun stock faible' : 'Aucun article ne correspond'),
                                'vide_texte' => 'Modifiez la recherche ou les filtres.', 'vide_icone' => 'stock']); ?>
        <p class="centre espace-haut"><a href="<?= e(url('stock')) ?>">Effacer les filtres</a></p>
    <?php else: ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun article en stock', 'vide_icone' => 'stock',
                                'vide_texte' => 'Créez vos articles, puis réceptionnez un approvisionnement : le stock se remplira ici.',
                                'vide_action' => peut('articles.gerer') ? ['url' => url('article-nouveau'), 'libelle' => 'Créer un article'] : null]); ?>
    <?php endif; ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Article</th><th class="num">Physique</th><th class="num">Réservé</th><th class="num">Disponible</th><th class="num">Seuil</th><th>Niveau</th>
                    <?php if ($couts): ?><th class="num">Coût de revient</th><th class="num">Valeur</th><?php endif; ?></tr>
            </thead>
            <tbody>
                <?php foreach ($variantes as $v): ?>
                <tr<?= $v['niveau'] !== 'normal' ? ' class="ligne-alerte"' : '' ?>>
                    <td class="principal"><a href="<?= e(url('stock-variante', ['id' => $v['id']])) ?>"><?= e($v['libelle']) ?></a>
                        <small>Réf. <?= e($v['reference']) ?><?= $v['categorie'] !== null ? ' · ' . e($v['categorie']) : '' ?><?= ($v['archive'] || $v['article_archive']) ? ' · archivé' : '' ?></small></td>
                    <td data-libelle="Physique" class="num"><?= nombre($v['stock_physique']) ?></td>
                    <td data-libelle="Réservé" class="num"><?= (int) $v['stock_reserve'] > 0 ? nombre($v['stock_reserve']) : '<span class="discret">0</span>' ?></td>
                    <td data-libelle="Disponible" class="num gras<?= $v['niveau'] === 'rupture' ? ' texte-danger' : ($v['niveau'] === 'faible' ? ' texte-alerte' : '') ?>"><?= nombre($v['disponible']) ?></td>
                    <td data-libelle="Seuil d'alerte" class="num"><?= nombre($v['seuil_alerte']) ?></td>
                    <td data-libelle="Niveau"><?= $v['niveau'] === 'rupture' ? etiquette('Rupture', 'danger') : ($v['niveau'] === 'faible' ? etiquette('Stock faible', 'alerte') : etiquette('Normal', 'succes')) ?></td>
                    <?php if ($couts): ?>
                    <td data-libelle="Coût de revient" class="num"><?= argent(round((float) $v['cout_revient'], 2), $principale) ?></td>
                    <td data-libelle="Valeur" class="num gras"><?= argent($v['valeur'], $principale) ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

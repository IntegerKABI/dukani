<?php
/**
 * Liste des articles.
 * Variables : $articles (lignes de Article::lister), $photos [article_id => piece_id], $recherche (string),
 *             $archives (bool : onglet « Archivés »), $categorie_id (?int), $categories (Categorie::toutes),
 *             $comptes ['actifs' => n, 'archives' => n], $pagination.
 */
$lien_onglet = fn(bool $archive) => url('articles', array_filter(['etat' => $archive ? 'archives' : null, 'q' => $recherche, 'categorie' => $categorie_id]));
$filtre = $recherche !== '' || $categorie_id;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Articles</h1>
        <p class="page-sous-titre"><?= pluriel($comptes['actifs'], 'article en vente', 'articles en vente') ?></p>
    </div>
    <?php if (peut('articles.gerer')): ?>
    <div class="page-actions">
        <a href="<?= e(url('categories')) ?>" class="bouton bouton-contour"><?= icone('etiquette', 18) ?> Catégories</a>
        <a href="<?= e(url('article-nouveau')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvel article</a>
    </div>
    <?php endif; ?>
</div>

<nav class="onglets" aria-label="Articles actifs ou archivés">
    <a href="<?= e($lien_onglet(false)) ?>"<?= !$archives ? ' class="actif" aria-current="page"' : '' ?>>Actifs <span class="compteur"><?= nombre($comptes['actifs']) ?></span></a>
    <a href="<?= e($lien_onglet(true)) ?>"<?= $archives ? ' class="actif" aria-current="page"' : '' ?>>Archivés <span class="compteur"><?= nombre($comptes['archives']) ?></span></a>
</nav>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'articles', 'recherche' => $recherche, 'placeholder' => 'Nom, référence, modèle ou code-barres',
                               'params' => ['etat' => $archives ? 'archives' : null, 'categorie' => $categorie_id]]); ?>
    <?php if ($categories): ?>
    <form method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="page" value="articles">
        <?php if ($archives): ?><input type="hidden" name="etat" value="archives"><?php endif; ?>
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <select class="outils-filtre" name="categorie" data-envoi-auto aria-label="Catégorie">
            <option value="">Toutes les catégories</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $categorie_id ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
</div>

<?php if ($filtre): ?>
<p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'articles correspondent' : 'article correspond' ?> à votre recherche
    <a href="<?= e(url('articles', array_filter(['etat' => $archives ? 'archives' : null]))) ?>">Effacer les filtres</a></p>
<?php endif; ?>

<?php if (!$articles): ?>
    <?php if ($filtre): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun article ne correspond', 'vide_texte' => 'Essayez un autre nom, une autre référence ou un autre code-barres.']); ?>
    <?php elseif ($archives): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun article archivé', 'vide_texte' => 'Un article qui ne se vend plus s\'archive : il quitte les listes, son historique reste.', 'vide_icone' => 'archiver']); ?>
    <?php else: ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun article pour l\'instant', 'vide_icone' => 'articles',
                              'vide_texte' => 'Créez vos articles et leurs variantes (taille, couleur) : le stock arrivera avec les réceptions.',
                              'vide_action' => peut('articles.gerer') ? ['url' => url('article-nouveau'), 'libelle' => 'Nouvel article'] : null]); ?>
    <?php endif; ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Article</th><th>Catégorie</th><th class="num">Variantes</th><th class="num">En boutique</th><th class="num">Disponible</th><th class="num">Prix de vente</th></tr>
            </thead>
            <tbody>
                <?php foreach ($articles as $a):
                    $alerte = !$archives && (int) $a['sous_seuil'] > 0;
                    $prix = (int) $a['variantes'] === 0 ? '' : (abs((float) $a['prix_max'] - (float) $a['prix_min']) < 0.005
                        ? argent($a['prix_min']) : argent($a['prix_min']) . ' – ' . argent($a['prix_max']));
                    ?>
                <tr<?= $alerte ? ' class="ligne-alerte"' : ($archives ? ' class="ligne-inactive"' : '') ?>>
                    <td class="principal">
                        <div class="cellule-article">
                            <?php if (isset($photos[$a['id']])): ?>
                            <img class="vignette" src="<?= e(Depot::url((int) $photos[$a['id']])) ?>" alt="" loading="lazy" width="44" height="44">
                            <?php else: ?>
                            <span class="vignette" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($a['designation'], 0, 1))) ?></span>
                            <?php endif; ?>
                            <div>
                                <a href="<?= e(url('article', ['id' => $a['id']])) ?>"><?= e($a['designation']) ?></a>
                                <small><?= e(implode(' · ', array_filter(['Réf. ' . $a['reference'], $a['modele']], fn($x) => $x !== ''))) ?></small>
                            </div>
                        </div>
                    </td>
                    <td data-libelle="Catégorie"><?= $a['categorie'] !== null ? e($a['categorie']) : '<span class="discret">—</span>' ?></td>
                    <td data-libelle="Variantes" class="num"><?= nombre($a['variantes']) ?></td>
                    <td data-libelle="En boutique" class="num"><?= nombre($a['physique']) ?></td>
                    <td data-libelle="Disponible" class="num gras<?= $alerte ? ' texte-alerte' : '' ?>">
                        <?= nombre($a['disponible']) ?>
                        <?php if ($alerte): ?><small class="articles-reappro"><?= (int) $a['variantes'] > 1 ? pluriel((int) $a['sous_seuil'], 'variante', 'variantes') . ' à réapprovisionner' : 'À réapprovisionner' ?></small><?php endif; ?>
                    </td>
                    <td data-libelle="Prix de vente" class="num"><?= $prix ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

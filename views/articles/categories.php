<?php
/**
 * Catégories d'articles : liste, ajout, renommage, suppression.
 * Variables : $categories (Categorie::toutes : id, nom, articles).
 */
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('articles')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Articles</a>
        <h1>Catégories</h1>
        <p class="page-sous-titre">Pour ranger les articles et filtrer leur liste.</p>
    </div>
</div>

<div class="colonnes">
    <div>
        <?php if (!$categories): ?>
            <?php partiel('_vide', ['vide_titre' => 'Aucune catégorie', 'vide_texte' => 'Ajoutez « Chemises », « Robes », « Chaussures »… pour ranger vos articles.', 'vide_icone' => 'etiquette']); ?>
        <?php else: ?>
        <div class="carte">
            <ul class="liste-lignes">
                <?php foreach ($categories as $c): ?>
                <li class="articles-categorie">
                    <form method="post" action="<?= e(url('categories')) ?>" class="articles-categorie-nom">
                        <?= csrf_champ() ?>
                        <input type="hidden" name="action" value="renommer">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <input type="text" name="nom" value="<?= e($c['nom']) ?>" maxlength="80" required aria-label="Nom de la catégorie">
                        <button class="bouton bouton-petit bouton-contour" data-en-ligne>Renommer</button>
                    </form>
                    <a href="<?= e(url('articles', ['categorie' => $c['id']])) ?>" class="petit sans-retour"><?= pluriel((int) $c['articles'], 'article', 'articles') ?></a>
                    <form method="post" action="<?= e(url('categories')) ?>" data-confirmer-danger data-confirmer-libelle="Supprimer la catégorie"
                          data-confirmer="Supprimer la catégorie « <?= e($c['nom']) ?> » ?<?= (int) $c['articles'] > 0 ? ' Ses ' . pluriel((int) $c['articles'], 'article gardera sa fiche', 'articles garderont leur fiche') . ', sans catégorie.' : '' ?>">
                        <?= csrf_champ() ?>
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button class="bouton bouton-icone bouton-discret" aria-label="Supprimer la catégorie <?= e($c['nom']) ?>" data-en-ligne><?= icone('supprimer') ?></button>
                    </form>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <form method="post" action="<?= e(url('categories')) ?>" class="carte">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="ajouter">
        <div class="carte-tete"><h2>Nouvelle catégorie</h2></div>
        <div class="champ">
            <label for="nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" maxlength="80" required placeholder="Chemises">
        </div>
        <div class="form-actions">
            <button class="bouton" data-en-ligne><?= icone('plus', 18) ?> Ajouter</button>
        </div>
    </form>
</div>

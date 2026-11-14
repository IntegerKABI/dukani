<?php
/**
 * Création ou modification d'un article et de ses variantes, dans un seul formulaire.
 * Variables : $article (?array : null à la création), $valeurs (reference, designation, categorie_id, modele, description :
 *             saisie refusée ou valeurs en base), $lignes (variantes à afficher : id, taille, couleur, code_barres,
 *             prix_achat, prix_vente, seuil_alerte, stock_physique, archive), $cle_formulaire, $categories, $photos (Depot::liste).
 * Le stock ne se saisit pas ici. Prix de vente d'une variante existante : lecture seule sans prix.modifier.
 * Prix d'achat : affiché seulement avec couts.voir. Lignes ajoutées et aperçu des photos : assets/js/articles.js.
 */
$devise = devise_principale();
$couts = peut('couts.voir');
$prix_modifiables = peut('prix.modifier');
$taille_max = (int) config('depot_taille_max');
$places = Article::PHOTOS_MAX - count($photos);
$retour = $article ? url('article', ['id' => $article['id']]) : url('articles');

/** Une ligne de variante. $i : indice dans variantes[…] (« __i__ » dans le modèle recopié par articles.js). */
$ligne_variante = function (string $i, array $v) use ($devise, $couts, $prix_modifiables): void {
    $existante = (int) $v['id'] > 0;
    $prix_fige = $existante && !$prix_modifiables;
    ?>
    <div class="articles-variante<?= !empty($v['archive']) ? ' articles-variante-archivee' : '' ?>" data-variante>
        <?php if ($existante): ?><input type="hidden" name="variantes[<?= e($i) ?>][id]" value="<?= (int) $v['id'] ?>"><?php endif; ?>
        <div class="champ">
            <label for="v-<?= e($i) ?>-taille">Taille</label>
            <input type="text" id="v-<?= e($i) ?>-taille" name="variantes[<?= e($i) ?>][taille]" value="<?= e($v['taille']) ?>" maxlength="30" placeholder="M, 42, Unique…" autocomplete="off">
        </div>
        <div class="champ">
            <label for="v-<?= e($i) ?>-couleur">Couleur</label>
            <input type="text" id="v-<?= e($i) ?>-couleur" name="variantes[<?= e($i) ?>][couleur]" value="<?= e($v['couleur']) ?>" maxlength="40" placeholder="Blanc" autocomplete="off">
        </div>
        <div class="champ articles-variante-code">
            <label for="v-<?= e($i) ?>-code">Code-barres <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="v-<?= e($i) ?>-code" name="variantes[<?= e($i) ?>][code_barres]" value="<?= e($v['code_barres']) ?>" maxlength="40" autocomplete="off" data-code-barres>
        </div>
        <?php if ($couts): ?>
        <div class="champ">
            <label for="v-<?= e($i) ?>-achat">Prix d'achat</label>
            <div class="champ-monnaie">
                <input type="text" id="v-<?= e($i) ?>-achat" name="variantes[<?= e($i) ?>][prix_achat]" value="<?= e($v['prix_achat']) ?>" inputmode="decimal" autocomplete="off" data-copie="prix_achat">
                <span class="devise"><?= e($devise) ?></span>
            </div>
        </div>
        <?php endif; ?>
        <div class="champ">
            <label for="v-<?= e($i) ?>-vente">Prix de vente<?= $prix_fige ? '' : ' <span class="requis" aria-hidden="true">*</span>' ?></label>
            <div class="champ-monnaie">
                <input type="text" id="v-<?= e($i) ?>-vente" name="variantes[<?= e($i) ?>][prix_vente]" value="<?= e($v['prix_vente']) ?>" inputmode="decimal" autocomplete="off"
                       data-copie="prix_vente"<?= $prix_fige ? ' readonly aria-describedby="prix-aide"' : ' required' ?>>
                <span class="devise"><?= e($devise) ?></span>
            </div>
        </div>
        <div class="champ">
            <label for="v-<?= e($i) ?>-seuil">Seuil d'alerte</label>
            <input type="number" id="v-<?= e($i) ?>-seuil" name="variantes[<?= e($i) ?>][seuil_alerte]" value="<?= e($v['seuil_alerte']) ?>" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" data-copie="seuil_alerte">
        </div>
        <div class="articles-variante-fin">
            <?php if ($existante): ?>
            <span class="petit discret">En boutique : <strong class="chiffre"><?= nombre($v['stock_physique']) ?></strong><?= !empty($v['archive']) ? ' · archivée' : '' ?></span>
            <?php else: ?>
            <span class="petit discret">Nouvelle variante · stock à zéro</span>
            <button type="button" class="bouton bouton-icone bouton-discret" data-variante-retirer aria-label="Retirer cette variante"><?= icone('supprimer') ?></button>
            <?php endif; ?>
        </div>
    </div>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $article ? e($article['designation']) : 'Articles' ?></a>
        <h1><?= $article ? 'Modifier l\'article' : 'Nouvel article' ?></h1>
    </div>
</div>

<form method="post" action="<?= e($article ? url('article-modifier', ['id' => $article['id']]) : url('article-nouveau')) ?>" enctype="multipart/form-data" class="pile">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="<?= e($cle_formulaire) ?>">

    <div class="carte">
        <fieldset>
            <legend>L'article</legend>
            <div class="champs">
                <div class="champ champ-large">
                    <label for="designation">Désignation <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="designation" name="designation" value="<?= e($valeurs['designation']) ?>" maxlength="150" required placeholder="Chemise blanche à manches longues">
                </div>
                <div class="champ">
                    <label for="reference">Référence <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="reference" name="reference" value="<?= e($valeurs['reference']) ?>" maxlength="40" autocomplete="off" aria-describedby="reference-aide">
                    <p class="aide" id="reference-aide"><?= $article ? 'Unique dans la boutique.' : 'Unique dans la boutique. Laissez vide : une référence sera proposée (CHE-001).' ?></p>
                </div>
                <div class="champ">
                    <label for="categorie_id">Catégorie</label>
                    <select id="categorie_id" name="categorie_id">
                        <option value="">Aucune</option>
                        <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $valeurs['categorie_id'] ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$categories): ?><p class="aide">Aucune catégorie pour l'instant : elles se créent depuis la liste des articles.</p><?php endif; ?>
                </div>
                <div class="champ">
                    <label for="modele">Modèle <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="modele" name="modele" value="<?= e($valeurs['modele']) ?>" maxlength="80" placeholder="Slim, col italien…">
                </div>
                <div class="champ champ-large">
                    <label for="description">Description <span class="facultatif">(facultatif)</span></label>
                    <textarea id="description" name="description" maxlength="500"><?= e($valeurs['description']) ?></textarea>
                </div>
            </div>
        </fieldset>
    </div>

    <div class="carte" id="variantes">
        <fieldset>
            <legend>Variantes</legend>
            <p class="aide espace-bas">Une ligne par taille et couleur vendues ; chacune a son propre stock, son prix et son seuil d'alerte. Un article sans taille ni couleur garde une seule ligne. Le stock démarre à zéro et augmente à la réception des marchandises.</p>
            <?php if (!$prix_modifiables && $article): ?>
            <p class="aide espace-bas" id="prix-aide"><?= icone('cadenas', 16) ?> Le prix de vente d'une variante existante ne peut être modifié que par une personne autorisée (propriétaire).</p>
            <?php endif; ?>
            <div class="articles-variantes" data-variantes data-suivant="<?= count($lignes) ?>">
                <div class="articles-variantes-corps" data-variantes-corps>
                    <?php foreach (array_values($lignes) as $i => $v) { $ligne_variante((string) $i, $v); } ?>
                </div>
                <template data-variantes-modele>
                    <?php $ligne_variante('__i__', ['id' => 0, 'taille' => '', 'couleur' => '', 'code_barres' => '', 'prix_achat' => '', 'prix_vente' => '', 'seuil_alerte' => '', 'stock_physique' => 0, 'archive' => 0]); ?>
                </template>
                <div>
                    <button type="button" class="bouton bouton-petit bouton-contour" data-variante-ajouter><?= icone('plus', 16) ?> Ajouter une variante</button>
                </div>
            </div>
        </fieldset>
    </div>

    <div class="carte">
        <fieldset>
            <legend>Photos</legend>
            <?php if ($photos): ?>
            <ul class="articles-photos">
                <?php foreach ($photos as $n => $photo): ?>
                <li><img src="<?= e(Depot::url((int) $photo['id'])) ?>" alt="Photo <?= $n + 1 ?> déjà enregistrée" loading="lazy" width="96" height="96"></li>
                <?php endforeach; ?>
            </ul>
            <p class="aide espace-bas"><?= pluriel(count($photos), 'photo enregistrée', 'photos enregistrées') ?> (<?= Article::PHOTOS_MAX ?> au plus). Une photo se supprime depuis la fiche de l'article.</p>
            <?php endif; ?>
            <?php if ($places > 0): ?>
            <div class="grille grille-2">
                <label class="depot">
                    <input type="file" name="photos[]" accept="image/*" capture="environment" data-apercu data-taille-max="<?= $taille_max ?>">
                    <span class="depot-icone"><?= icone('photo', 24) ?></span>
                    <span class="depot-texte"><strong>Prendre une photo</strong><span data-depot-nom>Avec l'appareil du téléphone</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la photo prise" hidden>
                </label>
                <label class="depot">
                    <input type="file" name="photos[]" accept="image/*" multiple data-apercu data-taille-max="<?= $taille_max ?>" data-articles-photos data-maximum="<?= min(6, $places) ?>">
                    <span class="depot-icone"><?= icone('telecharger', 24) ?></span>
                    <span class="depot-texte"><strong>Importer des photos</strong><span data-depot-nom>JPG, PNG ou WebP, <?= e(taille_fichier($taille_max)) ?> au plus chacune</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la première photo choisie" hidden>
                </label>
            </div>
            <?php else: ?>
            <p class="aide">Cet article a déjà ses <?= Article::PHOTOS_MAX ?> photos.</p>
            <?php endif; ?>
        </fieldset>
    </div>

    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= $article ? 'Enregistrer les modifications' : 'Enregistrer l\'article' ?></button>
        <a href="<?= e($retour) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>

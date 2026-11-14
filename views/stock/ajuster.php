<?php
/**
 * Perte, dommage ou ajustement du stock d'une variante (permission stock.ajuster, motif obligatoire).
 * Variables : $variante (?array de Stock::variante : article présélectionné), $saisie (saisie revenue en erreur : nature,
 *             quantite, motif), $natures (StockControleur::NATURES : clé => [type, sens, libellé]).
 * Script : lignes.js (sélecteur d'articles : nom, référence ou code-barres).
 */
$nature_choisie = isset($natures[$saisie['nature'] ?? '']) ? $saisie['nature'] : 'perte';
$texte = fn(string $champ, string $defaut = '') => e(is_scalar($saisie[$champ] ?? null) ? (string) $saisie[$champ] : $defaut);
$retour = $variante ? url('stock-variante', ['id' => $variante['id']]) : url('stock');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $variante ? e(designation_variante($variante)) : 'Stock' ?></a>
        <h1>Perte ou ajustement</h1>
        <p class="page-sous-titre">Corrige le stock physique d'un article. Chaque correction garde son motif, son auteur et sa date, et reste dans le journal.</p>
    </div>
</div>

<form method="post" action="<?= e(url('stock-ajuster')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="stock-ajuster">
    <div class="pile" data-ligne>
        <div class="champ">
            <label for="ajuster-article">Article <span class="requis" aria-hidden="true">*</span></label>
            <div class="selecteur-article" data-article>
                <input type="hidden" name="variante_id" value="<?= $variante ? (int) $variante['id'] : '' ?>" data-article-id>
                <input type="search" id="ajuster-article" name="libelle" value="<?= $variante ? e(designation_variante($variante)) : '' ?>" placeholder="Nom, référence ou code-barres" autocomplete="off" data-article-saisie>
            </div>
            <span class="ligne-info" data-article-info><?php if ($variante): ?>Réf. <?= e($variante['reference']) ?> · <?= nombre($variante['stock_physique']) ?> en boutique, dont <?= nombre($variante['stock_reserve']) ?> <?= (int) $variante['stock_reserve'] > 1 ? 'réservés' : 'réservé' ?><?php endif; ?></span>
        </div>

        <fieldset class="champ">
            <legend class="libelle">Nature de la correction</legend>
            <?php foreach ($natures as $cle => [, , $libelle]): ?>
            <label class="case"><input type="radio" name="nature" value="<?= e($cle) ?>"<?= $nature_choisie === $cle ? ' checked' : '' ?>> <span><?= e($libelle) ?></span></label>
            <?php endforeach; ?>
        </fieldset>

        <div class="champ champ-court">
            <label for="ajuster-quantite">Quantité <span class="requis" aria-hidden="true">*</span></label>
            <input type="number" id="ajuster-quantite" name="quantite" value="<?= $texte('quantite', '1') ?>" min="1" step="1" inputmode="numeric" required data-qte>
        </div>

        <div class="champ">
            <label for="ajuster-motif">Motif <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="ajuster-motif" name="motif" value="<?= $texte('motif') ?>" maxlength="200" required aria-describedby="ajuster-motif-aide" placeholder="Vol constaté, chemise tachée, erreur de saisie…">
            <p class="aide" id="ajuster-motif-aide">Obligatoire : il apparaîtra dans le journal des mouvements. Le stock ne peut pas descendre sous la quantité réservée à des commandes.</p>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne>Enregistrer la correction</button>
        <a href="<?= e($retour) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>
<p class="aide moyen espace-haut">Pour corriger plusieurs articles après un comptage, ouvrez plutôt un <a href="<?= e(url('inventaires')) ?>">inventaire</a>.</p>

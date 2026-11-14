<?php
/**
 * Déclaration d'un retour sur une vente dont les articles sont sortis.
 * Variables : $vente (Vente::trouver), $lignes (Retour::retournables : lignes de la vente avec en_attente et retournable),
 * $saisie (['motif' => string, 'quantites' => [vente_ligne_id => quantité]] : saisie revenue en erreur).
 */
$fiche = url('vente', ['id' => $vente['id']]);
$possible = array_sum(array_column($lignes, 'retournable')) > 0;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($fiche) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Vente <?= e($vente['numero']) ?></a>
        <h1>Déclarer un retour</h1>
        <p class="page-sous-titre">Vente <?= e($vente['numero']) ?><?= $vente['client_nom'] !== '' ? ' · ' . e($vente['client_nom']) : '' ?> · sortie du stock le <?= e(date_courte($vente['sortie_le'])) ?></p>
    </div>
</div>

<?php if (!$possible): ?>
<div class="note note-info"><?= icone('info') ?><div class="note-corps"><p>Tous les articles de cette vente sont déjà retournés, ou déclarés et en attente de contrôle.</p></div></div>
<p class="espace-haut"><a href="<?= e($fiche) ?>" class="bouton bouton-contour">Revenir à la vente</a></p>
<?php else: ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p>La déclaration ne change rien au stock : les articles n'y reviennent qu'après leur contrôle, et seulement ceux qui sont en bon état.</p></div></div>

<form method="post" action="<?= e(url('retour', ['vente' => $vente['id']])) ?>">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="action" value="declarer">
    <input type="hidden" name="vente_id" value="<?= (int) $vente['id'] ?>">
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Article</th><th class="num">Vendu</th><th class="num">Déjà retourné</th><th class="num">Peut être retourné</th><th class="num">Quantité retournée</th></tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $l): ?>
                <tr>
                    <td class="principal"><?= e($l['designation']) ?><small><?= argent($l['prix_unitaire'], $vente['devise']) ?> l'unité</small></td>
                    <td data-libelle="Vendu" class="num"><?= nombre($l['quantite_sortie']) ?></td>
                    <td data-libelle="Déjà retourné" class="num"><?= nombre($l['quantite_retournee']) ?><?php if ($l['en_attente'] > 0): ?><small><?= (int) $l['en_attente'] ?> à contrôler</small><?php endif; ?></td>
                    <td data-libelle="Peut être retourné" class="num"><?= nombre($l['retournable']) ?></td>
                    <td data-libelle="Quantité retournée" class="num">
                        <?php if ($l['retournable'] > 0): ?>
                        <input type="number" class="ventes-quantite" name="quantites[<?= (int) $l['id'] ?>]" value="<?= e($saisie['quantites'][$l['id']] ?? '') ?>" min="0" max="<?= (int) $l['retournable'] ?>" step="1" inputmode="numeric" placeholder="0" aria-label="Quantité retournée de <?= e($l['designation']) ?>">
                        <?php else: ?><span class="discret">—</span><?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="carte espace-haut moyen">
        <div class="champ">
            <label for="motif">Motif du retour <span class="requis" aria-hidden="true">*</span></label>
            <textarea id="motif" name="motif" maxlength="255" required placeholder="Taille trop petite, défaut de couture, erreur d'article…"><?= e($saisie['motif']) ?></textarea>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne>Déclarer le retour</button>
        <a href="<?= e($fiche) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>
<?php endif; ?>

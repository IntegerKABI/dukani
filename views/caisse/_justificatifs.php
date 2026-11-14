<?php
/**
 * Liste de pièces justificatives (aussi incluse par les vues des dépenses et des agents).
 * Variables attendues : $pieces (lignes de Depot::liste), $pieces_vide (texte affiché s'il n'y en a aucune, facultatif).
 */
?>
<?php if (!$pieces): ?>
    <p class="discret sans-marge"><?= e($pieces_vide ?? 'Aucune pièce justificative.') ?></p>
<?php else: ?>
    <ul class="liste-lignes">
        <?php foreach ($pieces as $piece): ?>
        <li>
            <a href="<?= e(Depot::url((int) $piece['id'])) ?>" target="_blank" rel="noopener" data-sans-chargement>
                <span class="vignette"><?= icone('piece', 20) ?></span>
                <span class="ligne-texte">
                    <strong><?= e($piece['nom_origine'] !== '' ? $piece['nom_origine'] : 'Pièce n° ' . $piece['id']) ?></strong>
                    <span><?= e(taille_fichier((int) $piece['taille'])) ?> · ajoutée le <?= e(date_courte($piece['cree_le'])) ?></span>
                </span>
                <?= icone('chevron-droit', 18) ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

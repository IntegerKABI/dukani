<?php
/**
 * État vide d'une liste ou d'une section : rien à afficher pour l'instant, et quoi faire ensuite.
 * Variables attendues :
 *   $vide_titre   « Aucune vente pour l'instant »
 *   $vide_texte   une phrase d'explication (facultatif)
 *   $vide_action  ['url' => …, 'libelle' => 'Enregistrer une vente'] (facultatif ; n'afficher que si la personne en a le droit)
 *   $vide_icone   nom d'une icône de views/partiels/icones.php (facultatif, « recherche » par défaut)
 * Usage : partiel('_vide', ['vide_titre' => 'Aucun client', 'vide_texte' => '…', 'vide_action' => ['url' => url('client-nouveau'), 'libelle' => 'Ajouter un client']]);
 */
?>
<div class="etat-vide">
    <span class="etat-vide-icone"><?= icone($vide_icone ?? 'recherche', 26) ?></span>
    <h2><?= e($vide_titre ?? 'Rien à afficher') ?></h2>
    <?php if (!empty($vide_texte)): ?><p><?= e($vide_texte) ?></p><?php endif; ?>
    <?php if (!empty($vide_action['url'])): ?>
        <a class="bouton" href="<?= e($vide_action['url']) ?>"><?= icone('plus', 18) ?><?= e($vide_action['libelle'] ?? 'Ajouter') ?></a>
    <?php endif; ?>
</div>

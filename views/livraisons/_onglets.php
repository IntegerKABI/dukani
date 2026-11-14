<?php
/**
 * Navigation entre les écrans du gérant. Variable attendue : $onglet ('liste' | 'confies' | 'reversements').
 * Chaque lien n'apparaît que pour qui peut ouvrir la page.
 */
$onglets_livraisons = [];
if (peut('livraisons.voir')) {
    $onglets_livraisons['liste'] = ['Livraisons', url('livraisons')];
    $onglets_livraisons['confies'] = ['Articles en cours de livraison', url('livraisons', ['vue' => 'confies'])];
}
if (peut('reversements.recevoir')) {
    $onglets_livraisons['reversements'] = ['Reversements', url('reversements')];
}
?>
<?php if (count($onglets_livraisons) > 1): ?>
<nav class="onglets" aria-label="Sections des livraisons">
    <?php foreach ($onglets_livraisons as $onglet_cle => [$onglet_libelle, $onglet_lien]): ?>
    <a href="<?= e($onglet_lien) ?>"<?= ($onglet ?? '') === $onglet_cle ? ' class="actif" aria-current="page"' : '' ?>><?= e($onglet_libelle) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

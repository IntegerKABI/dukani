<?php
/**
 * Onglets communs aux pages du stock (inclus par les vues de views/stock/ : require __DIR__ . '/_onglets.php').
 * Variable attendue : $onglet_actif ('stock', 'stock-mouvements' ou 'inventaires').
 */
$stock_onglets = ['stock' => 'État du stock', 'stock-mouvements' => 'Mouvements', 'inventaires' => 'Inventaires'];
?>
<nav class="onglets" aria-label="Rubriques du stock">
    <?php foreach ($stock_onglets as $stock_page => $stock_libelle): ?>
    <a href="<?= e(url($stock_page)) ?>"<?= ($onglet_actif ?? '') === $stock_page ? ' class="actif" aria-current="page"' : '' ?>><?= e($stock_libelle) ?></a>
    <?php endforeach; ?>
</nav>

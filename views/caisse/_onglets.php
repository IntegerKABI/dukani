<?php
/** Onglets communs aux écrans de la caisse. Variable attendue : $onglet ('ensemble' | 'journal' | 'clotures' | 'cloture'). */
$onglets_caisse = ['ensemble' => ['caisse', 'Vue d\'ensemble'], 'journal' => ['caisse-journal', 'Journal'], 'clotures' => ['caisse-clotures', 'Clôtures']];
?>
<nav class="onglets" aria-label="Écrans de la caisse">
    <?php foreach ($onglets_caisse as $onglet_cle => [$onglet_page, $onglet_libelle]): ?>
    <a href="<?= e(url($onglet_page)) ?>"<?= ($onglet ?? '') === $onglet_cle ? ' class="actif" aria-current="page"' : '' ?>><?= e($onglet_libelle) ?></a>
    <?php endforeach; ?>
</nav>

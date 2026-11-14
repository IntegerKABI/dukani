<?php
/**
 * Onglets communs aux écrans de Paramètres (réglages, utilisateurs, journal, sauvegarde).
 * Variable attendue : $section — boutique | devises | regles | caisses | utilisateurs | journal | sauvegardes.
 * Chaque onglet n'apparaît que si la personne a la permission de l'écran (le serveur la revérifie).
 */
$nav_onglets = [];
if (peut('parametres.gerer')) {
    foreach (ParametreControleur::ONGLETS as $nav_cle => $nav_libelle) {
        $nav_onglets[$nav_cle] = [$nav_libelle, url('parametres', ['onglet' => $nav_cle])];
    }
}
if (peut('utilisateurs.gerer')) {
    $nav_onglets['utilisateurs'] = ['Utilisateurs', url('utilisateurs')];
}
if (peut('journal.voir')) {
    $nav_onglets['journal'] = ['Journal', url('journal')];
}
if (peut('sauvegardes.gerer')) {
    $nav_onglets['sauvegardes'] = ['Sauvegarde', url('sauvegardes')];
}
?>
<nav class="onglets" aria-label="Sections des paramètres">
    <?php foreach ($nav_onglets as $nav_cle => [$nav_libelle, $nav_lien]): ?>
    <a href="<?= e($nav_lien) ?>"<?= ($section ?? '') === $nav_cle ? ' class="actif" aria-current="page"' : '' ?>><?= e($nav_libelle) ?></a>
    <?php endforeach; ?>
</nav>

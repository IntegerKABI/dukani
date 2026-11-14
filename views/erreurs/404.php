<?php
/**
 * Page introuvable (404). Aucune variable attendue.
 * Affichée dans le gabarit de l'application quand une session est ouverte, sinon dans le gabarit public.
 */
?>
<div class="etat-page">
    <span class="etat-page-code">404</span>
    <h1>Page introuvable</h1>
    <p>Cette page n'existe pas, ou elle a été déplacée. Vérifiez l'adresse, ou repartez de l'accueil.</p>
    <div class="boutons">
        <?php if (utilisateur()): ?>
            <a href="<?= e(page_d_accueil()) ?>" class="bouton"><?= icone('fleche-gauche', 18) ?> Revenir à l'accueil</a>
        <?php else: ?>
            <a href="<?= e(url()) ?>" class="bouton"><?= icone('fleche-gauche', 18) ?> Accueil</a>
            <a href="<?= e(url('connexion')) ?>" class="bouton bouton-contour">Se connecter</a>
        <?php endif; ?>
    </div>
</div>

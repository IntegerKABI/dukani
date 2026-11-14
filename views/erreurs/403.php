<?php
/**
 * Accès refusé (403) : la personne est connectée mais son rôle ne permet pas cette page. Aucune variable attendue.
 * Affichée dans le gabarit de l'application (ou public, sans session).
 */
?>
<div class="etat-page">
    <span class="etat-page-icone"><?= icone('cadenas', 34) ?></span>
    <h1>Accès refusé</h1>
    <p>Votre rôle ne permet pas d'ouvrir cette page. Si vous en avez besoin, demandez l'accès au propriétaire de la boutique.</p>
    <div class="boutons">
        <?php if (utilisateur()): ?>
            <a href="<?= e(page_d_accueil()) ?>" class="bouton"><?= icone('fleche-gauche', 18) ?> Revenir à l'accueil</a>
        <?php else: ?>
            <a href="<?= e(url('connexion')) ?>" class="bouton">Se connecter</a>
        <?php endif; ?>
    </div>
</div>

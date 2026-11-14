<?php
/**
 * Erreur du serveur (500) : affichée par index.php quand une action échoue de façon imprévue. Aucune variable attendue.
 * Rien n'a été enregistré à moitié (les écritures passent par des transactions) : on peut le dire à la personne.
 */
?>
<div class="etat-page">
    <span class="etat-page-icone"><?= icone('alerte', 34) ?></span>
    <h1>Un problème est survenu</h1>
    <p>L'opération n'a pas pu aboutir et rien n'a été enregistré à moitié. Réessayez dans un instant ; si le problème continue, prévenez le propriétaire de la boutique.</p>
    <div class="boutons">
        <a href="<?= e(utilisateur() ? page_d_accueil() : url()) ?>" class="bouton"><?= icone('fleche-gauche', 18) ?> Revenir à l'accueil</a>
    </div>
</div>

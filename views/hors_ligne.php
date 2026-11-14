<?php
/**
 * Page de repli hors connexion, gardée en cache par le service worker (sw.js) et servie quand une page ne peut pas
 * être chargée. Aucune variable attendue. Toujours rendue avec le gabarit public et sans session (le service worker
 * la demande sans cookie) : elle ne contient aucune donnée d'un compte ou d'une boutique.
 */
?>
<div class="etat-page" data-page-hors-ligne>
    <span class="etat-page-icone"><?= icone('hors-ligne', 34) ?></span>
    <h1>Pas de connexion</h1>
    <p>Cette page n'a pas pu être chargée. Vos brouillons sont gardés sur cet appareil : revenez à la page précédente pour continuer votre saisie, ou réessayez quand Internet revient.</p>
    <div class="boutons">
        <a href="" class="bouton"><?= icone('synchroniser', 18) ?> Réessayer</a>
        <a href="<?= e(url()) ?>" class="bouton bouton-contour">Accueil</a>
    </div>
</div>

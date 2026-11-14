<?php
/**
 * Point GPS facultatif joint à une remise ou à un échec. À inclure dans un <form>. Aucune variable attendue.
 * Le bouton reste caché tant que assets/js/livraisons.js n'a pas vérifié que le téléphone sait donner sa position ;
 * la position n'est jamais obligatoire.
 */
?>
<div class="livraisons-position" data-position-bloc>
    <input type="hidden" name="position_lat" data-position-lat>
    <input type="hidden" name="position_lng" data-position-lng>
    <button type="button" class="bouton bouton-petit bouton-contour" data-position hidden><?= icone('lieu', 16) ?> Utiliser ma position</button>
    <span class="petit discret" data-position-etat role="status"></span>
</div>

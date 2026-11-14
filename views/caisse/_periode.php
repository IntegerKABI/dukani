<?php
/**
 * Choix de dates précises pour une liste filtrée par période (aussi inclus par la liste des dépenses).
 * Variables attendues : $periode (résultat de periode_saisie()), $periode_page (route de la liste),
 * $periode_params ([cle => valeur] : filtres à conserver).
 */
?>
<details class="depliant espace-bas"<?= $periode['cle'] === 'libre' ? ' open' : '' ?>>
    <summary>Choisir des dates précises</summary>
    <form method="get" action="<?= e(base_url()) ?>" class="depliant-corps">
        <input type="hidden" name="page" value="<?= e($periode_page) ?>">
        <?php foreach ($periode_params as $periode_cle => $periode_valeur): if ($periode_valeur === null || $periode_valeur === '' || $periode_valeur === 0) continue; ?>
        <input type="hidden" name="<?= e($periode_cle) ?>" value="<?= e($periode_valeur) ?>">
        <?php endforeach; ?>
        <div class="champs champs-3">
            <div class="champ">
                <label for="periode-du">Du</label>
                <input type="date" id="periode-du" name="du" value="<?= e($periode['du']) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="champ">
                <label for="periode-au">Au</label>
                <input type="date" id="periode-au" name="au" value="<?= e($periode['au']) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="champ">
                <span class="libelle" aria-hidden="true">&nbsp;</span>
                <button class="bouton bouton-contour">Afficher</button>
            </div>
        </div>
    </form>
</details>

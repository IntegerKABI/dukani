<?php
/**
 * Sélecteur de période des rapports : raccourcis (PERIODES) et dates libres, en GET.
 * Variables : $periode (periode_saisie()), $page_periode ('rapports' ou 'rapport'), $params_fixes (paramètres GET à conserver, ex. ['type' => 'ventes']).
 */
?>
<div class="outils rapports-periode non-imprime">
    <nav class="filtres" aria-label="Période">
        <?php foreach (PERIODES as $periode_cle => $periode_libelle): ?>
        <a href="<?= e(url($page_periode, $params_fixes + ['periode' => $periode_cle])) ?>"<?= $periode['cle'] === $periode_cle ? ' class="actif" aria-current="true"' : '' ?>><?= e($periode_libelle) ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="<?= e(base_url()) ?>" class="rapports-dates<?= $periode['cle'] === 'libre' ? ' rapports-dates-actives' : '' ?>">
        <input type="hidden" name="page" value="<?= e($page_periode) ?>">
        <?php foreach ($params_fixes as $periode_param => $periode_valeur): ?>
        <input type="hidden" name="<?= e($periode_param) ?>" value="<?= e($periode_valeur) ?>">
        <?php endforeach; ?>
        <div class="champ">
            <label for="rapports-du">Du</label>
            <input type="date" id="rapports-du" name="du" value="<?= e($periode['du']) ?>" required>
        </div>
        <div class="champ">
            <label for="rapports-au">Au</label>
            <input type="date" id="rapports-au" name="au" value="<?= e($periode['au']) ?>" required>
        </div>
        <button class="bouton bouton-contour"><?= icone('calendrier', 18) ?> Afficher</button>
    </form>
</div>

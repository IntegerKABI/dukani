<?php
/**
 * Formulaire « La livraison a échoué » (motif obligatoire), commun au livreur et au gérant.
 * Variables attendues : $livraison, $route_action ('ma-livraison-action' | 'livraison-action'), $saisie (ou []).
 */
?>
<form method="post" action="<?= e(url($route_action)) ?>" class="pile">
    <?= csrf_champ() ?>
    <input type="hidden" name="id" value="<?= (int) $livraison['id'] ?>">
    <input type="hidden" name="action" value="echec">
    <div class="champ">
        <label for="echec-motif">Motif <span class="requis" aria-hidden="true">*</span></label>
        <select id="echec-motif" name="motif" required>
            <option value="">Choisir…</option>
            <?php foreach (Livraison::MOTIFS_ECHEC as $motif_cle => $motif_libelle): ?>
            <option value="<?= e($motif_cle) ?>"<?= ($saisie['motif'] ?? '') === $motif_cle ? ' selected' : '' ?>><?= e($motif_libelle) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label for="echec-precision">Précision <span class="facultatif">(obligatoire pour « Autre »)</span></label>
        <input type="text" id="echec-precision" name="precision" maxlength="150" value="<?= e($saisie['precision'] ?? '') ?>">
    </div>
    <?php require __DIR__ . '/_position.php'; ?>
    <button class="bouton bouton-danger bouton-contour bouton-plein" data-en-ligne>Déclarer l'échec</button>
</form>

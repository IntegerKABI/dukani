<?php
/**
 * Formulaire « Confirmer la remise » avec sa preuve (code du client, signature, photo ou autre), commun au livreur et au gérant.
 * Variables attendues : $livraison, $route_action ('ma-livraison-action' | 'livraison-action'), $saisie (saisie revenue
 * après un refus, ou []).
 * assets/js/livraisons.js n'affiche que le champ de la preuve choisie et propose « Utiliser ma position » ;
 * sans script, tous les champs restent visibles et le serveur ne lit que celui de la preuve cochée.
 */
$remise_type = isset(Livraison::PREUVES[$saisie['preuve_type'] ?? '']) ? $saisie['preuve_type'] : 'code';
?>
<form method="post" action="<?= e(url($route_action)) ?>" enctype="multipart/form-data" class="pile" data-livraisons-preuves>
    <?= csrf_champ() ?>
    <input type="hidden" name="id" value="<?= (int) $livraison['id'] ?>">
    <input type="hidden" name="action" value="remettre">
    <fieldset class="champ">
        <legend class="libelle">Preuve de la remise</legend>
        <div class="segments">
            <?php foreach (Livraison::PREUVES as $preuve_cle => $preuve_libelle): ?>
            <label><input type="radio" name="preuve_type" value="<?= e($preuve_cle) ?>"<?= $preuve_cle === $remise_type ? ' checked' : '' ?>><span><?= e($preuve_libelle) ?></span></label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="champ" data-preuve="code">
        <label for="remise-code">Code donné par le client</label>
        <input type="text" id="remise-code" name="code" class="livraisons-code-saisie" inputmode="numeric" maxlength="7" autocomplete="off" placeholder="6 chiffres" aria-describedby="remise-code-aide">
        <p class="aide" id="remise-code-aide">Le client a reçu ce code de la boutique. <?= Livraison::ESSAIS_CODE ?> essais par heure.</p>
    </div>

    <div class="champ" data-preuve="signature">
        <label for="remise-signataire">Nom de la personne qui reçoit</label>
        <input type="text" id="remise-signataire" name="signataire" maxlength="120" value="<?= e($saisie['signataire'] ?? '') ?>" autocomplete="off">
    </div>

    <div class="pile pile-serree" data-preuve="photo">
        <label class="depot">
            <input type="file" name="preuve" accept="image/*" capture="environment" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
            <span class="depot-icone"><?= icone('photo', 24) ?></span>
            <span class="depot-texte"><strong>Prendre la photo</strong><span data-depot-nom>Colis remis, reçu signé…</span></span>
            <img class="depot-apercu pousse" alt="Aperçu de la photo choisie" hidden>
        </label>
        <div class="champ">
            <label for="remise-observation">Observation <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="remise-observation" name="observation" maxlength="200" value="<?= e($saisie['observation'] ?? '') ?>">
        </div>
    </div>

    <div class="champ" data-preuve="autre">
        <label for="remise-explication">Explication</label>
        <textarea id="remise-explication" name="explication" maxlength="200" rows="2"><?= e($saisie['explication'] ?? '') ?></textarea>
    </div>

    <?php require __DIR__ . '/_position.php'; ?>

    <button class="bouton bouton-grand bouton-plein" data-en-ligne><?= icone('coche', 18) ?> Confirmer la remise</button>
</form>

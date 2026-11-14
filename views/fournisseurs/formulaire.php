<?php
/**
 * Création ou modification d'un fournisseur.
 * Variables : $fournisseur (?array : null à la création), $valeurs (nom, telephone, email, adresse, notes : saisie refusée
 *             ou valeurs en base), $cle_formulaire.
 */
$retour = $fournisseur ? url('fournisseur', ['id' => $fournisseur['id']]) : url('fournisseurs');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $fournisseur ? e($fournisseur['nom']) : 'Fournisseurs' ?></a>
        <h1><?= $fournisseur ? 'Modifier le fournisseur' : 'Nouveau fournisseur' ?></h1>
    </div>
</div>

<form method="post" action="<?= e($fournisseur ? url('fournisseur-modifier', ['id' => $fournisseur['id']]) : url('fournisseur-nouveau')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="<?= e($cle_formulaire) ?>">
    <div class="champs">
        <div class="champ champ-large">
            <label for="nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" value="<?= e($valeurs['nom']) ?>" maxlength="120" required autocomplete="off" placeholder="Nom du commerçant ou de la maison">
        </div>
        <div class="champ">
            <label for="telephone">Téléphone <span class="facultatif">(facultatif)</span></label>
            <input type="tel" id="telephone" name="telephone" value="<?= e($valeurs['telephone']) ?>" inputmode="tel" maxlength="24" autocomplete="off" aria-describedby="telephone-aide">
            <p class="aide" id="telephone-aide">Exemple : 097 65 26 633. Hors du Congo, avec l'indicatif : +256 772 123 456.</p>
        </div>
        <div class="champ">
            <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
            <input type="email" id="email" name="email" value="<?= e($valeurs['email']) ?>" maxlength="150" autocomplete="off">
        </div>
        <div class="champ champ-large">
            <label for="adresse">Adresse <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="adresse" name="adresse" value="<?= e($valeurs['adresse']) ?>" maxlength="255" placeholder="Marché, ville, pays">
        </div>
        <div class="champ champ-large">
            <label for="notes">Notes <span class="facultatif">(facultatif)</span></label>
            <textarea id="notes" name="notes" maxlength="500" placeholder="Délais, conditions de paiement, produits…"><?= e($valeurs['notes']) ?></textarea>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= $fournisseur ? 'Enregistrer les modifications' : 'Enregistrer le fournisseur' ?></button>
        <a href="<?= e($retour) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>

<?php
/**
 * Création ou modification d'un client.
 * Variables : $client (?array : null à la création), $valeurs (nom, telephone, email, adresse, commune, quartier, repere,
 *             notes : saisie refusée ou valeurs en base), $cle_formulaire.
 */
$retour = $client ? url('client', ['id' => $client['id']]) : url('clients');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $client ? e($client['nom']) : 'Clients' ?></a>
        <h1><?= $client ? 'Modifier le client' : 'Nouveau client' ?></h1>
    </div>
</div>

<form method="post" action="<?= e($client ? url('client-modifier', ['id' => $client['id']]) : url('client-nouveau')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="<?= e($cle_formulaire) ?>">
    <div class="champs">
        <div class="champ">
            <label for="nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" value="<?= e($valeurs['nom']) ?>" maxlength="120" required autocomplete="off">
        </div>
        <div class="champ">
            <label for="telephone">Téléphone <span class="facultatif">(facultatif)</span></label>
            <input type="tel" id="telephone" name="telephone" value="<?= e($valeurs['telephone']) ?>" inputmode="tel" maxlength="24" autocomplete="off" aria-describedby="telephone-aide">
            <p class="aide" id="telephone-aide">Exemple : 097 65 26 633.</p>
        </div>
        <div class="champ">
            <label for="commune">Commune <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="commune" name="commune" value="<?= e($valeurs['commune']) ?>" maxlength="80">
        </div>
        <div class="champ">
            <label for="quartier">Quartier <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="quartier" name="quartier" value="<?= e($valeurs['quartier']) ?>" maxlength="80">
        </div>
        <div class="champ champ-large">
            <label for="adresse">Adresse <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="adresse" name="adresse" value="<?= e($valeurs['adresse']) ?>" maxlength="255" placeholder="Avenue et numéro">
        </div>
        <div class="champ champ-large">
            <label for="repere">Repère pour le livreur <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="repere" name="repere" value="<?= e($valeurs['repere']) ?>" maxlength="255" placeholder="En face de la pharmacie, portail bleu…">
        </div>
        <div class="champ">
            <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
            <input type="email" id="email" name="email" value="<?= e($valeurs['email']) ?>" maxlength="150" autocomplete="off">
        </div>
        <div class="champ champ-large">
            <label for="notes">Notes <span class="facultatif">(facultatif)</span></label>
            <textarea id="notes" name="notes" maxlength="500"><?= e($valeurs['notes']) ?></textarea>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= $client ? 'Enregistrer les modifications' : 'Enregistrer le client' ?></button>
        <a href="<?= e($retour) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>

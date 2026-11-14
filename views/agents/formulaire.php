<?php
/**
 * Création ou modification d'un agent. Variables : $agent (ligne à modifier, ou null pour une création),
 * $comptes (comptes de connexion de la boutique : Utilisateur::tous()).
 */
$valeur = fn(string $champ, $defaut = '') => ancien($champ, $agent[$champ] ?? $defaut);
$convenue = ancienne_saisie() !== null ? ancien('remuneration_convenue')
          : ($agent && (float) $agent['remuneration_convenue'] > 0 ? e(number_format((float) $agent['remuneration_convenue'], 2, ',', '')) : '');
$telephone = ancienne_saisie() !== null ? ancien('telephone') : e(telephone_affiche($agent['telephone'] ?? ''));
$retour = $agent ? url('agent', ['id' => $agent['id']]) : url('agents');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $agent ? e($agent['nom']) : 'Agents' ?></a>
        <h1><?= $agent ? 'Modifier l\'agent' : 'Nouvel agent' ?></h1>
        <p class="page-sous-titre">Suivi simple des rémunérations : aucune cotisation ni impôt n'est calculé.</p>
    </div>
</div>

<form method="post" action="<?= e($agent ? url('agent-modifier', ['id' => $agent['id']]) : url('agent-nouveau')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <fieldset>
        <legend>Identité</legend>
        <div class="champs">
            <div class="champ">
                <label for="nom">Nom complet <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="nom" name="nom" maxlength="120" value="<?= $valeur('nom') ?>" required>
            </div>
            <div class="champ">
                <label for="telephone">Téléphone <span class="facultatif">(facultatif)</span></label>
                <input type="tel" id="telephone" name="telephone" inputmode="tel" value="<?= $telephone ?>" aria-describedby="telephone-aide">
                <p class="aide" id="telephone-aide">Exemple : 097 65 26 633.</p>
            </div>
            <div class="champ">
                <label for="fonction">Fonction <span class="facultatif">(facultatif)</span></label>
                <input type="text" id="fonction" name="fonction" maxlength="80" value="<?= $valeur('fonction') ?>" placeholder="Vendeuse, livreur, gardien…">
            </div>
            <div class="champ">
                <label for="compte">Compte de connexion lié <span class="facultatif">(facultatif)</span></label>
                <select id="compte" name="utilisateur_id" aria-describedby="compte-aide">
                    <option value="">Aucun</option>
                    <?php foreach ($comptes as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= $valeur('utilisateur_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom_complet']) ?><?= $c['actif'] ? '' : ' (désactivé)' ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="aide" id="compte-aide">Si cette personne se connecte à l'application. Les comptes se créent dans les paramètres.</p>
            </div>
        </div>
    </fieldset>
    <fieldset>
        <legend>Rémunération convenue</legend>
        <div class="champs">
            <div class="champ">
                <label for="convenue">Montant</label>
                <div class="champ-monnaie">
                    <input type="text" id="convenue" name="remuneration_convenue" inputmode="decimal" value="<?= $convenue ?>" aria-describedby="convenue-aide">
                    <select class="devise" name="devise" aria-label="Devise">
                        <?php foreach (array_keys(DEVISES) as $devise): ?>
                        <option<?= $valeur('devise', devise_principale()) === $devise ? ' selected' : '' ?>><?= e($devise) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="aide" id="convenue-aide">Proposé comme base à chaque nouvelle période ; il reste modifiable.</p>
            </div>
            <div class="champ">
                <label for="periodicite">Périodicité</label>
                <select id="periodicite" name="periodicite">
                    <?php foreach (Agent::PERIODICITES as $cle => $libelle): ?>
                    <option value="<?= e($cle) ?>"<?= $valeur('periodicite', 'mensuelle') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </fieldset>
    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= $agent ? 'Enregistrer' : 'Enregistrer l\'agent' ?></button>
        <a href="<?= e($retour) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>

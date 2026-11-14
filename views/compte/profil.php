<?php
/**
 * Mon compte (CompteControleur::profil) : coordonnées et mot de passe de la personne connectée, rôles en lecture.
 * Variable : $compte (ligne utilisateurs de la personne connectée ; boutique_id null pour l'administrateur de la plateforme).
 * Envois : POST url('profil')
 *   - coordonnées : nom, telephone, email, mot_de_passe_actuel ;
 *   - mot de passe : action=mot_de_passe, mot_de_passe_actuel, nouveau_mot_de_passe.
 * Mot de passe provisoire (utilisateur()['mdp_provisoire']) : note d'alerte en tête et formulaire du mot de passe en premier.
 * Toute modification redemande le mot de passe actuel (un téléphone laissé ouvert ne suffit pas à prendre le compte).
 */
$profil_roles = Utilisateur::roles($compte);
$profil_droits = Permission::de($profil_roles);
$profil_boutique = boutique();
// Mot de passe donné par un administrateur : la personne doit choisir le sien avant d'ouvrir une autre page.
$profil_provisoire = !empty(utilisateur()['mdp_provisoire']);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Mon compte</h1>
        <p class="page-sous-titre"><?= e($compte['nom_complet']) ?><?= $profil_boutique ? ' · ' . e($profil_boutique['nom']) : '' ?></p>
    </div>
</div>

<?php if ($profil_provisoire): ?>
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
    <p><strong>Votre mot de passe est provisoire.</strong> Il vous a été donné par un administrateur de la boutique : choisissez le vôtre ci-dessous,
       connu de vous seul. Les autres pages s'ouvriront ensuite.</p>
</div></div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <?php // Mot de passe provisoire : le formulaire qui le remplace passe en premier, c'est la seule chose à faire.
        ob_start(); ?>
        <form method="post" action="<?= e(url('profil')) ?>" class="carte">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="mot_de_passe">
            <div class="carte-tete"><h2>Changer mon mot de passe</h2></div>
            <div class="champs">
                <div class="champ">
                    <label for="mdp_actuel">Mot de passe actuel</label>
                    <div class="champ-secret">
                        <input type="password" id="mdp_actuel" name="mot_de_passe_actuel" required autocomplete="current-password">
                        <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                    </div>
                </div>
                <div class="champ">
                    <label for="mdp_nouveau">Nouveau mot de passe</label>
                    <div class="champ-secret">
                        <input type="password" id="mdp_nouveau" name="nouveau_mot_de_passe" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="mdp-nouveau-aide">
                        <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                    </div>
                    <p class="aide" id="mdp-nouveau-aide">8 caractères au moins ; pas une suite de chiffres ni votre numéro de téléphone.</p>
                </div>
            </div>
            <p class="discret">Après le changement, vos autres appareils sont déconnectés : celui-ci reste connecté.</p>
            <div class="form-actions">
                <button class="bouton bouton-secondaire" data-en-ligne>Changer le mot de passe</button>
            </div>
        </form>
        <?php $profil_formulaire_mdp = ob_get_clean();
        if ($profil_provisoire) {
            echo $profil_formulaire_mdp;
        } ?>
        <form method="post" action="<?= e(url('profil')) ?>" class="carte">
            <?= csrf_champ() ?>
            <div class="carte-tete"><h2>Mes coordonnées</h2></div>
            <div class="champs">
                <div class="champ champ-large">
                    <label for="nom">Nom complet</label>
                    <input type="text" id="nom" name="nom" value="<?= e($compte['nom_complet']) ?>" required minlength="3" maxlength="120" autocomplete="name">
                </div>
                <div class="champ">
                    <label for="telephone">Téléphone</label>
                    <input type="tel" id="telephone" name="telephone" value="<?= e(telephone_affiche($compte['telephone'])) ?>" required inputmode="tel" maxlength="20" autocomplete="tel" aria-describedby="telephone-aide">
                    <p class="aide" id="telephone-aide">C'est votre identifiant de connexion.</p>
                </div>
                <div class="champ">
                    <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
                    <input type="email" id="email" name="email" value="<?= e($compte['email']) ?>" maxlength="150" autocomplete="email">
                </div>
                <div class="champ champ-large">
                    <label for="mdp_coordonnees">Mot de passe actuel</label>
                    <div class="champ-secret champ-moyen">
                        <input type="password" id="mdp_coordonnees" name="mot_de_passe_actuel" required autocomplete="current-password" aria-describedby="mdp-coordonnees-aide">
                        <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                    </div>
                    <p class="aide" id="mdp-coordonnees-aide">Demandé pour confirmer que c'est bien vous.</p>
                </div>
            </div>
            <div class="form-actions">
                <button class="bouton" data-en-ligne>Enregistrer</button>
            </div>
        </form>
        <?php if (!$profil_provisoire) {
            echo $profil_formulaire_mdp;
        } ?>
    </div>

    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h2>Mes rôles</h2></div>
            <?php if (!empty($compte['plateforme']) && !$profil_roles): ?>
            <p><?= etiquette('Administrateur de la plateforme', 'accent') ?></p>
            <p class="discret">Vous gérez la liste des boutiques de cette installation (suspension, réactivation). Vous n'avez accès aux données d'aucune boutique.</p>
            <?php elseif (!$profil_roles): ?>
            <p class="discret">Aucun rôle ne vous est attribué : demandez-en un au propriétaire de la boutique.</p>
            <?php else: ?>
            <p>
                <?php foreach ($profil_roles as $role): ?>
                <?= etiquette(Permission::ROLES[$role] ?? $role, $role === 'admin' ? 'accent' : 'contour') ?>
                <?php endforeach; ?>
            </p>
            <p class="discret">Vos rôles sont attribués par le propriétaire de la boutique<?= peut('utilisateurs.gerer') ? ' (Paramètres › Utilisateurs)' : '' ?>.</p>
            <details class="depliant">
                <summary>Ce que je peux faire (<?= count($profil_droits) ?>)</summary>
                <div class="depliant-corps">
                    <ul class="liste-lignes">
                        <?php foreach ($profil_droits as $droit): ?>
                        <li><span class="ligne-texte"><span><?= e(Permission::LISTE[$droit] ?? $droit) ?></span></span></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </details>
            <?php endif; ?>
        </div>

        <div class="carte carte-plate">
            <dl class="fiche">
                <div><dt>Compte créé le</dt><dd><?= e(date_courte($compte['cree_le'])) ?></dd></div>
                <div><dt>Dernière connexion</dt><dd><?= $compte['derniere_connexion'] ? e(date_heure($compte['derniere_connexion'])) : '—' ?></dd></div>
            </dl>
            <p class="aide"><a href="<?= e(url('confidentialite')) ?>">Quelles données Dukani enregistre</a></p>
        </div>
    </div>
</div>

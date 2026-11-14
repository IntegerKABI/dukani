<?php
/**
 * Fiche d'un compte de la boutique : création ($compte null) ou modification.
 * Variables : $section ('utilisateurs'), $compte (ligne utilisateurs ou null), $saisie (saisie revenue en erreur ou []),
 *             $est_moi (le compte affiché est celui de la personne connectée : lecture seule),
 *             $dernier_admin (dernier administrateur actif : ni rétrogradé ni désactivé).
 * Envoi : POST url('utilisateur') — action enregistrer (nom, telephone, email, roles[], mot_de_passe à la création) |
 *         desactiver | reactiver | mot_de_passe (mot_de_passe) ; champ id pour un compte existant.
 */
$nouveau = $compte === null;
$reprise = ($saisie['action'] ?? '') === 'enregistrer';
$champ = fn(string $nom, $defaut = '') => e($reprise && isset($saisie[$nom]) && !is_array($saisie[$nom]) ? $saisie[$nom] : $defaut);
$roles_coches = $reprise ? Permission::rolesValides($saisie['roles'] ?? []) : ($compte ? Utilisateur::roles($compte) : []);
$fige = $est_moi ? ' disabled' : '';
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('utilisateurs')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Utilisateurs</a>
        <h1><?= $nouveau ? 'Nouveau compte' : e($compte['nom_complet']) ?> <?= !$nouveau && !$compte['actif'] ? etiquette('Désactivé', 'neutre') : '' ?></h1>
        <?php if (!$nouveau): ?>
        <p class="page-sous-titre">Compte créé le <?= e(date_courte($compte['cree_le'])) ?> · <?= $compte['derniere_connexion'] ? 'dernière connexion ' . e(il_y_a($compte['derniere_connexion'])) : 'jamais connecté' ?></p>
        <?php endif; ?>
    </div>
</div>

<?php if ($est_moi): ?>
<div class="note note-info"><?= icone('info') ?><div class="note-corps">
    <p><strong>C'est votre compte.</strong> Vos coordonnées et votre mot de passe se changent dans <a href="<?= e(url('profil')) ?>">Mon compte</a>.
       Vos rôles ne peuvent être modifiés que par un autre administrateur, et vous ne pouvez pas vous désactiver vous-même.</p>
</div></div>
<?php elseif ($dernier_admin): ?>
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
    <p><strong>Dernier administrateur actif.</strong> Ce compte doit garder le rôle Administrateur et rester actif : donnez d'abord ce rôle à une autre personne.</p>
</div></div>
<?php endif; ?>

<div class="colonnes">
    <form method="post" action="<?= e($nouveau ? url('utilisateur') : url('utilisateur', ['id' => $compte['id']])) ?>" class="carte">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="enregistrer">
        <?php if (!$nouveau): ?><input type="hidden" name="id" value="<?= (int) $compte['id'] ?>"><?php endif; ?>
        <fieldset>
            <legend>La personne</legend>
            <div class="champs">
                <div class="champ champ-large">
                    <label for="nom">Nom complet <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="nom" name="nom" value="<?= $champ('nom', $compte['nom_complet'] ?? '') ?>" maxlength="120" required autocomplete="off"<?= $fige ?>>
                </div>
                <div class="champ">
                    <label for="telephone">Téléphone <span class="requis" aria-hidden="true">*</span></label>
                    <input type="tel" id="telephone" name="telephone" value="<?= $champ('telephone', telephone_affiche($compte['telephone'] ?? '')) ?>" inputmode="tel" maxlength="20" required autocomplete="off" aria-describedby="telephone-aide"<?= $fige ?>>
                    <p class="aide" id="telephone-aide">C'est son identifiant de connexion. Exemple : 097 65 26 633.</p>
                </div>
                <div class="champ">
                    <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
                    <input type="email" id="email" name="email" value="<?= $champ('email', $compte['email'] ?? '') ?>" maxlength="150" autocomplete="off"<?= $fige ?>>
                </div>
                <?php if ($nouveau): ?>
                <div class="champ champ-large">
                    <label for="mot_de_passe">Mot de passe provisoire <span class="requis" aria-hidden="true">*</span></label>
                    <div class="rangee">
                        <div class="champ-secret parametres-secret">
                            <input type="password" id="mot_de_passe" name="mot_de_passe" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="mdp-aide">
                            <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                        </div>
                        <button type="button" class="bouton bouton-contour" data-parametres-generer="#mot_de_passe">Proposer</button>
                    </div>
                    <p class="aide" id="mdp-aide">8 caractères au moins, pas une suite de chiffres ni son numéro. Vous le communiquez à la personne. La personne devra choisir son propre mot de passe à sa première connexion.</p>
                </div>
                <?php endif; ?>
            </div>
        </fieldset>

        <fieldset class="espace-haut">
            <legend>Ses rôles</legend>
            <p class="discret">Cochez un ou plusieurs rôles : la personne a alors tout ce que chacun autorise.</p>
            <div class="parametres-roles">
                <?php foreach (Permission::ROLES as $role => $libelle):
                    $droits = $role === 'admin' ? array_keys(Permission::LISTE) : (Permission::MATRICE[$role] ?? []);
                    // Le rôle Administrateur du dernier administrateur est verrouillé (le serveur le refuserait de toute façon).
                    $verrou = $est_moi || ($dernier_admin && $role === 'admin'); ?>
                <div class="parametres-role">
                    <label class="case">
                        <input type="checkbox" name="roles[]" value="<?= e($role) ?>"<?= in_array($role, $roles_coches, true) ? ' checked' : '' ?><?= $verrou ? ' disabled' : '' ?>>
                        <span><strong><?= e($libelle) ?></strong><?php if ($role === 'admin'): ?> <span class="discret">— accès complet : comptes, prix, rapports, réglages, journal</span><?php endif; ?></span>
                    </label>
                    <?php if ($verrou && !$est_moi && in_array($role, $roles_coches, true)): ?><input type="hidden" name="roles[]" value="<?= e($role) ?>"><?php endif; ?>
                    <details class="parametres-droits">
                        <summary>Ce que ce rôle autorise (<?= count($droits) ?>)</summary>
                        <ul>
                            <?php foreach ($droits as $droit): ?>
                            <li><?= e(Permission::LISTE[$droit] ?? $droit) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                </div>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <?php if (!$est_moi): ?>
        <div class="form-actions">
            <button class="bouton" data-en-ligne><?= $nouveau ? 'Créer le compte' : 'Enregistrer' ?></button>
            <a href="<?= e(url('utilisateurs')) ?>" class="bouton bouton-contour">Annuler</a>
        </div>
        <?php endif; ?>
    </form>

    <?php if (!$nouveau && !$est_moi): ?>
    <div class="pile">
        <form method="post" action="<?= e(url('utilisateur', ['id' => $compte['id']])) ?>" class="carte"
              data-confirmer="Donner un nouveau mot de passe à <?= e($compte['nom_complet']) ?> ? La personne sera déconnectée de tous ses appareils." data-confirmer-libelle="Réinitialiser">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="mot_de_passe">
            <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
            <div class="carte-tete"><h2>Mot de passe</h2></div>
            <div class="champ">
                <label for="nouveau_mdp">Nouveau mot de passe provisoire</label>
                <div class="champ-secret">
                    <input type="password" id="nouveau_mdp" name="mot_de_passe" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="nouveau-mdp-aide">
                    <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                </div>
                <p class="aide" id="nouveau-mdp-aide">À utiliser si la personne a oublié le sien. Elle sera déconnectée partout et devra se reconnecter avec celui-ci. La personne devra choisir son propre mot de passe à sa première connexion.</p>
            </div>
            <div class="boutons">
                <button type="button" class="bouton bouton-contour bouton-petit" data-parametres-generer="#nouveau_mdp">Proposer</button>
                <button class="bouton bouton-secondaire bouton-petit" data-en-ligne>Réinitialiser le mot de passe</button>
            </div>
        </form>

        <div class="carte">
            <div class="carte-tete"><h2>Accès</h2></div>
            <?php if ($compte['actif']): ?>
            <p class="discret">Un compte ne se supprime pas : son nom reste sur les ventes, paiements et mouvements qu'il a enregistrés. Désactivez-le quand la personne quitte la boutique.</p>
            <?php if ($dernier_admin): ?>
            <button type="button" class="bouton bouton-danger bouton-contour bouton-petit" disabled>Désactiver ce compte</button>
            <?php else: ?>
            <form method="post" action="<?= e(url('utilisateur', ['id' => $compte['id']])) ?>"
                  data-confirmer="Désactiver le compte de <?= e($compte['nom_complet']) ?> ? Cette personne ne pourra plus se connecter." data-confirmer-libelle="Désactiver">
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="desactiver">
                <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
                <button class="bouton bouton-danger bouton-contour bouton-petit" data-en-ligne>Désactiver ce compte</button>
            </form>
            <?php endif; ?>
            <?php else: ?>
            <p class="discret">Ce compte est désactivé : la personne ne peut plus se connecter.</p>
            <form method="post" action="<?= e(url('utilisateur', ['id' => $compte['id']])) ?>">
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="reactiver">
                <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
                <button class="bouton bouton-secondaire bouton-petit" data-en-ligne>Réactiver ce compte</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php elseif ($nouveau): ?>
    <div class="carte carte-plate">
        <div class="carte-tete"><h2>À savoir</h2></div>
        <ul class="parametres-conseils">
            <li>Un numéro de téléphone = un seul compte sur toute la plateforme.</li>
            <li>Donnez à chacun le rôle le plus juste : un vendeur ne voit ni les coûts ni les rapports, un livreur ne voit que ses livraisons.</li>
            <li>Le rôle Administrateur ouvre tout, y compris cette page : réservez-le au propriétaire.</li>
            <li>Créations et changements de rôles sont inscrits au journal.</li>
        </ul>
    </div>
    <?php else: ?>
    <div class="carte carte-plate">
        <div class="carte-tete"><h2>Mon compte</h2></div>
        <p class="discret">Nom, numéro, e-mail et mot de passe : chaque changement y redemande votre mot de passe actuel.</p>
        <a href="<?= e(url('profil')) ?>" class="bouton bouton-secondaire bouton-petit"><?= icone('utilisateur', 16) ?> Ouvrir Mon compte</a>
    </div>
    <?php endif; ?>
</div>

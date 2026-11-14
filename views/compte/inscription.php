<?php
/**
 * « Créer ma boutique » (gabarit « public ») : crée la boutique et le compte de son propriétaire.
 * Aucune variable attendue : la saisie précédente revient par ancien().
 * Envoi : POST url('inscription') — champs boutique, ville, devise (USD | CDF), nom, telephone, email (facultatif),
 * mot_de_passe, csrf.
 */
$inscription_devise = ancien('devise', 'USD') === 'CDF' ? 'CDF' : 'USD';
?>
<div class="auth">
    <div class="conteneur">
        <div class="auth-grille auth-grille-large">
        <?php // Panneau photo : affiché à partir de 960 px seulement, et sa photo (loading="lazy") n'est pas téléchargée avant. ?>
        <aside class="auth-visuel">
            <?php partiel('_photo', ['photo' => 'vetements-portant', 'photo_classe' => 'auth-image', 'photo_sizes' => '(min-width: 960px) 340px, 1px', 'photo_credit' => 'p']); ?>
            <div class="auth-visuel-texte">
                <p class="auth-visuel-titre"><strong>Trois étapes,</strong> sans formation.</p>
                <ul class="points-forts">
                    <li><?= icone('coche', 18) ?> Créez votre boutique</li>
                    <li><?= icone('coche', 18) ?> Ajoutez vos articles</li>
                    <li><?= icone('coche', 18) ?> Vendez et suivez</li>
                </ul>
            </div>
        </aside>
        <div class="auth-carte">
            <div class="auth-tete">
                <h1>Créer ma boutique</h1>
                <p>Quelques informations, et votre boutique est prête. Vous pourrez tout modifier ensuite dans les paramètres.</p>
            </div>
            <form method="post" action="<?= e(url('inscription')) ?>" class="pile">
                <?= csrf_champ() ?>
                <fieldset>
                    <legend>La boutique</legend>
                    <div class="champs">
                        <div class="champ champ-large">
                            <label for="boutique">Nom de la boutique</label>
                            <input type="text" id="boutique" name="boutique" value="<?= ancien('boutique') ?>" required minlength="2" maxlength="120" autocomplete="organization" placeholder="Boutique Élégance">
                        </div>
                        <div class="champ">
                            <label for="ville">Ville</label>
                            <input type="text" id="ville" name="ville" value="<?= ancien('ville') ?>" maxlength="80" autocomplete="address-level2" placeholder="Bukavu">
                        </div>
                        <div class="champ">
                            <label for="devise">Devise principale</label>
                            <select id="devise" name="devise" aria-describedby="devise-aide">
                                <option value="USD"<?= $inscription_devise === 'USD' ? ' selected' : '' ?>>Dollar américain (USD)</option>
                                <option value="CDF"<?= $inscription_devise === 'CDF' ? ' selected' : '' ?>>Franc congolais (CDF)</option>
                            </select>
                            <p class="aide" id="devise-aide">Celle de vos prix et de vos rapports. L'autre devise reste acceptée en caisse.</p>
                        </div>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>Vous, le propriétaire</legend>
                    <div class="champs">
                        <div class="champ champ-large">
                            <label for="nom">Nom complet</label>
                            <input type="text" id="nom" name="nom" value="<?= ancien('nom') ?>" required minlength="3" maxlength="120" autocomplete="name">
                        </div>
                        <div class="champ">
                            <label for="telephone">Téléphone</label>
                            <input type="tel" id="telephone" name="telephone" value="<?= ancien('telephone') ?>" required maxlength="20" autocomplete="tel" inputmode="tel" placeholder="097 00 00 000" aria-describedby="telephone-aide">
                            <p class="aide" id="telephone-aide">Il vous servira d'identifiant pour vous connecter.</p>
                        </div>
                        <div class="champ">
                            <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
                            <input type="email" id="email" name="email" value="<?= ancien('email') ?>" maxlength="190" autocomplete="email" autocapitalize="none" spellcheck="false">
                        </div>
                        <div class="champ champ-large">
                            <label for="mot_de_passe">Mot de passe</label>
                            <div class="champ-secret">
                                <input type="password" id="mot_de_passe" name="mot_de_passe" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="mot_de_passe-aide">
                                <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                            </div>
                            <p class="aide" id="mot_de_passe-aide">Au moins 8 caractères. Évitez votre numéro de téléphone.</p>
                        </div>
                    </div>
                </fieldset>
                <button class="bouton bouton-grand bouton-plein">Créer ma boutique</button>
            </form>
            <p class="auth-pied">Vous avez déjà un compte ? <a href="<?= e(url('connexion')) ?>">Se connecter</a></p>
        </div>
        </div>
    </div>
</div>

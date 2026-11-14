<?php
/**
 * Connexion (gabarit « public »). Aucune variable attendue : l'identifiant ressaisi vient de ancien('identifiant').
 * Envoi : POST url('connexion') — champs identifiant (téléphone ou e-mail), mot_de_passe, csrf.
 */
?>
<div class="auth">
    <div class="conteneur">
        <div class="auth-grille">
        <?php // Panneau photo : affiché à partir de 960 px seulement, et sa photo (loading="lazy") n'est pas téléchargée avant. ?>
        <aside class="auth-visuel">
            <?php partiel('_photo', ['photo' => 'tissus-batik', 'photo_classe' => 'auth-image', 'photo_sizes' => '(min-width: 960px) 480px, 1px', 'photo_credit' => 'p']); ?>
            <div class="auth-visuel-texte">
                <p class="auth-visuel-titre"><strong>Votre boutique,</strong> bien tenue.</p>
                <ul class="points-forts">
                    <li><?= icone('coche', 18) ?> Stock par taille et par couleur</li>
                    <li><?= icone('coche', 18) ?> Ventes, acomptes et livraisons</li>
                    <li><?= icone('coche', 18) ?> Caisse en dollars et en francs</li>
                </ul>
            </div>
        </aside>
        <div class="auth-carte">
            <div class="auth-tete">
                <h1>Connexion</h1>
                <p>Ouvrez votre boutique avec votre numéro de téléphone ou votre adresse e-mail.</p>
            </div>
            <form method="post" action="<?= e(url('connexion')) ?>" class="pile">
                <?= csrf_champ() ?>
                <div class="champ">
                    <label for="identifiant">Téléphone ou e-mail</label>
                    <input type="text" id="identifiant" name="identifiant" value="<?= ancien('identifiant') ?>" required maxlength="190"
                           autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="097 00 00 000"<?= ancien('identifiant') === '' ? ' autofocus' : '' ?>>
                </div>
                <div class="champ">
                    <label for="mot_de_passe">Mot de passe</label>
                    <div class="champ-secret">
                        <input type="password" id="mot_de_passe" name="mot_de_passe" required autocomplete="current-password"<?= ancien('identifiant') !== '' ? ' autofocus' : '' ?>>
                        <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                    </div>
                </div>
                <button class="bouton bouton-plein">Se connecter</button>
            </form>
            <?php if (config('inscriptions_ouvertes')): ?>
            <p class="auth-pied">Pas encore de boutique ? <a href="<?= e(url('inscription')) ?>">Créer ma boutique</a></p>
            <?php else: ?>
            <p class="auth-pied">Pas de compte ? Demandez-le au propriétaire de la boutique.</p>
            <?php endif; ?>
        </div>
        </div>
    </div>
</div>

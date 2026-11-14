<?php
/**
 * Pied commun à toutes les pages, inclus par vue() après la vue : referme le gabarit ouvert par entete.php.
 * Application : navigation basse du téléphone (quatre premières entrées du menu et « Plus », qui ouvre le tiroir).
 * Pages publiques : pied de page du site.
 */
(static function (array $v): void {
    $u = utilisateur();
    $est_app = ($v['gabarit'] ?? 'public') === 'app' && $u !== null;
    $nom_app = (string) config('app_nom');
    if ($est_app):
        $menu = menu_application();
        $raccourcis = array_slice($menu, 0, 4);
        // Libellés raccourcis : cinq cases de 72 px sur un téléphone de 360 px.
        $courts = ['tableau' => 'Tableau', 'appros' => 'Achats', 'mes-livraisons' => 'Livraisons', 'fournisseurs' => 'Fourniss.', 'parametres' => 'Réglages'];
        // « Plus » est marqué quand la page ouverte appartient à une rubrique qui n'a pas son raccourci.
        $ailleurs = true;
        foreach ($raccourcis as $entree) {
            if (actif(...$entree['actives']) !== '') {
                $ailleurs = false;
            }
        }
        ?>
    </main>
</div>
<nav class="nav-bas" aria-label="Raccourcis">
    <?php foreach ($raccourcis as $entree): $courante = actif(...$entree['actives']) !== ''; ?>
    <a href="<?= e(url($entree['page'])) ?>"<?= $courante ? ' class="actif" aria-current="page"' : '' ?>>
        <?= icone($entree['icone'], 22) ?>
        <span><?= e($courts[$entree['page']] ?? $entree['libelle']) ?></span>
        <?php if (!empty($entree['compteur'])): ?><span class="compteur"><?= (int) $entree['compteur'] ?></span><?php endif; ?>
    </a>
    <?php endforeach; ?>
    <a href="#lateral" role="button" data-tiroir aria-controls="lateral" aria-expanded="false"<?= $ailleurs ? ' class="actif"' : '' ?>>
        <?= icone('menu', 22) ?>
        <span>Plus</span>
    </a>
</nav>
    <?php else: ?>
</main>
<footer class="site-pied">
    <hr class="filet-couleurs">
    <div class="site-pied-haut">
        <div class="conteneur site-pied-colonnes">
            <div class="site-pied-marque">
                <img src="<?= asset('img/logo-blanc.svg') ?>" alt="<?= e($nom_app) ?>" width="122" height="28">
                <p><?= e(config('slogan')) ?> Logiciel libre de gestion de boutique.</p>
            </div>
            <nav aria-labelledby="pied-logiciel">
                <h2 id="pied-logiciel">Le logiciel</h2>
                <ul>
                    <li><a href="<?= e(url() . '#fonctions') ?>">Fonctions</a></li>
                    <li><a href="<?= e(url() . '#debuter') ?>">Pour commencer</a></li>
                    <li><a href="<?= e(url() . '#libre') ?>">Logiciel libre</a></li>
                    <?php if (config('depot_source')): ?><li><a href="<?= e(config('depot_source')) ?>" rel="noopener">Code source</a></li><?php endif; ?>
                </ul>
            </nav>
            <nav aria-labelledby="pied-boutique">
                <h2 id="pied-boutique">Votre boutique</h2>
                <ul>
                    <?php if ($u): ?>
                    <li><a href="<?= e(page_d_accueil()) ?>">Ouvrir ma boutique</a></li>
                    <?php else: ?>
                    <li><a href="<?= e(url('connexion')) ?>">Connexion</a></li>
                    <?php if (config('inscriptions_ouvertes')): ?><li><a href="<?= e(url('inscription')) ?>">Créer ma boutique</a></li><?php endif; ?>
                    <?php endif; ?>
                </ul>
            </nav>
            <nav aria-labelledby="pied-informations">
                <h2 id="pied-informations">Informations</h2>
                <ul>
                    <li><a href="<?= e(url('confidentialite')) ?>">Confidentialité</a></li>
                    <?php if (config('contact_whatsapp')): ?><li><a href="https://wa.me/<?= e(preg_replace('/\D+/', '', (string) config('contact_whatsapp'))) ?>" rel="noopener">WhatsApp</a></li><?php endif; ?>
                    <?php if (config('contact_email')): ?><li><a href="mailto:<?= e(config('contact_email')) ?>"><?= e(config('contact_email')) ?></a></li><?php endif; ?>
                </ul>
            </nav>
        </div>
    </div>
    <div class="site-pied-bas">
        <div class="conteneur">
            <p><?= e($nom_app) ?> est un logiciel libre. Les photos du site sont sous licence libre : leur auteur et leur licence figurent sur chacune.</p>
        </div>
    </div>
</footer>
    <?php endif; ?>
</body>
</html>
<?php
})(get_defined_vars());

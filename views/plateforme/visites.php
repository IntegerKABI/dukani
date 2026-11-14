<?php
/**
 * Statistiques des visites de la plateforme (SocleControleur::visites), pour l'administrateur de la plateforme seulement.
 * Mesure sans cookie ni donnée personnelle (models/Visite.php) : les visiteurs sont reconnus pour la journée, si bien que sur
 * une période ils sont la somme des visiteurs distincts de chaque jour.
 * Variables : $periode (periode_saisie()), $totaux et $precedent (Visite::totaux, période choisie et période précédente de même
 * durée), $courbe (Visite::courbe), $pages, $provenances, $appareils (Visite::appareils), $boutiques (Visite::boutiques).
 * Le graphique est un SVG produit ici, dimensionné par ses attributs et coloré par les classes de plateforme.css.
 */
$params_periode = $periode['cle'] === 'libre' ? ['du' => $periode['du'], 'au' => $periode['au']] : ['periode' => $periode['cle']];
$jours = max(1, $totaux['jours']);

/** « ▲ 12 % » ou « ▼ 8 % » par rapport à la période précédente ; rien quand elle n'a aucune visite à comparer. */
$variation = function (int $maintenant, int $avant): string {
    if ($avant <= 0) {
        return '';
    }
    $ecart = (int) round(($maintenant - $avant) / $avant * 100);
    $sens = $ecart > 0 ? 'hausse' : ($ecart < 0 ? 'baisse' : '');
    $signe = $ecart > 0 ? '▲ ' : ($ecart < 0 ? '▼ ' : '= ');
    return '<span class="tuile-variation ' . $sens . '">' . $signe . e(nombre(abs($ecart))) . ' % <span class="discret">vs période précédente</span></span>';
};
$part = fn(int $n, int $total): int => $total > 0 ? (int) round($n / $total * 100) : 0;

// Graphique : une barre par jour (ou par mois), comptes connectés en bas, visiteurs du site public au-dessus.
$g_points = $courbe['points'];
$g_n = count($g_points);
$g_max = 0;
$g_meilleur = null;
foreach ($g_points as $p) {
    if ($p['visiteurs'] + $p['comptes'] > $g_max) {
        $g_max = $p['visiteurs'] + $p['comptes'];
        $g_meilleur = $p;
    }
}
$g_pas = 20;
$g_haut = 100;
$g_mois = $courbe['pas'] === 'mois';
$g_tous_les = max(1, (int) ceil($g_n / ($g_mois ? 8 : 16)));   // une étiquette sur n, pour rester lisible à 360 px
$mois_courts = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$libelle_point = fn(array $p): string => $g_mois ? $mois_courts[(int) substr($p['debut'], 5, 2) - 1] . ' ' . substr($p['debut'], 0, 4) : date_courte($p['debut']);
$total_appareils = array_sum($appareils);
$total_pages = array_sum(array_map('intval', array_column($pages, 'vues')));
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Visites</h1>
        <p class="page-sous-titre"><?= e($periode['libelle']) ?> · fréquentation du site public et de l'application, toutes boutiques confondues</p>
    </div>
    <?php if ($totaux['lignes'] > 0): ?>
    <div class="page-actions">
        <a href="<?= e(url('plateforme-visites', $params_periode + ['export' => 'csv'])) ?>" class="bouton bouton-contour"><?= icone('export', 18) ?> Exporter</a>
    </div>
    <?php endif; ?>
</div>

<div class="outils plateforme-periode non-imprime">
    <nav class="filtres" aria-label="Période">
        <?php foreach (PERIODES as $periode_cle => $periode_libelle): ?>
        <a href="<?= e(url('plateforme-visites', ['periode' => $periode_cle])) ?>"<?= $periode['cle'] === $periode_cle ? ' class="actif" aria-current="true"' : '' ?>><?= e($periode_libelle) ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="<?= e(url('plateforme-visites')) ?>" class="plateforme-dates<?= $periode['cle'] === 'libre' ? ' plateforme-dates-actives' : '' ?>">
        <div class="champ">
            <label for="visites-du">Du</label>
            <input type="date" id="visites-du" name="du" value="<?= e($periode['du']) ?>" required>
        </div>
        <div class="champ">
            <label for="visites-au">Au</label>
            <input type="date" id="visites-au" name="au" value="<?= e($periode['au']) ?>" required>
        </div>
        <button class="bouton bouton-contour"><?= icone('calendrier', 18) ?> Afficher</button>
    </form>
</div>

<?php if ($totaux['lignes'] === 0): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune visite sur cette période',
                            'vide_texte' => 'Les visites sont comptées depuis la mise en service de cette page. Choisissez une autre période ou revenez plus tard.',
                            'vide_icone' => 'rapports']); ?>
<?php else: ?>

<div class="tuiles">
    <div class="tuile tuile-accent">
        <span class="tuile-libelle"><?= icone('oeil', 16) ?> Visiteurs du site public</span>
        <span class="tuile-valeur chiffre"><?= nombre($totaux['visiteurs']) ?></span>
        <span class="tuile-detail"><?= nombre($totaux['visiteurs'] / $jours, $totaux['visiteurs'] / $jours < 10 ? 1 : 0) ?> par jour · <?= nombre($totaux['pages_publiques']) ?> pages vues</span>
        <?= $variation($totaux['visiteurs'], $precedent['visiteurs']) ?>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('utilisateur', 16) ?> Comptes actifs</span>
        <span class="tuile-valeur chiffre"><?= nombre($totaux['comptes']) ?></span>
        <span class="tuile-detail"><?= nombre($totaux['comptes'] / $jours, $totaux['comptes'] / $jours < 10 ? 1 : 0) ?> connectés par jour en moyenne</span>
        <?= $variation($totaux['comptes'], $precedent['comptes']) ?>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('articles', 16) ?> Pages vues</span>
        <span class="tuile-valeur chiffre"><?= nombre($totaux['pages_vues']) ?></span>
        <span class="tuile-detail"><?= nombre($totaux['pages_vues'] - $totaux['pages_publiques']) ?> dans l'application</span>
        <?= $variation($totaux['pages_vues'], $precedent['pages_vues']) ?>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('boutique', 16) ?> Boutiques actives</span>
        <span class="tuile-valeur chiffre"><?= nombre($totaux['boutiques_actives']) ?></span>
        <span class="tuile-detail">au moins un compte connecté</span>
        <?= $variation($totaux['boutiques_actives'], $precedent['boutiques_actives']) ?>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('plus', 16) ?> Boutiques créées</span>
        <span class="tuile-valeur chiffre"><?= nombre($totaux['boutiques_creees']) ?></span>
        <span class="tuile-detail"><?= $totaux['visiteurs'] > 0 ? 'soit ' . e(nombre($totaux['boutiques_creees'] / $totaux['visiteurs'] * 100, 1)) . ' % des visiteurs du site public' : 'démonstration exclue' ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('telephone', 16) ?> Sur téléphone</span>
        <span class="tuile-valeur chiffre"><?= nombre($part($totaux['mobiles'], $totaux['lignes'])) ?> %</span>
        <span class="tuile-detail">des visiteurs et des comptes</span>
    </div>
</div>

<section class="carte espace-haut" aria-labelledby="visites-courbe-titre">
    <div class="carte-tete">
        <h2 id="visites-courbe-titre"><?= $g_mois ? 'Visiteurs par mois' : 'Visiteurs par jour' ?></h2>
        <span class="discret petit chiffre"><?= nombre($totaux['visiteurs'] + $totaux['comptes']) ?></span>
    </div>
    <figure class="plateforme-graphique">
        <svg class="plateforme-barres" width="100%" height="160" viewBox="0 0 <?= $g_n * $g_pas ?> <?= $g_haut ?>" preserveAspectRatio="none" role="img"
             aria-label="Visiteurs du site public et comptes actifs <?= $g_mois ? 'chaque mois' : 'chaque jour' ?>, <?= e(mb_strtolower($periode['libelle'])) ?>. Maximum : <?= e(nombre($g_max)) ?>.">
            <line class="plateforme-repere" x1="0" y1="<?= $g_haut * 0.54 ?>" x2="<?= $g_n * $g_pas ?>" y2="<?= $g_haut * 0.54 ?>"/>
            <line class="plateforme-repere" x1="0" y1="<?= $g_haut * 0.08 ?>" x2="<?= $g_n * $g_pas ?>" y2="<?= $g_haut * 0.08 ?>"/>
            <?php foreach ($g_points as $i => $p):
                $h_comptes = $g_max > 0 ? round($p['comptes'] / $g_max * $g_haut * 0.92, 2) : 0;
                $h_public = $g_max > 0 ? round($p['visiteurs'] / $g_max * $g_haut * 0.92, 2) : 0; ?>
            <g>
                <title><?= e($libelle_point($p)) ?> : <?= e(pluriel($p['visiteurs'], 'visiteur', 'visiteurs')) ?> du site public, <?= e(pluriel($p['comptes'], 'compte actif', 'comptes actifs')) ?>, <?= e(pluriel($p['pages_vues'], 'page vue', 'pages vues')) ?></title>
                <rect class="plateforme-colonne" x="<?= $i * $g_pas ?>" y="0" width="<?= $g_pas ?>" height="<?= $g_haut ?>"/>
                <?php if ($h_comptes > 0): ?><rect class="plateforme-barre-comptes" x="<?= $i * $g_pas + 3 ?>" y="<?= $g_haut - $h_comptes ?>" width="<?= $g_pas - 6 ?>" height="<?= $h_comptes ?>"/><?php endif; ?>
                <?php if ($h_public > 0): ?><rect class="plateforme-barre-public" x="<?= $i * $g_pas + 3 ?>" y="<?= $g_haut - $h_comptes - $h_public ?>" width="<?= $g_pas - 6 ?>" height="<?= $h_public ?>"/><?php endif; ?>
            </g>
            <?php endforeach; ?>
            <line class="plateforme-axe" x1="0" y1="<?= $g_haut ?>" x2="<?= $g_n * $g_pas ?>" y2="<?= $g_haut ?>"/>
        </svg>
        <ol class="plateforme-jours" aria-hidden="true">
            <?php foreach ($g_points as $i => $p): ?><li><?= $i % $g_tous_les === 0 ? e($g_mois ? $mois_courts[(int) substr($p['debut'], 5, 2) - 1] : (string) (int) substr($p['debut'], 8, 2)) : '' ?></li><?php endforeach; ?>
        </ol>
        <ul class="plateforme-legende">
            <li class="plateforme-legende-public">Visiteurs du site public</li>
            <li class="plateforme-legende-comptes">Comptes actifs</li>
        </ul>
        <figcaption class="discret petit">
            Du <?= e(date_courte($periode['du'])) ?> au <?= e(date_courte($periode['au'])) ?>.
            <?php if ($g_meilleur): ?><?= $g_mois ? 'Meilleur mois' : 'Meilleure journée' ?> : <strong class="chiffre"><?= e(pluriel($g_max, 'visiteur', 'visiteurs')) ?></strong> <?= $g_mois ? 'en' : 'le' ?> <?= e($libelle_point($g_meilleur)) ?>.<?php endif; ?>
            Un visiteur revenu un autre jour compte une fois de plus.
        </figcaption>
    </figure>
    <details class="depliant plateforme-chiffres">
        <summary>Voir les chiffres <?= $g_mois ? 'mois par mois' : 'jour par jour' ?></summary>
        <div class="depliant-corps">
            <div class="tableau-cadre defile">
                <table class="tableau tableau-defile tableau-compact">
                    <thead><tr><th><?= $g_mois ? 'Mois' : 'Jour' ?></th><th class="num">Visiteurs du site public</th><th class="num">Comptes actifs</th><th class="num">Pages vues</th></tr></thead>
                    <tbody>
                        <?php foreach ($g_points as $p): ?>
                        <tr><td><?= e($libelle_point($p)) ?></td><td class="num"><?= nombre($p['visiteurs']) ?></td><td class="num"><?= nombre($p['comptes']) ?></td><td class="num"><?= nombre($p['pages_vues']) ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td>Total</td><td class="num"><?= nombre($totaux['visiteurs']) ?></td><td class="num"><?= nombre($totaux['comptes']) ?></td><td class="num"><?= nombre($totaux['pages_vues']) ?></td></tr></tfoot>
                </table>
            </div>
        </div>
    </details>
</section>

<div class="grille grille-2 espace-haut plateforme-blocs">
    <section class="carte carte-sans-marge" aria-labelledby="visites-pages-titre">
        <div class="carte-tete"><h2 id="visites-pages-titre">Pages les plus vues</h2></div>
        <ul class="liste-lignes">
            <?php foreach ($pages as $l): ?>
            <li>
                <span class="ligne-texte"><strong><?= e(Visite::libellePage($l['page'])) ?></strong><span><?= $l['espace'] === 'public' ? 'Site public' : 'Application' ?> · <?= e($l['page']) ?></span></span>
                <span class="ligne-valeur chiffre"><?= nombre((int) $l['vues']) ?><span><?= nombre($part((int) $l['vues'], $total_pages)) ?> %</span></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="carte carte-sans-marge" aria-labelledby="visites-provenances-titre">
        <div class="carte-tete"><h2 id="visites-provenances-titre">D'où viennent les visiteurs</h2></div>
        <?php if (!$provenances): ?>
            <p class="plateforme-rien discret">Aucun visiteur du site public sur cette période.</p>
        <?php else: ?>
        <ul class="liste-lignes">
            <?php foreach ($provenances as $l): ?>
            <li>
                <span class="ligne-texte"><strong><?= $l['provenance'] === null ? 'Accès direct' : e($l['provenance']) ?></strong><span><?= $l['provenance'] === null ? 'Adresse tapée, favori, application de messagerie' : 'Lien depuis ce site' ?></span></span>
                <span class="ligne-valeur chiffre"><?= nombre((int) $l['visiteurs']) ?><span><?= nombre($part((int) $l['visiteurs'], $totaux['visiteurs'])) ?> %</span></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <section class="carte" aria-labelledby="visites-appareils-titre">
        <div class="carte-tete"><h2 id="visites-appareils-titre">Appareils</h2></div>
        <div class="pile">
            <?php foreach (Visite::APPAREILS as $appareil => $appareil_libelle): ?>
            <div class="progression">
                <div class="progression-tete"><span><?= e($appareil_libelle) ?></span><span class="chiffre"><?= nombre($appareils[$appareil]) ?> · <?= nombre($part($appareils[$appareil], $total_appareils)) ?> %</span></div>
                <progress value="<?= (int) $appareils[$appareil] ?>" max="<?= max(1, $total_appareils) ?>"><?= nombre($part($appareils[$appareil], $total_appareils)) ?> %</progress>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="carte carte-sans-marge" aria-labelledby="visites-boutiques-titre">
        <div class="carte-tete"><h2 id="visites-boutiques-titre">Boutiques les plus actives</h2><a href="<?= e(url('plateforme')) ?>" class="petit">Toutes les boutiques</a></div>
        <?php if (!$boutiques): ?>
            <p class="plateforme-rien discret">Aucun compte de boutique connecté sur cette période.</p>
        <?php else: ?>
        <ul class="liste-lignes">
            <?php foreach ($boutiques as $b): $jours_actifs = max(1, (int) $b['jours_actifs']); $par_jour = (int) $b['comptes'] / $jours_actifs; ?>
            <li>
                <a href="<?= e(url('plateforme', ['q' => $b['nom']])) ?>">
                    <span class="ligne-texte">
                        <strong><?= e($b['nom']) ?></strong>
                        <span><?= e(implode(' · ', array_filter([$b['demo'] ? 'Démonstration' : '', $b['statut'] !== 'active' ? 'Suspendue' : '',
                                                                 (string) $b['ville'], pluriel($jours_actifs, 'jour actif', 'jours actifs'),
                                                                 nombre($par_jour, 1) . ($par_jour < 2 ? ' compte' : ' comptes') . ' par jour']))) ?></span>
                    </span>
                    <span class="ligne-valeur chiffre"><?= nombre((int) $b['pages_vues']) ?><span>pages vues</span></span>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>

<div class="note note-info espace-haut-grand"><?= icone('info') ?><div class="note-corps">
    <p><strong>Comment c'est mesuré.</strong> Chaque page affichée est comptée, sans cookie ni outil extérieur. Un visiteur est reconnu pour la journée
       seulement, par une empreinte de son compte ou, hors connexion, de son adresse et de son navigateur ; ni l'adresse IP ni le navigateur ne sont
       enregistrés et l'empreinte ne peut plus être recalculée le lendemain. Les robots, les aperçus de liens et vos propres pages ne sont pas comptés.
       Les chiffres sont gardés <?= nombre((int) (config('visites_conservation_jours') ?? 730)) ?> jours.</p>
</div></div>

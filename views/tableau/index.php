<?php
/**
 * Tableau de bord : la journée et le mois en un coup d'œil.
 * Variables (TableauControleur::donnees()) — une clé est null quand la personne n'a pas la permission du bloc :
 *   $devise (devise principale), $aujourdhui (AAAA-MM-JJ), $demarrage ['articles', 'achats', 'receptions', 'ventes'],
 *   $ventes_jour, $ventes_mois (Rapport::ventes), $encaisse_jour, $encaisse_mois (Rapport::encaissements),
 *   $graphique (Rapport::ventesParJour, 14 jours), $restes_clients ['nombre', 'par_devise'],        → ventes.voir
 *   $marge_mois (Rapport::marge)                                                                    → rapports.voir + couts.voir
 *   $caisses (Tresorerie::caisses)                                                                  → caisse.voir
 *   $a_reverser ['par_devise', 'livreurs']                                                          → livraisons.voir
 *   $a_faire [cle => nombre] (clés de TableauControleur::A_FAIRE, selon les permissions).
 * Le graphique est un SVG produit ici, dimensionné par ses attributs et coloré par les classes de tableau.css.
 */
$voit_ventes = peut('ventes.voir') && $ventes_jour !== null;
$voit_marge = peut('rapports.voir') && peut('couts.voir') && $marge_mois !== null;
$voit_caisses = peut('caisse.voir') && $caisses !== null;
$voit_livraisons = peut('livraisons.voir') && $a_reverser !== null;

// Boutique qui n'a encore rien vendu : un accueil qui guide, pas des tuiles à zéro.
$neuve = $demarrage['ventes'] === 0;

$raccourcis = array_values(array_filter(TableauControleur::RACCOURCIS, fn($r) => peut($r[0])));
$raccourcis_tete = array_slice($raccourcis, 0, 2);
$raccourcis_suite = array_slice($raccourcis, 2);

// Liste « à faire » : seulement ce qui attend réellement quelqu'un.
$taches = [];
foreach (TableauControleur::A_FAIRE as $cle => $tache) {
    [$permission, $page_liste, $icone_tache, $singulier, $pluriel] = $tache;
    $n = (int) ($a_faire[$cle] ?? 0);
    if ($n > 0 && peut($permission)) {
        $taches[] = ['url' => url($page_liste, $tache[5] ?? []), 'icone' => $icone_tache, 'titre' => pluriel($n, $singulier, $pluriel), 'detail' => '', 'valeur' => ''];
    }
}
if ($voit_ventes && $restes_clients['nombre'] > 0) {
    $taches[] = ['url' => peut('rapports.voir') ? url('rapport', ['type' => 'creances']) : url('ventes', ['paiement' => 'partiel']), 'icone' => 'argent',
                 'titre' => pluriel($restes_clients['nombre'], 'vente avec un reste à payer', 'ventes avec un reste à payer'),
                 'detail' => 'À encaisser auprès des clients', 'valeur' => Rapport::texteDevises($restes_clients['par_devise'])];
}
if ($voit_livraisons && $a_reverser['par_devise']) {
    $taches[] = ['url' => url('reversements'), 'icone' => 'camion',
                 'titre' => 'Argent à reverser par ' . pluriel($a_reverser['livreurs'], 'livreur', 'livreurs'),
                 'detail' => 'Reçu des clients, pas encore remis à la caisse', 'valeur' => Rapport::texteDevises($a_reverser['par_devise'])];
}

// Soldes par devise des caisses actives.
$soldes_devise = [];
foreach ($caisses ?? [] as $c) {
    $soldes_devise[$c['devise']] = ($soldes_devise[$c['devise']] ?? 0) + (float) $c['solde'];
}
krsort($soldes_devise);
$caisses_vides = !array_filter($soldes_devise, fn($x) => abs($x) >= 0.005);

// Graphique des 14 derniers jours : une barre par jour, hauteur proportionnelle au maximum de la période.
$g_jours = $graphique ?? [];
$g_max = $g_jours ? max(array_column($g_jours, 'montant')) : 0;
$g_total = array_sum(array_column($g_jours, 'montant'));
$g_pas = 20;                      // largeur d'un jour dans le repère du SVG
$g_haut = 100;                    // hauteur du repère
$g_jour_max = null;
foreach ($g_jours as $j) {
    if ($g_max > 0 && $j['montant'] == $g_max) {
        $g_jour_max = $j['jour'];
    }
}
/** Montant abrégé au-dessus d'une barre : « 486 », « 12,5 k », « 1,2 M ». */
$abrege = function (float $montant): string {
    if ($montant >= 1000000) {
        return nombre($montant / 1000000, 1) . ' M';
    }
    return $montant >= 10000 ? nombre($montant / 1000, 1) . ' k' : nombre(round($montant));
};
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Tableau de bord</h1>
        <p class="page-sous-titre"><?= e(ucfirst(date_fr($aujourdhui, true))) ?><?php if ($voit_ventes && !$neuve): ?> · totaux en <?= e($devise) ?> (<?= e(DEVISES[$devise] ?? $devise) ?>)<?php endif; ?></p>
    </div>
    <?php if ($raccourcis_tete): ?>
    <div class="page-actions">
        <?php foreach ($raccourcis_tete as $i => [, $r_page, $r_libelle, $r_icone]): ?>
        <a href="<?= e(url($r_page)) ?>" class="bouton<?= $i > 0 ? ' bouton-secondaire' : '' ?>"><?= icone($r_icone, 18) ?> <?= e($r_libelle) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($neuve): ?>
<?php
    // Trois étapes ; la première qui n'est pas faite est l'étape en cours.
    $etapes = [
        ['fait' => $demarrage['articles'] > 0, 'titre' => 'Créez vos articles',
         'texte' => 'Chaque article a ses variantes (taille, couleur), son prix de vente et son seuil d\'alerte.',
         'fait_texte' => pluriel($demarrage['articles'], 'article créé', 'articles créés') . '.',
         'permission' => 'articles.gerer', 'page' => 'article-nouveau', 'bouton' => 'Créer un article'],
        ['fait' => $demarrage['receptions'] > 0, 'titre' => 'Enregistrez un achat et réceptionnez-le',
         'texte' => $demarrage['achats'] > 0 ? 'Votre achat est enregistré : réceptionnez la marchandise pour qu\'elle entre en stock.'
                                              : 'Le stock n\'augmente qu\'à la réception : seules les pièces reçues et acceptées y entrent, avec leur coût de revient.',
         'fait_texte' => 'Marchandise reçue : le stock est à jour.',
         'permission' => $demarrage['achats'] > 0 ? 'appros.recevoir' : 'appros.gerer', 'page' => $demarrage['achats'] > 0 ? 'appros' : 'appro-nouveau',
         'bouton' => $demarrage['achats'] > 0 ? 'Réceptionner l\'achat' : 'Enregistrer un achat'],
        ['fait' => false, 'titre' => 'Vendez',
         'texte' => 'Enregistrez la vente, encaissez tout ou partie : le stock, la caisse et ce tableau de bord se mettent à jour seuls.',
         'fait_texte' => '', 'permission' => 'ventes.creer', 'page' => 'vente-nouvelle', 'bouton' => 'Enregistrer une vente'],
    ];
    $en_cours = 0;
    while ($en_cours < 2 && $etapes[$en_cours]['fait']) {
        $en_cours++;
    }
?>
<div class="carte carte-accent tableau-accueil">
    <h2>Bienvenue dans <?= e(boutique()['nom'] ?? 'votre boutique') ?></h2>
    <p>Trois étapes pour démarrer. Vos chiffres du jour et du mois s'afficheront ici dès la première vente.</p>
    <ol class="chronologie">
        <?php foreach ($etapes as $i => $etape): $etat = $etape['fait'] ? 'fait' : ($i === $en_cours ? 'actuel' : 'a-venir'); ?>
        <li class="<?= $etat ?>">
            <span class="chronologie-titre"><?= $i + 1 ?>. <?= e($etape['titre']) ?></span>
            <?php if ($etape['fait']): ?>
                <span class="chronologie-detail"><?= e($etape['fait_texte']) ?></span>
            <?php else: ?>
                <p><?= e($etape['texte']) ?></p>
                <?php if ($i === $en_cours && peut($etape['permission'])): ?>
                    <a href="<?= e(url($etape['page'])) ?>" class="bouton bouton-petit"><?= e($etape['bouton']) ?></a>
                <?php elseif ($i === $en_cours): ?>
                    <p class="discret petit">Cette étape revient à une personne autorisée (propriétaire, gérant ou magasinier).</p>
                <?php endif; ?>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
</div>
<?php endif; ?>

<?php if ($voit_ventes && !$neuve): ?>
<div class="tuiles">
    <a href="<?= e(url('ventes', ['periode' => 'jour'])) ?>" class="tuile tuile-accent">
        <span class="tuile-libelle"><?= icone('ventes', 16) ?> Vendu aujourd'hui</span>
        <span class="tuile-valeur"><?= argent($ventes_jour['montant'], $devise) ?></span>
        <span class="tuile-detail"><?= pluriel($ventes_jour['nombre'], 'vente', 'ventes') ?><?php if (isset($ventes_jour['par_devise']['CDF']) && $devise !== 'CDF'): ?> · dont <?= argent($ventes_jour['par_devise']['CDF']['montant'], 'CDF') ?><?php elseif (isset($ventes_jour['par_devise']['USD']) && $devise !== 'USD'): ?> · dont <?= argent($ventes_jour['par_devise']['USD']['montant'], 'USD') ?><?php endif; ?></span>
    </a>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Encaissé aujourd'hui</span>
        <span class="tuile-valeur"><?= argent($encaisse_jour['net'], $devise) ?></span>
        <span class="tuile-detail"><?php if ($encaisse_jour['par_recepteur']['livreur'] >= 0.005): ?>dont <?= argent($encaisse_jour['par_recepteur']['livreur'], $devise) ?> chez les livreurs<?php elseif ($encaisse_jour['rembourse'] >= 0.005): ?>remboursements déduits : <?= argent($encaisse_jour['rembourse'], $devise) ?><?php else: ?>paiements reçus, remboursements déduits<?php endif; ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Vendu ce mois-ci</span>
        <span class="tuile-valeur"><?= argent($ventes_mois['montant'], $devise) ?></span>
        <span class="tuile-detail"><?= pluriel($ventes_mois['nombre'], 'vente', 'ventes') ?><?php if ($ventes_mois['nombre']): ?> · panier moyen <?= argent($ventes_mois['panier_moyen'], $devise) ?><?php endif; ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Encaissé ce mois-ci</span>
        <span class="tuile-valeur"><?= argent($encaisse_mois['net'], $devise) ?></span>
        <span class="tuile-detail"><?= argent($encaisse_mois['encaisse'], $devise) ?> reçus<?php if ($encaisse_mois['rembourse'] >= 0.005): ?> − <?= argent($encaisse_mois['rembourse'], $devise) ?> remboursés<?php endif; ?></span>
    </div>
    <?php if ($voit_marge): ?>
    <a href="<?= e(url('rapport', ['type' => 'marge', 'periode' => 'mois'])) ?>" class="tuile tuile-large<?= $marge_mois['marge'] < 0 ? ' tuile-danger' : '' ?>">
        <span class="tuile-libelle"><?= icone('rapports', 16) ?> Marge commerciale du mois</span>
        <span class="tuile-valeur"><?= argent($marge_mois['marge'], $devise) ?></span>
        <span class="tuile-detail"><?= $marge_mois['taux'] !== null ? 'taux de marge ' . nombre($marge_mois['taux'], 1) . ' % · ' : '' ?>articles sortis du stock, coût de revient déduit</span>
    </a>
    <?php endif; ?>
</div>
<p class="aide tableau-aide">Vendu : commandes confirmées, retours déduits. Encaissé : paiements reçus moins remboursements. Les deux diffèrent tant qu'une vente n'est pas soldée. Chaque opération est convertie en <?= e($devise) ?> à son propre taux.</p>
<?php endif; ?>

<div class="grille grille-2 tableau-blocs">
    <?php if ($taches || !$neuve): ?>
    <section class="carte carte-sans-marge" aria-labelledby="tableau-a-faire">
        <div class="carte-tete"><h2 id="tableau-a-faire">À faire</h2><?php if ($taches): ?><span class="compteur compteur-alerte"><?= count($taches) ?></span><?php endif; ?></div>
        <?php if (!$taches): ?>
            <p class="tableau-rien discret"><?= icone('succes', 18) ?> Rien n'attend : tout est à jour.</p>
        <?php else: ?>
        <ul class="liste-lignes">
            <?php foreach ($taches as $t): ?>
            <li><a href="<?= e($t['url']) ?>">
                <span class="vignette"><?= icone($t['icone'], 20) ?></span>
                <span class="ligne-texte"><strong><?= e($t['titre']) ?></strong><?php if ($t['detail'] !== ''): ?><span><?= e($t['detail']) ?></span><?php endif; ?></span>
                <?php if ($t['valeur'] !== ''): ?><span class="ligne-valeur"><?= e($t['valeur']) ?></span><?php endif; ?>
                <?= icone('chevron-droit', 18) ?>
            </a></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($voit_caisses && !($neuve && $caisses_vides)): ?>
    <section class="carte carte-sans-marge" aria-labelledby="tableau-caisses">
        <div class="carte-tete"><h2 id="tableau-caisses">Soldes des caisses</h2><a href="<?= e(url('caisse')) ?>" class="petit">Ouvrir la caisse</a></div>
        <ul class="liste-lignes">
            <?php foreach ($caisses as $c): ?>
            <li>
                <span class="ligne-texte"><strong><?= e($c['nom']) ?></strong><span><?= e(Tresorerie::TYPES[$c['type']] ?? $c['type']) ?> · <?= e($c['devise']) ?></span></span>
                <span class="ligne-valeur<?= (float) $c['solde'] < 0 ? ' texte-danger' : '' ?>"><?= argent($c['solde'], $c['devise']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="carte-pied tableau-pied">
            <?php foreach ($soldes_devise as $d => $solde): ?>
            <span>Total en <?= e($d) ?> : <strong class="chiffre"><?= argent($solde, $d) ?></strong></span>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($voit_ventes && !$neuve): ?>
    <section class="carte tableau-graphique-carte" aria-labelledby="tableau-graphique-titre">
        <div class="carte-tete">
            <h2 id="tableau-graphique-titre">Ventes des 14 derniers jours</h2>
            <span class="discret petit chiffre"><?= argent($g_total, $devise) ?></span>
        </div>
        <?php if ($g_max <= 0): ?>
            <p class="discret">Aucune vente confirmée ces 14 derniers jours.</p>
        <?php else: ?>
        <figure class="tableau-graphique">
            <ol class="tableau-valeurs" aria-hidden="true">
                <?php foreach ($g_jours as $j): ?><li><?= $j['montant'] > 0 ? e($abrege($j['montant'])) : '' ?></li><?php endforeach; ?>
            </ol>
            <svg class="tableau-barres" width="100%" height="140" viewBox="0 0 <?= count($g_jours) * $g_pas ?> <?= $g_haut ?>" preserveAspectRatio="none" role="img"
                 aria-label="Montant vendu chaque jour du <?= e(date_courte($g_jours[0]['jour'])) ?> au <?= e(date_courte($aujourdhui)) ?>, en <?= e($devise) ?>. Maximum : <?= e(argent($g_max, $devise)) ?>.">
                <line class="tableau-repere" x1="0" y1="<?= $g_haut * 0.54 ?>" x2="<?= count($g_jours) * $g_pas ?>" y2="<?= $g_haut * 0.54 ?>"/>
                <line class="tableau-repere" x1="0" y1="<?= $g_haut * 0.08 ?>" x2="<?= count($g_jours) * $g_pas ?>" y2="<?= $g_haut * 0.08 ?>"/>
                <?php foreach ($g_jours as $i => $j): $h = round(max(0, $j['montant']) / $g_max * $g_haut * 0.92, 2); ?>
                <g>
                    <title><?= e(date_courte($j['jour'])) ?> : <?= e(argent($j['montant'], $devise)) ?>, <?= e(pluriel($j['nombre'], 'vente', 'ventes')) ?></title>
                    <rect class="tableau-colonne" x="<?= $i * $g_pas ?>" y="0" width="<?= $g_pas ?>" height="<?= $g_haut ?>"/>
                    <rect class="tableau-barre<?= $j['jour'] === $aujourdhui ? ' tableau-barre-jour' : '' ?>" x="<?= $i * $g_pas + 3 ?>" y="<?= $g_haut - $h ?>" width="<?= $g_pas - 6 ?>" height="<?= $h ?>"/>
                </g>
                <?php endforeach; ?>
                <line class="tableau-axe" x1="0" y1="<?= $g_haut ?>" x2="<?= count($g_jours) * $g_pas ?>" y2="<?= $g_haut ?>"/>
            </svg>
            <ol class="tableau-jours" aria-hidden="true">
                <?php foreach ($g_jours as $j): ?><li<?= $j['jour'] === $aujourdhui ? ' class="tableau-jour-courant"' : '' ?>><?= (int) substr($j['jour'], 8, 2) ?></li><?php endforeach; ?>
            </ol>
            <figcaption class="discret petit">
                Du <?= e(date_courte($g_jours[0]['jour'])) ?> au <?= e(date_courte($aujourdhui)) ?>, en <?= e($devise) ?>, retours déduits.
                Meilleure journée : <strong class="chiffre"><?= argent($g_max, $devise) ?></strong> le <?= e(date_courte($g_jour_max)) ?>. Les repères marquent la moitié et le maximum.
            </figcaption>
        </figure>
        <details class="depliant tableau-chiffres">
            <summary>Voir les chiffres jour par jour</summary>
            <div class="depliant-corps">
                <div class="tableau-cadre defile">
                    <table class="tableau tableau-defile tableau-compact">
                        <thead><tr><th>Jour</th><th class="num">Ventes</th><th class="num">Montant vendu (<?= e($devise) ?>)</th></tr></thead>
                        <tbody>
                            <?php foreach ($g_jours as $j): ?>
                            <tr><td><?= e(date_courte($j['jour'])) ?></td><td class="num"><?= nombre($j['nombre']) ?></td><td class="num"><?= argent($j['montant'], $devise) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><td>Total</td><td class="num"><?= nombre(array_sum(array_column($g_jours, 'nombre'))) ?></td><td class="num"><?= argent($g_total, $devise) ?></td></tr></tfoot>
                    </table>
                </div>
            </div>
        </details>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($raccourcis_suite): ?>
    <section class="carte" aria-labelledby="tableau-raccourcis">
        <div class="carte-tete"><h2 id="tableau-raccourcis">Raccourcis</h2></div>
        <div class="boutons">
            <?php foreach ($raccourcis_suite as [, $r_page, $r_libelle, $r_icone]): ?>
            <a href="<?= e(url($r_page)) ?>" class="bouton bouton-contour"><?= icone($r_icone, 18) ?> <?= e($r_libelle) ?></a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>

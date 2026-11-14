<?php
/**
 * Rapports : les huit indicateurs de la période, chacun avec sa définition et son lien de détail.
 * Variables : $periode (periode_saisie()), $params_periode (paramètres GET qui reconduisent la période),
 *             $couts (bool : couts.voir — marge, résultat et valeur du stock), $s (Rapport::synthese()).
 * Tous les totaux sont dans la devise principale ($s['devise']), au taux de chaque opération ; les soldes et dettes
 * restent dans leur devise d'origine.
 */
$p = $s['devise'];
$v = $s['ventes'];
$enc = $s['encaissements'];
$m = $s['marge'];
$r = $s['resultat'];
$t = $s['tresorerie'];
$c = $s['creances'];
$st = $s['stocks'];
$liv = $s['livreurs'];
$def = Rapport::DEFINITIONS;
$detail = fn(string $type): string => url('rapport', ['type' => $type] + $params_periode);

/** Une tuile d'indicateur avec sa définition : [libellé, valeur, définition, détail, classe]. */
$tuile = function (string $libelle, string $valeur, string $definition, string $detail_tuile = '', string $classe = ''): void { ?>
    <div class="tuile<?= $classe !== '' ? ' ' . e($classe) : '' ?>">
        <span class="tuile-libelle"><?= e($libelle) ?></span>
        <span class="tuile-valeur"><?= e($valeur) ?></span>
        <?php if ($detail_tuile !== ''): ?><span class="tuile-detail"><?= e($detail_tuile) ?></span><?php endif; ?>
        <span class="rapports-definition"><?= e($definition) ?></span>
    </div>
<?php };
$caisses = array_values(array_filter($t['caisses'], fn($x) => $x['actif'] || abs((float) $x['solde']) >= 0.005));
$mv = $t['mouvements'];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Rapports</h1>
        <p class="page-sous-titre"><?= e($periode['libelle']) ?> · du <?= e(date_courte($periode['du'])) ?> au <?= e(date_courte($periode['au'])) ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('rapports', $params_periode + ['export' => 'pdf'])) ?>" class="bouton bouton-contour" data-sans-chargement target="_blank" rel="noopener"><?= icone('telecharger', 18) ?> Synthèse PDF</a>
    </div>
</div>

<?php $page_periode = 'rapports'; $params_fixes = []; require __DIR__ . '/_periode.php'; ?>

<div class="note note-info rapports-devise"><?= icone('info') ?><div class="note-corps"><p><strong>Totaux en <?= e($p) ?> (<?= e(DEVISES[$p] ?? $p) ?>).</strong>
    Chaque opération est convertie au taux enregistré sur elle, jamais au taux du jour. Les soldes de caisse, créances et dettes restent dans leur devise.</p></div></div>

<?php // ------------------------------------------------------------------------- 1 et 2. Ventes et encaissements ?>
<section class="rapports-section" id="ventes" aria-labelledby="titre-ventes">
    <div class="section-titre">
        <h2 id="titre-ventes">Ventes et encaissements</h2>
        <div class="boutons non-imprime">
            <a href="<?= e($detail('ventes')) ?>" class="bouton bouton-petit bouton-contour">Détail des ventes</a>
            <a href="<?= e($detail('encaissements')) ?>" class="bouton bouton-petit bouton-contour">Détail des encaissements</a>
        </div>
    </div>
    <div class="tuiles rapports-tuiles">
        <?php $tuile('Montant vendu', argent($v['montant'], $p), $def['ventes'],
                     pluriel($v['nombre'], 'vente', 'ventes') . ($v['retours'] >= 0.005 ? ' · retours déduits : ' . argent($v['retours'], $p) : ''), 'tuile-accent'); ?>
        <?php $tuile('Encaissé net', argent($enc['net'], $p), $def['encaissements'],
                     argent($enc['encaisse'], $p) . ' reçus − ' . argent($enc['rembourse'], $p) . ' remboursés'); ?>
        <?php $tuile('Panier moyen', argent($v['panier_moyen'], $p), $def['panier'], pluriel($v['nombre'], 'vente', 'ventes')); ?>
    </div>
    <div class="grille grille-2">
        <div class="carte">
            <div class="carte-tete"><h3>Ventes par devise d'origine</h3></div>
            <?php if (!$v['par_devise']): ?>
                <p class="discret">Aucune vente confirmée dans cette période.</p>
            <?php else: ?>
            <dl class="totaux">
                <?php foreach ($v['par_devise'] as $devise => $x): ?>
                <div><dt><?= pluriel($x['nombre'], 'vente', 'ventes') ?> en <?= e($devise) ?></dt><dd><?= argent($x['montant'], $devise) ?></dd></div>
                <?php endforeach; ?>
                <div class="totaux-total"><dt>Montant vendu, en <?= e($p) ?></dt><dd><?= argent($v['montant'], $p) ?></dd></div>
                <?php if ($v['frais_livraison'] >= 0.005): ?>
                <div class="totaux-secondaire"><dt>dont frais de livraison facturés</dt><dd><?= argent($v['frais_livraison'], $p) ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php endif; ?>
        </div>
        <div class="carte">
            <div class="carte-tete"><h3>Encaissements par moyen et par destinataire</h3></div>
            <?php if (!$enc['nombre']): ?>
                <p class="discret">Aucun paiement dans cette période.</p>
            <?php else: ?>
            <dl class="totaux">
                <?php foreach (MOYENS_PAIEMENT as $moyen => $libelle): ?>
                <div><dt><?= e($libelle) ?></dt><dd><?= argent($enc['par_moyen'][$moyen] ?? 0, $p) ?></dd></div>
                <?php endforeach; ?>
                <div class="totaux-total"><dt>Encaissé net, en <?= e($p) ?></dt><dd><?= argent($enc['net'], $p) ?></dd></div>
                <?php foreach (Rapport::RECEPTEURS as $recepteur => $libelle): ?>
                <div><dt><?= e($libelle) ?></dt><dd><?= argent($enc['par_recepteur'][$recepteur] ?? 0, $p) ?></dd></div>
                <?php endforeach; ?>
                <?php foreach ($enc['par_devise'] as $devise => $x): ?>
                <div class="totaux-secondaire"><dt>Reçu en <?= e($devise) ?><?= $x['rembourse'] >= 0.005 ? ' (remboursé : ' . e(argent($x['rembourse'], $devise)) . ')' : '' ?></dt><dd><?= argent($x['encaisse'], $devise) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p class="aide espace-haut">L'argent reçu par un livreur n'entre en caisse qu'à son reversement.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($couts && $m !== null && $r !== null): ?>
<?php // ------------------------------------------------------------------------------------- 3. Marge commerciale ?>
<section class="rapports-section" id="marge" aria-labelledby="titre-marge">
    <div class="section-titre">
        <h2 id="titre-marge">Marge commerciale</h2>
        <a href="<?= e($detail('marge')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <div class="tuiles rapports-tuiles">
        <?php $tuile('Marge commerciale', argent($m['marge'], $p), $def['marge'],
                     $m['taux'] !== null ? 'taux de marge : ' . nombre($m['taux'], 1) . ' %' : 'aucun article sorti du stock', $m['marge'] < 0 ? 'tuile-danger' : ''); ?>
        <?php $tuile('Chiffre net des articles sortis', argent($m['ca'], $p), 'Prix de vente des articles sortis du stock dans la période, remise et retours déduits.',
                     pluriel($m['quantite'], 'pièce', 'pièces') . ' · ' . pluriel($m['ventes'], 'vente', 'ventes')); ?>
        <?php $tuile('Coût des articles vendus', argent($m['cout'], $p), $def['cout']); ?>
        <?php // Unités retournées endommagées : déjà dans le coût ci-dessus, montrées à part pour que la perte se voie.
        if ($m['pertes_retours']['quantite'] > 0): ?>
        <?php $tuile('Pertes sur retours endommagés', argent($m['pertes_retours']['cout'], $p), $def['pertes_retours'],
                     pluriel($m['pertes_retours']['quantite'], 'pièce', 'pièces') . ' · comprises dans le coût'); ?>
        <?php endif; ?>
        <?php $tuile('Frais de livraison', argent($m['frais_livraison'], $p), 'Facturés sur ces ventes : indiqués à part, ni dans le chiffre ni dans la marge.', 'hors marge'); ?>
    </div>
</section>

<?php // ----------------------------------------------------------------------------- 4. Résultat de gestion estimé ?>
<section class="rapports-section" id="resultat" aria-labelledby="titre-resultat">
    <div class="section-titre">
        <h2 id="titre-resultat">Résultat de gestion estimé</h2>
        <a href="<?= e($detail('resultat')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <div class="grille grille-2">
        <div class="carte">
            <dl class="totaux">
                <div><dt>Marge commerciale</dt><dd><?= argent($m['marge'], $p) ?></dd></div>
                <div><dt>Dépenses (<?= nombre($r['depenses_nombre']) ?>)</dt><dd>− <?= argent($r['depenses'], $p) ?></dd></div>
                <div><dt>Rémunérations (<?= nombre($r['remunerations_nombre']) ?>)</dt><dd>− <?= argent($r['remunerations'], $p) ?></dd></div>
                <div class="totaux-total <?= $r['resultat'] < 0 ? 'totaux-reste' : 'totaux-solde' ?>"><dt>Résultat estimé, en <?= e($p) ?></dt><dd><?= argent($r['resultat'], $p) ?></dd></div>
            </dl>
            <p class="rapports-definition espace-haut"><?= e($def['resultat']) ?></p>
            <div class="note note-alerte espace-haut"><?= icone('alerte') ?><div class="note-corps"><p><strong>Estimation de gestion, pas un résultat comptable.</strong>
                Ni amortissements, ni impôts, ni variation de stock : un repère pour piloter la boutique.</p></div></div>
        </div>
        <div class="carte">
            <div class="carte-tete"><h3>Charges de la période</h3></div>
            <?php if ($r['charges'] < 0.005): ?>
                <p class="discret">Aucune charge constatée dans cette période.</p>
            <?php else: ?>
            <dl class="totaux">
                <?php foreach ($r['depenses_par_categorie'] as $x): ?>
                <div><dt><?= e($x['categorie']) ?> (<?= nombre($x['nombre']) ?>)</dt><dd><?= argent($x['montant'], $p) ?></dd></div>
                <?php endforeach; ?>
                <?php if ($r['remunerations_nombre']): ?>
                <div><dt>Rémunérations (<?= nombre($r['remunerations_nombre']) ?>)</dt><dd><?= argent($r['remunerations'], $p) ?></dd></div>
                <?php endif; ?>
                <div class="totaux-total"><dt>Charges, en <?= e($p) ?></dt><dd><?= argent($r['charges'], $p) ?></dd></div>
            </dl>
            <?php endif; ?>
            <p class="rapports-definition espace-haut"><?= e($def['charges']) ?></p>
            <?php if ($r['pour_memoire']): ?>
            <details class="depliant rapports-memoire">
                <summary>Sorties de caisse non comptées comme charges</summary>
                <div class="depliant-corps">
                    <dl class="totaux">
                        <?php foreach ($r['pour_memoire'] as $x): ?>
                        <div><dt><?= e($x['libelle']) ?></dt><dd><?= argent($x['montant'], $p) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </details>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php // ------------------------------------------------------------------------------------------- 5. Trésorerie ?>
<section class="rapports-section" id="tresorerie" aria-labelledby="titre-tresorerie">
    <div class="section-titre">
        <h2 id="titre-tresorerie">Trésorerie</h2>
        <a href="<?= e($detail('tresorerie')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <div class="grille grille-2">
        <div class="carte carte-sans-marge">
            <div class="carte-tete"><h3>Soldes à cet instant</h3></div>
            <ul class="liste-lignes">
                <?php foreach ($caisses as $x): ?>
                <li>
                    <span class="ligne-texte"><strong><?= e($x['nom']) ?></strong><span><?= e(Tresorerie::TYPES[$x['type']] ?? $x['type']) ?> · <?= e($x['devise']) ?><?= $x['actif'] ? '' : ' · désactivée' ?></span></span>
                    <span class="ligne-valeur<?= (float) $x['solde'] < 0 ? ' texte-danger' : '' ?>"><?= argent($x['solde'], $x['devise']) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <div class="rapports-pied">
                <dl class="totaux">
                    <?php foreach ($t['par_devise'] as $devise => $solde): ?>
                    <div><dt>Total en <?= e($devise) ?></dt><dd><?= argent($solde, $devise) ?></dd></div>
                    <?php endforeach; ?>
                    <div class="totaux-total"><dt>Total réuni au taux du jour</dt><dd><?= argent($t['total_jour'], $p) ?></dd></div>
                    <div class="totaux-secondaire"><dt>Taux du jour : <?= nombre($t['taux_jour']) ?> FC pour 1 $</dt><dd></dd></div>
                </dl>
                <p class="rapports-definition"><?= e($def['tresorerie_total']) ?></p>
            </div>
        </div>
        <div class="carte">
            <div class="carte-tete"><h3>Mouvements de la période, en <?= e($p) ?></h3></div>
            <?php if (!$mv['par_nature']): ?>
                <p class="discret">Aucun mouvement de caisse dans cette période.</p>
            <?php else: ?>
            <div class="tableau-cadre defile">
                <table class="tableau tableau-defile tableau-compact">
                    <thead><tr><th>Nature</th><th class="num">Entrées</th><th class="num">Sorties</th></tr></thead>
                    <tbody>
                        <?php foreach ($mv['par_nature'] as $x): ?>
                        <tr><td><?= e($x['libelle']) ?></td><td class="num"><?= $x['entrees'] >= 0.005 ? argent($x['entrees'], $p) : '' ?></td><td class="num"><?= $x['sorties'] >= 0.005 ? argent($x['sorties'], $p) : '' ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <dl class="totaux espace-haut">
                <div><dt>Entrées de l'activité</dt><dd><?= argent($mv['entrees'], $p) ?></dd></div>
                <div><dt>Sorties de l'activité</dt><dd>− <?= argent($mv['sorties'], $p) ?></dd></div>
                <div><dt>Apports du propriétaire</dt><dd><?= argent($mv['apports'], $p) ?></dd></div>
                <div><dt>Retraits du propriétaire</dt><dd>− <?= argent($mv['retraits'], $p) ?></dd></div>
            </dl>
            <?php endif; ?>
            <p class="rapports-definition espace-haut"><?= e($def['mouvements']) ?></p>
        </div>
    </div>
</section>

<?php // ----------------------------------------------------------------------------------- 6. Créances et dettes ?>
<section class="rapports-section" id="creances" aria-labelledby="titre-creances">
    <div class="section-titre">
        <h2 id="titre-creances">Créances et dettes <span class="discret petit">à ce jour</span></h2>
        <a href="<?= e($detail('creances')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <div class="tuiles rapports-tuiles">
        <?php $tuile('Clients : restes à payer', Rapport::texteDevises($c['clients']['par_devise']), $def['creances_clients'],
                     pluriel($c['clients']['nombre'], 'vente', 'ventes') . ' · soit ' . argent($c['clients']['principal'], $p) . ' au taux de chaque vente'
                     . ($c['clients']['en_attente']['nombre'] ? ' · dont commandes en attente de confirmation : ' . Rapport::texteDevises($c['clients']['en_attente']['par_devise']) : '')); ?>
        <?php $tuile('À rembourser aux clients', Rapport::texteDevises($c['a_rembourser']['par_devise']), $def['a_rembourser'],
                     pluriel($c['a_rembourser']['nombre'], 'vente', 'ventes'), $c['a_rembourser']['nombre'] ? 'tuile-alerte' : ''); ?>
        <?php $tuile('Fournisseurs : restes dus', Rapport::texteDevises($c['fournisseurs']['par_devise']), $def['dettes_fournisseurs'],
                     pluriel($c['fournisseurs']['nombre'], 'achat', 'achats') . ' · soit ' . argent($c['fournisseurs']['principal'], $p) . ' au taux de chaque achat'); ?>
        <?php $tuile('Rémunérations à payer', Rapport::texteDevises($c['remunerations']['par_devise']), $def['remunerations_dues'],
                     pluriel($c['remunerations']['nombre'], 'rémunération', 'rémunérations')); ?>
        <?php $tuile('Dépenses à payer', Rapport::texteDevises($c['depenses']['par_devise']), $def['depenses_dues'], pluriel($c['depenses']['nombre'], 'dépense', 'dépenses')); ?>
        <?php $tuile('Argent chez les livreurs', Rapport::texteDevises($c['livreurs']['par_devise']), 'Reçu des clients par les livreurs et pas encore reversé à la caisse.',
                     pluriel(count(array_unique(array_column($c['livreurs']['lignes'], 'livreur_id'))), 'livreur', 'livreurs')); ?>
    </div>
    <?php if ($c['clients']['par_client']): ?>
    <div class="carte carte-sans-marge">
        <div class="carte-tete"><h3>Clients qui doivent le plus</h3></div>
        <ul class="liste-lignes">
            <?php foreach (array_slice($c['clients']['par_client'], 0, 5) as $x): ?>
            <li>
                <span class="ligne-texte"><strong><?= e($x['client']) ?></strong><span><?= pluriel($x['ventes'], 'vente', 'ventes') ?> · la plus ancienne depuis <?= pluriel($x['anciennete'], 'jour', 'jours') ?></span></span>
                <span class="ligne-valeur"><?= argent($x['reste'], $x['devise']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</section>

<?php // ------------------------------------------------------------------------------------ 7. Activité et stocks ?>
<section class="rapports-section" id="stocks" aria-labelledby="titre-stocks">
    <div class="section-titre">
        <h2 id="titre-stocks">Activité et stocks</h2>
        <a href="<?= e($detail('stocks')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <div class="tuiles rapports-tuiles">
        <?php $tuile('Stocks faibles', nombre($st['faibles']), $def['stocks_faibles'], 'dont ' . pluriel($st['ruptures'], 'rupture', 'ruptures'), $st['faibles'] || $st['ruptures'] ? 'tuile-alerte' : ''); ?>
        <?php $tuile('Livraisons en attente', nombre(count($st['livraisons'])), $def['livraisons_attente'],
                     pluriel(count(array_filter($st['livraisons'], fn($x) => $x['statut'] === 'echec')), 'en échec', 'en échec')); ?>
        <?php $tuile('Réceptions attendues', nombre(count($st['appros'])), $def['receptions_attendues'],
                     pluriel((int) array_sum(array_column($st['appros'], 'reliquat')), 'pièce à recevoir', 'pièces à recevoir')); ?>
        <?php if ($couts && $st['valeur'] !== null): ?>
        <?php $tuile('Valeur du stock', argent($st['valeur']['valeur'], $p), $def['valeur_stock'],
                     pluriel($st['valeur']['pieces'], 'pièce', 'pièces') . ' · ' . pluriel($st['valeur']['variantes'], 'variante', 'variantes')); ?>
        <?php endif; ?>
    </div>
    <div class="carte carte-sans-marge">
        <div class="carte-tete"><h3>Meilleures ventes de la période</h3></div>
        <?php if (!$st['meilleures_ventes']): ?>
            <p class="rapports-vide discret">Aucune vente confirmée dans cette période.</p>
        <?php else: ?>
        <ol class="liste-lignes">
            <?php foreach ($st['meilleures_ventes'] as $i => $x): ?>
            <li>
                <span class="vignette"><?= $i + 1 ?></span>
                <span class="ligne-texte"><strong><?= e(designation_variante($x)) ?></strong><span>Réf. <?= e($x['reference']) ?> · <?= pluriel((int) $x['quantite'], 'pièce vendue', 'pièces vendues') ?></span></span>
                <span class="ligne-valeur"><?= argent($x['chiffre'], $p) ?></span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
        <p class="rapports-definition rapports-pied"><?= e($def['meilleures_ventes']) ?></p>
    </div>
</section>

<?php // --------------------------------------------------------------------------------------------- 8. Livreurs ?>
<section class="rapports-section" id="livreurs" aria-labelledby="titre-livreurs">
    <div class="section-titre">
        <h2 id="titre-livreurs">Livreurs</h2>
        <a href="<?= e($detail('livreurs')) ?>" class="bouton bouton-petit bouton-contour non-imprime">Détail</a>
    </div>
    <?php if (!$liv['lignes']): ?>
        <div class="carte"><p class="discret">Aucun livreur dans cette boutique.</p></div>
    <?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead><tr><th>Livreur</th><th class="num">Livrées</th><th class="num">Échecs</th><th class="num">Encaissé (période)</th><th class="num">Reversé (période)</th><th class="num">Reste à reverser à ce jour</th></tr></thead>
            <tbody>
                <?php foreach ($liv['lignes'] as $x): ?>
                <tr<?= $x['reste'] >= 0.005 ? ' class="ligne-alerte"' : '' ?>>
                    <td class="principal"><?= e($x['livreur']) ?><small><?= e($x['devise']) ?></small></td>
                    <td data-libelle="Livrées (période)" class="num"><?= nombre($x['livrees']) ?></td>
                    <td data-libelle="Échecs (période)" class="num"><?= nombre($x['echecs']) ?></td>
                    <td data-libelle="Encaissé (période)" class="num"><?= argent($x['encaisse_periode'], $x['devise']) ?></td>
                    <td data-libelle="Reversé (période)" class="num"><?= argent($x['reverse_periode'], $x['devise']) ?></td>
                    <td data-libelle="Reste à reverser à ce jour" class="num gras"><?= argent($x['reste'], $x['devise']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><td class="principal">Total</td><td data-libelle="Livrées" class="num"><?= nombre($liv['livrees']) ?></td><td data-libelle="Échecs" class="num"><?= nombre($liv['echecs']) ?></td>
                    <td data-libelle="Encaissé" class="num"><?= e(Rapport::texteDevises($liv['encaisse_par_devise'])) ?></td>
                    <td data-libelle="Reversé" class="num"><?= e(Rapport::texteDevises($liv['reverse_par_devise'])) ?></td>
                    <td data-libelle="Reste à reverser" class="num"><?= e(Rapport::texteDevises($liv['reste_par_devise'])) ?></td></tr>
            </tfoot>
        </table>
    </div>
    <?php endif; ?>
    <p class="rapports-definition espace-haut"><?= e($def['livreurs']) ?></p>
</section>

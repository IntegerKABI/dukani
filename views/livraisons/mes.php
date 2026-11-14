<?php
/**
 * Espace du livreur : ses missions seulement, et l'argent qu'il doit encore reverser à la boutique.
 * Variables : $groupes (['en_cours' => […], 'aujourdhui' => […], 'plus_tard' => […], 'a_encaisser' => […], 'terminees' => […]],
 * lignes de Livraison::duLivreur()), $restes (['USD' => …, 'CDF' => …] : reste à reverser), $reversements (ses 5 derniers).
 */
$titres = [
    'en_cours' => ['En cours', 'Les articles sont avec vous.'],
    'aujourdhui' => ['À faire aujourd\'hui', ''],
    'a_encaisser' => ['Livrées, à encaisser', 'Remises au client, mais pas entièrement payées.'],
    'plus_tard' => ['Plus tard', ''],
    'terminees' => ['Terminées récemment', ''],
];
$a_faire = count($groupes['en_cours']) + count($groupes['aujourdhui']);
$doit = array_filter($restes, fn($montant) => $montant > 0.004);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Mes livraisons</h1>
        <p class="page-sous-titre"><?= $a_faire ? e(pluriel($a_faire, 'livraison à faire', 'livraisons à faire')) : 'Rien à livrer pour l\'instant' ?></p>
    </div>
</div>

<div class="tuiles espace-bas">
    <?php foreach ($restes as $devise => $montant): ?>
    <div class="tuile<?= $montant > 0.004 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> À reverser · <?= e($devise) ?></span>
        <span class="tuile-valeur"><?= argent($montant, $devise) ?></span>
        <span class="tuile-detail"><?= $montant > 0.004 ? 'à remettre à la boutique' : 'rien à reverser' ?></span>
    </div>
    <?php endforeach; ?>
</div>

<?php if (!array_filter($groupes)): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune livraison', 'vide_texte' => 'Les livraisons que la boutique vous confie apparaîtront ici.', 'vide_icone' => 'camion']); ?>
<?php endif; ?>

<?php foreach ($titres as $cle => [$titre, $sous_titre]): ?>
    <?php if (!$groupes[$cle]) { continue; } ?>
    <div class="section-titre"><h2><?= e($titre) ?> <span class="compteur"><?= count($groupes[$cle]) ?></span></h2></div>
    <?php if ($sous_titre !== ''): ?><p class="discret petit"><?= e($sous_titre) ?></p><?php endif; ?>
    <div class="carte carte-sans-marge">
        <ul class="liste-lignes livraisons-missions">
            <?php foreach ($groupes[$cle] as $l): ?>
            <?php $lieu = Livraison::lieu($l) ?: $l['adresse']; ?>
            <li>
                <a href="<?= e(url('ma-livraison', ['id' => $l['id']])) ?>">
                    <span class="ligne-texte">
                        <strong><?= e($l['client_nom']) ?></strong>
                        <span><?= e($lieu) ?><?php if ($l['date_prevue'] && $cle !== 'terminees'): ?> · <?= e(Livraison::datePrevue($l['date_prevue'])) ?><?php endif; ?></span>
                        <span><?= etiquette_statut('livraison', $l['statut']) ?> <?= e($l['vente_numero']) ?></span>
                    </span>
                    <?php if ($l['vente_statut'] !== 'annulee' && (float) $l['reste'] > 0.004 && $l['statut'] !== 'retour'): ?>
                    <span class="ligne-valeur"><?= argent($l['reste'], $l['devise']) ?><span>à encaisser</span></span>
                    <?php elseif ($l['statut'] === 'livree'): ?>
                    <span class="ligne-valeur texte-succes">Payée</span>
                    <?php endif; ?>
                    <?= icone('chevron-droit', 18) ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>

<?php if ($reversements): ?>
<div class="section-titre"><h2>Mes derniers reversements</h2></div>
<div class="carte">
    <ul class="liste-lignes">
        <?php foreach ($reversements as $r): ?>
        <li>
            <span class="ligne-texte"><strong><?= e(date_courte($r['date_reversement'])) ?></strong><span>Reçu par <?= e($r['recu_par_nom'] ?? 'la boutique') ?></span></span>
            <span class="ligne-valeur"><?= argent($r['montant'], $r['devise']) ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php elseif ($doit): ?>
<p class="discret petit espace-haut">Remettez cet argent à la boutique : elle enregistrera votre reversement.</p>
<?php endif; ?>

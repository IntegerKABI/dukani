<?php
/**
 * Liste des fournisseurs.
 * Variables : $fournisseurs (lignes de Fournisseur::lister, avec « appros »), $dettes [fournisseur_id => ['USD' => reste, …]]
 *             (vide sans appros.voir), $recherche (string), $archives (bool : onglet « Archivés »),
 *             $comptes ['actifs', 'archives'], $pagination.
 */
$lien_onglet = fn(bool $archive) => url('fournisseurs', array_filter(['etat' => $archive ? 'archives' : null, 'q' => $recherche]));
$voir_appros = peut('appros.voir');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Fournisseurs</h1>
        <p class="page-sous-titre"><?= pluriel($comptes['actifs'], 'fournisseur', 'fournisseurs') ?></p>
    </div>
    <?php if (peut('fournisseurs.gerer')): ?>
    <div class="page-actions">
        <a href="<?= e(url('fournisseur-nouveau')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouveau fournisseur</a>
    </div>
    <?php endif; ?>
</div>

<nav class="onglets" aria-label="Fournisseurs actifs ou archivés">
    <a href="<?= e($lien_onglet(false)) ?>"<?= !$archives ? ' class="actif" aria-current="page"' : '' ?>>Actifs <span class="compteur"><?= nombre($comptes['actifs']) ?></span></a>
    <a href="<?= e($lien_onglet(true)) ?>"<?= $archives ? ' class="actif" aria-current="page"' : '' ?>>Archivés <span class="compteur"><?= nombre($comptes['archives']) ?></span></a>
</nav>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'fournisseurs', 'recherche' => $recherche, 'placeholder' => 'Nom, téléphone ou adresse',
                               'params' => ['etat' => $archives ? 'archives' : null]]); ?>
</div>

<?php if ($recherche !== ''): ?>
<p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'fournisseurs correspondent' : 'fournisseur correspond' ?> à « <?= e($recherche) ?> »
    <a href="<?= e(url('fournisseurs', array_filter(['etat' => $archives ? 'archives' : null]))) ?>">Effacer la recherche</a></p>
<?php endif; ?>

<?php if (!$fournisseurs): ?>
    <?php if ($recherche !== ''): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun fournisseur ne correspond', 'vide_texte' => 'Essayez un autre nom ou un autre numéro.']); ?>
    <?php elseif ($archives): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun fournisseur archivé', 'vide_icone' => 'archiver']); ?>
    <?php else: ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun fournisseur pour l\'instant', 'vide_icone' => 'fournisseurs',
                              'vide_texte' => 'Enregistrez ceux chez qui vous achetez : chaque approvisionnement leur sera rattaché, avec ce qu\'il reste à leur payer.',
                              'vide_action' => peut('fournisseurs.gerer') ? ['url' => url('fournisseur-nouveau'), 'libelle' => 'Nouveau fournisseur'] : null]); ?>
    <?php endif; ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Fournisseur</th><th>Téléphone</th><th>Adresse</th><th class="num">Achats</th><?php if ($voir_appros): ?><th class="num">Reste à payer</th><?php endif; ?></tr>
            </thead>
            <tbody>
                <?php foreach ($fournisseurs as $f): $dette = $dettes[(int) $f['id']] ?? []; ?>
                <tr<?= $archives ? ' class="ligne-inactive"' : '' ?>>
                    <td class="principal"><a href="<?= e(url('fournisseur', ['id' => $f['id']])) ?>"><?= e($f['nom']) ?></a></td>
                    <td data-libelle="Téléphone"><?= $f['telephone'] !== '' ? tel($f['telephone']) : '<span class="discret">—</span>' ?></td>
                    <td data-libelle="Adresse"><?= $f['adresse'] !== '' ? e($f['adresse']) : '<span class="discret">—</span>' ?></td>
                    <td data-libelle="Achats" class="num"><?= nombre($f['appros']) ?></td>
                    <?php if ($voir_appros): ?>
                    <td data-libelle="Reste à payer" class="num gras">
                        <?php if (!$dette): ?><span class="discret">—</span><?php endif; ?>
                        <?php foreach ($dette as $devise => $reste): ?>
                        <span class="<?= $reste > 0 ? 'texte-danger' : 'texte-succes' ?> sans-retour"><?= $reste > 0 ? argent($reste, $devise) : 'Avance ' . argent(-$reste, $devise) ?></span><?= count($dette) > 1 ? '<br>' : '' ?>
                        <?php endforeach; ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

<?php
/**
 * Liste des clients.
 * Variables : $clients (lignes de Client::lister, avec « ventes »), $soldes [client_id => ['USD' => reste, …]] (vide sans
 *             ventes.voir), $recherche (string), $archives (bool : onglet « Archivés »), $comptes ['actifs', 'archives'], $pagination.
 */
$lien_onglet = fn(bool $archive) => url('clients', array_filter(['etat' => $archive ? 'archives' : null, 'q' => $recherche]));
$voir_ventes = peut('ventes.voir');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Clients</h1>
        <p class="page-sous-titre"><?= pluriel($comptes['actifs'], 'client', 'clients') ?></p>
    </div>
    <?php if (peut('clients.gerer')): ?>
    <div class="page-actions">
        <a href="<?= e(url('client-nouveau')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouveau client</a>
    </div>
    <?php endif; ?>
</div>

<nav class="onglets" aria-label="Clients actifs ou archivés">
    <a href="<?= e($lien_onglet(false)) ?>"<?= !$archives ? ' class="actif" aria-current="page"' : '' ?>>Actifs <span class="compteur"><?= nombre($comptes['actifs']) ?></span></a>
    <a href="<?= e($lien_onglet(true)) ?>"<?= $archives ? ' class="actif" aria-current="page"' : '' ?>>Archivés <span class="compteur"><?= nombre($comptes['archives']) ?></span></a>
</nav>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'clients', 'recherche' => $recherche, 'placeholder' => 'Nom, téléphone, commune ou quartier',
                               'params' => ['etat' => $archives ? 'archives' : null]]); ?>
</div>

<?php if ($recherche !== ''): ?>
<p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'clients correspondent' : 'client correspond' ?> à « <?= e($recherche) ?> »
    <a href="<?= e(url('clients', array_filter(['etat' => $archives ? 'archives' : null]))) ?>">Effacer la recherche</a></p>
<?php endif; ?>

<?php if (!$clients): ?>
    <?php if ($recherche !== ''): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun client ne correspond', 'vide_texte' => 'Essayez un autre nom ou un autre numéro.']); ?>
    <?php elseif ($archives): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun client archivé', 'vide_icone' => 'archiver']); ?>
    <?php else: ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun client pour l\'instant', 'vide_icone' => 'clients',
                              'vide_texte' => 'Enregistrez vos clients fidèles et ceux que vous livrez : leur adresse sera reprise à chaque commande.',
                              'vide_action' => peut('clients.gerer') ? ['url' => url('client-nouveau'), 'libelle' => 'Nouveau client'] : null]); ?>
    <?php endif; ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Client</th><th>Téléphone</th><th>Commune, quartier</th><th class="num">Ventes</th><?php if ($voir_ventes): ?><th class="num">Reste dû</th><?php endif; ?></tr>
            </thead>
            <tbody>
                <?php foreach ($clients as $c):
                    $lieu = implode(', ', array_filter([$c['commune'], $c['quartier']], fn($x) => $x !== ''));
                    $solde = $soldes[(int) $c['id']] ?? [];
                    ?>
                <tr<?= $archives ? ' class="ligne-inactive"' : '' ?>>
                    <td class="principal"><a href="<?= e(url('client', ['id' => $c['id']])) ?>"><?= e($c['nom']) ?></a></td>
                    <td data-libelle="Téléphone"><?= $c['telephone'] !== '' ? tel($c['telephone']) : '<span class="discret">—</span>' ?></td>
                    <td data-libelle="Commune, quartier"><?= $lieu !== '' ? e($lieu) : '<span class="discret">—</span>' ?></td>
                    <td data-libelle="Ventes" class="num"><?= nombre($c['ventes']) ?></td>
                    <?php if ($voir_ventes): ?>
                    <td data-libelle="Reste dû" class="num gras">
                        <?php if (!$solde): ?><span class="discret">—</span><?php endif; ?>
                        <?php foreach ($solde as $devise => $reste): ?>
                        <span class="<?= $reste > 0 ? 'texte-danger' : 'texte-succes' ?> sans-retour"><?= $reste > 0 ? argent($reste, $devise) : 'Avoir ' . argent(-$reste, $devise) ?></span><?= count($solde) > 1 ? '<br>' : '' ?>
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

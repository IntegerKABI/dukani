<?php
/**
 * Liste des dépenses. Variables : $depenses (lignes avec « categorie »), $totaux ([devise => montant, paye, reste, nombre],
 * annulées exclues), $comptes ([statut => n]), $categories (id, nom), $categorie_id (int, 0 = toutes), $statut (?string),
 * $periode (periode_saisie()), $recherche (string), $pagination.
 */
$filtres_actifs = array_filter(['categorie_id' => $categorie_id, 'statut' => $statut, 'q' => $recherche]
    + ($periode['cle'] === 'libre' ? ['du' => $periode['du'], 'au' => $periode['au']] : ['periode' => $periode['cle']]));
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Dépenses</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'dépense', 'dépenses') ?> · <?= e(mb_strtolower($periode['libelle'])) ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('depenses', $filtres_actifs + ['export' => 'csv'])) ?>" class="bouton bouton-contour" data-sans-chargement download><?= icone('export', 18) ?> Exporter (CSV)</a>
        <?php if (peut('depenses.gerer')): ?>
        <a href="<?= e(url('depense-categories')) ?>" class="bouton bouton-contour"><?= icone('etiquette', 18) ?> Catégories</a>
        <a href="<?= e(url('depense-nouvelle')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvelle dépense</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($totaux): ?>
<div class="tuiles">
    <?php foreach ($totaux as $devise => $t): ?>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('depenses', 16) ?> Dépenses en <?= e($devise) ?></span>
        <span class="tuile-valeur"><?= argent($t['montant'], $devise) ?></span>
        <span class="tuile-detail"><?= pluriel($t['nombre'], 'dépense', 'dépenses') ?> · payé <?= argent($t['paye'], $devise) ?></span>
    </div>
    <div class="tuile<?= $t['reste'] > 0.004 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle">Reste à payer en <?= e($devise) ?></span>
        <span class="tuile-valeur"><?= argent($t['reste'], $devise) ?></span>
        <span class="tuile-detail"><?= $t['reste'] > 0.004 ? 'charges constatées, pas encore réglées' : 'tout est réglé' ?></span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'depenses', 'recherche' => $recherche, 'placeholder' => 'Bénéficiaire ou motif',
                                 'params' => array_diff_key($filtres_actifs, ['q' => 1])]); ?>
    <form method="get" action="<?= e(base_url()) ?>" class="rangee">
        <input type="hidden" name="page" value="depenses">
        <?php if ($statut): ?><input type="hidden" name="statut" value="<?= e($statut) ?>"><?php endif; ?>
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <select class="outils-filtre" name="categorie_id" aria-label="Catégorie" data-envoi-auto>
            <option value="">Toutes les catégories</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $categorie_id ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="outils-filtre" name="periode" aria-label="Période" data-envoi-auto>
            <?php foreach (PERIODES as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= $periode['cle'] === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
            <?php if ($periode['cle'] === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
        </select>
        <noscript><button class="bouton bouton-contour">Filtrer</button></noscript>
    </form>
    <?php partiel('_filtres', ['filtres' => statuts('charge'), 'comptes' => $comptes, 'filtre_actif' => $statut, 'filtres_tous' => 'Toutes',
                               'lien_filtre' => fn(?string $cle) => url('depenses', array_filter(['statut' => $cle] + array_diff_key($filtres_actifs, ['statut' => 1])))]); ?>
</div>

<?php $periode_page = 'depenses'; $periode_params = ['categorie_id' => $categorie_id, 'statut' => $statut, 'q' => $recherche]; require dirname(__DIR__) . '/caisse/_periode.php'; ?>

<?php if (!$depenses): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune dépense', 'vide_texte' => 'Aucune dépense ne correspond à cette période et à ces filtres.', 'vide_icone' => 'depenses',
                            'vide_action' => peut('depenses.gerer') ? ['url' => url('depense-nouvelle'), 'libelle' => 'Nouvelle dépense'] : null]); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Dépense</th><th>Date</th><th>Catégorie</th><th>Statut</th><th class="num">Montant</th><th class="num">Reste à payer</th></tr>
        </thead>
        <tbody>
            <?php foreach ($depenses as $d): $reste = Depense::reste($d); ?>
            <tr<?= $d['statut'] === 'annulee' ? ' class="ligne-inactive"' : '' ?>>
                <td class="principal"><a href="<?= e(url('depense', ['id' => $d['id']])) ?>"><?= e($d['motif']) ?></a><?php if ($d['beneficiaire'] !== ''): ?><small><?= e($d['beneficiaire']) ?></small><?php endif; ?></td>
                <td data-libelle="Date"><?= e(date_courte($d['date_depense'])) ?></td>
                <td data-libelle="Catégorie"><?= e($d['categorie'] ?? '—') ?></td>
                <td data-libelle="Statut"><?= etiquette_statut('charge', $d['statut']) ?></td>
                <td data-libelle="Montant" class="num gras"><?= argent($d['montant'], $d['devise']) ?></td>
                <td data-libelle="Reste à payer" class="num<?= $reste > 0.004 ? ' texte-danger' : '' ?>"><?= $d['statut'] === 'annulee' ? '—' : argent($reste, $d['devise']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

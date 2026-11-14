<?php
/**
 * Journal de tous les mouvements de stock.
 * Variables : $mouvements (StockEtat::mouvements), $recherche (string), $type (?string, clé de Stock::TYPES),
 *             $periode (?array de periode_saisie()), $pagination, $couts (bool : couts.voir).
 */
$onglet_actif = 'stock-mouvements';
$avec_article = true;
$params = array_filter(['q' => $recherche, 'type' => $type, 'periode' => ($periode['cle'] ?? '') !== 'libre' ? ($periode['cle'] ?? null) : null]);
if (($periode['cle'] ?? '') === 'libre') {
    $params += ['du' => $periode['du'], 'au' => $periode['au']];
}
$filtre_en_cours = $recherche !== '' || $type !== null || $periode !== null;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Mouvements de stock</h1>
        <p class="page-sous-titre">Chaque entrée, réservation, sortie, retour ou correction, avec sa date, son motif, son auteur et l'opération liée.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('stock-mouvements', $params + ['export' => 'csv'])) ?>" class="bouton bouton-contour" data-sans-chargement><?= icone('export', 18) ?> Exporter</a>
        <?php if (peut('stock.ajuster')): ?>
        <a href="<?= e(url('stock-ajuster')) ?>" class="bouton bouton-contour"><?= icone('moins', 18) ?> Perte ou ajustement</a>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'stock-mouvements', 'recherche' => $recherche, 'placeholder' => 'Article ou motif',
                                 'params' => array_diff_key($params, ['q' => 1])]); ?>
    <form method="get" action="<?= e(base_url()) ?>" class="stock-filtres">
        <input type="hidden" name="page" value="stock-mouvements">
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <select class="outils-filtre" name="type" aria-label="Type de mouvement" data-envoi-auto>
            <option value="">Tous les types</option>
            <?php foreach (Stock::TYPES as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= $type === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="outils-filtre" name="periode" aria-label="Période" data-envoi-auto>
            <option value="">Toutes les dates</option>
            <?php foreach (PERIODES as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= ($periode['cle'] ?? '') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
            <?php if (($periode['cle'] ?? '') === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
        </select>
    </form>
</div>

<?php if (!$mouvements): ?>
    <?php partiel('_vide', ['vide_titre' => $filtre_en_cours ? 'Aucun mouvement ne correspond' : 'Aucun mouvement de stock', 'vide_icone' => 'stock',
                            'vide_texte' => $filtre_en_cours ? 'Modifiez la recherche, le type ou la période.' : 'Les réceptions, ventes, retours et corrections apparaîtront ici.']); ?>
    <?php if ($filtre_en_cours): ?><p class="centre espace-haut"><a href="<?= e(url('stock-mouvements')) ?>">Effacer les filtres</a></p><?php endif; ?>
<?php else: ?>
    <p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'mouvements' : 'mouvement' ?><?= $type !== null ? ' · ' . e(mb_strtolower(Stock::TYPES[$type])) : '' ?><?= $periode ? ' · ' . e(mb_strtolower($periode['libelle'])) : '' ?>
        <?php if ($filtre_en_cours): ?><a href="<?= e(url('stock-mouvements')) ?>">Effacer les filtres</a><?php endif; ?></p>
    <?php require __DIR__ . '/_mouvements.php'; ?>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

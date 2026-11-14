<?php
/**
 * Tableau de mouvements de stock (inclus par stock/variante et stock/mouvements : require __DIR__ . '/_mouvements.php').
 * Variables attendues : $mouvements (StockEtat::mouvements), $couts (bool : couts.voir),
 *                       $avec_article (bool : afficher la colonne de l'article, inutile sur la fiche d'une variante).
 */
$stock_tons = ['entree' => 'succes', 'retour' => 'violet', 'reservation' => 'info', 'liberation' => 'neutre', 'sortie' => 'accent',
               'inventaire' => 'alerte', 'perte' => 'danger', 'dommage' => 'danger', 'ajustement' => 'alerte'];
$stock_signe = fn(int $n) => $n > 0 ? '+' . nombre($n) : ($n < 0 ? '−' . nombre(abs($n)) : '0');
?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Date</th><?php if (!empty($avec_article)): ?><th>Article</th><?php endif; ?><th>Type</th><th class="num">Quantité</th><th class="num">Stock après</th>
                <th>Motif et opération</th><th>Auteur</th><?php if ($couts): ?><th class="num">Coût unitaire</th><?php endif; ?></tr>
        </thead>
        <tbody>
            <?php foreach ($mouvements as $m): $op = $m['operation']; ?>
            <tr>
                <td class="principal"><?= e(date_heure($m['cree_le'])) ?></td>
                <?php if (!empty($avec_article)): ?>
                <td data-libelle="Article"><a href="<?= e(url('stock-variante', ['id' => $m['variante_id']])) ?>"><?= e($m['libelle']) ?></a><small>Réf. <?= e($m['reference']) ?></small></td>
                <?php endif; ?>
                <td data-libelle="Type"><?= etiquette(Stock::TYPES[$m['type']] ?? $m['type'], $stock_tons[$m['type']] ?? 'neutre') ?></td>
                <td data-libelle="Quantité" class="num gras<?= (int) $m['quantite'] > 0 ? ' texte-succes' : ((int) $m['quantite'] < 0 ? ' texte-danger' : '') ?>">
                    <?php if ((int) $m['quantite'] !== 0 || (int) $m['effet_reserve'] === 0): ?><?= e($stock_signe((int) $m['quantite'])) ?><?php endif; ?>
                    <?php if ((int) $m['effet_reserve'] !== 0): ?><small>réservé <?= e($stock_signe((int) $m['effet_reserve'])) ?></small><?php endif; ?></td>
                <td data-libelle="Stock après" class="num"><?= nombre($m['physique_apres']) ?><?php if ((int) $m['reserve_apres'] > 0): ?><small>dont <?= nombre($m['reserve_apres']) ?> <?= (int) $m['reserve_apres'] > 1 ? 'réservés' : 'réservé' ?></small><?php endif; ?></td>
                <td data-libelle="Motif et opération"><?= $m['motif'] !== '' ? e($m['motif']) : '<span class="discret">Sans motif</span>' ?>
                    <small><?php if ($op['page'] !== null && peut($op['permission'])): ?><a href="<?= e(url($op['page'], ['id' => $op['id']])) ?>"><?= e($op['libelle']) ?></a><?php else: ?><?= e($op['libelle']) ?><?php endif; ?></small></td>
                <td data-libelle="Auteur"><?= $m['auteur'] !== null ? e($m['auteur']) : '<span class="discret">—</span>' ?></td>
                <?php if ($couts): ?>
                <td data-libelle="Coût unitaire" class="num"><?= $m['cout_unitaire'] !== null ? argent(round((float) $m['cout_unitaire'], 2)) : '<span class="discret">—</span>' ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

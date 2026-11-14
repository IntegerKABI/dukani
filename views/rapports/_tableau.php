<?php
/**
 * Un tableau d'un rapport détaillé, avec sa définition, ses totaux et son export CSV.
 * Variables : $tableau (élément de Rapport::detail() : cle, titre, aide, colonnes, lignes, vide), $type, $params_periode,
 *             $rapports_cellule (fn(array $colonne, array $ligne): string, définie dans detail.php).
 * Les totaux portent sur TOUTES les lignes, même quand l'écran n'en montre que les premières (Rapport::LIGNES_ECRAN).
 */
$tb_colonnes = array_values(array_filter($tableau['colonnes'], fn($c) => empty($c['csv_seul'])));
$tb_total = count($tableau['lignes']);
$tb_lignes = array_slice($tableau['lignes'], 0, Rapport::LIGNES_ECRAN);
$tb_totaux = Rapport::totaux($tableau);
$tb_numeriques = ['entier', 'montant', 'principal', 'taux'];
$tb_csv = url('rapport', ['type' => $type] + $params_periode + ['export' => 'csv', 'tableau' => $tableau['cle']]);
?>
<section class="rapports-section" id="<?= e($tableau['cle']) ?>" aria-labelledby="titre-<?= e($tableau['cle']) ?>">
    <div class="section-titre">
        <h2 id="titre-<?= e($tableau['cle']) ?>"><?= e($tableau['titre']) ?> <span class="compteur"><?= nombre($tb_total) ?></span></h2>
        <?php if ($tb_total): ?>
        <a href="<?= e($tb_csv) ?>" class="bouton bouton-petit bouton-contour non-imprime" data-sans-chargement download><?= icone('export', 16) ?> Exporter en CSV</a>
        <?php endif; ?>
    </div>
    <?php if (!empty($tableau['aide'])): ?><p class="rapports-definition espace-bas"><?= e($tableau['aide']) ?></p><?php endif; ?>

    <?php if (!$tb_total): ?>
        <div class="carte"><p class="discret"><?= e($tableau['vide'] ?? 'Aucune ligne.') ?></p></div>
    <?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr>
                    <?php foreach ($tb_colonnes as $tb_c): ?>
                    <th<?= in_array($tb_c['format'], $tb_numeriques, true) ? ' class="num"' : '' ?>><?= e($tb_c['titre']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tb_lignes as $tb_l): ?>
                <tr<?= !empty($tb_l['alerte']) ? ' class="ligne-alerte"' : '' ?>>
                    <?php foreach ($tb_colonnes as $tb_i => $tb_c): ?>
                    <?php if ($tb_i === 0): ?>
                    <td class="principal"><?= $rapports_cellule($tb_c, $tb_l) ?></td>
                    <?php else: ?>
                    <td data-libelle="<?= e($tb_c['titre']) ?>"<?= in_array($tb_c['format'], $tb_numeriques, true) ? ' class="num"' : '' ?>><?= $rapports_cellule($tb_c, $tb_l) ?></td>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($tb_totaux): ?>
            <tfoot>
                <tr>
                    <?php foreach ($tb_colonnes as $tb_i => $tb_c): ?>
                    <?php if ($tb_i === 0): ?>
                    <td class="principal">Total<?= $tb_total > 1 ? ' des ' . nombre($tb_total) . ' lignes' : '' ?></td>
                    <?php elseif (!isset($tb_totaux[$tb_c['cle']])): ?>
                    <td></td>
                    <?php else: $tb_valeur = $tb_totaux[$tb_c['cle']]; ?>
                    <td data-libelle="<?= e($tb_c['titre']) ?>" class="num"><?= e(is_array($tb_valeur) ? Rapport::texteDevises($tb_valeur)
                        : ($tb_c['format'] === 'principal' ? argent($tb_valeur, devise_principale()) : nombre($tb_valeur))) ?></td>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <?php if ($tb_total > count($tb_lignes)): ?>
    <p class="liste-resume espace-haut">Les <?= nombre(count($tb_lignes)) ?> premières lignes sur <?= nombre($tb_total) ?> sont affichées ; les totaux et
        <a href="<?= e($tb_csv) ?>" data-sans-chargement download>l'export CSV</a> les contiennent toutes.</p>
    <?php endif; ?>
    <?php endif; ?>
</section>

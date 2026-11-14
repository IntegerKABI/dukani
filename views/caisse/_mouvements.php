<?php
/**
 * Tableau de mouvements de caisse (vue d'ensemble et journal). Lecture seule.
 * Variables attendues : $lignes_mouvements (lignes de Caisse::journal ou Caisse::derniersMouvements), $justificatifs
 * ([mouvement_id => piece_id]), $avec_caisse (bool : colonne « Caisse »), $avec_solde (bool : colonne « Solde », clé « solde »
 * de chaque ligne), $pied (facultatif : ['entrees' => …, 'sorties' => …, 'solde' => …, 'devise' => …] pour la ligne de totaux).
 */
$colonnes_avant_montants = 3 + (int) !empty($avec_caisse);
?>
<div class="tableau-cadre">
    <table class="tableau tableau-compact">
        <thead>
            <tr>
                <th>Date</th>
                <?php if (!empty($avec_caisse)): ?><th>Caisse</th><?php endif; ?>
                <th>Nature</th>
                <th>Motif et opération liée</th>
                <th class="num">Entrée</th>
                <th class="num">Sortie</th>
                <?php if (!empty($avec_solde)): ?><th class="num">Solde</th><?php endif; ?>
                <th>Auteur</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lignes_mouvements as $m): $lien = Caisse::lienOrigine($m); ?>
            <tr>
                <td class="principal"><?= e(date_heure($m['date_operation'])) ?></td>
                <?php if (!empty($avec_caisse)): ?><td data-libelle="Caisse"><?= e($m['caisse']) ?></td><?php endif; ?>
                <td data-libelle="Nature"><?= e(Tresorerie::NATURES[$m['nature']] ?? $m['nature']) ?></td>
                <td data-libelle="Motif">
                    <?= e($m['motif'] !== '' ? $m['motif'] : '—') ?>
                    <?php if ($lien || isset($justificatifs[$m['id']])): ?>
                    <small>
                        <?php if ($lien && $lien['url']): ?><a href="<?= e($lien['url']) ?>"><?= e($lien['libelle']) ?></a>
                        <?php elseif ($lien): ?><?= e($lien['libelle']) ?><?php endif; ?>
                        <?php if (isset($justificatifs[$m['id']])): ?>
                        <a href="<?= e(Depot::url((int) $justificatifs[$m['id']])) ?>" target="_blank" rel="noopener" data-sans-chargement><?= icone('piece', 16) ?> Justificatif</a>
                        <?php endif; ?>
                    </small>
                    <?php endif; ?>
                </td>
                <td data-libelle="Entrée" class="num texte-succes"><?= $m['sens'] === 'entree' ? argent($m['montant'], $m['devise']) : '' ?></td>
                <td data-libelle="Sortie" class="num texte-danger"><?= $m['sens'] === 'sortie' ? argent($m['montant'], $m['devise']) : '' ?></td>
                <?php if (!empty($avec_solde)): ?><td data-libelle="Solde" class="num gras"><?= argent($m['solde'], $m['devise']) ?></td><?php endif; ?>
                <td data-libelle="Auteur"><?= e($m['auteur'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <?php if (!empty($pied)): ?>
        <tfoot>
            <tr>
                <td class="principal" colspan="<?= $colonnes_avant_montants ?>">Totaux des lignes affichées</td>
                <td data-libelle="Entrées" class="num"><?= argent($pied['entrees'], $pied['devise']) ?></td>
                <td data-libelle="Sorties" class="num"><?= argent($pied['sorties'], $pied['devise']) ?></td>
                <?php if (!empty($avec_solde)): ?><td data-libelle="Solde en fin de période" class="num"><?= argent($pied['solde'], $pied['devise']) ?></td><?php endif; ?>
                <td></td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>
</div>

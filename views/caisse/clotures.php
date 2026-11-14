<?php
/**
 * Historique des clôtures de caisse. Variables : $caisses (toutes), $caisse (filtre en cours, ou null), $clotures
 * (lignes avec caisse, devise, auteur), $pagination.
 */
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Clôtures de caisse</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'clôture enregistrée', 'clôtures enregistrées') ?><?= $caisse ? ' · ' . e($caisse['nom']) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if (peut('caisse.cloturer')): ?>
        <a href="<?= e(url('caisse-cloture', $caisse && $caisse['actif'] ? ['caisse_id' => $caisse['id']] : [])) ?>" class="bouton"><?= icone('cadenas', 18) ?> Clôturer la journée</a>
        <?php endif; ?>
    </div>
</div>

<?php $onglet = 'clotures'; require __DIR__ . '/_onglets.php'; ?>

<form method="get" action="<?= e(base_url()) ?>" class="outils">
    <input type="hidden" name="page" value="caisse-clotures">
    <select class="outils-filtre" name="caisse_id" aria-label="Caisse ou compte" data-envoi-auto>
        <option value="">Toutes les caisses</option>
        <?php foreach ($caisses as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= $caisse && (int) $c['id'] === (int) $caisse['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><button class="bouton bouton-contour">Filtrer</button></noscript>
</form>

<?php if (!$clotures): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune clôture', 'vide_texte' => 'Chaque soir, comptez la caisse et clôturez la journée : les écarts se voient tout de suite.', 'vide_icone' => 'caisse']); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Journée</th><th>Caisse</th><th class="num">Solde théorique</th><th class="num">Montant compté</th><th class="num">Écart</th><th>Justification</th><th>Par</th></tr>
        </thead>
        <tbody>
            <?php foreach ($clotures as $cl): $ecart = (float) $cl['ecart']; ?>
            <tr<?= abs($ecart) >= 0.005 ? ' class="ligne-alerte"' : '' ?>>
                <td class="principal"><a href="<?= e(url('caisse-journal', ['caisse_id' => $cl['caisse_id'], 'du' => $cl['date_cloture'], 'au' => $cl['date_cloture']])) ?>"><?= e(date_courte($cl['date_cloture'])) ?></a></td>
                <td data-libelle="Caisse"><?= e($cl['caisse']) ?></td>
                <td data-libelle="Solde théorique" class="num"><?= argent($cl['solde_theorique'], $cl['devise']) ?></td>
                <td data-libelle="Montant compté" class="num gras"><?= argent($cl['montant_compte'], $cl['devise']) ?></td>
                <td data-libelle="Écart" class="num">
                    <?php if (abs($ecart) < 0.005): ?><?= etiquette('Aucun', 'succes') ?>
                    <?php else: ?><span class="<?= $ecart > 0 ? 'texte-alerte' : 'texte-danger' ?> gras"><?= $ecart > 0 ? '+' : '−' ?> <?= argent(abs($ecart), $cl['devise']) ?></span><small><?= $ecart > 0 ? 'excédent' : 'manque' ?></small><?php endif; ?>
                </td>
                <td data-libelle="Justification"><?= e($cl['justification'] !== '' ? $cl['justification'] : '—') ?></td>
                <td data-libelle="Par"><?= e($cl['auteur'] ?? '—') ?><small><?= e(date_heure($cl['cree_le'])) ?></small></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

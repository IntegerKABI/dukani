<?php
/**
 * Liste des agents. Variables : $agents (lignes avec « avances_libres » et « restes » : [devise => montant]),
 * $comptes (['actifs' => n, 'inactifs' => n]), $recherche (string), $etat (?string : 'actifs' | 'inactifs').
 */
$montants = fn(array $par_devise) => $par_devise
    ? implode(' · ', array_map(fn($devise, $montant) => argent($montant, $devise), array_keys($par_devise), $par_devise)) : '—';
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Agents</h1>
        <p class="page-sous-titre"><?= pluriel($comptes['actifs'], 'agent actif', 'agents actifs') ?> · rémunérations, avances et soldes restants</p>
    </div>
    <div class="page-actions">
        <?php if (peut('agents.gerer')): ?>
        <a href="<?= e(url('agent-nouveau')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvel agent</a>
        <?php endif; ?>
    </div>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'agents', 'recherche' => $recherche, 'placeholder' => 'Nom, fonction ou téléphone', 'params' => ['etat' => $etat]]); ?>
    <?php partiel('_filtres', ['filtres' => ['actifs' => 'Actifs', 'inactifs' => 'Désactivés'], 'comptes' => $comptes, 'filtre_actif' => $etat,
                               'lien_filtre' => fn(?string $cle) => url('agents', array_filter(['etat' => $cle, 'q' => $recherche]))]); ?>
</div>

<?php if (!$agents): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucun agent', 'vide_texte' => $recherche !== '' || $etat ? 'Aucun agent ne correspond à cette recherche.' : 'Enregistrez les personnes qui travaillent pour la boutique pour suivre leurs rémunérations et leurs avances.',
                            'vide_icone' => 'agents', 'vide_action' => peut('agents.gerer') ? ['url' => url('agent-nouveau'), 'libelle' => 'Nouvel agent'] : null]); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Agent</th><th>Fonction</th><th class="num">Rémunération convenue</th><th class="num">Avances non imputées</th><th class="num">Reste à payer</th></tr>
        </thead>
        <tbody>
            <?php foreach ($agents as $a): ?>
            <tr<?= $a['actif'] ? '' : ' class="ligne-inactive"' ?>>
                <td class="principal"><a href="<?= e(url('agent', ['id' => $a['id']])) ?>"><?= e($a['nom']) ?></a><?php if (!$a['actif']): ?> <?= etiquette('Désactivé', 'neutre') ?><?php endif; ?>
                    <?php if ($a['telephone'] !== ''): ?><small><?= e(telephone_affiche($a['telephone'])) ?></small><?php endif; ?></td>
                <td data-libelle="Fonction"><?= e($a['fonction'] !== '' ? $a['fonction'] : '—') ?></td>
                <td data-libelle="Rémunération convenue" class="num"><?= (float) $a['remuneration_convenue'] > 0 ? argent($a['remuneration_convenue'], $a['devise']) : '—' ?>
                    <small><?= e(mb_strtolower(Agent::PERIODICITES[$a['periodicite']] ?? '')) ?></small></td>
                <td data-libelle="Avances non imputées" class="num<?= $a['avances_libres'] ? ' texte-alerte' : '' ?>"><?= $montants($a['avances_libres']) ?></td>
                <td data-libelle="Reste à payer" class="num gras<?= $a['restes'] ? ' texte-danger' : '' ?>"><?= $montants($a['restes']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

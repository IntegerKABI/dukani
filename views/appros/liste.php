<?php
/**
 * Liste des approvisionnements.
 * Variables : $appros (Appro::lister : numero, date_achat, fournisseur, statut, devise, total_du, total_refuse, reste_du, quantite_achetee,
 *             quantite_recue, quantite_refusee, reste_a_recevoir), $comptes (par statut), $synthese (Appro::synthese),
 *             $recherche (string), $statut (?string), $periode (?array de periode_saisie()), $pagination, $couts (bool : couts.voir).
 */
$params = array_filter(['q' => $recherche, 'periode' => $periode['cle'] ?? null], fn($v) => $v !== null && $v !== '' && $v !== 'libre');
if (($periode['cle'] ?? '') === 'libre') {
    $params += ['du' => $periode['du'], 'au' => $periode['au']];
}
$filtre_en_cours = $recherche !== '' || $statut !== null || $periode !== null;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Approvisionnements</h1>
        <p class="page-sous-titre">Achats, réceptions et règlements des fournisseurs.</p>
    </div>
    <div class="page-actions">
        <?php if (peut('appros.gerer')): ?>
        <a href="<?= e(url('appro-nouveau')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvel achat</a>
        <?php endif; ?>
    </div>
</div>

<div class="tuiles">
    <div class="tuile<?= $synthese['pieces_a_recevoir'] > 0 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone('camion', 16) ?> Reste à recevoir</span>
        <span class="tuile-valeur"><?= e(pluriel($synthese['pieces_a_recevoir'], 'pièce', 'pièces')) ?></span>
        <span class="tuile-detail">sur <?= e(pluriel($synthese['achats_a_recevoir'], 'achat', 'achats')) ?> en attente de réception</span>
    </div>
    <?php if ($couts): ?>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Reste dû aux fournisseurs</span>
        <?php if (!$synthese['reste_du']): ?>
        <span class="tuile-valeur"><?= argent(0) ?></span>
        <?php else: foreach ($synthese['reste_du'] as $devise => $montant): ?>
        <span class="tuile-valeur"><?= argent($montant, $devise) ?></span>
        <?php endforeach; endif; ?>
        <span class="tuile-detail"><?= e(pluriel($synthese['achats_a_payer'], 'achat', 'achats')) ?> à régler</span>
    </div>
    <?php endif; ?>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'appros', 'recherche' => $recherche, 'placeholder' => 'Numéro ou fournisseur',
                                 'params' => array_diff_key($params, ['q' => 1]) + ['statut' => $statut]]); ?>
    <form method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="page" value="appros">
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <?php if ($statut !== null): ?><input type="hidden" name="statut" value="<?= e($statut) ?>"><?php endif; ?>
        <select class="outils-filtre" name="periode" aria-label="Période de l'achat" data-envoi-auto>
            <option value="">Toutes les dates</option>
            <?php foreach (PERIODES as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= ($periode['cle'] ?? '') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
            <?php if (($periode['cle'] ?? '') === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
        </select>
    </form>
    <?php partiel('_filtres', ['filtres' => statuts('appro'), 'comptes' => $comptes, 'filtre_actif' => $statut,
                               'lien_filtre' => fn(?string $cle) => url('appros', array_filter(['statut' => $cle]) + $params)]); ?>
</div>

<?php if (!$appros): ?>
    <?php if ($filtre_en_cours): ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun achat ne correspond', 'vide_texte' => 'Modifiez la recherche, le statut ou la période.', 'vide_icone' => 'recherche']); ?>
        <p class="centre espace-haut"><a href="<?= e(url('appros')) ?>">Effacer les filtres</a></p>
    <?php else: ?>
        <?php partiel('_vide', ['vide_titre' => 'Aucun achat pour l\'instant', 'vide_icone' => 'appros',
                                'vide_texte' => 'Enregistrez un achat : le stock augmentera quand vous réceptionnerez les marchandises.',
                                'vide_action' => peut('appros.gerer') ? ['url' => url('appro-nouveau'), 'libelle' => 'Enregistrer un achat'] : null]); ?>
    <?php endif; ?>
<?php else: ?>
    <?php if ($filtre_en_cours): ?>
    <p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'achats' : 'achat' ?><?= $statut !== null ? ' · ' . e(mb_strtolower(libelle_statut('appro', $statut))) : '' ?><?= $periode ? ' · ' . e(mb_strtolower($periode['libelle'])) : '' ?>
        <a href="<?= e(url('appros')) ?>">Effacer les filtres</a></p>
    <?php endif; ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Achat</th><th>Fournisseur</th><th>Statut</th><th>Réception</th>
                    <?php if ($couts): ?><th class="num">Total</th><th class="num">Reste dû</th><?php endif; ?>
                    <th><span class="masque-visuel">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($appros as $a):
                    $traite = (int) $a['quantite_recue'] + (int) $a['quantite_refusee'];
                    $attendu = !in_array($a['statut'], ['brouillon', 'annule'], true); ?>
                <tr<?= $a['statut'] === 'annule' ? ' class="ligne-inactive"' : ($a['reste_a_recevoir'] > 0 && $a['statut'] === 'recu_partiel' ? ' class="ligne-alerte"' : '') ?>>
                    <td class="principal"><a href="<?= e(url('appro', ['id' => $a['id']])) ?>"><?= e($a['numero']) ?></a><small><?= e(date_courte($a['date_achat'])) ?></small></td>
                    <td data-libelle="Fournisseur"><?= $a['fournisseur'] !== null ? e($a['fournisseur']) : '<span class="discret">Non précisé</span>' ?></td>
                    <td data-libelle="Statut"><?= etiquette_statut('appro', $a['statut']) ?></td>
                    <td data-libelle="Réception" class="appros-reception">
                        <?php if (!$attendu): ?>
                            <span class="discret"><?= e(pluriel((int) $a['quantite_achetee'], 'pièce', 'pièces')) ?></span>
                        <?php else: ?>
                            <div class="progression">
                                <div class="progression-tete"><span><?= nombre($a['quantite_recue']) ?> / <?= nombre($a['quantite_achetee']) ?> reçues</span>
                                    <span><?= $a['reste_a_recevoir'] > 0 ? 'reste ' . nombre($a['reste_a_recevoir']) : 'complet' ?></span></div>
                                <progress class="<?= $a['reste_a_recevoir'] > 0 ? 'alerte' : 'succes' ?>" value="<?= $traite ?>" max="<?= max(1, (int) $a['quantite_achetee']) ?>"><?= nombre($a['quantite_recue']) ?> sur <?= nombre($a['quantite_achetee']) ?></progress>
                            </div>
                            <?php if ((int) $a['quantite_refusee'] > 0): ?><small class="texte-danger"><?= e(pluriel((int) $a['quantite_refusee'], 'refusée', 'refusées')) ?></small><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($couts): ?>
                    <td data-libelle="Total" class="num"><?= argent($a['total_du'], $a['devise']) ?><?php if ((float) $a['total_refuse'] > 0.004): ?><small>refusé déduit</small><?php endif; ?></td>
                    <td data-libelle="Reste dû" class="num gras<?= $a['reste_du'] > 0.004 && $attendu ? ' texte-danger' : '' ?>"><?= !$attendu ? '—' : ($a['reste_du'] > 0.004 ? argent($a['reste_du'], $a['devise']) : ($a['reste_du'] < -0.004 ? 'Avoir ' . argent(-$a['reste_du'], $a['devise']) : 'Soldé')) ?></td>
                    <?php endif; ?>
                    <td class="actions">
                        <?php if (in_array($a['statut'], Appro::RECEVABLES, true) && peut('appros.recevoir')): ?>
                        <a href="<?= e(url('appro-reception', ['id' => $a['id']])) ?>" class="bouton bouton-petit bouton-secondaire">Réceptionner</a>
                        <?php else: ?>
                        <a href="<?= e(url('appro', ['id' => $a['id']])) ?>" class="bouton bouton-petit bouton-contour">Ouvrir</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

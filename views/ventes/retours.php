<?php
/**
 * Retours de marchandises : ceux à contrôler d'abord.
 * Variables : $retours (lignes de Retour::lister), $recherche (string), $statut (?string : declare, controle ou null = tous),
 * $comptes ([statut => nombre]), $pagination.
 */
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('ventes')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Ventes</a>
        <h1>Retours</h1>
        <p class="page-sous-titre">Un article retourné ne revient en stock qu'après son contrôle. Pour déclarer un retour, ouvrez la vente concernée.</p>
    </div>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'retours', 'recherche' => $recherche, 'placeholder' => 'Numéro de vente, client ou téléphone',
                                 'params' => ['statut' => $statut ?? 'tous']]); ?>
    <?php partiel('_filtres', ['filtres' => ['declare' => 'À contrôler', 'controle' => 'Contrôlés'], 'comptes' => $comptes, 'filtre_actif' => $statut,
                               'lien_filtre' => fn(?string $cle): string => url('retours', array_filter(['statut' => $cle ?? 'tous', 'q' => $recherche]))]); ?>
</div>

<?php if (!$retours): ?>
    <?php partiel('_vide', $statut === 'declare' && $recherche === ''
        ? ['vide_titre' => 'Aucun retour à contrôler', 'vide_texte' => 'Les retours déclarés sur une vente ou après une livraison échouée apparaîtront ici.', 'vide_icone' => 'succes']
        : ['vide_titre' => 'Aucun retour ne correspond', 'vide_texte' => 'Essayez un autre filtre ou une autre recherche.']); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Vente</th><th>Déclaré le</th><th>Client</th><th>Motif</th><th class="num">Pièces</th><th>Statut</th><th><span class="masque-visuel">Actions</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($retours as $r): ?>
            <tr>
                <td class="principal"><a href="<?= e(url('retour', ['id' => $r['id']])) ?>">Retour sur <?= e($r['numero']) ?></a></td>
                <td data-libelle="Déclaré le"><?= e(date_courte($r['cree_le'])) ?><?php if ($r['declarant']): ?><small><?= e($r['declarant']) ?></small><?php endif; ?></td>
                <td data-libelle="Client"><?= $r['client_nom'] !== '' ? e($r['client_nom']) : '<span class="discret">Client au comptoir</span>' ?></td>
                <td data-libelle="Motif"><?= $r['motif'] !== '' ? e($r['motif']) : '<span class="discret">—</span>' ?><?php if ($r['livraison_id']): ?><small>Après une livraison</small><?php endif; ?></td>
                <td data-libelle="Pièces" class="num"><?= nombre($r['unites']) ?>
                    <?php if ($r['statut'] === 'controle'): ?><small><?= (int) $r['reintegrees'] ?> en stock · <?= (int) $r['endommagees'] ?> endommagée<?= (int) $r['endommagees'] > 1 ? 's' : '' ?></small><?php endif; ?></td>
                <td data-libelle="Statut"><?= etiquette_statut('retour', $r['statut']) ?></td>
                <td class="actions"><a href="<?= e(url('retour', ['id' => $r['id']])) ?>" class="bouton bouton-petit <?= $r['statut'] === 'declare' && peut('ventes.annuler') ? '' : 'bouton-contour' ?>"><?= $r['statut'] === 'declare' && peut('ventes.annuler') ? 'Contrôler' : 'Ouvrir' ?></a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

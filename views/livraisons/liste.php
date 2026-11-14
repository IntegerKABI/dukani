<?php
/**
 * Liste des livraisons (gérant).
 * Variables : $livraisons (lignes de Livraison::lister()), $statut (?string), $livreur_id (int, 0 = tous),
 * $livreurs (comptes livreurs de la boutique), $recherche (string), $comptes ([statut => n]), $pagination.
 */
$onglet = 'liste';
$total = array_sum($comptes);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Livraisons</h1>
        <p class="page-sous-titre"><?= e(pluriel($comptes['en_cours'] + $comptes['echec'], 'livraison en cours', 'livraisons en cours')) ?>
            · <?= e(pluriel($comptes['a_preparer'] + $comptes['prete'], 'à faire partir', 'à faire partir')) ?></p>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'livraisons', 'recherche' => $recherche, 'placeholder' => 'Client, téléphone, n° de commande, quartier',
                                 'params' => ['statut' => $statut, 'livreur' => $livreur_id ?: null]]); ?>
    <?php if ($livreurs): ?>
    <form method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="page" value="livraisons">
        <?php if ($statut): ?><input type="hidden" name="statut" value="<?= e($statut) ?>"><?php endif; ?>
        <?php if ($recherche !== ''): ?><input type="hidden" name="q" value="<?= e($recherche) ?>"><?php endif; ?>
        <select class="outils-filtre" name="livreur" data-envoi-auto aria-label="Filtrer par livreur">
            <option value="">Tous les livreurs</option>
            <?php foreach ($livreurs as $livreur): ?>
            <option value="<?= (int) $livreur['id'] ?>"<?= (int) $livreur['id'] === $livreur_id ? ' selected' : '' ?>><?= e($livreur['nom_complet']) ?><?= $livreur['actif'] ? '' : ' (inactif)' ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
    <?php partiel('_filtres', ['filtres' => statuts('livraison'), 'comptes' => $comptes, 'filtre_actif' => $statut, 'filtres_tous' => 'Toutes',
                               'lien_filtre' => fn(?string $cle) => url('livraisons', array_filter(['statut' => $cle, 'livreur' => $livreur_id ?: null, 'q' => $recherche]))]); ?>
</div>

<?php if (!$livraisons): ?>
    <?php partiel('_vide', $total === 0 && $recherche === '' && !$livreur_id
        ? ['vide_titre' => 'Aucune livraison pour l\'instant', 'vide_texte' => 'Une livraison se crée avec une vente « à livrer » : elle apparaîtra ici, à préparer.', 'vide_icone' => 'camion']
        : ['vide_titre' => 'Aucune livraison ne correspond', 'vide_texte' => 'Changez de statut, de livreur ou de recherche.', 'vide_icone' => 'camion']); ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Commande</th><th>Client</th><th>Commune · quartier</th><th>Livreur</th><th>Date prévue</th><th class="num">À encaisser</th><th>Statut</th><th><span class="masque-visuel">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php foreach ($livraisons as $l): ?>
                <tr>
                    <td class="principal"><a href="<?= e(url('livraison', ['id' => $l['id']])) ?>"><?= e($l['vente_numero']) ?></a></td>
                    <td data-libelle="Client"><?= e($l['client_nom']) ?><small><?= tel($l['telephone']) ?></small></td>
                    <td data-libelle="Lieu"><?= e(Livraison::lieu($l) ?: '—') ?></td>
                    <td data-libelle="Livreur"><?= $l['livreur_nom'] !== null ? e($l['livreur_nom']) : '<span class="texte-alerte">À affecter</span>' ?></td>
                    <td data-libelle="Date prévue"><?= e(Livraison::datePrevue($l['date_prevue']) ?: '—') ?></td>
                    <td data-libelle="À encaisser" class="num gras">
                        <?php if ($l['vente_statut'] === 'annulee'): ?>
                            <?= etiquette('Vente annulée', 'danger') ?>
                        <?php elseif ((float) $l['reste'] > 0.004): ?>
                            <?= argent($l['reste'], $l['devise']) ?>
                        <?php else: ?>
                            <?= etiquette_statut('paiement', $l['statut_paiement']) ?>
                        <?php endif; ?>
                    </td>
                    <td data-libelle="Statut"><?= etiquette_statut('livraison', $l['statut']) ?></td>
                    <td class="actions"><a href="<?= e(url('livraison', ['id' => $l['id']])) ?>" class="bouton bouton-petit bouton-contour">Ouvrir</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

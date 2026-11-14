<?php
/**
 * Administration de la plateforme (SocleControleur::plateforme) : les boutiques de cette installation.
 * Réservé au compte « administrateur de la plateforme » (scripts/creer_admin.php) : il ne voit AUCUNE donnée de gestion
 * d'une boutique, seulement de quoi la reconnaître et suspendre ou rétablir son accès.
 * Variables : $boutiques (lignes de boutiques + comptes, ventes, derniere_activite), $recherche (string), $pagination.
 * Envoi : POST url('plateforme') — boutique_id, statut (active | suspendue).
 */
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Plateforme</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'boutique', 'boutiques') ?><?= $recherche !== '' ? ' pour « ' . e($recherche) . ' »' : ' sur cette installation' ?></p>
    </div>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'plateforme', 'recherche' => $recherche, 'placeholder' => 'Nom, ville ou téléphone']); ?>
</div>

<?php if (!$boutiques): ?>
    <?php partiel('_vide', ['vide_titre' => $recherche !== '' ? 'Aucune boutique ne correspond' : 'Aucune boutique pour l\'instant',
                            'vide_texte' => $recherche !== '' ? 'Vérifiez l\'orthographe ou cherchez par numéro de téléphone.' : 'Les boutiques créées sur la page « Créer ma boutique » apparaîtront ici.',
                            'vide_icone' => 'boutique']); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Boutique</th><th>Contact</th><th>Créée le</th><th class="num">Comptes</th><th class="num">Ventes</th><th>Dernière activité</th><th>État</th><th><span class="masque-visuel">Actions</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($boutiques as $b): $active = $b['statut'] === 'active'; ?>
            <tr<?= $active ? '' : ' class="ligne-inactive"' ?>>
                <td class="principal">
                    <?= e($b['nom']) ?> <?= $b['demo'] ? etiquette('Démonstration', 'contour') : '' ?>
                    <small><?= e(implode(' · ', array_filter([(string) $b['ville'], (string) $b['devise_principale']]))) ?></small>
                </td>
                <td data-libelle="Contact"><?= $b['telephone'] !== '' ? tel($b['telephone']) : '<span class="discret">—</span>' ?><?php if ($b['email'] !== ''): ?><small><?= e($b['email']) ?></small><?php endif; ?></td>
                <td data-libelle="Créée le"><?= e(date_courte($b['cree_le'])) ?></td>
                <td data-libelle="Comptes" class="num"><?= nombre($b['comptes']) ?></td>
                <td data-libelle="Ventes" class="num"><?= nombre($b['ventes']) ?></td>
                <td data-libelle="Dernière activité"><?= $b['derniere_activite'] ? e(il_y_a($b['derniere_activite'])) : '<span class="discret">Jamais</span>' ?></td>
                <td data-libelle="État"><?= $active ? etiquette('Active', 'succes') : etiquette('Suspendue', 'danger') ?></td>
                <td class="actions">
                    <?php if ($active): ?>
                    <form method="post" action="<?= e(url('plateforme')) ?>"
                          data-confirmer="Suspendre « <?= e($b['nom']) ?> » ? Tous ses comptes seront déconnectés et ne pourront plus se connecter. Ses données sont conservées." data-confirmer-libelle="Suspendre">
                        <?= csrf_champ() ?>
                        <input type="hidden" name="boutique_id" value="<?= (int) $b['id'] ?>">
                        <input type="hidden" name="statut" value="suspendue">
                        <button class="bouton bouton-petit bouton-danger bouton-contour" data-en-ligne>Suspendre</button>
                    </form>
                    <?php else: ?>
                    <form method="post" action="<?= e(url('plateforme')) ?>"
                          data-confirmer="Réactiver « <?= e($b['nom']) ?> » ? Ses comptes pourront de nouveau se connecter." data-confirmer-libelle="Réactiver">
                        <?= csrf_champ() ?>
                        <input type="hidden" name="boutique_id" value="<?= (int) $b['id'] ?>">
                        <input type="hidden" name="statut" value="active">
                        <button class="bouton bouton-petit bouton-secondaire" data-en-ligne>Réactiver</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

<div class="note note-info espace-haut-grand"><?= icone('info') ?><div class="note-corps">
    <p><strong>Ce que voit ce compte.</strong> Le nom, le contact et l'activité de chaque boutique — jamais ses articles, ses ventes, ses clients ni sa caisse.
       Suspendre une boutique ferme l'accès de tous ses comptes sans rien effacer ; chaque suspension ou réactivation est inscrite au journal.</p>
</div></div>

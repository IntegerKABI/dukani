<?php
/**
 * Liste des ventes et commandes.
 * Variables : $ventes (lignes de Vente::lister), $recherche (string), $statut (?string, statut de commande),
 * $paiement (?string, statut de paiement), $periode (?array de periode_saisie, null = toutes les dates),
 * $comptes ([statut => nombre]), $pagination, $retours_a_controler (int).
 */
$periode_cle = $periode['cle'] ?? null;
$params = array_filter(['paiement' => $paiement, 'q' => $recherche,
                        'periode' => $periode_cle !== 'libre' ? $periode_cle : null,
                        'du' => $periode_cle === 'libre' ? $periode['du'] : null, 'au' => $periode_cle === 'libre' ? $periode['au'] : null]);
$lien_statut = fn(?string $cle): string => url('ventes', array_filter(['statut' => $cle]) + $params);
$onglets = ['en_attente' => 'En attente', 'confirmee' => 'Confirmées', 'cloturee' => 'Clôturées', 'annulee' => 'Annulées'];
$filtre = $recherche !== '' || $paiement !== null || $periode !== null;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Ventes</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'vente', 'ventes') ?><?= $periode ? ' · ' . e(mb_strtolower($periode['libelle'])) : '' ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('retours')) ?>" class="bouton bouton-contour"><?= icone('retour', 18) ?> Retours
            <?php if ($retours_a_controler > 0): ?><span class="compteur compteur-alerte"><?= (int) $retours_a_controler ?></span><?php endif; ?></a>
        <?php if (peut('ventes.creer')): ?>
        <a href="<?= e(url('vente-nouvelle')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a>
        <?php endif; ?>
    </div>
</div>

<nav class="onglets" aria-label="Statut de la commande">
    <a href="<?= e($lien_statut(null)) ?>"<?= $statut === null ? ' class="actif" aria-current="page"' : '' ?>>Toutes <span class="compteur"><?= nombre(array_sum($comptes)) ?></span></a>
    <?php foreach ($onglets as $cle => $libelle): ?>
    <a href="<?= e($lien_statut($cle)) ?>"<?= $statut === $cle ? ' class="actif" aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="compteur"><?= nombre($comptes[$cle] ?? 0) ?></span></a>
    <?php endforeach; ?>
</nav>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'ventes', 'recherche' => $recherche, 'placeholder' => 'Numéro, client ou téléphone',
                                 'params' => ['statut' => $statut] + $params]); ?>
    <form method="get" action="<?= e(base_url()) ?>" class="ventes-filtres">
        <input type="hidden" name="page" value="ventes">
        <?php foreach (array_filter(['statut' => $statut, 'q' => $recherche]) as $cle => $valeur): ?>
        <input type="hidden" name="<?= e($cle) ?>" value="<?= e($valeur) ?>">
        <?php endforeach; ?>
        <select class="outils-filtre" name="paiement" data-envoi-auto aria-label="Statut de paiement">
            <option value="">Tous les paiements</option>
            <?php foreach (statuts('paiement') as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= $paiement === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="outils-filtre" name="periode" data-envoi-auto aria-label="Période">
            <option value="">Toutes les dates</option>
            <?php foreach (PERIODES as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= $periode_cle === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
            <?php if ($periode_cle === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
        </select>
        <noscript><button class="bouton bouton-contour">Filtrer</button></noscript>
    </form>
</div>

<?php if ($filtre): ?>
<p class="liste-resume"><strong><?= nombre($pagination['total']) ?></strong> <?= $pagination['total'] > 1 ? 'ventes correspondent' : 'vente correspond' ?> aux filtres
    <a href="<?= e(url('ventes', array_filter(['statut' => $statut]))) ?>">Effacer les filtres</a></p>
<?php endif; ?>

<?php if (!$ventes): ?>
    <?php partiel('_vide', $filtre || $statut !== null
        ? ['vide_titre' => 'Aucune vente ne correspond', 'vide_texte' => 'Essayez un autre statut, une autre période ou une autre recherche.', 'vide_icone' => 'recherche']
        : ['vide_titre' => 'Aucune vente pour l\'instant', 'vide_texte' => 'Les ventes au comptoir et les commandes reçues par téléphone ou WhatsApp apparaîtront ici.',
           'vide_icone' => 'ventes', 'vide_action' => peut('ventes.creer') ? ['url' => url('vente-nouvelle'), 'libelle' => 'Enregistrer une vente'] : null]); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Vente</th><th>Date</th><th>Client</th><th class="num">Total</th><th class="num">Reste à payer</th><th>Commande</th><th>Paiement</th><th>Remise</th></tr>
        </thead>
        <tbody>
            <?php foreach ($ventes as $v): $reste = Vente::reste($v); ?>
            <tr<?= $v['statut'] === 'annulee' ? ' class="ligne-inactive"' : '' ?>>
                <td class="principal"><a href="<?= e(url('vente', ['id' => $v['id']])) ?>"><?= e($v['numero']) ?></a></td>
                <td data-libelle="Date"><?= e(date_courte($v['cree_le'])) ?><small><?= e(Vente::CANAUX[$v['canal']] ?? $v['canal']) ?></small></td>
                <td data-libelle="Client"><?= $v['client_nom'] !== '' ? e($v['client_nom']) : '<span class="discret">Client au comptoir</span>' ?>
                    <?php if ($v['client_telephone'] !== ''): ?><small><?= e(telephone_affiche($v['client_telephone'])) ?></small><?php endif; ?></td>
                <td data-libelle="Total" class="num gras"><?= argent($v['total'], $v['devise']) ?></td>
                <td data-libelle="Reste à payer" class="num">
                    <?php if ($reste > 0.004): ?><span class="texte-danger gras"><?= argent($reste, $v['devise']) ?></span>
                    <?php elseif ($reste < -0.004): ?><span class="ventes-a-rembourser">À rembourser : <?= argent(-$reste, $v['devise']) ?></span>
                    <?php else: ?><span class="discret">—</span><?php endif; ?>
                </td>
                <td data-libelle="Commande"><?= etiquette_statut('commande', $v['statut']) ?></td>
                <td data-libelle="Paiement"><?= etiquette_statut('paiement', $v['statut_paiement']) ?></td>
                <td data-libelle="<?= $v['mode_remise'] === 'livraison' ? 'Livraison' : 'Remise' ?>"><?= etiquette_statut($v['mode_remise'] === 'livraison' ? 'livraison' : 'remise', $v['statut_livraison']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

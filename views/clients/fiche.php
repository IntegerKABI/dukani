<?php
/**
 * Fiche d'un client : coordonnées (utiles aux livraisons), solde dû, ventes.
 * Variables : $client (Client::trouver), $voir_ventes (bool : ventes.voir), $supprimable (bool : aucune vente),
 *             $resume ['USD' => ['ventes', 'total', 'encaisse', 'reste'], …] (ventes non annulées, par devise),
 *             $ventes (Client::ventes : page en cours, chacune avec « reste »), $pagination.
 */
$id = (int) $client['id'];
$gerer = peut('clients.gerer');
$dus = array_filter($resume, fn($r) => abs($r['reste']) >= 0.005);
$nombre_ventes = array_sum(array_column($resume, 'ventes'));
$action = function (string $nom, string $libelle, string $classe, string $confirmer = '') use ($id): void { ?>
    <form method="post" action="<?= e(url('client-action')) ?>" class="clients-action"<?= $confirmer !== '' ? ' data-confirmer="' . e($confirmer) . '" data-confirmer-libelle="' . e($libelle) . '"' : '' ?>>
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="<?= e($nom) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button class="<?= e($classe) ?>" data-en-ligne><?= e($libelle) ?></button>
    </form>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('clients', $client['archive'] ? ['etat' => 'archives'] : [])) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Clients</a>
        <h1><?= e($client['nom']) ?><?= $client['archive'] ? ' ' . etiquette('Archivé', 'neutre') : '' ?></h1>
        <p class="page-sous-titre">Client depuis le <?= e(date_courte($client['cree_le'])) ?></p>
    </div>
    <?php $vendre = peut('ventes.creer') && !$client['archive']; ?>
    <?php if ($vendre && !$gerer): ?>
    <div class="page-actions">
        <a href="<?= e(url('vente-nouvelle', ['client' => $id])) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a>
    </div>
    <?php elseif ($gerer): ?>
    <div class="page-actions">
        <?php if ($vendre): ?><a href="<?= e(url('vente-nouvelle', ['client' => $id])) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a><?php endif; ?>
        <a href="<?= e(url('client-modifier', ['id' => $id])) ?>" class="bouton<?= $vendre ? ' bouton-contour' : '' ?>"><?= icone('modifier', 18) ?> Modifier</a>
        <?php if ($client['archive']): ?>
            <?php $action('desarchiver', 'Remettre dans la liste', 'bouton bouton-contour'); ?>
        <?php else: ?>
            <?php $action('archiver', 'Archiver', 'bouton bouton-contour', 'Archiver « ' . $client['nom'] . ' » ? Il ne sera plus proposé dans les ventes ; ses ventes passées sont conservées.'); ?>
        <?php endif; ?>
        <?php if ($supprimable): ?>
            <?php $action('supprimer', 'Supprimer', 'bouton bouton-danger bouton-contour', 'Supprimer définitivement la fiche de « ' . $client['nom'] . ' » ? Cette action est irréversible.'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="colonnes clients-fiche">
    <div>
        <?php if ($voir_ventes): ?>
        <div class="tuiles">
            <?php if (!$dus): ?>
            <div class="tuile">
                <span class="tuile-libelle"><?= icone('coche', 16) ?> Solde dû</span>
                <span class="tuile-valeur"><?= argent(0) ?></span>
                <span class="tuile-detail"><?= $nombre_ventes ? 'Toutes ses ventes sont réglées' : 'Aucune vente' ?></span>
            </div>
            <?php endif; ?>
            <?php foreach ($dus as $devise => $r): ?>
            <div class="tuile <?= $r['reste'] > 0 ? 'tuile-danger' : 'tuile-alerte' ?>">
                <span class="tuile-libelle"><?= icone('argent', 16) ?> <?= $r['reste'] > 0 ? 'Solde dû' : 'À rembourser au client' ?></span>
                <span class="tuile-valeur"><?= argent(abs($r['reste']), $devise) ?></span>
                <span class="tuile-detail">sur <?= argent($r['total'], $devise) ?> de ventes</span>
            </div>
            <?php endforeach; ?>
            <?php foreach ($resume as $devise => $r): ?>
            <div class="tuile">
                <span class="tuile-libelle"><?= icone('ventes', 16) ?> Achats en <?= e($devise) ?></span>
                <span class="tuile-valeur"><?= argent($r['total'], $devise) ?></span>
                <span class="tuile-detail"><?= pluriel($r['ventes'], 'vente', 'ventes') ?> · <?= argent($r['encaisse'], $devise) ?> encaissés</span>
            </div>
            <?php endforeach; ?>
        </div>

        <div>
            <div class="section-titre"><h2>Ventes</h2></div>
            <?php if (!$ventes): ?>
                <?php partiel('_vide', ['vide_titre' => 'Aucune vente', 'vide_texte' => 'Les ventes et commandes de ce client apparaîtront ici.', 'vide_icone' => 'ventes']); ?>
            <?php else: ?>
            <div class="tableau-cadre">
                <table class="tableau">
                    <thead>
                        <tr><th>Vente</th><th>Commande</th><th>Paiement</th><th>Remise</th><th class="num">Total</th><th class="num">Reste à payer</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ventes as $v): $annulee = $v['statut'] === 'annulee'; ?>
                        <tr<?= $annulee ? ' class="ligne-inactive"' : '' ?>>
                            <td class="principal"><a href="<?= e(url('vente', ['id' => $v['id']])) ?>"><?= e($v['numero']) ?></a><small><?= e(date_courte($v['cree_le'])) ?></small></td>
                            <td data-libelle="Commande"><?= etiquette_statut('commande', $v['statut']) ?></td>
                            <td data-libelle="Paiement"><?= etiquette_statut('paiement', $v['statut_paiement']) ?></td>
                            <td data-libelle="Remise"><?= etiquette_statut($v['mode_remise'] === 'livraison' ? 'livraison' : 'remise', $v['statut_livraison']) ?></td>
                            <td data-libelle="Total" class="num"><?= argent((float) $v['total'] - (float) $v['total_retours'], $v['devise']) ?></td>
                            <td data-libelle="Reste à payer" class="num gras<?= !$annulee && (float) $v['reste'] >= 0.005 ? ' texte-danger' : '' ?>">
                                <?= $annulee ? '<span class="discret">—</span>' : argent($v['reste'], $v['devise']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php partiel('_pagination', ['pg' => $pagination]); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h2>Coordonnées</h2></div>
            <dl class="fiche">
                <div><dt>Téléphone</dt><dd><?= $client['telephone'] !== '' ? tel($client['telephone']) : '<span class="discret">Non renseigné</span>' ?></dd></div>
                <?php if ($client['email'] !== ''): ?><div><dt>E-mail</dt><dd><a href="mailto:<?= e($client['email']) ?>"><?= e($client['email']) ?></a></dd></div><?php endif; ?>
                <div><dt>Commune</dt><dd><?= $client['commune'] !== '' ? e($client['commune']) : '<span class="discret">—</span>' ?></dd></div>
                <div><dt>Quartier</dt><dd><?= $client['quartier'] !== '' ? e($client['quartier']) : '<span class="discret">—</span>' ?></dd></div>
                <div><dt>Adresse</dt><dd><?= $client['adresse'] !== '' ? e($client['adresse']) : '<span class="discret">—</span>' ?></dd></div>
                <div><dt>Repère</dt><dd><?= $client['repere'] !== '' ? e($client['repere']) : '<span class="discret">—</span>' ?></dd></div>
            </dl>
        </div>
        <?php if ($client['notes'] !== ''): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Notes</h2></div>
            <p><?= e($client['notes']) ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

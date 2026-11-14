<?php
/**
 * Fiche d'un fournisseur : coordonnées, dette envers lui, approvisionnements.
 * Variables : $fournisseur (Fournisseur::trouver), $voir_appros (bool : appros.voir), $supprimable (bool : aucun approvisionnement),
 *             $resume ['USD' => ['appros', 'total', 'paye', 'reste'], …] (hors brouillons et annulés, par devise),
 *             $appros (Fournisseur::appros : page en cours, chacun avec « total » et « reste »), $pagination.
 */
$id = (int) $fournisseur['id'];
$gerer = peut('fournisseurs.gerer');
$dus = array_filter($resume, fn($r) => abs($r['reste']) >= 0.005);
$nombre_appros = array_sum(array_column($resume, 'appros'));
$action = function (string $nom, string $libelle, string $classe, string $confirmer = '') use ($id): void { ?>
    <form method="post" action="<?= e(url('fournisseur-action')) ?>" class="fournisseurs-action"<?= $confirmer !== '' ? ' data-confirmer="' . e($confirmer) . '" data-confirmer-libelle="' . e($libelle) . '"' : '' ?>>
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="<?= e($nom) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button class="<?= e($classe) ?>" data-en-ligne><?= e($libelle) ?></button>
    </form>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('fournisseurs', $fournisseur['archive'] ? ['etat' => 'archives'] : [])) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Fournisseurs</a>
        <h1><?= e($fournisseur['nom']) ?><?= $fournisseur['archive'] ? ' ' . etiquette('Archivé', 'neutre') : '' ?></h1>
        <p class="page-sous-titre">Fournisseur depuis le <?= e(date_courte($fournisseur['cree_le'])) ?></p>
    </div>
    <?php if ($gerer): ?>
    <div class="page-actions">
        <a href="<?= e(url('fournisseur-modifier', ['id' => $id])) ?>" class="bouton"><?= icone('modifier', 18) ?> Modifier</a>
        <?php if ($fournisseur['archive']): ?>
            <?php $action('desarchiver', 'Remettre dans la liste', 'bouton bouton-contour'); ?>
        <?php else: ?>
            <?php $action('archiver', 'Archiver', 'bouton bouton-contour', 'Archiver « ' . $fournisseur['nom'] . ' » ? Il ne sera plus proposé dans les approvisionnements ; son historique est conservé.'); ?>
        <?php endif; ?>
        <?php if ($supprimable): ?>
            <?php $action('supprimer', 'Supprimer', 'bouton bouton-danger bouton-contour', 'Supprimer définitivement la fiche de « ' . $fournisseur['nom'] . ' » ? Cette action est irréversible.'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="colonnes fournisseurs-fiche">
    <div>
        <?php if ($voir_appros): ?>
        <div class="tuiles">
            <?php if (!$dus): ?>
            <div class="tuile">
                <span class="tuile-libelle"><?= icone('coche', 16) ?> Dette envers lui</span>
                <span class="tuile-valeur"><?= argent(0) ?></span>
                <span class="tuile-detail"><?= $nombre_appros ? 'Tous ses achats sont réglés' : 'Aucun achat' ?></span>
            </div>
            <?php endif; ?>
            <?php foreach ($dus as $devise => $r): ?>
            <div class="tuile <?= $r['reste'] > 0 ? 'tuile-danger' : 'tuile-alerte' ?>">
                <span class="tuile-libelle"><?= icone('argent', 16) ?> <?= $r['reste'] > 0 ? 'Reste à lui payer' : 'Avoir chez lui (payé en trop)' ?></span>
                <span class="tuile-valeur"><?= argent(abs($r['reste']), $devise) ?></span>
                <span class="tuile-detail">sur <?= argent($r['total'], $devise) ?> d'achats, frais compris, refus déduits</span>
            </div>
            <?php endforeach; ?>
            <?php foreach ($resume as $devise => $r): ?>
            <div class="tuile">
                <span class="tuile-libelle"><?= icone('appros', 16) ?> Achats en <?= e($devise) ?></span>
                <span class="tuile-valeur"><?= argent($r['total'], $devise) ?></span>
                <span class="tuile-detail"><?= pluriel($r['appros'], 'approvisionnement', 'approvisionnements') ?> · <?= argent($r['paye'], $devise) ?> payés</span>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="section-titre"><h2>Approvisionnements</h2></div>
        <?php if (!$appros): ?>
            <?php partiel('_vide', ['vide_titre' => 'Aucun approvisionnement', 'vide_texte' => 'Les achats faits chez ce fournisseur apparaîtront ici.', 'vide_icone' => 'appros']); ?>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead>
                    <tr><th>Approvisionnement</th><th>Statut</th><th class="num">Total</th><th class="num">Payé</th><th class="num">Reste à payer</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($appros as $a): $hors_dette = in_array($a['statut'], ['brouillon', 'annule'], true); ?>
                    <tr<?= $a['statut'] === 'annule' ? ' class="ligne-inactive"' : '' ?>>
                        <td class="principal"><a href="<?= e(url('appro', ['id' => $a['id']])) ?>"><?= e($a['numero']) ?></a><small><?= e(date_courte($a['date_achat'])) ?></small></td>
                        <td data-libelle="Statut"><?= etiquette_statut('appro', $a['statut']) ?></td>
                        <td data-libelle="Total" class="num"><?= argent($a['total'], $a['devise']) ?></td>
                        <td data-libelle="Payé" class="num"><?= argent($a['montant_paye'], $a['devise']) ?></td>
                        <td data-libelle="Reste à payer" class="num gras<?= !$hors_dette && (float) $a['reste'] >= 0.005 ? ' texte-danger' : '' ?>">
                            <?= $hors_dette ? '<span class="discret">—</span>' : argent($a['reste'], $a['devise']) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php partiel('_pagination', ['pg' => $pagination]); ?>
        <p class="aide espace-haut">La dette compte les articles et les frais de chaque achat, moins ce qui a été refusé au contrôle et ce qui a été payé. Les brouillons et les achats annulés n'y entrent pas.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h2>Coordonnées</h2></div>
            <dl class="fiche">
                <div><dt>Téléphone</dt><dd><?= $fournisseur['telephone'] !== '' ? tel($fournisseur['telephone']) : '<span class="discret">Non renseigné</span>' ?></dd></div>
                <div><dt>E-mail</dt><dd><?= $fournisseur['email'] !== '' ? '<a href="mailto:' . e($fournisseur['email']) . '">' . e($fournisseur['email']) . '</a>' : '<span class="discret">—</span>' ?></dd></div>
                <div><dt>Adresse</dt><dd><?= $fournisseur['adresse'] !== '' ? e($fournisseur['adresse']) : '<span class="discret">—</span>' ?></dd></div>
            </dl>
        </div>
        <?php if ($fournisseur['notes'] !== ''): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Notes</h2></div>
            <p><?= e($fournisseur['notes']) ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

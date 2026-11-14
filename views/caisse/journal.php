<?php
/**
 * Journal d'une caisse (lecture seule). Variables : $caisses (toutes), $caisse (celle affichée), $periode (periode_saisie()),
 * $nature (?string), $sens (?string), $journal (['ouverture', 'lignes', 'entrees', 'sorties', 'fermeture']),
 * $lignes (page affichée de $journal['lignes']), $pagination, $justificatifs ([mouvement_id => piece_id]),
 * $cloture (dernière clôture de la caisse, ou null).
 */
$filtres_actifs = array_filter(['caisse_id' => (int) $caisse['id'], 'nature' => $nature, 'sens' => $sens]
    + ($periode['cle'] === 'libre' ? ['du' => $periode['du'], 'au' => $periode['au']] : ['periode' => $periode['cle']]));
$devise = $caisse['devise'];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Journal de caisse</h1>
        <p class="page-sous-titre"><?= e($caisse['nom']) ?> · <?= e($periode['libelle']) ?> · solde actuel <?= argent(Tresorerie::solde((int) $caisse['id']), $devise) ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('caisse-journal', $filtres_actifs + ['export' => 'csv'])) ?>" class="bouton bouton-contour" data-sans-chargement download><?= icone('export', 18) ?> Exporter (CSV)</a>
    </div>
</div>

<?php $onglet = 'journal'; require __DIR__ . '/_onglets.php'; ?>

<form method="get" action="<?= e(base_url()) ?>" class="outils">
    <input type="hidden" name="page" value="caisse-journal">
    <select class="outils-filtre" name="caisse_id" aria-label="Caisse ou compte" data-envoi-auto>
        <?php foreach ($caisses as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $caisse['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?><?= $c['actif'] ? '' : ' (désactivée)' ?></option>
        <?php endforeach; ?>
    </select>
    <select class="outils-filtre" name="periode" aria-label="Période" data-envoi-auto>
        <?php foreach (PERIODES as $cle => $libelle): ?>
        <option value="<?= e($cle) ?>"<?= $periode['cle'] === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?>
        <?php if ($periode['cle'] === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
    </select>
    <select class="outils-filtre" name="nature" aria-label="Nature" data-envoi-auto>
        <option value="">Toutes les natures</option>
        <?php foreach (Tresorerie::NATURES as $cle => $libelle): ?>
        <option value="<?= e($cle) ?>"<?= $nature === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="outils-filtre" name="sens" aria-label="Sens" data-envoi-auto>
        <option value="">Entrées et sorties</option>
        <option value="entree"<?= $sens === 'entree' ? ' selected' : '' ?>>Entrées</option>
        <option value="sortie"<?= $sens === 'sortie' ? ' selected' : '' ?>>Sorties</option>
    </select>
    <noscript><button class="bouton bouton-contour">Filtrer</button></noscript>
</form>

<?php $periode_page = 'caisse-journal'; $periode_params = ['caisse_id' => (int) $caisse['id'], 'nature' => $nature, 'sens' => $sens]; require __DIR__ . '/_periode.php'; ?>

<div class="tuiles">
    <div class="tuile">
        <span class="tuile-libelle">Solde à l'ouverture</span>
        <span class="tuile-valeur"><?= argent($journal['ouverture'], $devise) ?></span>
        <span class="tuile-detail">avant le <?= e(date_courte($periode['du'])) ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Solde en fin de période</span>
        <span class="tuile-valeur"><?= argent($journal['fermeture'], $devise) ?></span>
        <span class="tuile-detail">au <?= e(date_courte($periode['au'])) ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Entrées<?= $nature || $sens ? ' affichées' : '' ?></span>
        <span class="tuile-valeur texte-succes"><?= argent($journal['entrees'], $devise) ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle">Sorties<?= $nature || $sens ? ' affichées' : '' ?></span>
        <span class="tuile-valeur texte-danger"><?= argent($journal['sorties'], $devise) ?></span>
    </div>
</div>

<?php if ($nature || $sens): ?>
<p class="liste-resume"><strong><?= nombre(count($journal['lignes'])) ?></strong> <?= count($journal['lignes']) > 1 ? 'mouvements filtrés' : 'mouvement filtré' ?> · le solde de chaque ligne reste le vrai solde de la caisse à cet instant
    <a href="<?= e(url('caisse-journal', array_diff_key($filtres_actifs, ['nature' => 1, 'sens' => 1]))) ?>">Effacer les filtres</a></p>
<?php endif; ?>

<?php if (!$lignes): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucun mouvement sur cette période', 'vide_texte' => 'Changez de période, de caisse ou de filtre.', 'vide_icone' => 'caisse']); ?>
<?php else: ?>
    <?php $lignes_mouvements = $lignes; $avec_caisse = false; $avec_solde = true;
          $pied = ['entrees' => $journal['entrees'], 'sorties' => $journal['sorties'], 'solde' => $journal['fermeture'], 'devise' => $devise];
          require __DIR__ . '/_mouvements.php'; ?>
    <?php // Sans numéro de page, le journal ouvre sa dernière page (la plus récente) : chaque lien porte donc le sien, même le premier.
          partiel('_pagination', ['pg' => $pagination, 'lien_page' => fn(int $n) => url('caisse-journal', $filtres_actifs + ['p' => $n])]); ?>
<?php endif; ?>

<p class="liste-resume espace-haut">
    <?php if ($cloture): ?>Caisse clôturée jusqu'au <?= e(date_courte($cloture['date_cloture'])) ?> : plus aucun mouvement ne peut être daté de ce jour ou d'avant.<?php endif; ?>
    Le journal ne se modifie pas : une erreur se corrige par l'opération inverse, avec son motif.
</p>

<?php
/**
 * Liste des inventaires et ouverture d'un nouvel inventaire.
 * Variables : $inventaires (Inventaire::lister : numero, date_inventaire, statut, perimetre, lignes, comptees, ecarts, surplus,
 *             manquants, valeur_ecart, auteur, valideur, valide_le), $comptes (par statut), $statut (?string), $pagination,
 *             $categories (id, nom), $couts (bool : couts.voir).
 */
$onglet_actif = 'inventaires';
$peut_ouvrir = peut('stock.inventorier');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Inventaires</h1>
        <p class="page-sous-titre">Le magasinier compte et saisit ; le gérant ou le propriétaire valide, avec un motif. Les écarts corrigent alors le stock.</p>
    </div>
    <div class="page-actions">
        <?php if ($peut_ouvrir): ?>
        <button type="button" class="bouton" data-ouvrir="#nouvel-inventaire"><?= icone('plus', 18) ?> Nouvel inventaire</button>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<div class="outils">
    <?php partiel('_filtres', ['filtres' => statuts('inventaire'), 'comptes' => $comptes, 'filtre_actif' => $statut,
                               'lien_filtre' => fn(?string $cle) => url('inventaires', array_filter(['statut' => $cle]))]); ?>
</div>

<?php if (!$inventaires): ?>
    <?php partiel('_vide', ['vide_titre' => $statut !== null ? 'Aucun inventaire dans ce statut' : 'Aucun inventaire pour l\'instant', 'vide_icone' => 'stock',
                            'vide_texte' => 'Un inventaire compare ce qui est réellement en boutique avec le stock connu de l\'application.']); ?>
<?php else: ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Inventaire</th><th>Périmètre</th><th>Statut</th><th>Comptage</th><th class="num">Écarts</th>
                    <?php if ($couts): ?><th class="num">Valeur de l'écart</th><?php endif; ?><th><span class="masque-visuel">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php foreach ($inventaires as $i): ?>
                <tr<?= $i['statut'] === 'annule' ? ' class="ligne-inactive"' : '' ?>>
                    <td class="principal"><a href="<?= e(url('inventaire', ['id' => $i['id']])) ?>"><?= e($i['numero']) ?></a><small><?= e(date_courte($i['date_inventaire'])) ?><?= $i['auteur'] !== null ? ' · ' . e($i['auteur']) : '' ?></small></td>
                    <td data-libelle="Périmètre"><?= e($i['perimetre']) ?></td>
                    <td data-libelle="Statut"><?= etiquette_statut('inventaire', $i['statut']) ?><?php if ($i['statut'] === 'valide' && $i['valideur'] !== null): ?><small>par <?= e($i['valideur']) ?></small><?php endif; ?></td>
                    <td data-libelle="Comptage" class="stock-comptage">
                        <div class="progression">
                            <div class="progression-tete"><span><?= nombre($i['comptees']) ?> / <?= nombre($i['lignes']) ?> comptées</span><span></span></div>
                            <progress class="<?= $i['comptees'] >= $i['lignes'] ? 'succes' : '' ?>" value="<?= (int) $i['comptees'] ?>" max="<?= max(1, (int) $i['lignes']) ?>"><?= nombre($i['comptees']) ?> sur <?= nombre($i['lignes']) ?></progress>
                        </div>
                    </td>
                    <td data-libelle="Écarts" class="num"><?php if ($i['ecarts'] === 0): ?><span class="discret">Aucun</span><?php else: ?>
                        <?= e(pluriel($i['ecarts'], 'article', 'articles')) ?><small><?= $i['surplus'] ? '+' . nombre($i['surplus']) : '' ?><?= $i['surplus'] && $i['manquants'] ? ' / ' : '' ?><?= $i['manquants'] ? '−' . nombre($i['manquants']) : '' ?> <?= $i['surplus'] + $i['manquants'] > 1 ? 'pièces' : 'pièce' ?></small><?php endif; ?></td>
                    <?php if ($couts): ?>
                    <td data-libelle="Valeur de l'écart" class="num<?= $i['valeur_ecart'] < 0 ? ' texte-danger' : '' ?>"><?= $i['ecarts'] === 0 ? '<span class="discret">—</span>' : ($i['valeur_ecart'] < 0 ? '−' : '+') . argent(abs($i['valeur_ecart'])) ?></td>
                    <?php endif; ?>
                    <td class="actions"><a href="<?= e(url('inventaire', ['id' => $i['id']])) ?>" class="bouton bouton-petit <?= $i['statut'] === 'brouillon' ? 'bouton-secondaire' : 'bouton-contour' ?>"><?= $i['statut'] === 'brouillon' ? 'Continuer' : 'Ouvrir' ?></a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

<?php if ($peut_ouvrir): ?>
<dialog class="modale" id="nouvel-inventaire" aria-labelledby="nouvel-inventaire-titre">
    <form method="post" action="<?= e(url('inventaire')) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="action" value="creer">
        <div class="modale-tete">
            <h2 id="nouvel-inventaire-titre">Nouvel inventaire</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champ">
                <label for="inventaire-categorie">Articles à compter</label>
                <select id="inventaire-categorie" name="categorie_id">
                    <option value="">Tout le stock</option>
                    <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>">Catégorie « <?= e($c['nom']) ?> »</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="inventaire-date">Date de l'inventaire</label>
                <input type="date" id="inventaire-date" name="date_inventaire" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
            </div>
            <p class="aide sans-marge">L'inventaire s'ouvre en brouillon : rien ne change dans le stock tant qu'il n'est pas validé par le gérant ou le propriétaire.</p>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Ouvrir l'inventaire</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php
/**
 * Un inventaire : saisie des quantités comptées (brouillon), écarts, validation avec motif.
 * Variables : $inventaire (Inventaire::trouver : numero, statut, date_inventaire, perimetre, lignes, comptees, ecarts, surplus,
 *             manquants, valeur_ecart, motif, auteur, valideur, valide_le), $lignes (Inventaire::lignes de la page : id, libelle,
 *             reference, stock_theorique, stock_compte, ecart, stock_actuel), $comptes_vues (par clé d'Inventaire::VUES),
 *             $recherche (string), $vue (?string), $pagination, $couts (bool : couts.voir), $saisie (saisie revenue en erreur).
 * Script : stock.js (écart affiché pendant la saisie, alerte avant de quitter une saisie non enregistrée).
 */
$id = (int) $inventaire['id'];
$brouillon = $inventaire['statut'] === 'brouillon';
$saisissable = $brouillon && peut('stock.inventorier');
$validable = $brouillon && peut('stock.ajuster');
$params = array_filter(['id' => $id, 'vue' => $vue, 'q' => $recherche]);
$retour = '?' . http_build_query(['page' => 'inventaire'] + $params + ($pagination['page'] > 1 ? ['p' => $pagination['page']] : []), '', '&', PHP_QUERY_RFC3986);
$signe = fn(int $n) => $n > 0 ? '+' . nombre($n) : ($n < 0 ? '−' . nombre(abs($n)) : '0');
$restantes = $inventaire['lignes'] - $inventaire['comptees'];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('inventaires')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Inventaires</a>
        <h1>Inventaire <?= e($inventaire['numero']) ?> <?= etiquette_statut('inventaire', $inventaire['statut']) ?></h1>
        <p class="page-sous-titre"><?= e($inventaire['perimetre']) ?> · <?= e(date_courte($inventaire['date_inventaire'])) ?><?= $inventaire['auteur'] !== null ? ' · ouvert par ' . e($inventaire['auteur']) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if ($brouillon && peut('stock.inventorier', 'stock.ajuster')): ?>
        <form method="post" action="<?= e(url('inventaire')) ?>" class="stock-action" data-confirmer="Annuler l'inventaire <?= e($inventaire['numero']) ?> ? Les quantités saisies seront abandonnées, le stock ne sera pas modifié." data-confirmer-libelle="Annuler l'inventaire" data-confirmer-danger>
            <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="annuler">
            <button class="bouton bouton-danger bouton-contour">Annuler l'inventaire</button>
        </form>
        <?php endif; ?>
        <?php if ($validable): ?>
        <button type="button" class="bouton" data-ouvrir="#valider"<?= $inventaire['comptees'] === 0 ? ' disabled' : '' ?>><?= icone('coche', 18) ?> Valider l'inventaire</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($inventaire['statut'] === 'valide'): ?>
<div class="note note-succes espace-bas"><?= icone('succes') ?><div class="note-corps"><p><strong>Validé le <?= e(date_heure($inventaire['valide_le'])) ?><?= $inventaire['valideur'] !== null ? ' par ' . e($inventaire['valideur']) : '' ?>.</strong>
    Motif : <?= e($inventaire['motif']) ?>. Les écarts ont corrigé le stock (<a href="<?= e(url('stock-mouvements', ['type' => 'inventaire'])) ?>">voir les mouvements</a>).</p></div></div>
<?php elseif ($inventaire['statut'] === 'annule'): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>Inventaire annulé.</strong> Le stock n'a pas été modifié.</p></div></div>
<?php elseif ($brouillon && !$validable && $inventaire['comptees'] > 0): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>À faire valider.</strong> Le comptage est enregistré. Le gérant ou le propriétaire valide l'inventaire : c'est seulement alors que les écarts corrigent le stock.</p></div></div>
<?php endif; ?>

<div class="tuiles">
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('coche', 16) ?> Comptées</span>
        <span class="tuile-valeur"><?= nombre($inventaire['comptees']) ?> / <?= nombre($inventaire['lignes']) ?></span>
        <progress class="<?= $restantes === 0 ? 'succes' : '' ?>" value="<?= (int) $inventaire['comptees'] ?>" max="<?= max(1, (int) $inventaire['lignes']) ?>"><?= nombre($inventaire['comptees']) ?> sur <?= nombre($inventaire['lignes']) ?></progress>
    </div>
    <div class="tuile<?= $inventaire['ecarts'] > 0 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone('alerte', 16) ?> Écarts</span>
        <span class="tuile-valeur"><?= nombre($inventaire['ecarts']) ?></span>
        <span class="tuile-detail"><?= $inventaire['ecarts'] === 0 ? 'aucun article en écart' : '+' . nombre($inventaire['surplus']) . ' en plus · −' . nombre($inventaire['manquants']) . ' en moins' ?></span>
    </div>
    <?php if ($couts): ?>
    <div class="tuile tuile-large">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Valeur de l'écart</span>
        <span class="tuile-valeur<?= $inventaire['valeur_ecart'] < 0 ? ' texte-danger' : '' ?>"><?= ($inventaire['valeur_ecart'] < 0 ? '−' : ($inventaire['valeur_ecart'] > 0 ? '+' : '')) . argent(abs($inventaire['valeur_ecart'])) ?></span>
        <span class="tuile-detail">au coût de revient</span>
    </div>
    <?php endif; ?>
</div>

<?php if ($saisissable): ?>
<details class="depliant espace-bas">
    <summary>Comment compter</summary>
    <div class="depliant-corps">
        <p>Comptez les pièces réellement présentes et saisissez la quantité en face de chaque article. Vous pouvez enregistrer en plusieurs fois : une ligne laissée vide reste « à compter » et ne sera pas corrigée.</p>
        <p class="sans-marge">Le stock théorique d'une ligne est relevé au moment où vous enregistrez sa quantité. L'écart sera appliqué tel quel à la validation : une vente faite entre-temps reste juste. Évitez seulement de vendre un article entre son comptage et sa saisie.</p>
    </div>
</details>
<?php endif; ?>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'inventaire', 'recherche' => $recherche, 'placeholder' => 'Nom, référence ou code-barres', 'params' => ['id' => $id, 'vue' => $vue]]); ?>
    <?php partiel('_filtres', ['filtres' => Inventaire::VUES, 'comptes' => $comptes_vues, 'filtre_actif' => $vue, 'filtres_tous' => 'Toutes', 'filtres_total' => $inventaire['lignes'],
                               'lien_filtre' => fn(?string $cle) => url('inventaire', array_filter(['id' => $id, 'vue' => $cle, 'q' => $recherche]))]); ?>
</div>

<?php if (!$lignes): ?>
    <?php partiel('_vide', ['vide_titre' => $vue === 'a_compter' ? 'Tout est compté' : ($vue === 'ecarts' ? 'Aucun écart' : 'Aucune ligne ne correspond'), 'vide_icone' => 'stock',
                            'vide_texte' => $vue === 'a_compter' && $brouillon ? 'Il ne reste aucune ligne à compter. L\'inventaire peut être validé.' : '']); ?>
<?php else: ?>
<form method="post" action="<?= e(url('inventaire')) ?>"<?= $saisissable ? ' data-stock-comptage' : '' ?>>
    <?php if ($saisissable): ?>
    <?= csrf_champ() ?>
    <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="saisir">
    <input type="hidden" name="formulaire" value="inventaire-<?= $id ?>"><input type="hidden" name="retour" value="<?= e($retour) ?>">
    <?php endif; ?>
    <div class="tableau-cadre">
        <table class="tableau">
            <thead>
                <tr><th>Article</th><th class="num">Théorique</th><th class="num">Compté</th><th class="num">Écart</th></tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $l):
                    $lid = (int) $l['id'];
                    $valeur = is_scalar($saisie['comptes'][$lid] ?? null) ? (string) $saisie['comptes'][$lid] : ($l['stock_compte'] === null ? '' : (string) $l['stock_compte']);
                    // Des pièces ont bougé depuis le comptage de cette ligne : l'écart s'appliquera au stock du moment.
                    $bouge = $brouillon && $l['stock_compte'] !== null && (int) $l['stock_actuel'] !== (int) $l['stock_theorique']; ?>
                <tr<?= $l['ecart'] !== null && $l['ecart'] !== 0 ? ' class="ligne-alerte"' : '' ?> data-stock-ligne data-actuel="<?= (int) $l['stock_actuel'] ?>" data-theorique="<?= (int) $l['stock_theorique'] ?>">
                    <td class="principal"><?= e($l['libelle']) ?><small>Réf. <?= e($l['reference']) ?></small></td>
                    <td data-libelle="Théorique" class="num"><?= nombre($l['stock_compte'] === null && $brouillon ? $l['stock_actuel'] : $l['stock_theorique']) ?>
                        <?php if ($bouge): ?><small>en stock à présent : <?= nombre($l['stock_actuel']) ?></small><?php endif; ?></td>
                    <td data-libelle="Compté" class="num">
                        <?php if ($saisissable): ?>
                        <input type="number" class="stock-compte" name="comptes[<?= $lid ?>]" value="<?= e($valeur) ?>" min="0" step="1" inputmode="numeric" placeholder="—" aria-label="Quantité comptée : <?= e($l['libelle']) ?>" data-stock-compte>
                        <?php else: ?>
                        <?= $l['stock_compte'] === null ? '<span class="discret">Non compté</span>' : '<strong>' . nombre($l['stock_compte']) . '</strong>' ?>
                        <?php endif; ?>
                    </td>
                    <td data-libelle="Écart" class="num gras<?= $l['ecart'] === null || $l['ecart'] === 0 ? '' : ($l['ecart'] < 0 ? ' texte-danger' : ' texte-alerte') ?>" data-stock-ecart><?= $l['ecart'] === null ? '<span class="discret">—</span>' : e($signe($l['ecart'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($saisissable): ?>
    <div class="barre-action">
        <div class="barre-action-resume"><span>Cette page</span><strong data-stock-resume><?= e(pluriel(count($lignes), 'ligne', 'lignes')) ?></strong></div>
        <button class="bouton" data-en-ligne>Enregistrer le comptage</button>
    </div>
    <?php endif; ?>
</form>
<?php if ($saisissable && $pagination['pages'] > 1): ?><p class="aide centre espace-haut">Enregistrez le comptage de cette page avant de passer à la suivante.</p><?php endif; ?>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

<?php if ($validable): ?>
<dialog class="modale" id="valider" aria-labelledby="valider-titre"<?= ($saisie['action'] ?? '') === 'valider' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('inventaire')) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="valider"><input type="hidden" name="formulaire" value="inventaire-<?= $id ?>">
        <div class="modale-tete">
            <h2 id="valider-titre">Valider l'inventaire <?= e($inventaire['numero']) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="sans-marge"><?= $inventaire['ecarts'] === 0 ? 'Aucun écart : le stock ne sera pas modifié.'
                : e(pluriel($inventaire['ecarts'], 'article sera corrigé', 'articles seront corrigés')) . ' dans le stock : +' . nombre($inventaire['surplus']) . ' en plus, −' . nombre($inventaire['manquants']) . ' en moins.' ?>
                <?= $restantes > 0 ? e(pluriel($restantes, 'ligne non comptée ne sera pas touchée', 'lignes non comptées ne seront pas touchées')) . '.' : '' ?>
                Cette validation est définitive.</p>
            <div class="champ">
                <label for="valider-motif">Motif <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="valider-motif" name="motif" maxlength="200" required value="<?= e(is_scalar($saisie['motif'] ?? null) ? (string) $saisie['motif'] : '') ?>" placeholder="Inventaire mensuel, contrôle après un vol…">
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Pas maintenant</button>
            <button class="bouton" data-en-ligne>Valider et corriger le stock</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

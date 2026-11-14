<?php
/**
 * Fiche d'un retour : ce qui a été déclaré et, tant qu'il n'est pas contrôlé, le formulaire de contrôle (ventes.annuler).
 * Variables : $retour (Retour::trouver), $lignes (Retour::lignes), $mouvements (Stock::mouvementsDe('retour', id)),
 * $saisie (['controle' => [retour_ligne_id => ['reintegree' => …, 'endommagee' => …]]] : saisie revenue en erreur).
 */
$a_controler = $retour['statut'] === 'declare';
$controle = $a_controler && peut('ventes.annuler');
$fiche_vente = url('vente', ['id' => $retour['vente_id']]);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('retours')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Retours</a>
        <h1>Retour sur <?= e($retour['numero']) ?> <?= etiquette_statut('retour', $retour['statut']) ?></h1>
        <p class="page-sous-titre">Déclaré le <?= e(date_heure($retour['cree_le'])) ?><?= $retour['declarant'] ? ' par ' . e($retour['declarant']) : '' ?><?= $retour['client_nom'] !== '' ? ' · ' . e($retour['client_nom']) : '' ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e($fiche_vente) ?>" class="bouton bouton-contour"><?= icone('ventes', 18) ?> Ouvrir la vente</a>
    </div>
</div>

<dl class="fiche fiche-colonnes carte espace-bas">
    <div><dt>Motif</dt><dd><?= $retour['motif'] !== '' ? e($retour['motif']) : '—' ?></dd></div>
    <div><dt>Origine</dt><dd><?= $retour['livraison_id'] ? 'Livraison échouée ou refusée' : 'Retour du client en boutique' ?></dd></div>
    <?php if (!$a_controler): ?>
    <div><dt>Contrôlé le</dt><dd><?= e(date_heure($retour['controle_le'])) ?><?= $retour['controleur'] ? ' par ' . e($retour['controleur']) : '' ?></dd></div>
    <?php endif; ?>
</dl>

<?php if ($controle): ?>
<div class="note note-alerte espace-bas"><?= icone('alerte') ?><div class="note-corps"><p><strong>À contrôler.</strong> Pour chaque article, indiquez ce qui revient en bon état (remis en stock) et ce qui est endommagé (non remis en stock). Les deux doivent faire la quantité déclarée.</p></div></div>
<form method="post" action="<?= e(url('retour', ['id' => $retour['id']])) ?>" data-confirmer="Valider ce contrôle ? Les articles en bon état reviennent en stock, et la vente est diminuée de la valeur retournée." data-confirmer-libelle="Valider le contrôle">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="action" value="controler">
    <input type="hidden" name="id" value="<?= (int) $retour['id'] ?>">
    <div class="tableau-cadre">
        <table class="tableau">
            <thead><tr><th>Article</th><th class="num">Déclaré</th><th class="num">Contrôle</th></tr></thead>
            <tbody>
                <?php foreach ($lignes as $l): $s = $saisie['controle'][$l['id']] ?? []; ?>
                <tr>
                    <td class="principal"><?= e($l['designation']) ?><small><?= argent($l['prix_unitaire'], $retour['devise']) ?> l'unité</small></td>
                    <td data-libelle="Déclaré" class="num gras"><?= nombre($l['quantite_declaree']) ?></td>
                    <td data-libelle="Contrôle">
                        <div class="ventes-controle">
                            <label>Bon état<input type="number" name="controle[<?= (int) $l['id'] ?>][reintegree]" value="<?= e($s['reintegree'] ?? $l['quantite_declaree']) ?>" min="0" max="<?= (int) $l['quantite_declaree'] ?>" step="1" inputmode="numeric" required></label>
                            <label>Endommagé<input type="number" name="controle[<?= (int) $l['id'] ?>][endommagee]" value="<?= e($s['endommagee'] ?? 0) ?>" min="0" max="<?= (int) $l['quantite_declaree'] ?>" step="1" inputmode="numeric" required></label>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= icone('coche', 18) ?> Valider le contrôle</button>
        <a href="<?= e($fiche_vente) ?>" class="bouton bouton-contour">Plus tard</a>
    </div>
</form>
<?php else: ?>
<?php if ($a_controler): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p>Ce retour attend son contrôle par un gérant : d'ici là, rien n'est revenu en stock.</p></div></div>
<?php endif; ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead><tr><th>Article</th><th class="num">Déclaré</th><?php if (!$a_controler): ?><th class="num">Remis en stock</th><th class="num">Endommagé</th><?php endif; ?></tr></thead>
        <tbody>
            <?php foreach ($lignes as $l): ?>
            <tr>
                <td class="principal"><?= e($l['designation']) ?><small><?= argent($l['prix_unitaire'], $retour['devise']) ?> l'unité</small></td>
                <td data-libelle="Déclaré" class="num"><?= nombre($l['quantite_declaree']) ?></td>
                <?php if (!$a_controler): ?>
                <td data-libelle="Remis en stock" class="num gras"><?= nombre($l['quantite_reintegree']) ?></td>
                <td data-libelle="Endommagé" class="num<?= (int) $l['quantite_endommagee'] > 0 ? ' texte-danger' : '' ?>"><?= nombre($l['quantite_endommagee']) ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($mouvements): ?>
<p class="aide espace-haut"><?= pluriel(count($mouvements), 'mouvement de stock enregistré', 'mouvements de stock enregistrés') ?> pour ce retour (visibles sur la fiche de la vente).</p>
<?php endif; ?>
<?php endif; ?>

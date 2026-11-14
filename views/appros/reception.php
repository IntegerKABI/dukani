<?php
/**
 * Réception et contrôle d'un achat : pour chaque ligne encore attendue, quantité acceptée (entre en stock) et quantité
 * refusée (endommagée, non conforme) avec son observation.
 * Variables : $appro (Appro::trouver), $lignes (lignes dont le reste à recevoir est > 0 : id, libelle, reference, quantite,
 *             quantite_recue, quantite_refusee, reste, cout_unitaire), $saisie (saisie revenue en erreur : lignes[id][acceptee…],
 *             date_reception, notes), $couts (bool : couts.voir).
 * Script : appros.js (« Tout accepter », reste après réception, observation obligatoire en cas de refus).
 */
$id = (int) $appro['id'];
$principale = devise_principale();
$ancienne = fn(int $ligne_id, string $champ) => e(is_scalar($saisie['lignes'][$ligne_id][$champ] ?? null) ? (string) $saisie['lignes'][$ligne_id][$champ] : '');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('appro', ['id' => $id])) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= e($appro['numero']) ?></a>
        <h1>Réception <?= e($appro['numero']) ?></h1>
        <p class="page-sous-titre"><?= $appro['fournisseur'] !== null ? e($appro['fournisseur']) . ' · ' : '' ?>acheté le <?= e(date_courte($appro['date_achat'])) ?> ·
            <?= e(pluriel($appro['reste_a_recevoir'], 'pièce attendue', 'pièces attendues')) ?></p>
    </div>
</div>

<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>Comptez et contrôlez avant de saisir.</strong>
    Seule la quantité acceptée entre en stock. Ce qui n'est pas arrivé reste à recevoir : vous ferez une autre réception plus tard.</p></div></div>

<form method="post" action="<?= e(url('appro-reception', ['id' => $id])) ?>" data-appros-reception>
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="appro-reception-<?= $id ?>">

    <div class="carte carte-sans-marge">
        <div class="carte-tete"><h2>Marchandises attendues</h2>
            <button type="button" class="bouton bouton-petit bouton-contour" data-appros-tout><?= icone('coche', 16) ?> Tout accepter</button>
        </div>
        <?php foreach ($lignes as $l): $lid = (int) $l['id']; ?>
        <fieldset class="appros-controle" data-appros-ligne data-reste="<?= (int) $l['reste'] ?>">
            <legend class="masque-visuel"><?= e($l['libelle']) ?></legend>
            <div class="appros-controle-article">
                <strong><?= e($l['libelle']) ?></strong>
                <span class="discret petit">Réf. <?= e($l['reference']) ?> · acheté <?= nombre($l['quantite']) ?><?= (int) $l['quantite_recue'] > 0 ? ' · déjà accepté ' . nombre($l['quantite_recue']) : '' ?><?= (int) $l['quantite_refusee'] > 0 ? ' · déjà refusé ' . nombre($l['quantite_refusee']) : '' ?><?= $couts ? ' · coût de revient ' . e(Appro::montantPrecis($l['cout_unitaire'], $principale)) : '' ?></span>
                <span class="appros-controle-reste">Reste à recevoir : <strong><?= nombre($l['reste']) ?></strong></span>
            </div>
            <div class="champ">
                <label for="acceptee-<?= $lid ?>">Acceptée</label>
                <input type="number" id="acceptee-<?= $lid ?>" name="lignes[<?= $lid ?>][acceptee]" value="<?= $ancienne($lid, 'acceptee') ?>" min="0" max="<?= (int) $l['reste'] ?>" step="1" inputmode="numeric" placeholder="0" data-appros-acceptee>
            </div>
            <div class="champ">
                <label for="refusee-<?= $lid ?>">Refusée</label>
                <input type="number" id="refusee-<?= $lid ?>" name="lignes[<?= $lid ?>][refusee]" value="<?= $ancienne($lid, 'refusee') ?>" min="0" max="<?= (int) $l['reste'] ?>" step="1" inputmode="numeric" placeholder="0" data-appros-refusee>
            </div>
            <div class="champ appros-controle-observation">
                <label for="observation-<?= $lid ?>">Observation <span class="facultatif">(obligatoire en cas de refus)</span></label>
                <input type="text" id="observation-<?= $lid ?>" name="lignes[<?= $lid ?>][observation]" value="<?= $ancienne($lid, 'observation') ?>" maxlength="255" placeholder="Endommagé, taille non conforme…" data-appros-observation>
            </div>
            <p class="appros-controle-etat" data-appros-etat aria-live="polite"></p>
        </fieldset>
        <?php endforeach; ?>
    </div>

    <div class="carte espace-haut">
        <div class="champs">
            <div class="champ">
                <label for="date_reception">Date et heure de la réception</label>
                <input type="datetime-local" id="date_reception" name="date_reception" value="<?= e(is_scalar($saisie['date_reception'] ?? null) ? (string) $saisie['date_reception'] : date('Y-m-d\TH:i')) ?>" max="<?= e(date('Y-m-d\T23:59')) ?>">
            </div>
            <div class="champ">
                <label for="notes">Notes <span class="facultatif">(facultatif)</span></label>
                <input type="text" id="notes" name="notes" maxlength="500" value="<?= e(is_scalar($saisie['notes'] ?? null) ? (string) $saisie['notes'] : '') ?>" placeholder="Livreur, état des colis…">
            </div>
        </div>
    </div>

    <div class="barre-action">
        <div class="barre-action-resume"><span>Entrent en stock</span><strong data-appros-acceptees>0 pièce</strong></div>
        <button class="bouton" data-en-ligne>Enregistrer la réception</button>
    </div>
</form>

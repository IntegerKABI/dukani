<?php
/**
 * Reversements des livreurs : ce que chacun a encaissé, reversé et doit encore reverser, par devise ; réception d'un
 * reversement en caisse ; historique.
 * Variables : $soldes (Reversement::soldes()), $totaux (['USD' => …, 'CDF' => …] restant à reverser),
 * $caisses (caisses et comptes actifs), $choix (['livreur_id', 'devise', 'montant'] préremplis depuis une ligne),
 * $saisie (saisie revenue après un refus, ou []), $historique, $pagination.
 */
$onglet = 'reversements';
$debiteurs = [];
foreach ($soldes as $solde) {
    if ($solde['reste'] > 0.004) {
        $debiteurs[$solde['livreur_id']] = $solde['livreur_nom'];
    }
}
$livreur_choisi = (int) ($saisie['livreur_id'] ?? $choix['livreur_id']);
$devise_choisie = (string) ($saisie['devise'] ?? ($choix['devise'] !== '' ? $choix['devise'] : devise_principale()));
$montant_choisi = (string) ($saisie['montant'] ?? $choix['montant']);
$caisse_choisie = (int) ($saisie['caisse_id'] ?? 0);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Reversements des livreurs</h1>
        <p class="page-sous-titre">L'argent encaissé par un livreur n'entre en caisse qu'à son reversement.</p>
    </div>
</div>

<?php require __DIR__ . '/_onglets.php'; ?>

<div class="tuiles espace-bas">
    <?php foreach ($totaux as $devise => $montant): ?>
    <div class="tuile<?= $montant > 0.004 ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Reste à reverser · <?= e($devise) ?></span>
        <span class="tuile-valeur"><?= argent($montant, $devise) ?></span>
        <span class="tuile-detail"><?= $montant > 0.004 ? 'encore chez les livreurs' : 'tout est en caisse' ?></span>
    </div>
    <?php endforeach; ?>
</div>

<div class="colonnes">
    <div class="pile">
        <div class="section-titre sans-marge"><h2>Par livreur</h2></div>
        <?php if (!$soldes): ?>
            <?php partiel('_vide', ['vide_titre' => 'Aucun encaissement de livreur', 'vide_texte' => 'Dès qu\'un livreur encaisse chez un client, la somme à reverser apparaît ici.', 'vide_icone' => 'argent']); ?>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead>
                    <tr><th>Livreur</th><th>Devise</th><th class="num">Encaissé</th><th class="num">Reversé</th><th class="num">Reste à reverser</th><th><span class="masque-visuel">Actions</span></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($soldes as $solde): ?>
                    <tr<?= $solde['reste'] > 0.004 ? ' class="ligne-alerte"' : '' ?>>
                        <td class="principal"><?= e($solde['livreur_nom']) ?><small><?= tel($solde['livreur_telephone']) ?></small></td>
                        <td data-libelle="Devise"><?= e($solde['devise']) ?></td>
                        <td data-libelle="Encaissé" class="num"><?= argent($solde['encaisse'], $solde['devise']) ?></td>
                        <td data-libelle="Reversé" class="num"><?= argent($solde['reverse'], $solde['devise']) ?></td>
                        <td data-libelle="Reste à reverser" class="num gras<?= $solde['reste'] > 0.004 ? ' texte-alerte' : '' ?>"><?= argent($solde['reste'], $solde['devise']) ?></td>
                        <td class="actions">
                            <?php if ($solde['reste'] > 0.004): ?>
                            <a href="<?= e(url('reversements', ['livreur' => $solde['livreur_id'], 'devise' => $solde['devise']])) ?>#recevoir" class="bouton bouton-petit bouton-contour">Recevoir</a>
                            <?php else: ?>
                            <?= etiquette('Soldé', 'succes') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="section-titre"><h2>Historique</h2></div>
        <?php if (!$historique): ?>
        <p class="discret">Aucun reversement enregistré pour l'instant.</p>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead>
                    <tr><th>Date</th><th>Livreur</th><th>Caisse</th><th>Reçu par</th><th class="num">Montant</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($historique as $r): ?>
                    <tr>
                        <td class="principal"><?= e(date_heure($r['date_reversement'])) ?></td>
                        <td data-libelle="Livreur"><?= e($r['livreur_nom']) ?><?php if ($r['notes'] !== ''): ?><small><?= e($r['notes']) ?></small><?php endif; ?></td>
                        <td data-libelle="Caisse"><?= e($r['caisse_nom']) ?></td>
                        <td data-libelle="Reçu par"><?= e($r['recu_par_nom'] ?? '—') ?></td>
                        <td data-libelle="Montant" class="num gras"><?= argent($r['montant'], $r['devise']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php partiel('_pagination', ['pg' => $pagination]); ?>
        <?php endif; ?>
    </div>

    <div class="carte" id="recevoir">
        <div class="carte-tete"><h2>Recevoir un reversement</h2></div>
        <?php if (!$debiteurs): ?>
        <p class="discret sans-marge">Aucun livreur n'a d'argent à reverser.</p>
        <?php elseif (!$caisses): ?>
        <p class="texte-alerte sans-marge">Aucune caisse active : créez-en une avant de recevoir un reversement.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('reversements')) ?>" class="pile" data-livraisons-reversement>
            <?= csrf_champ() ?><?= jeton_champ() ?>
            <div class="champ">
                <label for="livreur_id">Livreur <span class="requis" aria-hidden="true">*</span></label>
                <select id="livreur_id" name="livreur_id" required>
                    <option value="">Choisir…</option>
                    <?php foreach ($debiteurs as $debiteur_id => $debiteur_nom): ?>
                    <option value="<?= (int) $debiteur_id ?>"<?= (int) $debiteur_id === $livreur_choisi ? ' selected' : '' ?>><?= e($debiteur_nom) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="montant">Montant remis <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="montant" name="montant" inputmode="decimal" autocomplete="off" value="<?= e($montant_choisi) ?>" required>
                    <select class="devise" name="devise" aria-label="Devise" data-reversement-devise>
                        <?php foreach (array_keys(DEVISES) as $d): ?>
                        <option<?= $devise_choisie === $d ? ' selected' : '' ?>><?= e($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="aide">Au plus le reste à reverser du livreur dans cette devise.</p>
            </div>
            <div class="champ">
                <label for="caisse_id">Caisse qui reçoit <span class="requis" aria-hidden="true">*</span></label>
                <select id="caisse_id" name="caisse_id" required data-reversement-caisse>
                    <option value="">Choisir…</option>
                    <?php foreach ($caisses as $caisse): ?>
                    <option value="<?= (int) $caisse['id'] ?>" data-devise="<?= e($caisse['devise']) ?>"<?= (int) $caisse['id'] === $caisse_choisie ? ' selected' : '' ?>><?= e($caisse['nom']) ?> (<?= e($caisse['devise']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <p class="aide">La caisse doit être dans la devise du reversement.</p>
            </div>
            <div class="champ">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" class="champ-moyen" max="<?= e(date('Y-m-d')) ?>" value="<?= e($saisie['date'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="champ">
                <label for="notes">Note <span class="facultatif">(facultatif)</span></label>
                <input type="text" id="notes" name="notes" maxlength="255" value="<?= e($saisie['notes'] ?? '') ?>">
            </div>
            <button class="bouton bouton-plein" data-en-ligne><?= icone('argent', 18) ?> Recevoir en caisse</button>
        </form>
        <?php endif; ?>
    </div>
</div>

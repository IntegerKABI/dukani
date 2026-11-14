<?php
/**
 * Caisse — vue d'ensemble. Variables : $caisses (caisses et comptes avec « solde » et « cloture » : dernière clôture ou null),
 * $caisses_actives (celles qui acceptent une opération), $totaux ([devise => total]), $mouvements (derniers mouvements),
 * $justificatifs ([mouvement_id => piece_id]).
 */
$saisie = ancienne_saisie() ?? [];
$type_saisi = (string) ($saisie['type'] ?? '');
$ancien_de = fn(string $type, string $champ, string $defaut = '') => e($type_saisi === $type && !is_array($saisie[$champ] ?? '') ? ($saisie[$champ] ?? $defaut) : $defaut);
$operations = ['apport' => ['Apport du propriétaire', 'Argent que le propriétaire met dans la boutique. Ce n\'est pas une vente.', 'Enregistrer l\'apport'],
               'retrait' => ['Retrait du propriétaire', 'Argent que le propriétaire reprend pour lui. Ce n\'est pas une charge de la boutique.', 'Enregistrer le retrait']];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Caisse</h1>
        <p class="page-sous-titre">Soldes des caisses et des comptes. Chaque total reste dans sa devise.</p>
    </div>
    <div class="page-actions">
        <?php if (peut('caisse.cloturer') && $caisses_actives): ?>
        <a href="<?= e(url('caisse-cloture')) ?>" class="bouton"><?= icone('cadenas', 18) ?> Clôturer la journée</a>
        <?php endif; ?>
        <?php if (peut('caisse.gerer') && count($caisses_actives) > 1): ?>
        <button type="button" class="bouton bouton-contour" data-ouvrir="#transfert"><?= icone('synchroniser', 18) ?> Transférer</button>
        <?php endif; ?>
        <?php if (peut('apports.gerer') && $caisses_actives): ?>
        <button type="button" class="bouton bouton-contour" data-ouvrir="#apport"><?= icone('plus', 18) ?> Apport</button>
        <button type="button" class="bouton bouton-contour" data-ouvrir="#retrait"><?= icone('moins', 18) ?> Retrait</button>
        <?php endif; ?>
    </div>
</div>

<?php $onglet = 'ensemble'; require __DIR__ . '/_onglets.php'; ?>

<?php if (!$caisses): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune caisse', 'vide_texte' => 'Les caisses et comptes se créent dans les paramètres de la boutique.', 'vide_icone' => 'caisse']); ?>
<?php else: ?>
<div class="tuiles">
    <?php foreach ($totaux as $devise => $total): ?>
    <div class="tuile<?= $devise === devise_principale() ? ' tuile-accent' : '' ?>">
        <span class="tuile-libelle"><?= icone('argent', 16) ?> Total en <?= e($devise) ?></span>
        <span class="tuile-valeur"><?= argent($total, $devise) ?></span>
        <span class="tuile-detail"><?= pluriel(count(array_filter($caisses, fn($c) => $c['devise'] === $devise)), 'caisse ou compte', 'caisses et comptes') ?></span>
    </div>
    <?php endforeach; ?>
</div>

<div class="section-titre"><h2>Caisses et comptes</h2></div>
<div class="tuiles">
    <?php foreach ($caisses as $c): ?>
    <a href="<?= e(url('caisse-journal', ['caisse_id' => $c['id']])) ?>" class="tuile">
        <span class="tuile-libelle"><?= icone('caisse', 16) ?> <?= e($c['nom']) ?><?= $c['actif'] ? '' : ' (désactivée)' ?></span>
        <span class="tuile-valeur"><?= argent($c['solde'], $c['devise']) ?></span>
        <span class="tuile-detail"><?= e(Tresorerie::TYPES[$c['type']] ?? $c['type']) ?> · <?= e($c['devise']) ?></span>
        <span class="tuile-detail">
            <?php if ($c['cloture']): ?>
                Clôturée le <?= e(date_courte($c['cloture']['date_cloture'])) ?><?php if (abs((float) $c['cloture']['ecart']) >= 0.005): ?>
                · écart <?= (float) $c['cloture']['ecart'] > 0 ? '+' : '−' ?><?= argent(abs((float) $c['cloture']['ecart']), $c['devise']) ?><?php endif; ?>
            <?php else: ?>
                Jamais clôturée
            <?php endif; ?>
        </span>
    </a>
    <?php endforeach; ?>
</div>

<div class="section-titre">
    <h2>Derniers mouvements</h2>
    <a href="<?= e(url('caisse-journal')) ?>" class="bouton bouton-petit bouton-contour">Ouvrir le journal</a>
</div>
<?php if (!$mouvements): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucun mouvement', 'vide_texte' => 'Les encaissements de ventes, les règlements et les apports apparaîtront ici.', 'vide_icone' => 'caisse']); ?>
<?php else: ?>
    <?php $lignes_mouvements = $mouvements; $avec_caisse = true; $avec_solde = false; require __DIR__ . '/_mouvements.php'; ?>
    <p class="liste-resume espace-haut">Le journal est en lecture seule : une erreur se corrige par l'opération inverse, avec son motif.</p>
<?php endif; ?>
<?php endif; ?>

<?php if (peut('apports.gerer') && $caisses_actives): ?>
<?php foreach ($operations as $type => [$titre_operation, $aide, $libelle_bouton]): ?>
<dialog class="modale" id="<?= e($type) ?>" aria-labelledby="<?= e($type) ?>-titre"<?= $type_saisi === $type ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('caisse-operation')) ?>" enctype="multipart/form-data">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <div class="modale-tete">
            <h2 id="<?= e($type) ?>-titre"><?= e($titre_operation) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="discret sans-marge"><?= e($aide) ?></p>
            <div class="champ">
                <label for="<?= e($type) ?>-caisse">Caisse ou compte</label>
                <select id="<?= e($type) ?>-caisse" name="caisse_id" required>
                    <?php foreach ($caisses_actives as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= $ancien_de($type, 'caisse_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="<?= e($type) ?>-montant">Montant <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="<?= e($type) ?>-montant" name="montant" inputmode="decimal" value="<?= $ancien_de($type, 'montant') ?>" required aria-describedby="<?= e($type) ?>-montant-aide">
                    <p class="aide" id="<?= e($type) ?>-montant-aide">Dans la devise de la caisse choisie.</p>
                </div>
                <div class="champ">
                    <label for="<?= e($type) ?>-date">Date</label>
                    <input type="date" id="<?= e($type) ?>-date" name="date" value="<?= $ancien_de($type, 'date', date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
            </div>
            <div class="champ">
                <label for="<?= e($type) ?>-motif">Motif <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="<?= e($type) ?>-motif" name="motif" maxlength="255" value="<?= $ancien_de($type, 'motif') ?>" required>
            </div>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Justificatif <span class="facultatif">(facultatif)</span></strong><span data-depot-nom>Photo ou PDF</span></span>
                <img class="depot-apercu pousse" alt="Aperçu du justificatif choisi" hidden>
            </label>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne><?= e($libelle_bouton) ?></button>
        </div>
    </form>
</dialog>
<?php endforeach; ?>
<?php endif; ?>

<?php if (peut('caisse.gerer') && count($caisses_actives) > 1): ?>
<dialog class="modale" id="transfert" aria-labelledby="transfert-titre"<?= $type_saisi === 'transfert' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('caisse-operation')) ?>" enctype="multipart/form-data" data-transfert>
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="type" value="transfert">
        <div class="modale-tete">
            <h2 id="transfert-titre">Transfert entre caisses</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champs">
                <div class="champ">
                    <label for="transfert-source">De</label>
                    <select id="transfert-source" name="source_id" required>
                        <?php foreach ($caisses_actives as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" data-devise="<?= e($c['devise']) ?>"<?= $ancien_de('transfert', 'source_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="transfert-destination">Vers</label>
                    <select id="transfert-destination" name="destination_id" required>
                        <?php foreach ($caisses_actives as $i => $c): ?>
                        <option value="<?= (int) $c['id'] ?>" data-devise="<?= e($c['devise']) ?>"<?= ($ancien_de('transfert', 'destination_id') === (string) $c['id'] || ($type_saisi !== 'transfert' && $i === 1)) ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="transfert-montant">Montant envoyé <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="transfert-montant" name="montant" inputmode="decimal" value="<?= $ancien_de('transfert', 'montant') ?>" required aria-describedby="transfert-montant-aide">
                    <p class="aide" id="transfert-montant-aide">Dans la devise de la caisse de départ.</p>
                </div>
                <div class="champ" data-transfert-taux>
                    <label for="transfert-taux">Taux (francs pour 1 dollar)</label>
                    <input type="text" id="transfert-taux" name="taux" inputmode="decimal" value="<?= $ancien_de('transfert', 'taux', (string) (float) taux_du_jour()) ?>" aria-describedby="transfert-taux-aide">
                    <p class="aide" id="transfert-taux-aide">Utilisé seulement si les deux caisses ne sont pas dans la même devise.</p>
                </div>
            </div>
            <div class="note note-info"><?= icone('info') ?><div class="note-corps"><p>Montant reçu dans la caisse d'arrivée : <strong class="chiffre" data-transfert-recu>—</strong></p></div></div>
            <div class="champs">
                <div class="champ">
                    <label for="transfert-date">Date</label>
                    <input type="date" id="transfert-date" name="date" value="<?= $ancien_de('transfert', 'date', date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="champ">
                    <label for="transfert-motif">Motif <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="transfert-motif" name="motif" maxlength="200" value="<?= $ancien_de('transfert', 'motif') ?>" required>
                </div>
            </div>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Justificatif <span class="facultatif">(facultatif)</span></strong><span data-depot-nom>Bordereau, reçu : photo ou PDF</span></span>
                <img class="depot-apercu pousse" alt="Aperçu du justificatif choisi" hidden>
            </label>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Transférer</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

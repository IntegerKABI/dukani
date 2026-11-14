<?php
/**
 * Fiche d'une dépense. Variables : $depense (avec « categorie », « auteur »), $reste (float), $reglements (mouvements de
 * caisse liés, Tresorerie::mouvementsDe), $pieces (Depot::liste), $caisses (actives, vides sans depenses.gerer),
 * $annulation (['motif', 'auteur', 'cree_le'] si la dépense est annulée, sinon null).
 */
$devise = $depense['devise'];
$peut_gerer = peut('depenses.gerer') && $depense['statut'] !== 'annulee';
$saisie = ancienne_saisie() ?? [];
$action_saisie = (string) ($saisie['action'] ?? '');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('depenses')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Dépenses</a>
        <h1><?= e($depense['motif']) ?> <?= etiquette_statut('charge', $depense['statut']) ?></h1>
        <p class="page-sous-titre">Dépense n° <?= (int) $depense['id'] ?> du <?= e(date_courte($depense['date_depense'])) ?><?= $depense['auteur'] ? ', saisie par ' . e($depense['auteur']) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if ($peut_gerer && $reste > 0.004 && $caisses): ?>
        <button type="button" class="bouton" data-ouvrir="#payer"><?= icone('argent', 18) ?> Payer</button>
        <?php endif; ?>
        <?php if ($peut_gerer && (float) $depense['montant_paye'] < 0.005): ?>
        <button type="button" class="bouton bouton-danger bouton-contour" data-ouvrir="#annuler">Annuler la dépense</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($annulation): ?>
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
    <p><strong>Dépense annulée</strong> le <?= e(date_heure($annulation['cree_le'])) ?><?= $annulation['auteur'] !== '' ? ' par ' . e($annulation['auteur']) : '' ?>. Motif : <?= e($annulation['motif'] !== '' ? $annulation['motif'] : 'non précisé') ?>.</p>
</div></div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h3>La charge</h3></div>
            <dl class="fiche">
                <div><dt>Date</dt><dd><?= e(date_fr($depense['date_depense'])) ?></dd></div>
                <div><dt>Catégorie</dt><dd><?= e($depense['categorie'] ?? '—') ?></dd></div>
                <div><dt>Bénéficiaire</dt><dd><?= e($depense['beneficiaire'] !== '' ? $depense['beneficiaire'] : '—') ?></dd></div>
                <div><dt>Motif</dt><dd><?= e($depense['motif']) ?></dd></div>
                <div><dt>Devise et taux du jour</dt><dd><?= e($devise) ?> · 1 $ = <?= nombre($depense['taux']) ?> FC</dd></div>
            </dl>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Règlements</h3><span class="petit discret"><?= pluriel(count($reglements), 'décaissement', 'décaissements') ?></span></div>
            <?php if (!$reglements): ?>
                <p class="discret sans-marge"><?= $depense['statut'] === 'annulee' ? 'Aucun règlement : rien n\'est sorti de la caisse.' : 'Rien n\'a encore été payé : aucune sortie de caisse pour cette dépense.' ?></p>
            <?php else: ?>
            <ul class="liste-lignes">
                <?php foreach ($reglements as $m): ?>
                <li>
                    <span class="ligne-texte">
                        <strong><?= e($m['caisse']) ?></strong>
                        <span><?= e(date_heure($m['date_operation'])) ?><?= $m['auteur'] ? ' · ' . e($m['auteur']) : '' ?></span>
                    </span>
                    <span class="ligne-valeur"><?= argent($m['montant'], $m['devise']) ?>
                        <?php if ($m['devise'] !== $devise): ?><span>soit <?= argent(convertir($m['montant'], $m['devise'], $devise, $m['taux']), $devise) ?> au taux de <?= nombre($m['taux']) ?></span><?php endif; ?>
                    </span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Pièces justificatives</h3></div>
            <?php $pieces_vide = 'Aucune facture ni reçu joint.'; require dirname(__DIR__) . '/caisse/_justificatifs.php'; ?>
            <?php if (peut('depenses.gerer')): ?>
            <form method="post" action="<?= e(url('depense-action')) ?>" enctype="multipart/form-data" class="espace-haut">
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="joindre">
                <input type="hidden" name="id" value="<?= (int) $depense['id'] ?>">
                <label class="depot">
                    <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>" required>
                    <span class="depot-icone"><?= icone('piece', 24) ?></span>
                    <span class="depot-texte"><strong>Joindre une pièce</strong><span data-depot-nom>Facture, reçu : photo ou PDF</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la pièce choisie" hidden>
                </label>
                <div class="form-actions"><button class="bouton bouton-petit bouton-contour" data-en-ligne>Ajouter la pièce</button></div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="carte">
        <div class="carte-tete"><h3>Solde</h3></div>
        <dl class="totaux">
            <div class="totaux-total"><dt>Montant</dt><dd><?= argent($depense['montant'], $devise) ?></dd></div>
            <div class="totaux-secondaire"><dt>Soit, au taux de <?= nombre($depense['taux']) ?></dt><dd><?= argent(convertir($depense['montant'], $devise, $devise === 'USD' ? 'CDF' : 'USD', $depense['taux']), $devise === 'USD' ? 'CDF' : 'USD') ?></dd></div>
            <div class="totaux-solde"><dt>Payé</dt><dd><?= argent($depense['montant_paye'], $devise) ?></dd></div>
            <?php if ($depense['statut'] !== 'annulee'): ?>
            <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent($reste, $devise) ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($depense['statut'] !== 'annulee'): ?>
        <div class="progression espace-haut">
            <div class="progression-tete"><span>Réglé</span><span><?= argent($depense['montant_paye'], $devise) ?> / <?= argent($depense['montant'], $devise) ?></span></div>
            <progress value="<?= e((float) $depense['montant_paye']) ?>" max="<?= e((float) $depense['montant']) ?>" class="<?= $reste <= 0.004 ? 'succes' : 'alerte' ?>"><?= (int) round(100 * (float) $depense['montant_paye'] / max(0.01, (float) $depense['montant'])) ?> %</progress>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($peut_gerer && $reste > 0.004 && $caisses): ?>
<dialog class="modale" id="payer" aria-labelledby="payer-titre"<?= $action_saisie === 'payer' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('depense-action')) ?>" enctype="multipart/form-data">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="action" value="payer">
        <input type="hidden" name="id" value="<?= (int) $depense['id'] ?>">
        <div class="modale-tete">
            <h2 id="payer-titre">Payer la dépense</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champ">
                <label for="payer-montant">Montant payé <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="payer-montant" name="montant" inputmode="decimal" value="<?= $action_saisie === 'payer' ? ancien('montant') : e(number_format($reste, 2, ',', '')) ?>" required aria-describedby="payer-montant-aide">
                    <span class="devise"><?= e($devise) ?></span>
                </div>
                <p class="aide" id="payer-montant-aide">Reste à payer : <?= argent($reste, $devise) ?>. Un règlement partiel est possible.</p>
            </div>
            <div class="champ">
                <label for="payer-caisse">Caisse ou compte</label>
                <select id="payer-caisse" name="caisse_id" required>
                    <?php foreach ($caisses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= ($action_saisie === 'payer' ? ancien('caisse_id') === (string) $c['id'] : $c['devise'] === $devise && !isset($caisse_proposee)) ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                    <?php if ($c['devise'] === $devise) { $caisse_proposee = true; } ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="payer-date">Date</label>
                    <input type="date" id="payer-date" name="date" value="<?= $action_saisie === 'payer' ? ancien('date', date('Y-m-d')) : e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="champ">
                    <label for="payer-taux">Taux (francs pour 1 dollar)</label>
                    <input type="text" id="payer-taux" name="taux" inputmode="decimal" value="<?= $action_saisie === 'payer' ? ancien('taux') : e((string) (float) taux_du_jour()) ?>" aria-describedby="payer-taux-aide">
                </div>
            </div>
            <p class="aide sans-marge" id="payer-taux-aide">Le taux ne sert que si la caisse est dans l'autre devise : la somme sortie est alors convertie dans la devise de la caisse.</p>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Reçu <span class="facultatif">(facultatif)</span></strong><span data-depot-nom>Photo ou PDF</span></span>
                <img class="depot-apercu pousse" alt="Aperçu du reçu choisi" hidden>
            </label>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Enregistrer le règlement</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($peut_gerer && (float) $depense['montant_paye'] < 0.005): ?>
<dialog class="modale" id="annuler" aria-labelledby="annuler-titre"<?= $action_saisie === 'annuler' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('depense-action')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="annuler">
        <input type="hidden" name="id" value="<?= (int) $depense['id'] ?>">
        <div class="modale-tete">
            <h2 id="annuler-titre">Annuler la dépense</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="sans-marge">La dépense reste visible, marquée « annulée ». Ce n'est possible que parce que rien n'a encore été payé.</p>
            <div class="champ">
                <label for="annuler-motif">Motif de l'annulation <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="annuler-motif" name="motif" maxlength="255" value="<?= $action_saisie === 'annuler' ? ancien('motif') : '' ?>" required>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Garder la dépense</button>
            <button class="bouton bouton-danger" data-en-ligne>Annuler la dépense</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

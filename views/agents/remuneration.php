<?php
/**
 * Fiche d'une rémunération (charge constatée d'une période). Variables : $r (avec « agent », « fonction », « auteur »),
 * $reste (float : total_du − avances_deduites − montant_paye), $avances (avances imputées), $imputables (float : avances
 * de même devise encore à imputer), $reglements (mouvements de caisse liés), $pieces (justificatifs), $caisses (actives,
 * vides sans agents.gerer).
 */
$devise = $r['devise'];
$peut_gerer = peut('agents.gerer');
$saisie = ancienne_saisie() ?? [];
$action_saisie = (string) ($saisie['action'] ?? '');
$ancien_de = fn(string $action, string $champ, string $defaut = '') => e($action_saisie === $action && !is_array($saisie[$champ] ?? '') ? ($saisie[$champ] ?? $defaut) : $defaut);
$montant_champ = fn($montant) => (float) $montant > 0 ? number_format((float) $montant, 2, ',', '') : '';
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('agent', ['id' => $r['agent_id']])) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= e($r['agent']) ?></a>
        <h1>Rémunération <?= e($r['periode']) ?> <?= etiquette_statut('charge', $r['statut']) ?></h1>
        <p class="page-sous-titre"><?= e($r['agent']) ?><?= $r['fonction'] !== '' ? ' · ' . e($r['fonction']) : '' ?> · constatée le <?= e(date_courte($r['cree_le'])) ?><?= $r['auteur'] ? ' par ' . e($r['auteur']) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if ($peut_gerer && $reste > 0.004 && $caisses): ?>
        <button type="button" class="bouton" data-ouvrir="#payer"><?= icone('argent', 18) ?> Payer</button>
        <?php endif; ?>
        <?php if ($peut_gerer): ?>
        <button type="button" class="bouton bouton-contour" data-ouvrir="#corriger"><?= icone('modifier', 18) ?> Corriger</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($reste > 0.004 && $imputables > 0.004): ?>
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
    <p><strong><?= argent($imputables, $devise) ?> d'avances ne sont pas encore déduites.</strong> Elles sont déjà sorties de la caisse : déduisez-les avant de payer le reste.</p>
    <?php if ($peut_gerer): ?>
    <form method="post" action="<?= e(url('agent-action')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="imputer">
        <input type="hidden" name="remuneration_id" value="<?= (int) $r['id'] ?>">
        <button class="bouton bouton-petit" data-en-ligne>Déduire les avances</button>
    </form>
    <?php endif; ?>
</div></div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h3>Ce qui est dû pour la période</h3></div>
            <dl class="totaux">
                <div><dt>Base</dt><dd><?= argent($r['base'], $devise) ?></dd></div>
                <div><dt>Primes</dt><dd>+ <?= argent($r['primes'], $devise) ?></dd></div>
                <div><dt>Commissions</dt><dd>+ <?= argent($r['commissions'], $devise) ?></dd></div>
                <div><dt>Retenues</dt><dd>− <?= argent($r['retenues'], $devise) ?></dd></div>
                <div class="totaux-total"><dt>Total dû</dt><dd><?= argent($r['total_du'], $devise) ?></dd></div>
            </dl>
            <?php if ($r['notes'] !== ''): ?><p class="discret espace-haut sans-marge"><?= e($r['notes']) ?></p><?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Avances déduites</h3><span class="petit discret">sans mouvement de caisse</span></div>
            <?php if (!$avances): ?>
                <p class="discret sans-marge">Aucune avance n'est déduite de cette rémunération.</p>
            <?php else: ?>
            <ul class="liste-lignes">
                <?php foreach ($avances as $av): ?>
                <li>
                    <span class="ligne-texte"><strong>Avance du <?= e(date_courte($av['date_avance'])) ?></strong><span><?= e($av['motif']) ?></span></span>
                    <span class="ligne-valeur"><?= argent($av['montant'], $av['devise']) ?><span>déjà décaissée</span></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Paiements</h3><span class="petit discret"><?= pluriel(count($reglements), 'décaissement', 'décaissements') ?></span></div>
            <?php if (!$reglements): ?>
                <p class="discret sans-marge">Aucun paiement enregistré pour cette période.</p>
            <?php else: ?>
            <ul class="liste-lignes">
                <?php foreach ($reglements as $m): ?>
                <li>
                    <span class="ligne-texte"><strong><?= e($m['caisse']) ?></strong><span><?= e(date_heure($m['date_operation'])) ?><?= $m['auteur'] ? ' · ' . e($m['auteur']) : '' ?></span></span>
                    <span class="ligne-valeur"><?= argent($m['montant'], $m['devise']) ?>
                        <?php if ($m['devise'] !== $devise): ?><span>soit <?= argent(convertir($m['montant'], $m['devise'], $devise, $m['taux']), $devise) ?> au taux de <?= nombre($m['taux']) ?></span><?php endif; ?>
                    </span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h3>Justificatifs</h3></div>
            <?php $pieces_vide = 'Aucun reçu signé ni bulletin joint.'; require dirname(__DIR__) . '/caisse/_justificatifs.php'; ?>
            <?php if ($peut_gerer): ?>
            <form method="post" action="<?= e(url('agent-action')) ?>" enctype="multipart/form-data" class="espace-haut">
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="joindre">
                <input type="hidden" name="objet" value="remuneration">
                <input type="hidden" name="objet_id" value="<?= (int) $r['id'] ?>">
                <label class="depot">
                    <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>" required>
                    <span class="depot-icone"><?= icone('piece', 24) ?></span>
                    <span class="depot-texte"><strong>Joindre un justificatif</strong><span data-depot-nom>Reçu signé : photo ou PDF</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu du justificatif choisi" hidden>
                </label>
                <div class="form-actions"><button class="bouton bouton-petit bouton-contour" data-en-ligne>Ajouter le justificatif</button></div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="carte">
        <div class="carte-tete"><h3>Solde de la période</h3></div>
        <dl class="totaux">
            <div class="totaux-total"><dt>Total dû</dt><dd><?= argent($r['total_du'], $devise) ?></dd></div>
            <div class="totaux-solde"><dt>Avances déduites</dt><dd>− <?= argent($r['avances_deduites'], $devise) ?></dd></div>
            <div class="totaux-solde"><dt>Payé</dt><dd>− <?= argent($r['montant_paye'], $devise) ?></dd></div>
            <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent($reste, $devise) ?></dd></div>
        </dl>
        <div class="progression espace-haut">
            <div class="progression-tete"><span>Couvert</span><span><?= argent((float) $r['avances_deduites'] + (float) $r['montant_paye'], $devise) ?> / <?= argent($r['total_du'], $devise) ?></span></div>
            <progress value="<?= e((float) $r['avances_deduites'] + (float) $r['montant_paye']) ?>" max="<?= e((float) $r['total_du']) ?>" class="<?= $reste <= 0.004 ? 'succes' : 'alerte' ?>"><?= (int) round(100 * ((float) $r['avances_deduites'] + (float) $r['montant_paye']) / max(0.01, (float) $r['total_du'])) ?> %</progress>
        </div>
        <p class="aide">Une avance a déjà été payée le jour où elle a été remise : elle réduit le reste à payer, sans seconde sortie de caisse.</p>
    </div>
</div>

<?php if ($peut_gerer && $reste > 0.004 && $caisses): ?>
<dialog class="modale" id="payer" aria-labelledby="payer-titre"<?= $action_saisie === 'payer' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('agent-action')) ?>" enctype="multipart/form-data">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="action" value="payer">
        <input type="hidden" name="remuneration_id" value="<?= (int) $r['id'] ?>">
        <div class="modale-tete">
            <h2 id="payer-titre">Payer <?= e($r['agent']) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champ">
                <label for="payer-montant">Montant payé <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="payer-montant" name="montant" inputmode="decimal" value="<?= $ancien_de('payer', 'montant', number_format($reste, 2, ',', '')) ?>" required aria-describedby="payer-montant-aide">
                    <span class="devise"><?= e($devise) ?></span>
                </div>
                <p class="aide" id="payer-montant-aide">Reste à payer : <?= argent($reste, $devise) ?>, avances déjà déduites. Un paiement partiel est possible.</p>
            </div>
            <div class="champ">
                <label for="payer-caisse">Caisse ou compte</label>
                <select id="payer-caisse" name="caisse_id" required>
                    <?php foreach ($caisses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= ($action_saisie === 'payer' ? $ancien_de('payer', 'caisse_id') === (string) $c['id'] : $c['devise'] === $devise && !isset($caisse_proposee)) ? ' selected' : '' ?>><?= e($c['nom']) ?> — <?= argent($c['solde'], $c['devise']) ?></option>
                    <?php if ($c['devise'] === $devise) { $caisse_proposee = true; } ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="payer-date">Date</label>
                    <input type="date" id="payer-date" name="date" value="<?= $ancien_de('payer', 'date', date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="champ">
                    <label for="payer-taux">Taux (francs pour 1 dollar)</label>
                    <input type="text" id="payer-taux" name="taux" inputmode="decimal" value="<?= $ancien_de('payer', 'taux', (string) (float) taux_du_jour()) ?>" aria-describedby="payer-taux-aide">
                </div>
            </div>
            <p class="aide sans-marge" id="payer-taux-aide">Le taux ne sert que si la caisse est dans l'autre devise.</p>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Reçu signé <span class="facultatif">(facultatif)</span></strong><span data-depot-nom>Photo ou PDF</span></span>
                <img class="depot-apercu pousse" alt="Aperçu du reçu choisi" hidden>
            </label>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Enregistrer le paiement</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($peut_gerer): ?>
<dialog class="modale" id="corriger" aria-labelledby="corriger-titre"<?= $action_saisie === 'corriger' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('agent-action')) ?>" data-remuneration>
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="corriger">
        <input type="hidden" name="remuneration_id" value="<?= (int) $r['id'] ?>">
        <input type="hidden" data-remuneration-devise value="<?= e($devise) ?>">
        <div class="modale-tete">
            <h2 id="corriger-titre">Corriger la rémunération</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="discret sans-marge">Le total dû ne peut pas descendre sous ce qui est déjà déduit et payé (<?= argent((float) $r['avances_deduites'] + (float) $r['montant_paye'], $devise) ?>). La correction est gardée au journal.</p>
            <div class="champs">
                <div class="champ">
                    <label for="cor-base">Base</label>
                    <input type="text" id="cor-base" name="base" inputmode="decimal" value="<?= $ancien_de('corriger', 'base', $montant_champ($r['base'])) ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="cor-primes">Primes</label>
                    <input type="text" id="cor-primes" name="primes" inputmode="decimal" value="<?= $ancien_de('corriger', 'primes', $montant_champ($r['primes'])) ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="cor-commissions">Commissions</label>
                    <input type="text" id="cor-commissions" name="commissions" inputmode="decimal" value="<?= $ancien_de('corriger', 'commissions', $montant_champ($r['commissions'])) ?>" data-remuneration-plus>
                </div>
                <div class="champ">
                    <label for="cor-retenues">Retenues</label>
                    <input type="text" id="cor-retenues" name="retenues" inputmode="decimal" value="<?= $ancien_de('corriger', 'retenues', $montant_champ($r['retenues'])) ?>" data-remuneration-moins>
                </div>
                <div class="champ champ-large">
                    <label for="cor-notes">Notes <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="cor-notes" name="notes" maxlength="500" value="<?= $ancien_de('corriger', 'notes', $r['notes']) ?>">
                </div>
            </div>
            <dl class="totaux">
                <div class="totaux-total"><dt>Total dû</dt><dd data-remuneration-total><?= argent($r['total_du'], $devise) ?></dd></div>
            </dl>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Enregistrer la correction</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

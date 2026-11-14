<?php
/**
 * Clôture quotidienne d'une caisse. Variables : $caisses (actives), $caisse (celle à clôturer), $date (AAAA-MM-JJ),
 * $derniere (dernière clôture de cette caisse, ou null), $deja_cloturee (bool : la date choisie est déjà couverte),
 * $recap (Caisse::recapitulatif : ouverture, entrees, sorties, total_entrees, total_sorties, theorique, nombre).
 */
$devise = $caisse['devise'];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('caisse')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Caisse</a>
        <h1>Clôture de caisse</h1>
        <p class="page-sous-titre">Comptez l'argent, comparez-le au solde théorique, justifiez l'écart s'il y en a un.</p>
    </div>
</div>

<form method="get" action="<?= e(base_url()) ?>" class="outils">
    <input type="hidden" name="page" value="caisse-cloture">
    <select class="outils-filtre" name="caisse_id" aria-label="Caisse ou compte à clôturer" data-envoi-auto>
        <?php foreach ($caisses as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $caisse['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" class="outils-filtre" name="date" value="<?= e($date) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Journée à clôturer">
    <button class="bouton bouton-contour">Afficher</button>
</form>

<div class="colonnes">
    <div class="pile">
        <div class="carte">
            <div class="carte-tete"><h3>Journée du <?= e(date_fr($date)) ?></h3><span class="petit discret"><?= pluriel($recap['nombre'], 'mouvement', 'mouvements') ?></span></div>
            <dl class="totaux">
                <div><dt>Solde à l'ouverture</dt><dd><?= argent($recap['ouverture'], $devise) ?></dd></div>
                <?php foreach ($recap['entrees'] as $nature => $total): ?>
                <div class="totaux-solde"><dt><?= e(Tresorerie::NATURES[$nature] ?? $nature) ?></dt><dd>+ <?= argent($total, $devise) ?></dd></div>
                <?php endforeach; ?>
                <?php foreach ($recap['sorties'] as $nature => $total): ?>
                <div class="totaux-reste"><dt><?= e(Tresorerie::NATURES[$nature] ?? $nature) ?></dt><dd>− <?= argent($total, $devise) ?></dd></div>
                <?php endforeach; ?>
                <?php if (!$recap['entrees'] && !$recap['sorties']): ?>
                <div><dt>Aucun mouvement ce jour-là</dt><dd>—</dd></div>
                <?php endif; ?>
                <div class="totaux-total"><dt>Solde théorique</dt><dd><?= argent($recap['theorique'], $devise) ?></dd></div>
                <div class="totaux-secondaire"><dt>Entrées <?= argent($recap['total_entrees'], $devise) ?> · sorties <?= argent($recap['total_sorties'], $devise) ?></dt><dd></dd></div>
            </dl>
            <div class="carte-pied">
                <a href="<?= e(url('caisse-journal', ['caisse_id' => $caisse['id'], 'du' => $date, 'au' => $date])) ?>" class="petit">Voir les mouvements du jour</a>
            </div>
        </div>
    </div>

    <div class="pile">
        <?php if ($deja_cloturee): ?>
        <div class="note note-info"><?= icone('info') ?><div class="note-corps">
            <p><strong>Journée déjà clôturée.</strong> « <?= e($caisse['nom']) ?> » est clôturée jusqu'au <?= e(date_courte($derniere['date_cloture'])) ?>. Choisissez une date postérieure.</p>
        </div></div>
        <a href="<?= e(url('caisse-clotures', ['caisse_id' => $caisse['id']])) ?>" class="bouton bouton-contour">Voir les clôtures</a>
        <?php else: ?>
        <form method="post" action="<?= e(url('caisse-cloture')) ?>" class="carte" data-cloture data-theorique="<?= e(number_format((float) $recap['theorique'], 2, '.', '')) ?>" data-devise="<?= e($devise) ?>"
              data-confirmer="Clôturer « <?= e($caisse['nom']) ?> » pour le <?= e(date_courte($date)) ?> ? Plus aucun mouvement ne pourra être enregistré à cette date ou avant." data-confirmer-libelle="Clôturer la journée">
            <?= csrf_champ() ?><?= jeton_champ() ?>
            <input type="hidden" name="caisse_id" value="<?= (int) $caisse['id'] ?>">
            <input type="hidden" name="date" value="<?= e($date) ?>">
            <div class="carte-tete"><h3><?= e($caisse['nom']) ?></h3><span class="petit discret"><?= e(date_courte($date)) ?></span></div>
            <div class="champs champs-1">
                <div class="champ">
                    <label for="montant-compte">Montant compté <span class="requis" aria-hidden="true">*</span></label>
                    <div class="champ-monnaie">
                        <input type="text" id="montant-compte" name="montant_compte" inputmode="decimal" value="<?= ancien('montant_compte') ?>" required aria-describedby="montant-compte-aide">
                        <span class="devise"><?= e($devise) ?></span>
                    </div>
                    <p class="aide" id="montant-compte-aide">Ce qu'il y a réellement dans la caisse ou sur le compte. Solde théorique : <?= argent($recap['theorique'], $devise) ?>.</p>
                </div>
                <div class="champ">
                    <span class="libelle">Écart (compté − théorique)</span>
                    <p class="gras chiffre sans-marge" data-cloture-ecart aria-live="polite">Saisissez le montant compté</p>
                </div>
                <div class="champ">
                    <label for="justification">Justification de l'écart</label>
                    <textarea id="justification" name="justification" maxlength="255" aria-describedby="justification-aide"><?= ancien('justification') ?></textarea>
                    <p class="aide" id="justification-aide">Obligatoire si le montant compté diffère du solde théorique. L'écart est alors porté au journal pour aligner le solde sur le compté.</p>
                </div>
            </div>
            <div class="form-actions">
                <button class="bouton" data-en-ligne><?= icone('cadenas', 18) ?> Clôturer la journée</button>
                <a href="<?= e(url('caisse')) ?>" class="bouton bouton-contour">Annuler</a>
            </div>
        </form>
        <?php if ($derniere): ?>
        <p class="liste-resume">Dernière clôture : <?= e(date_courte($derniere['date_cloture'])) ?>, compté <?= argent($derniere['montant_compte'], $devise) ?>.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

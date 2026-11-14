<?php
/**
 * Fiche d'une mission, pour le livreur sur son téléphone : qui, où, quoi remettre, combien encaisser, puis les gestes.
 * Variables : $livraison (Livraison::mienne()), $articles ([['designation', 'quantite']] : ni prix d'achat ni marge),
 * $reste (montant encore à encaisser, devise de la livraison), $evenements, $preuves (photos de remise),
 * $paiements (ses encaissements pour cette livraison), $saisie (saisie revenue après un refus, ou []).
 */
$id = (int) $livraison['id'];
$statut = $livraison['statut'];
$devise = $livraison['devise'];
$autre_devise = $devise === 'USD' ? 'CDF' : 'USD';
$annulee = $livraison['vente_statut'] === 'annulee';
$carte = Livraison::lienCarte($livraison);
$route_action = 'ma-livraison-action';
$pieces = array_sum(array_column($articles, 'quantite'));
$a_encaisser = !$annulee && $reste > 0.004;
$peut_encaisser = $a_encaisser && in_array($statut, ['en_cours', 'livree'], true);
$geste = function (string $action, string $libelle, string $classes, ?string $confirmer = null, string $icone = '') use ($id) {
    ?>
    <form method="post" action="<?= e(url('ma-livraison-action')) ?>"<?= $confirmer !== null ? ' data-confirmer="' . e($confirmer) . '" data-confirmer-libelle="' . e($libelle) . '"' : '' ?>>
        <?= csrf_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <button class="<?= e($classes) ?>" data-en-ligne><?= $icone !== '' ? icone($icone, 18) . ' ' : '' ?><?= e($libelle) ?></button>
    </form>
    <?php
};
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('mes-livraisons')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Mes livraisons</a>
        <h1><?= e($livraison['client_nom']) ?> <?= etiquette_statut('livraison', $statut) ?></h1>
        <p class="page-sous-titre">Commande <?= e($livraison['vente_numero']) ?><?php if ($livraison['date_prevue']): ?> · prévue le <?= e(Livraison::datePrevue($livraison['date_prevue'])) ?><?php endif; ?></p>
    </div>
</div>

<div class="pile livraisons-mission">
    <?php if ($annulee): ?>
    <div class="note note-danger"><?= icone('erreur') ?><div class="note-corps"><p><strong>Commande annulée.</strong> Ne livrez pas et n'encaissez rien : appelez la boutique.</p></div></div>
    <?php endif; ?>

    <div class="carte pile pile-serree">
        <p class="livraisons-appel"><?= icone('telephone', 20) ?> <?= tel($livraison['telephone']) ?></p>
        <dl class="fiche">
            <?php if ($livraison['adresse'] !== ''): ?><div><dt>Adresse</dt><dd><?= e($livraison['adresse']) ?></dd></div><?php endif; ?>
            <?php if ($livraison['commune'] !== ''): ?><div><dt>Commune</dt><dd><?= e($livraison['commune']) ?></dd></div><?php endif; ?>
            <?php if ($livraison['quartier'] !== ''): ?><div><dt>Quartier</dt><dd><?= e($livraison['quartier']) ?></dd></div><?php endif; ?>
            <?php if ($livraison['repere'] !== ''): ?><div><dt>Repère</dt><dd><?= e($livraison['repere']) ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($carte): ?>
        <a href="<?= e($carte) ?>" class="bouton bouton-secondaire bouton-plein" data-sans-chargement><?= icone('lieu', 18) ?> Ouvrir la carte</a>
        <?php endif; ?>
    </div>

    <div class="carte">
        <div class="carte-tete"><h2>À remettre</h2><span class="discret petit"><?= e(pluriel($pieces, 'pièce', 'pièces')) ?></span></div>
        <ul class="liste-lignes">
            <?php foreach ($articles as $article): ?>
            <li><span class="ligne-texte"><strong class="livraisons-article"><?= e($article['designation']) ?></strong></span><span class="ligne-valeur livraisons-quantite">× <?= nombre($article['quantite']) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="carte <?= $a_encaisser ? 'carte-accent' : '' ?> livraisons-montant">
        <span class="livraisons-montant-libelle">Montant à encaisser</span>
        <?php if ($annulee): ?>
            <strong class="livraisons-montant-valeur">—</strong>
        <?php elseif ($a_encaisser): ?>
            <strong class="livraisons-montant-valeur"><?= argent($reste, $devise) ?></strong>
            <span class="petit discret">soit <?= argent(convertir($reste, $devise, $autre_devise, taux_du_jour()), $autre_devise) ?> au taux du jour · <?= etiquette_statut('paiement', $livraison['statut_paiement']) ?></span>
        <?php else: ?>
            <strong class="livraisons-montant-valeur texte-succes">Rien à encaisser</strong>
            <span class="petit discret"><?= etiquette_statut('paiement', $livraison['statut_paiement']) ?></span>
        <?php endif; ?>
    </div>

    <?php if (!$annulee): ?>
        <?php if ($statut === 'a_preparer'): ?>
        <div class="note note-info"><?= icone('info') ?><div class="note-corps"><p><strong>La boutique prépare la commande.</strong> Vous pourrez partir dès qu'elle sera prête.</p></div></div>

        <?php elseif ($statut === 'prete'): ?>
        <?php $geste('partir', 'Je pars livrer', 'bouton bouton-grand bouton-plein',
                     'Vous prenez en charge ' . pluriel($pieces, 'pièce', 'pièces') . ' pour ' . $livraison['client_nom'] . ' ?', 'camion'); ?>

        <?php elseif ($statut === 'en_cours'): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Remise au client</h2></div>
            <?php require __DIR__ . '/_remise.php'; ?>
        </div>

        <?php elseif ($statut === 'echec'): ?>
        <div class="note note-danger"><?= icone('erreur') ?><div class="note-corps"><p><strong>Livraison échouée.</strong> <?= e($livraison['motif_echec']) ?>. Les articles sont encore avec vous.</p></div></div>
        <?php $geste('retenter', 'Nouvelle tentative', 'bouton bouton-grand bouton-plein', null, 'camion'); ?>
        <?php $geste('retour', 'Je rapporte les articles à la boutique', 'bouton bouton-contour bouton-grand bouton-plein',
                     'Déclarer le retour en boutique ? La boutique contrôlera les articles à votre arrivée.'); ?>

        <?php elseif ($statut === 'livree'): ?>
            <?php if ($a_encaisser): ?>
            <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Livrée, mais pas entièrement payée.</strong> Il reste <?= argent($reste, $devise) ?> à encaisser.</p></div></div>
            <?php else: ?>
            <div class="note note-succes"><?= icone('succes') ?><div class="note-corps"><p><strong>Livrée et payée.</strong> Remise le <?= e(date_heure($livraison['date_remise'])) ?>.</p></div></div>
            <?php endif; ?>

        <?php elseif ($statut === 'retour'): ?>
        <div class="note note-info"><?= icone('info') ?><div class="note-corps"><p><strong>Retour déclaré.</strong> Rapportez les articles à la boutique : elle les contrôlera avant de les remettre en stock.</p></div></div>
        <?php endif; ?>

        <?php if ($peut_encaisser): ?>
        <div class="carte" id="encaisser">
            <div class="carte-tete"><h2>Encaisser</h2></div>
            <form method="post" action="<?= e(url('ma-livraison-action')) ?>" class="pile">
                <?= csrf_champ() ?><?= jeton_champ() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="encaisser">
                <div class="champ">
                    <label for="montant">Montant reçu du client</label>
                    <div class="champ-monnaie">
                        <input type="text" id="montant" name="montant" inputmode="decimal" autocomplete="off" required
                               value="<?= e($saisie['montant'] ?? rtrim(rtrim(number_format($reste, 2, ',', ''), '0'), ',')) ?>">
                        <select class="devise" name="devise" aria-label="Devise">
                            <?php foreach (array_keys(DEVISES) as $d): ?>
                            <option<?= ($saisie['devise'] ?? $devise) === $d ? ' selected' : '' ?>><?= e($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <fieldset class="champ">
                    <legend class="libelle">Reçu en</legend>
                    <div class="segments">
                        <?php foreach (Livraison::MOYENS as $moyen_cle => $moyen_libelle): ?>
                        <label><input type="radio" name="moyen" value="<?= e($moyen_cle) ?>"<?= ($saisie['moyen'] ?? 'especes') === $moyen_cle ? ' checked' : '' ?>><span><?= e($moyen_libelle) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div class="champ">
                    <label for="reference">Référence mobile money <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="reference" name="reference" maxlength="80" autocomplete="off" value="<?= e($saisie['reference'] ?? '') ?>">
                </div>
                <button class="bouton bouton-grand bouton-plein" data-en-ligne><?= icone('argent', 18) ?> Enregistrer l'encaissement</button>
                <p class="aide sans-marge">Cet argent reste avec vous jusqu'à son reversement à la boutique.</p>
            </form>
        </div>
        <?php endif; ?>

        <?php if ($statut === 'en_cours'): ?>
        <details class="depliant"<?= ($saisie['action'] ?? '') === 'echec' ? ' open' : '' ?>>
            <summary>La livraison a échoué</summary>
            <div class="depliant-corps">
                <?php require __DIR__ . '/_echec.php'; ?>
            </div>
        </details>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($paiements): ?>
    <div class="carte">
        <div class="carte-tete"><h2>Mes encaissements</h2></div>
        <ul class="liste-lignes">
            <?php foreach ($paiements as $paiement): ?>
            <li>
                <span class="ligne-texte"><strong><?= e(MOYENS_PAIEMENT[$paiement['moyen']] ?? $paiement['moyen']) ?></strong><span><?= e(date_heure($paiement['date_paiement'])) ?></span></span>
                <span class="ligne-valeur"><?= argent($paiement['montant'], $paiement['devise']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php if ($livraison['preuve_type']): ?>
    <div class="carte">
        <div class="carte-tete"><h2>Preuve de remise</h2><?= etiquette(Livraison::PREUVES[$livraison['preuve_type']] ?? $livraison['preuve_type'], 'succes') ?></div>
        <?php if ($livraison['preuve_detail'] !== ''): ?><p class="sans-marge"><?= e($livraison['preuve_detail']) ?></p><?php endif; ?>
        <?php if ($preuves): ?>
        <div class="livraisons-photos espace-haut">
            <?php foreach ($preuves as $piece): ?>
            <a href="<?= e(Depot::url((int) $piece['id'])) ?>" target="_blank" rel="noopener" data-sans-chargement><img src="<?= e(Depot::url((int) $piece['id'])) ?>" alt="Photo de la remise" loading="lazy"></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <details class="depliant">
        <summary>Historique</summary>
        <div class="depliant-corps">
            <?php require __DIR__ . '/_chronologie.php'; ?>
        </div>
    </details>
</div>

<?php
/**
 * Fiche d'une vente : articles, totaux, paiements, retours, livraison, mouvements de stock, et le reçu à imprimer.
 * Variables : $vente (Vente::trouver), $lignes (Vente::lignes), $paiements (Vente::paiements), $retours (Retour::deVente),
 *   $mouvements (mouvements de stock de la vente et de ses retours), $livraison (?array, Livraison::deVente),
 *   $caisses (Tresorerie::caisses, vide sans permission d'argent), $reste (float, reste à payer), $a_rembourser (float),
 *   $marge (?array : cout, net, marge, estime — seulement avec couts.voir), $saisie (saisie d'une fenêtre revenue en erreur).
 */
$id = (int) $vente['id'];
$devise = (string) $vente['devise'];
$autre_devise = $devise === 'USD' ? 'CDF' : 'USD';
$annulee = $vente['statut'] === 'annulee';
$sortie = $vente['sortie_le'] !== null;
$a_livrer = $vente['mode_remise'] === 'livraison';
$domaine_remise = $a_livrer ? 'livraison' : 'remise';
$retournable = 0;
foreach ($lignes as $l) {
    $retournable += (int) $l['quantite_sortie'] - (int) $l['quantite_retournee'];
}
$peut_encaisser = peut('paiements.encaisser') && !$annulee && $reste > 0.004;
$peut_rembourser = peut('remboursements.faire') && $a_rembourser > 0.004;
$peut_annuler = peut('ventes.annuler') && !$annulee && !$sortie;
$peut_retourner = peut('ventes.creer', 'ventes.annuler') && !$annulee && $sortie && $retournable > 0;
$fenetre = (string) ($saisie['formulaire'] ?? '');
$maintenant = date('Y-m-d\TH:i');
$montant_champ = fn(float $m, string $d): string => $d === 'CDF' ? (string) round($m) : rtrim(rtrim(number_format($m, 2, ',', ''), '0'), ',');

// Fenêtre d'encaissement ou de remboursement : mêmes champs, seuls le sens et le plafond changent.
$fenetre_argent = function (string $sens, float $montant, string $titre, string $libelle, string $bouton) use ($vente, $id, $devise, $caisses, $saisie, $fenetre, $maintenant, $montant_champ): void {
    $ouverte = $fenetre === $sens;
    $v = $ouverte ? $saisie : [];
    $devise_choisie = devise_valide($v['devise'] ?? null) ? $v['devise'] : $devise;
    $moyen_choisi = isset(MOYENS_PAIEMENT[$v['moyen'] ?? '']) ? $v['moyen'] : 'especes'; ?>
<dialog class="modale" id="fenetre-<?= e($sens) ?>" aria-labelledby="fenetre-<?= e($sens) ?>-titre"<?= $ouverte ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url($sens === 'paiement' ? 'vente-paiement' : 'vente-rembourser')) ?>" data-ventes-argent
          data-montant="<?= e($montant) ?>" data-devise-vente="<?= e($devise) ?>" data-taux="<?= e(taux_du_jour()) ?>" data-libelle="<?= e($libelle) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="vente_id" value="<?= $id ?>">
        <input type="hidden" name="formulaire" value="<?= e($sens) ?>">
        <div class="modale-tete">
            <h2 id="fenetre-<?= e($sens) ?>-titre"><?= e($titre) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <div class="champ">
                <label for="<?= e($sens) ?>-montant">Montant</label>
                <div class="champ-monnaie">
                    <input type="text" id="<?= e($sens) ?>-montant" name="montant" inputmode="decimal" required aria-describedby="<?= e($sens) ?>-aide"
                           value="<?= e($v['montant'] ?? $montant_champ($montant, $devise)) ?>" data-ventes-argent-montant>
                    <select class="devise" name="devise" aria-label="Devise" data-ventes-argent-devise>
                        <?php foreach (array_keys(DEVISES) as $d): ?>
                        <option value="<?= e($d) ?>"<?= $devise_choisie === $d ? ' selected' : '' ?>><?= e($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="aide" id="<?= e($sens) ?>-aide" data-ventes-argent-aide><?= e($libelle) ?> : <?= argent($montant, $devise) ?>.</p>
            </div>
            <fieldset class="champ">
                <legend class="libelle">Moyen de paiement</legend>
                <div class="segments">
                    <?php foreach (MOYENS_PAIEMENT as $cle => $nom): ?>
                    <label><input type="radio" name="moyen" value="<?= e($cle) ?>"<?= $moyen_choisi === $cle ? ' checked' : '' ?> data-ventes-moyen><span><?= e($nom) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="champ">
                <label for="<?= e($sens) ?>-caisse"><?= $sens === 'paiement' ? 'Caisse ou compte qui reçoit l\'argent' : 'Caisse ou compte d\'où sort l\'argent' ?></label>
                <select id="<?= e($sens) ?>-caisse" name="caisse_id" required data-ventes-caisse>
                    <?php foreach ($caisses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" data-devise="<?= e($c['devise']) ?>" data-type="<?= e($c['type']) ?>"<?= (string) ($v['caisse_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?> (<?= e($c['devise']) ?>)<?= $sens === 'remboursement' ? ' — solde ' . argent($c['solde'], $c['devise']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="aide">La caisse doit être dans la devise du montant.</p>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="<?= e($sens) ?>-reference">Référence <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="<?= e($sens) ?>-reference" name="reference" maxlength="80" value="<?= e($v['reference'] ?? '') ?>" placeholder="N° de transaction…">
                </div>
                <div class="champ">
                    <label for="<?= e($sens) ?>-date">Date</label>
                    <input type="datetime-local" id="<?= e($sens) ?>-date" name="date_paiement" value="<?= e($v['date_paiement'] ?? $maintenant) ?>" max="<?= e(date('Y-m-d\T23:59', strtotime('+1 day'))) ?>"<?php
                        // Sans caisse.gerer, le serveur refuse une date de plus de Vente::ANTIDATAGE_JOURS jours : le champ l'annonce.
                        if ($date_min = Vente::dateLaPlusAncienne()): ?> min="<?= e($date_min) ?>T00:00" aria-describedby="<?= e($sens) ?>-date-aide"<?php endif; ?>>
                    <?php if ($date_min): ?><p class="aide" id="<?= e($sens) ?>-date-aide">Au plus tôt le <?= e(date_courte($date_min)) ?> : pour une date plus ancienne, demandez à un gérant.</p><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Fermer</button>
            <button class="bouton" data-en-ligne><?= e($bouton) ?></button>
        </div>
    </form>
</dialog>
<?php };
?>
<div class="non-imprime">
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('ventes')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Ventes</a>
        <h1>Vente <?= e($vente['numero']) ?></h1>
        <p class="ventes-statuts"><?= etiquette_statut('commande', $vente['statut']) ?> <?= etiquette_statut('paiement', $vente['statut_paiement']) ?> <?= $annulee ? '' : etiquette_statut($domaine_remise, $vente['statut_livraison']) ?></p>
        <p class="page-sous-titre">Enregistrée le <?= e(date_heure($vente['cree_le'])) ?><?= $vente['vendeur'] ? ' par ' . e($vente['vendeur']) : '' ?> · <?= e(Vente::CANAUX[$vente['canal']] ?? $vente['canal']) ?></p>
    </div>
    <div class="page-actions ventes-actions">
        <?php if ($vente['statut'] === 'en_attente' && peut('ventes.creer')): ?>
        <a href="<?= e(url('vente-modifier', ['id' => $id])) ?>" class="bouton bouton-contour"><?= icone('modifier', 18) ?> Modifier</a>
        <form method="post" action="<?= e(url('vente-action')) ?>">
            <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="confirmer">
            <button class="bouton" data-en-ligne><?= icone('coche', 18) ?> Confirmer</button>
        </form>
        <?php endif; ?>
        <?php if ($vente['statut'] === 'confirmee' && !$sortie && !$a_livrer && peut('ventes.creer')): ?>
        <form method="post" action="<?= e(url('vente-action')) ?>" data-confirmer="Remettre les articles au client ? Ils sortent du stock." data-confirmer-libelle="Remettre au client">
            <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="remettre">
            <button class="bouton" data-en-ligne><?= icone('articles', 18) ?> Remettre au client</button>
        </form>
        <?php endif; ?>
        <?php if ($peut_encaisser): ?>
        <button type="button" class="bouton<?= $vente['statut'] === 'en_attente' || ($vente['statut'] === 'confirmee' && !$sortie && !$a_livrer) ? ' bouton-secondaire' : '' ?>" data-ouvrir="#fenetre-paiement"><?= icone('argent', 18) ?> Encaisser</button>
        <?php endif; ?>
        <?php if ($peut_rembourser): ?>
        <button type="button" class="bouton" data-ouvrir="#fenetre-remboursement"><?= icone('retour', 18) ?> Rembourser</button>
        <?php endif; ?>
        <a href="<?= e(url('vente-recu', ['id' => $id])) ?>" class="bouton bouton-contour" target="_blank" rel="noopener" data-sans-chargement><?= icone('piece', 18) ?> Reçu PDF</a>
        <button type="button" class="bouton bouton-contour" data-imprimer><?= icone('imprimer', 18) ?> Imprimer</button>
    </div>
</div>

<?php if ($annulee): ?>
<div class="note note-danger espace-bas"><?= icone('erreur') ?><div class="note-corps"><p><strong>Vente annulée le <?= e(date_heure($vente['annule_le'])) ?>.</strong> Motif : <?= e($vente['motif_annulation']) ?></p></div></div>
<?php endif; ?>
<?php if ($a_rembourser > 0.004): ?>
<div class="note note-alerte espace-bas"><?= icone('alerte') ?><div class="note-corps"><p><strong><?= argent($a_rembourser, $devise) ?> à rembourser au client.</strong>
    <?= $annulee ? 'La vente est annulée alors qu\'un paiement avait été encaissé.' : 'Il a payé plus que ce qu\'il doit après le retour contrôlé.' ?>
    <?= peut('remboursements.faire') ? '' : 'Le remboursement est fait par un gérant.' ?></p></div></div>
<?php elseif (!$annulee && $sortie && $reste > 0.004): ?>
<div class="note note-alerte espace-bas"><?= icone('alerte') ?><div class="note-corps"><p><strong>Reste <?= argent($reste, $devise) ?> à payer.</strong> Les articles sont sortis, mais la vente ne sera clôturée qu'une fois entièrement payée.</p></div></div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <section class="carte carte-sans-marge" aria-labelledby="titre-articles">
            <div class="carte-tete ventes-carte-tete"><h2 id="titre-articles">Articles</h2><span class="discret petit"><?= pluriel(array_sum(array_map('intval', array_column($lignes, 'quantite'))), 'pièce', 'pièces') ?></span></div>
            <div class="tableau-cadre">
                <table class="tableau">
                    <thead>
                        <tr><th>Article</th><th class="num">Qté</th><th class="num">Prix unitaire</th><th class="num">Total</th><?php if ($marge !== null): ?><th class="num">Coût unitaire</th><?php endif; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lignes as $l): ?>
                        <tr>
                            <td class="principal"><?= e($l['designation']) ?><small>Réf. <?= e($l['reference']) ?>
                                <?php if ((int) $l['quantite_retournee'] > 0): ?> · <span class="ventes-retourne"><?= (int) $l['quantite_retournee'] ?> retournée<?= (int) $l['quantite_retournee'] > 1 ? 's' : '' ?></span><?php endif; ?>
                                <?php if ($vente['statut'] === 'en_attente' && (int) $l['disponible'] < (int) $l['quantite']): ?> · <span class="texte-danger">stock insuffisant : <?= (int) $l['disponible'] ?> disponible<?= (int) $l['disponible'] > 1 ? 's' : '' ?></span><?php endif; ?></small></td>
                            <td data-libelle="Quantité" class="num"><?= nombre($l['quantite']) ?></td>
                            <td data-libelle="Prix unitaire" class="num"><?= argent($l['prix_unitaire'], $devise) ?></td>
                            <td data-libelle="Total" class="num gras"><?= argent((int) $l['quantite'] * (float) $l['prix_unitaire'], $devise) ?></td>
                            <?php if ($marge !== null): ?>
                            <td data-libelle="Coût unitaire" class="num discret"><?= argent((int) $l['quantite_sortie'] > 0 ? $l['cout_unitaire'] : $l['cout_actuel'], devise_principale()) ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="titre-paiements">
            <div class="section-titre"><h2 id="titre-paiements">Paiements</h2>
                <?php if ($peut_encaisser): ?><button type="button" class="bouton bouton-petit bouton-secondaire" data-ouvrir="#fenetre-paiement"><?= icone('plus', 16) ?> Encaisser</button><?php endif; ?></div>
            <?php if (!$paiements): ?>
            <p class="discret">Aucun paiement enregistré pour cette vente.</p>
            <?php else: ?>
            <div class="tableau-cadre">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Moyen</th><th>Reçu par</th><th>Enregistré par</th><th class="num">Montant</th></tr></thead>
                    <tbody>
                        <?php foreach ($paiements as $p): $remboursement = $p['sens'] === 'remboursement'; ?>
                        <tr>
                            <td class="principal"><?= e(date_heure($p['date_paiement'])) ?><?= $remboursement ? ' ' . etiquette('Remboursement', 'violet') : '' ?></td>
                            <td data-libelle="Moyen"><?= e(MOYENS_PAIEMENT[$p['moyen']] ?? $p['moyen']) ?><?php if ($p['reference'] !== ''): ?><small>Réf. <?= e($p['reference']) ?></small><?php endif; ?></td>
                            <td data-libelle="<?= $remboursement ? 'Sorti de' : 'Reçu par' ?>"><?php if ($p['recu_par'] === 'livreur'): ?><?= e($p['livreur'] ?? 'Livreur') ?><small>livreur — à reverser en caisse</small><?php else: ?><?= e($p['caisse'] ?? '—') ?><?php endif; ?></td>
                            <td data-libelle="Enregistré par"><?= e($p['auteur'] ?? '—') ?></td>
                            <td data-libelle="Montant" class="num gras"><?= $remboursement ? '− ' : '' ?><?= argent($p['montant'], $p['devise']) ?>
                                <?php if ($p['devise'] !== $devise): ?><small>soit <?= argent($p['montant_vente'], $devise) ?> au taux de <?= nombre($p['taux']) ?></small><?php endif; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </section>

        <?php if ($retours || $peut_retourner): ?>
        <section aria-labelledby="titre-retours">
            <div class="section-titre"><h2 id="titre-retours">Retours</h2>
                <?php if ($peut_retourner): ?><a href="<?= e(url('retour', ['vente' => $id])) ?>" class="bouton bouton-petit bouton-contour"><?= icone('retour', 16) ?> Déclarer un retour</a><?php endif; ?></div>
            <?php if (!$retours): ?>
            <p class="discret">Aucun retour sur cette vente.</p>
            <?php else: ?>
            <div class="carte carte-sans-marge">
                <ul class="liste-lignes">
                    <?php foreach ($retours as $r): ?>
                    <li><a href="<?= e(url('retour', ['id' => $r['id']])) ?>">
                        <span class="ligne-texte"><strong><?= pluriel((int) $r['unites'], 'pièce retournée', 'pièces retournées') ?> <?= etiquette_statut('retour', $r['statut']) ?></strong>
                            <span>Déclaré le <?= e(date_courte($r['cree_le'])) ?><?= $r['declarant'] ? ' par ' . e($r['declarant']) : '' ?><?= $r['motif'] !== '' ? ' · ' . e($r['motif']) : '' ?></span></span>
                        <?php if ($r['statut'] === 'controle'): ?><span class="ligne-valeur"><?= (int) $r['reintegrees'] ?> en stock<span><?= (int) $r['endommagees'] ?> endommagée<?= (int) $r['endommagees'] > 1 ? 's' : '' ?></span></span><?php endif; ?>
                        <?= icone('chevron-droit', 18) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <details class="depliant">
            <summary>Mouvements de stock <span class="compteur"><?= count($mouvements) ?></span></summary>
            <div class="depliant-corps">
                <?php if (!$mouvements): ?>
                <p class="discret sans-marge">Aucun mouvement : rien n'est réservé tant que la commande n'est pas confirmée.</p>
                <?php else: ?>
                <div class="tableau-cadre defile">
                    <table class="tableau tableau-compact tableau-defile">
                        <thead><tr><th>Date</th><th>Article</th><th>Mouvement</th><th class="num">Physique</th><th class="num">Réservé</th><th>Par</th></tr></thead>
                        <tbody>
                            <?php foreach ($mouvements as $m): ?>
                            <tr>
                                <td><?= e(date_heure($m['cree_le'])) ?></td>
                                <td><?= e(designation_variante($m)) ?></td>
                                <td><?= e(Stock::TYPES[$m['type']] ?? $m['type']) ?></td>
                                <td class="num"><?= (int) $m['quantite'] !== 0 ? ((int) $m['quantite'] > 0 ? '+' : '−') . abs((int) $m['quantite']) : '·' ?></td>
                                <td class="num"><?= (int) $m['effet_reserve'] !== 0 ? ((int) $m['effet_reserve'] > 0 ? '+' : '−') . abs((int) $m['effet_reserve']) : '·' ?></td>
                                <td><?= e($m['auteur'] ?? '—') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </details>

        <?php if ($peut_annuler || ($vente['statut'] === 'confirmee' && $sortie && peut('ventes.creer'))): ?>
        <div class="boutons">
            <?php if ($vente['statut'] === 'confirmee' && $sortie && peut('ventes.creer')): ?>
            <form method="post" action="<?= e(url('vente-action')) ?>">
                <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cloturer">
                <button class="bouton bouton-contour" data-en-ligne>Clôturer la vente</button>
            </form>
            <?php endif; ?>
            <?php if ($peut_annuler): ?>
            <button type="button" class="bouton bouton-danger bouton-contour" data-ouvrir="#fenetre-annulation">Annuler la vente</button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <aside class="pile">
        <section class="carte" aria-labelledby="titre-totaux">
            <div class="carte-tete"><h2 id="titre-totaux">Montants</h2></div>
            <dl class="totaux">
                <div><dt>Sous-total</dt><dd><?= argent($vente['sous_total'], $devise) ?></dd></div>
                <?php if ((float) $vente['remise'] > 0): ?><div><dt>Remise</dt><dd>− <?= argent($vente['remise'], $devise) ?></dd></div><?php endif; ?>
                <?php if ((float) $vente['frais_livraison'] > 0): ?><div><dt>Frais de livraison</dt><dd><?= argent($vente['frais_livraison'], $devise) ?></dd></div><?php endif; ?>
                <div class="totaux-total"><dt>Total</dt><dd><?= argent($vente['total'], $devise) ?></dd></div>
                <div class="totaux-secondaire"><dt>Soit, au taux de <?= nombre($vente['taux']) ?></dt><dd><?= argent(convertir($vente['total'], $devise, $autre_devise, $vente['taux']), $autre_devise) ?></dd></div>
                <?php if (Vente::retoursMarchandises($vente) > 0): ?><div><dt>Retours contrôlés</dt><dd>− <?= argent(Vente::retoursMarchandises($vente), $devise) ?></dd></div><?php endif; ?>
                <?php // Livraison jamais aboutie et tout est revenu : la course n'est pas due.
                if (Vente::fraisLivraisonAnnules($vente) > 0): ?><div><dt>Frais de livraison annulés</dt><dd>− <?= argent(Vente::fraisLivraisonAnnules($vente), $devise) ?></dd></div><?php endif; ?>
                <div class="totaux-solde"><dt>Encaissé</dt><dd><?= argent($vente['montant_encaisse'], $devise) ?></dd></div>
                <?php if ((float) $vente['montant_rembourse'] > 0): ?><div><dt>Remboursé</dt><dd>− <?= argent($vente['montant_rembourse'], $devise) ?></dd></div><?php endif; ?>
                <?php if ($a_rembourser > 0.004): ?>
                <div class="totaux-reste"><dt>À rembourser au client</dt><dd><?= argent($a_rembourser, $devise) ?></dd></div>
                <?php elseif (!$annulee): ?>
                <div class="<?= $reste > 0.004 ? 'totaux-reste' : 'totaux-solde' ?>"><dt>Reste à payer</dt><dd><?= argent(max(0, $reste), $devise) ?></dd></div>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($marge !== null): ?>
        <section class="carte" aria-labelledby="titre-marge">
            <div class="carte-tete"><h2 id="titre-marge">Marge</h2><?= $marge['estime'] ? etiquette('Estimation', 'contour') : '' ?></div>
            <dl class="fiche">
                <div><dt>Ventes nettes (hors frais de livraison)</dt><dd><?= argent($marge['net'], $devise) ?></dd></div>
                <div><dt>Coût des articles</dt><dd><?= argent($marge['cout'], $devise) ?></dd></div>
                <div><dt>Marge</dt><dd class="<?= $marge['marge'] < 0 ? 'texte-danger' : 'texte-succes' ?>"><?= argent($marge['marge'], $devise) ?></dd></div>
            </dl>
            <?php if ($marge['estime']): ?><p class="aide espace-haut">Le coût de revient est figé à la sortie du stock ; d'ici là, c'est le coût actuel.</p><?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="carte" aria-labelledby="titre-client">
            <div class="carte-tete"><h2 id="titre-client">Client</h2>
                <?php if ($vente['client_id'] && peut('clients.voir')): ?><a href="<?= e(url('client', ['id' => $vente['client_id']])) ?>" class="petit">Sa fiche</a><?php endif; ?></div>
            <dl class="fiche">
                <div><dt>Nom</dt><dd><?= $vente['client_nom'] !== '' ? e($vente['client_nom']) : '<span class="discret">Client au comptoir</span>' ?></dd></div>
                <?php if ($vente['client_telephone'] !== ''): ?><div><dt>Téléphone</dt><dd><?= tel($vente['client_telephone']) ?></dd></div><?php endif; ?>
                <div><dt>Remise des articles</dt><dd><?= e(Vente::MODES_REMISE[$vente['mode_remise']] ?? '') ?></dd></div>
                <?php if ($vente['notes'] !== ''): ?><div><dt>Notes</dt><dd class="ventes-notes"><?= e($vente['notes']) ?></dd></div><?php endif; ?>
            </dl>
        </section>

        <?php if ($a_livrer && !$annulee): ?>
        <section class="carte" aria-labelledby="titre-livraison">
            <div class="carte-tete"><h2 id="titre-livraison"><?= icone('camion', 18) ?> Livraison</h2>
                <?php if ($livraison && peut('livraisons.voir')): ?><a href="<?= e(url('livraison', ['id' => $livraison['id']])) ?>" class="petit">Ouvrir la livraison</a><?php endif; ?></div>
            <?php if (!$livraison): ?>
            <p class="discret sans-marge">La livraison de cette vente est introuvable.</p>
            <?php else: ?>
            <dl class="fiche">
                <div><dt>Statut</dt><dd><?= etiquette_statut('livraison', $livraison['statut']) ?></dd></div>
                <div><dt>Adresse</dt><dd><?= e(implode(', ', array_filter([$livraison['adresse'], $livraison['quartier'], $livraison['commune']]))) ?></dd></div>
                <?php if ($livraison['repere'] !== ''): ?><div><dt>Repère</dt><dd><?= e($livraison['repere']) ?></dd></div><?php endif; ?>
                <?php if (!empty($livraison['date_prevue'])): ?><div><dt>Prévue le</dt><dd><?= e(date_heure($livraison['date_prevue'])) ?></dd></div><?php endif; ?>
                <div><dt>Livreur</dt><dd><?= !empty($livraison['livreur_nom']) ? e($livraison['livreur_nom']) : '<span class="discret">Pas encore affecté</span>' ?></dd></div>
            </dl>
            <?php if ($livraison['code_remise'] !== '' && $livraison['statut'] !== 'livree'): ?>
            <div class="ventes-code espace-haut">
                <span>Code de remise à communiquer au client</span>
                <strong class="chiffre"><?= e($livraison['code_remise']) ?></strong>
                <small>Le client le donne au livreur en recevant ses articles.</small>
            </div>
            <?php endif; ?>
            <?php if ($vente['statut'] === 'en_attente'): ?><p class="aide espace-haut">Confirmez la commande pour qu'elle puisse partir en livraison.</p><?php endif; ?>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="carte" aria-labelledby="titre-suivi">
            <div class="carte-tete"><h2 id="titre-suivi">Suivi</h2></div>
            <ol class="chronologie">
                <li class="fait"><span class="chronologie-titre">Commande enregistrée</span><time datetime="<?= e(str_replace(' ', 'T', $vente['cree_le'])) ?>"><?= e(date_heure($vente['cree_le'])) ?></time></li>
                <?php if ($vente['confirme_le']): ?>
                <li class="fait"><span class="chronologie-titre">Confirmée : articles réservés</span><time datetime="<?= e(str_replace(' ', 'T', $vente['confirme_le'])) ?>"><?= e(date_heure($vente['confirme_le'])) ?></time></li>
                <?php elseif (!$annulee): ?>
                <li class="actuel"><span class="chronologie-titre">À confirmer</span><span class="chronologie-detail">Rien n'est encore réservé dans le stock</span></li>
                <?php endif; ?>
                <?php if ($sortie): ?>
                <li class="fait"><span class="chronologie-titre"><?= $a_livrer ? 'Départ en livraison : sortie du stock' : 'Remise au client : sortie du stock' ?></span><time datetime="<?= e(str_replace(' ', 'T', $vente['sortie_le'])) ?>"><?= e(date_heure($vente['sortie_le'])) ?></time></li>
                <?php elseif (!$annulee): ?>
                <li class="<?= $vente['confirme_le'] ? 'actuel' : 'a-venir' ?>"><span class="chronologie-titre"><?= $a_livrer ? 'Départ en livraison' : 'Remise au client' ?></span><span class="chronologie-detail">À venir</span></li>
                <?php endif; ?>
                <?php if ($annulee): ?>
                <li class="echec"><span class="chronologie-titre">Annulée</span><time datetime="<?= e(str_replace(' ', 'T', (string) $vente['annule_le'])) ?>"><?= e(date_heure($vente['annule_le'])) ?></time><p><?= e($vente['motif_annulation']) ?></p></li>
                <?php elseif ($vente['statut'] === 'cloturee'): ?>
                <li class="fait"><span class="chronologie-titre">Clôturée : remise et soldée</span><time datetime="<?= e(str_replace(' ', 'T', (string) $vente['cloture_le'])) ?>"><?= e(date_heure($vente['cloture_le'])) ?></time></li>
                <?php else: ?>
                <li class="a-venir"><span class="chronologie-titre">Clôture</span><span class="chronologie-detail">Automatique dès que la vente est remise et entièrement payée</span></li>
                <?php endif; ?>
            </ol>
        </section>
    </aside>
</div>

<?php
if ($peut_encaisser) {
    $fenetre_argent('paiement', $reste, 'Encaisser un paiement', 'Reste à payer', 'Encaisser');
}
if ($peut_rembourser) {
    $fenetre_argent('remboursement', $a_rembourser, 'Rembourser le client', 'À rembourser', 'Rembourser');
}
?>
<?php if ($peut_annuler): ?>
<dialog class="modale" id="fenetre-annulation" aria-labelledby="fenetre-annulation-titre"<?= $fenetre === 'annulation' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e(url('vente-action')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="annuler"><input type="hidden" name="formulaire" value="annulation">
        <div class="modale-tete">
            <h2 id="fenetre-annulation-titre">Annuler la vente <?= e($vente['numero']) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="sans-marge"><?= $vente['statut'] === 'confirmee' ? 'Les articles réservés redeviennent disponibles.' : 'Rien n\'était réservé : la commande est simplement annulée.' ?>
                <?php if ((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse'] > 0.004): ?>
                <strong><?= argent((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse'], $devise) ?> déjà encaissés seront à rembourser au client.</strong>
                <?php endif; ?></p>
            <div class="champ">
                <label for="motif-annulation">Motif de l'annulation <span class="requis" aria-hidden="true">*</span></label>
                <textarea id="motif-annulation" name="motif" maxlength="255" required placeholder="Le client a changé d'avis, erreur de saisie…"><?= e($fenetre === 'annulation' ? ($saisie['motif'] ?? '') : '') ?></textarea>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Ne pas annuler</button>
            <button class="bouton bouton-danger" data-en-ligne>Annuler la vente</button>
        </div>
    </form>
</dialog>
<?php endif; ?>
</div>

<?php /* Reçu : seul élément imprimé par le bouton « Imprimer » (ticket de 72 mm ou A4). */ ?>
<div class="recu imprime-seul">
    <div class="recu-tete">
        <strong><?= e(boutique()['nom'] ?? '') ?></strong>
        <p><?= e(implode(' · ', array_filter([(string) (boutique()['adresse'] ?? ''), (string) (boutique()['ville'] ?? ''), telephone_affiche(boutique()['telephone'] ?? '')]))) ?></p>
    </div>
    <dl class="recu-meta">
        <div><dt>Reçu</dt><dd><?= e($vente['numero']) ?></dd></div>
        <div><dt>Date</dt><dd><?= e(date_heure($vente['cree_le'])) ?></dd></div>
        <?php if ($vente['client_nom'] !== ''): ?><div><dt>Client</dt><dd><?= e($vente['client_nom']) ?></dd></div><?php endif; ?>
        <?php if ($vente['client_telephone'] !== ''): ?><div><dt>Téléphone</dt><dd><?= e(telephone_affiche($vente['client_telephone'])) ?></dd></div><?php endif; ?>
        <?php if ($vente['vendeur']): ?><div><dt>Vendeur</dt><dd><?= e($vente['vendeur']) ?></dd></div><?php endif; ?>
        <?php if ($annulee): ?><div><dt>Statut</dt><dd>VENTE ANNULÉE</dd></div><?php endif; ?>
    </dl>
    <table class="recu-lignes">
        <thead><tr><th>Article</th><th class="num">Qté</th><th class="num">Prix</th><th class="num">Total</th></tr></thead>
        <tbody>
            <?php foreach ($lignes as $l): ?>
            <tr><td><?= e($l['designation']) ?></td><td class="num"><?= nombre($l['quantite']) ?></td>
                <td class="num"><?= nombre($l['prix_unitaire'], $devise === 'CDF' ? 0 : 2) ?></td>
                <td class="num"><?= nombre((int) $l['quantite'] * (float) $l['prix_unitaire'], $devise === 'CDF' ? 0 : 2) ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <dl class="totaux">
        <?php foreach (Recu::totaux($vente) as [$libelle, $valeur, $style]): ?>
        <div<?= $libelle === 'Total' ? ' class="totaux-total"' : '' ?>><dt><?= e($libelle) ?></dt><dd><?= e($valeur) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ($paiements): ?>
    <dl class="recu-meta ventes-recu-paiements">
        <?php foreach ($paiements as $p): ?>
        <div><dt><?= e(date_courte($p['date_paiement'])) ?> · <?= e(MOYENS_PAIEMENT[$p['moyen']] ?? $p['moyen']) ?><?= $p['sens'] === 'remboursement' ? ' (remboursement)' : '' ?></dt>
            <dd><?= $p['sens'] === 'remboursement' ? '− ' : '' ?><?= argent($p['montant'], $p['devise']) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <div class="recu-pied">
        <p>Merci de votre confiance.</p>
        <?php if ((boutique()['mentions_recu'] ?? '') !== ''): ?><p><?= e(boutique()['mentions_recu']) ?></p><?php endif; ?>
    </div>
</div>

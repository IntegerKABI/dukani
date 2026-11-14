<?php
/**
 * Fiche d'un approvisionnement : articles et écarts de réception, frais et coût de revient, réceptions, règlements, pièces.
 * Variables : $appro (Appro::trouver), $lignes (Appro::lignes), $frais (Appro::frais), $receptions (Appro::receptions),
 *             $reglements (Appro::reglements, vide sans couts.voir), $pieces (Depot::liste), $caisses (Tresorerie::caisses, vide
 *             sans appros.payer), $couts (bool : couts.voir), $saisie (saisie d'une fenêtre revenue en erreur : action, montant…).
 */
$id = (int) $appro['id'];
$devise = $appro['devise'];
$principale = devise_principale();
$statut = $appro['statut'];
$recevable = in_array($statut, Appro::RECEVABLES, true) && peut('appros.recevoir');
$reglable = $couts && !in_array($statut, ['brouillon', 'annule'], true) && $appro['reste_du'] > 0.004 && peut('appros.payer') && $caisses;
$frais_ajoutables = !in_array($statut, ['recu_total', 'annule'], true) && peut('appros.gerer');
$annulable = $statut !== 'annule' && !$receptions && (float) $appro['montant_paye'] <= 0 && peut('appros.gerer');
$quantite_totale = (int) $appro['quantite_achetee'];
// Des unités sont entrées en stock à un coût que des frais ajoutés depuis ont dépassé : elles gardent leur coût d'entrée.
$frais_tardifs = array_filter($lignes, fn($l) => $l['cout_entre'] !== null && abs($l['cout_entre'] - $l['cout_unitaire']) > 0.00005);
$rouvrir = (string) ($saisie['action'] ?? '');
$champ = fn(string $nom, string $defaut = '') => e(is_scalar($saisie[$nom] ?? null) ? (string) $saisie[$nom] : $defaut);
$nombre_champ = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
$action = url('appro-action');
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('appros')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Approvisionnements</a>
        <h1>Achat <?= e($appro['numero']) ?> <?= etiquette_statut('appro', $statut) ?></h1>
        <p class="page-sous-titre">Acheté le <?= e(date_courte($appro['date_achat'])) ?><?php if ($appro['fournisseur'] !== null): ?> chez
            <?php if (peut('fournisseurs.voir')): ?><a href="<?= e(url('fournisseur', ['id' => $appro['fournisseur_id']])) ?>"><?= e($appro['fournisseur']) ?></a><?php else: ?><?= e($appro['fournisseur']) ?><?php endif; ?><?php endif; ?><?= $appro['acheteur'] !== null ? ' · par ' . e($appro['acheteur']) : '' ?></p>
    </div>
    <div class="page-actions">
        <?php if ($statut === 'brouillon' && peut('appros.gerer')): ?>
        <a href="<?= e(url('appro-modifier', ['id' => $id])) ?>" class="bouton bouton-contour"><?= icone('modifier', 18) ?> Modifier</a>
        <form method="post" action="<?= e($action) ?>" class="appros-action">
            <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="valider">
            <button class="bouton" data-en-ligne><?= icone('coche', 18) ?> Valider l'achat</button>
        </form>
        <?php endif; ?>
        <?php if ($statut === 'achete' && peut('appros.gerer')): ?>
        <form method="post" action="<?= e($action) ?>" class="appros-action">
            <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="acheminer">
            <button class="bouton bouton-contour" data-en-ligne><?= icone('camion', 18) ?> En acheminement</button>
        </form>
        <?php endif; ?>
        <?php if ($reglable): ?>
        <button type="button" class="bouton bouton-secondaire" data-ouvrir="#regler"><?= icone('argent', 18) ?> Régler</button>
        <?php endif; ?>
        <?php if ($recevable): ?>
        <a href="<?= e(url('appro-reception', ['id' => $id])) ?>" class="bouton"><?= icone('stock', 18) ?> Réceptionner</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($statut === 'brouillon'): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>Brouillon.</strong> Les articles sont encore modifiables. Validez l'achat pour pouvoir le réceptionner et le régler.</p></div></div>
<?php elseif ($appro['reste_a_recevoir'] > 0 && $statut === 'recu_partiel'): ?>
<div class="note note-alerte espace-bas"><?= icone('alerte') ?><div class="note-corps"><p><strong>Reste à recevoir.</strong> <?= e(pluriel($appro['reste_a_recevoir'], 'pièce n\'est pas encore arrivée', 'pièces ne sont pas encore arrivées')) ?> : seules les quantités acceptées au contrôle sont entrées en stock.</p></div></div>
<?php elseif ($appro['reste_a_recevoir'] > 0): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>En attente de réception.</strong> <?= e(pluriel($appro['reste_a_recevoir'], 'pièce achetée', 'pièces achetées')) ?> : le stock n'augmentera qu'à la réception, pour les quantités acceptées au contrôle.</p></div></div>
<?php endif; ?>

<div class="colonnes">
    <div class="pile">
        <div class="carte carte-sans-marge">
            <div class="carte-tete"><h2>Articles</h2><span class="discret petit"><?= nombre($appro['quantite_recue']) ?> reçues sur <?= nombre($quantite_totale) ?></span></div>
            <div class="tableau-cadre">
                <table class="tableau">
                    <thead>
                        <tr><th>Article</th><th class="num">Acheté</th><th class="num">Accepté</th><th class="num">Refusé</th><th>Restant</th>
                            <?php if ($couts): ?><th class="num">Prix unitaire</th><th class="num">Montant</th><?php endif; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lignes as $l): $traite = (int) $l['quantite_recue'] + (int) $l['quantite_refusee']; ?>
                        <tr>
                            <td class="principal"><?php if (peut('stock.voir')): ?><a href="<?= e(url('stock-variante', ['id' => $l['variante_id']])) ?>"><?= e($l['libelle']) ?></a><?php else: ?><?= e($l['libelle']) ?><?php endif; ?><small>Réf. <?= e($l['reference']) ?></small></td>
                            <td data-libelle="Acheté" class="num"><?= nombre($l['quantite']) ?></td>
                            <td data-libelle="Accepté (en stock)" class="num gras<?= (int) $l['quantite_recue'] > 0 ? ' texte-succes' : '' ?>"><?= nombre($l['quantite_recue']) ?></td>
                            <td data-libelle="Refusé" class="num<?= (int) $l['quantite_refusee'] > 0 ? ' texte-danger gras' : '' ?>"><?= nombre($l['quantite_refusee']) ?></td>
                            <td data-libelle="Restant" class="appros-reception">
                                <div class="progression">
                                    <div class="progression-tete"><span><?= nombre($traite) ?> / <?= nombre($l['quantite']) ?></span><span><?= $statut === 'annule' ? 'annulé' : ($l['reste'] > 0 ? 'reste ' . nombre($l['reste']) : 'complet') ?></span></div>
                                    <progress class="<?= $l['reste'] > 0 ? 'alerte' : 'succes' ?>" value="<?= $traite ?>" max="<?= max(1, (int) $l['quantite']) ?>"><?= nombre($traite) ?> sur <?= nombre($l['quantite']) ?></progress>
                                </div>
                            </td>
                            <?php if ($couts): ?>
                            <td data-libelle="Prix unitaire" class="num"><?= argent($l['prix_unitaire'], $devise) ?></td>
                            <td data-libelle="Montant" class="num gras"><?= argent($l['montant'], $devise) ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><td class="principal">Total</td><td data-libelle="Acheté" class="num"><?= nombre($quantite_totale) ?></td>
                            <td data-libelle="Accepté (en stock)" class="num"><?= nombre($appro['quantite_recue']) ?></td><td data-libelle="Refusé" class="num"><?= nombre($appro['quantite_refusee']) ?></td>
                            <td data-libelle="Restant"><?= $statut === 'annule' ? '—' : nombre($quantite_totale - (int) $appro['quantite_recue'] - (int) $appro['quantite_refusee']) ?></td>
                            <?php if ($couts): ?><td></td><td data-libelle="Montant" class="num"><?= argent($appro['total_articles'], $devise) ?></td><?php endif; ?></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <?php if ($couts): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Frais d'approvisionnement</h2>
                <?php if ($frais_ajoutables && $statut !== 'brouillon'): ?>
                <button type="button" class="bouton bouton-petit bouton-contour" data-ouvrir="#frais"><?= icone('plus', 16) ?> Ajouter un frais</button>
                <?php endif; ?>
            </div>
            <?php if (!$frais): ?>
            <p class="discret sans-marge">Aucun frais de transport, de manutention ni de douane sur cet achat<?= $statut === 'brouillon' ? ' : ils s\'ajoutent en modifiant le brouillon' : '' ?>.</p>
            <?php else: ?>
            <ul class="liste-lignes">
                <?php foreach ($frais as $f): ?>
                <li>
                    <span class="ligne-texte"><strong><?= e(Appro::TYPES_FRAIS[$f['type']] ?? $f['type']) ?></strong><span><?= e(implode(' · ', array_filter([$f['libelle'], 'ajouté le ' . date_courte($f['cree_le'])]))) ?></span></span>
                    <span class="ligne-valeur"><?= argent($f['montant'], $devise) ?></span>
                    <?php if ($statut !== 'brouillon' && $statut !== 'annule' && !$receptions && peut('appros.gerer')): ?>
                    <form method="post" action="<?= e($action) ?>" data-confirmer="Retirer ce frais de <?= e(argent($f['montant'], $devise)) ?> ?" data-confirmer-libelle="Retirer le frais" data-confirmer-danger>
                        <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="frais-retirer"><input type="hidden" name="frais_id" value="<?= (int) $f['id'] ?>">
                        <button class="bouton bouton-icone bouton-discret" aria-label="Retirer ce frais"><?= icone('supprimer') ?></button>
                    </form>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <div class="carte carte-sans-marge">
            <div class="carte-tete"><h2>Coût de revient</h2><?= etiquette(Appro::METHODES[$appro['methode_repartition']], 'accent') ?></div>
            <div class="appros-methode">
                <p><strong>Méthode de répartition des frais : <?= e(mb_strtolower(Appro::METHODES[$appro['methode_repartition']])) ?>.</strong>
                    <?= e(Appro::EXPLICATIONS_METHODES[$appro['methode_repartition']]) ?></p>
                <p class="discret petit sans-marge">Coût de revient d'une pièce = prix d'achat + part des frais<?= $devise !== $principale ? ', converti en ' . e($principale) . ' au taux de l\'achat (' . e(Appro::tauxAffiche($appro['taux'])) . ' FC pour 1 $)' : '' ?>.
                    C'est ce coût qui entre dans le coût moyen pondéré du stock à chaque réception.</p>
            </div>
            <?php if ($frais_tardifs): ?>
            <div class="note note-alerte appros-note"><?= icone('alerte') ?><div class="note-corps"><p><strong>Frais ajoutés après une réception.</strong>
                Les pièces déjà entrées en stock gardent le coût de leur réception (colonne « Déjà entré ») : il n'est pas recalculé.
                Le nouveau coût s'applique aux pièces qui restent à recevoir.</p></div></div>
            <?php endif; ?>
            <div class="tableau-cadre">
                <table class="tableau">
                    <thead><tr><th>Article</th><th class="num">Prix d'achat</th><th class="num">Part des frais</th><th class="num">Coût de revient</th><th class="num">Déjà entré</th></tr></thead>
                    <tbody>
                        <?php foreach ($lignes as $l):
                            $calcul = (float) $appro['total_frais'] <= 0 ? 'Aucun frais à répartir'
                                : ($appro['methode_repartition'] === 'valeur' && (float) $appro['total_articles'] > 0
                                    ? argent($appro['total_frais'], $devise) . ' × (' . argent($l['montant'], $devise) . ' ÷ ' . argent($appro['total_articles'], $devise) . ') ÷ ' . nombre($l['quantite']) . ' pièces'
                                    : argent($appro['total_frais'], $devise) . ' ÷ ' . nombre($quantite_totale) . ' pièces achetées'); ?>
                        <tr>
                            <td class="principal"><?= e($l['libelle']) ?></td>
                            <td data-libelle="Prix d'achat" class="num"><?= argent($l['prix_unitaire'], $devise) ?></td>
                            <td data-libelle="Part des frais par pièce" class="num"><?= e(Appro::montantPrecis($l['frais_unitaire'], $devise)) ?><small><?= e($calcul) ?></small></td>
                            <td data-libelle="Coût de revient" class="num gras"><?= e(Appro::montantPrecis($l['cout_unitaire'], $principale)) ?>
                                <?php if ($devise !== $principale): ?><small><?= e(Appro::montantPrecis((float) $l['prix_unitaire'] + (float) $l['frais_unitaire'], $devise)) ?></small><?php endif; ?></td>
                            <td data-libelle="Déjà entré en stock" class="num"><?php if ($l['cout_entre'] === null): ?><span class="discret">—</span><?php else: ?>
                                <?= nombre($l['quantite_recue']) ?> à <?= e(Appro::montantPrecis($l['cout_entre'], $principale)) ?><?php endif; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="carte">
            <div class="carte-tete"><h2>Réceptions</h2><?php if ($recevable): ?><a href="<?= e(url('appro-reception', ['id' => $id])) ?>" class="bouton bouton-petit bouton-contour">Réceptionner</a><?php endif; ?></div>
            <?php if (!$receptions): ?>
            <p class="discret sans-marge">Aucune réception pour l'instant : rien n'est encore entré en stock.</p>
            <?php else: ?>
            <ol class="chronologie">
                <?php foreach ($receptions as $r): ?>
                <li class="fait">
                    <span class="chronologie-titre">Réception du <?= e(date_heure($r['date_reception'])) ?></span>
                    <span class="chronologie-detail"><?= $r['auteur'] !== null ? 'Contrôlée par ' . e($r['auteur']) : '' ?></span>
                    <ul class="appros-recu">
                        <?php foreach ($r['lignes'] as $rl): ?>
                        <li><?= e($rl['libelle']) ?> :
                            <strong class="texte-succes"><?= e(pluriel((int) $rl['quantite_acceptee'], 'acceptée', 'acceptées')) ?></strong><?php if ((int) $rl['quantite_refusee'] > 0): ?>,
                            <strong class="texte-danger"><?= e(pluriel((int) $rl['quantite_refusee'], 'refusée', 'refusées')) ?></strong><?php endif; ?><?= $rl['observation'] !== '' ? ' — ' . e($rl['observation']) : '' ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($r['notes'] !== ''): ?><p><?= e($r['notes']) ?></p><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
        </div>
    </div>

    <div class="pile">
        <?php if ($couts): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Montants</h2><span class="discret petit">en <?= e($devise) ?></span></div>
            <dl class="totaux">
                <div><dt>Articles</dt><dd><?= argent($appro['total_articles'], $devise) ?></dd></div>
                <div><dt>Frais</dt><dd><?= argent($appro['total_frais'], $devise) ?></dd></div>
                <div class="totaux-total"><dt>Total de l'achat</dt><dd><?= argent($appro['total'], $devise) ?></dd></div>
                <?php if ($devise !== $principale): ?>
                <div class="totaux-secondaire"><dt>Soit, au taux de <?= e(Appro::tauxAffiche($appro['taux'])) ?></dt><dd><?= argent(convertir($appro['total'], $devise, $principale, $appro['taux']), $principale) ?></dd></div>
                <?php endif; ?>
                <?php if (!in_array($statut, ['brouillon', 'annule'], true)): ?>
                <?php // Ce qui est refusé au contrôle n'est pas dû au fournisseur.
                if ((float) $appro['total_refuse'] > 0.004): ?>
                <div><dt>Refusé au contrôle</dt><dd>− <?= argent($appro['total_refuse'], $devise) ?></dd></div>
                <?php endif; ?>
                <div class="totaux-solde"><dt>Payé</dt><dd><?= argent($appro['montant_paye'], $devise) ?></dd></div>
                <?php if ($appro['reste_du'] < -0.004): // payé d'avance, puis refus au contrôle ?>
                <div class="totaux-reste"><dt>Avoir chez le fournisseur</dt><dd><?= argent(-$appro['reste_du'], $devise) ?></dd></div>
                <?php else: ?>
                <div class="<?= $appro['reste_du'] > 0.004 ? 'totaux-reste' : 'totaux-solde' ?>"><dt>Reste dû</dt><dd><?= $appro['reste_du'] > 0.004 ? argent($appro['reste_du'], $devise) : 'Soldé' ?></dd></div>
                <?php endif; ?>
                <?php endif; ?>
            </dl>
            <?php if ($reglable): ?>
            <button type="button" class="bouton bouton-plein espace-haut" data-ouvrir="#regler"><?= icone('argent', 18) ?> Régler le fournisseur</button>
            <?php endif; ?>
        </div>

        <?php if (!in_array($statut, ['brouillon', 'annule'], true)): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Règlements</h2></div>
            <?php if (!$reglements): ?>
            <p class="discret sans-marge">Aucun règlement enregistré.</p>
            <?php else: ?>
            <ul class="liste-lignes">
                <?php foreach ($reglements as $m): ?>
                <li>
                    <span class="ligne-texte"><strong><?= e(date_courte($m['date_operation'])) ?> · <?= e($m['caisse']) ?></strong><span><?= e(implode(' · ', array_filter([$m['motif'], $m['auteur']]))) ?></span></span>
                    <span class="ligne-valeur"><?= argent($m['montant_document'], $devise) ?><?php if ($m['devise'] !== $devise): ?><span>sorti : <?= argent($m['montant'], $m['devise']) ?></span><?php endif; ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <div class="carte">
            <div class="carte-tete"><h2>Informations</h2></div>
            <dl class="fiche">
                <div><dt>Date de l'achat</dt><dd><?= e(date_fr($appro['date_achat'])) ?></dd></div>
                <div><dt>Fournisseur</dt><dd><?= $appro['fournisseur'] !== null ? e($appro['fournisseur']) : '<span class="discret">Non précisé</span>' ?></dd></div>
                <div><dt>Agent acheteur</dt><dd><?= $appro['acheteur'] !== null ? e($appro['acheteur']) : '<span class="discret">Non précisé</span>' ?></dd></div>
                <div><dt>Devise et taux</dt><dd><?= e($devise) ?> · <?= e(Appro::tauxAffiche($appro['taux'])) ?> FC pour 1 $</dd></div>
                <div><dt>Répartition des frais</dt><dd><?= e(Appro::METHODES[$appro['methode_repartition']]) ?></dd></div>
                <div><dt>Enregistré</dt><dd><?= e(date_heure($appro['cree_le'])) ?><?= $appro['auteur'] !== null ? ' par ' . e($appro['auteur']) : '' ?></dd></div>
            </dl>
            <?php if ($appro['notes'] !== ''): ?><p class="appros-notes espace-haut"><?= e($appro['notes']) ?></p><?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h2>Factures et reçus</h2><?php if ($pieces): ?><span class="compteur"><?= count($pieces) ?></span><?php endif; ?></div>
            <?php if (!$pieces): ?>
            <p class="discret">Aucune pièce jointe.</p>
            <?php else: ?>
            <ul class="appros-pieces">
                <?php foreach ($pieces as $p): ?>
                <li><a href="<?= e(Depot::url((int) $p['id'])) ?>" target="_blank" rel="noopener" data-sans-chargement title="<?= e($p['nom_origine']) ?>">
                    <?php if (str_starts_with($p['type_mime'], 'image/')): ?>
                    <img src="<?= e(Depot::url((int) $p['id'])) ?>" alt="Pièce jointe : <?= e($p['nom_origine']) ?>" loading="lazy">
                    <?php else: ?>
                    <span class="appros-piece-pdf"><?= icone('piece', 24) ?><span>PDF</span></span>
                    <?php endif; ?>
                </a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if (peut('appros.gerer')): ?>
            <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="pile pile-serree">
                <?= csrf_champ() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="pieces">
                <label class="depot">
                    <input type="file" name="pieces[]" accept="image/*,application/pdf" multiple required data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                    <span class="depot-icone"><?= icone('photo', 24) ?></span>
                    <span class="depot-texte"><strong>Ajouter une photo ou un PDF</strong><span data-depot-nom><?= e(taille_fichier((int) config('depot_taille_max'))) ?> au plus par fichier</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la pièce choisie" hidden>
                </label>
                <button class="bouton bouton-contour" data-en-ligne>Joindre</button>
            </form>
            <?php endif; ?>
        </div>

        <?php if ($annulable): ?>
        <button type="button" class="bouton bouton-danger bouton-contour" data-ouvrir="#annuler">Annuler cet achat</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($reglable): ?>
<dialog class="modale" id="regler" aria-labelledby="regler-titre"<?= $rouvrir === 'payer' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e($action) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="payer"><input type="hidden" name="formulaire" value="appro-fiche-<?= $id ?>">
        <div class="modale-tete">
            <h2 id="regler-titre">Régler le fournisseur</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="discret sans-marge">Reste dû sur <?= e($appro['numero']) ?> : <strong><?= argent($appro['reste_du'], $devise) ?></strong>. Le règlement sort de la caisse choisie, une seule fois.</p>
            <div class="champ">
                <label for="regler-montant">Montant réglé <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="regler-montant" name="montant" inputmode="decimal" required value="<?= $rouvrir === 'payer' ? $champ('montant') : e($nombre_champ($appro['reste_du'])) ?>">
                    <span class="devise"><?= e($devise) ?></span>
                </div>
            </div>
            <div class="champ">
                <label for="regler-caisse">Caisse ou compte <span class="requis" aria-hidden="true">*</span></label>
                <select id="regler-caisse" name="caisse_id" required data-appros-caisse data-devise="<?= e($devise) ?>">
                    <?php foreach ($caisses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" data-devise="<?= e($c['devise']) ?>"<?= ($rouvrir === 'payer' ? (int) ($saisie['caisse_id'] ?? 0) === (int) $c['id'] : false) ? ' selected' : '' ?>><?= e($c['nom']) ?> — solde <?= argent($c['solde'], $c['devise']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ" data-appros-taux>
                <label for="regler-taux">Taux appliqué</label>
                <div class="champ-monnaie">
                    <input type="text" id="regler-taux" name="taux" inputmode="decimal" value="<?= $rouvrir === 'payer' ? $champ('taux') : e($nombre_champ(taux_du_jour())) ?>" aria-describedby="regler-taux-aide">
                    <span class="devise">FC pour 1 $</span>
                </div>
                <p class="aide" id="regler-taux-aide">La caisse n'est pas en <?= e($devise) ?> : la somme sortie est convertie à ce taux, l'achat garde son montant en <?= e($devise) ?>.</p>
            </div>
            <div class="champs">
                <div class="champ">
                    <label for="regler-date">Date</label>
                    <input type="date" id="regler-date" name="date" value="<?= $rouvrir === 'payer' ? $champ('date', date('Y-m-d')) : e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="champ">
                    <label for="regler-reference">Référence <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="regler-reference" name="reference" maxlength="80" value="<?= $rouvrir === 'payer' ? $champ('reference') : '' ?>" placeholder="N° de reçu, de transaction…">
                </div>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Enregistrer le règlement</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($frais_ajoutables && $statut !== 'brouillon' && $couts): ?>
<dialog class="modale" id="frais" aria-labelledby="frais-titre"<?= $rouvrir === 'frais' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e($action) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="frais"><input type="hidden" name="formulaire" value="appro-fiche-<?= $id ?>">
        <div class="modale-tete">
            <h2 id="frais-titre">Ajouter un frais</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <?php if ($receptions): ?>
            <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p>Des pièces de cet achat sont déjà en stock : elles garderont le coût de leur réception. Ce frais ne pèsera que sur les pièces encore à recevoir.</p></div></div>
            <?php endif; ?>
            <div class="champ">
                <label for="frais-type">Type de frais</label>
                <select id="frais-type" name="type">
                    <?php foreach (Appro::TYPES_FRAIS as $type => $libelle): ?>
                    <option value="<?= e($type) ?>"<?= $rouvrir === 'frais' && ($saisie['type'] ?? '') === $type ? ' selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="frais-libelle">Précision <span class="facultatif">(facultatif)</span></label>
                <input type="text" id="frais-libelle" name="libelle" maxlength="150" value="<?= $rouvrir === 'frais' ? $champ('libelle') : '' ?>" placeholder="Transporteur, n° de quittance…">
            </div>
            <div class="champ">
                <label for="frais-montant">Montant <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="frais-montant" name="montant" inputmode="decimal" required value="<?= $rouvrir === 'frais' ? $champ('montant') : '' ?>">
                    <span class="devise"><?= e($devise) ?></span>
                </div>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Ajouter le frais</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($annulable): ?>
<dialog class="modale" id="annuler" aria-labelledby="annuler-titre"<?= $rouvrir === 'annuler' ? ' data-ouverte' : '' ?>>
    <form method="post" action="<?= e($action) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="annuler"><input type="hidden" name="formulaire" value="appro-fiche-<?= $id ?>">
        <div class="modale-tete">
            <h2 id="annuler-titre">Annuler l'achat <?= e($appro['numero']) ?></h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">
            <p class="sans-marge">Rien n'a été reçu ni payé : l'achat peut être annulé. Il reste consultable, avec son motif.</p>
            <div class="champ">
                <label for="annuler-motif">Motif de l'annulation <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="annuler-motif" name="motif" maxlength="200" required value="<?= $rouvrir === 'annuler' ? $champ('motif') : '' ?>" placeholder="Commande doublée, fournisseur en rupture…">
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Garder l'achat</button>
            <button class="bouton bouton-danger" data-en-ligne>Annuler l'achat</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

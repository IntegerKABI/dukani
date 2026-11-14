<?php
/**
 * Fiche d'une livraison (gérant).
 * Variables : $livraison (Livraison::trouver()), $vente (Vente::trouver() ou null), $lignes (Vente::lignes()),
 * $reste (Vente::reste() : reste à payer de la commande), $evenements, $preuves (photos de remise : Depot::liste()),
 * $paiements (encaissements du livreur), $retour (retour déclaré ou null), $livreurs (livreurs actifs),
 * $saisie (saisie revenue après un refus, ou []).
 */
$onglet = 'liste';
$id = (int) $livraison['id'];
$statut = $livraison['statut'];
$gerer = peut('livraisons.gerer');
$avant_depart = in_array($statut, Livraison::AVANT_DEPART, true);
$chez_livreur = in_array($statut, Livraison::CHEZ_LE_LIVREUR, true);
$annulee = !$vente || $vente['statut'] === 'annulee';
$confirmee = $vente && $vente['statut'] === 'confirmee';
$devise = $livraison['devise'];
$carte = Livraison::lienCarte($livraison);
$route_action = 'livraison-action';
$lien_vente = $vente && peut('ventes.voir') ? url('vente', ['id' => $vente['id']]) : null;
$action_revenue = (string) ($saisie['action'] ?? '');
// Formulaire d'un geste simple (un bouton) : préparer, partir, retenter, retour.
$geste = function (string $action, string $libelle, string $classes = 'bouton', ?string $confirmer = null) use ($id) {
    ?>
    <form method="post" class="livraisons-geste" action="<?= e(url('livraison-action')) ?>"<?= $confirmer !== null ? ' data-confirmer="' . e($confirmer) . '" data-confirmer-libelle="' . e($libelle) . '"' : '' ?>>
        <?= csrf_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <button class="<?= e($classes) ?>" data-en-ligne><?= e($libelle) ?></button>
    </form>
    <?php
};
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('livraisons')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Livraisons</a>
        <h1>Livraison <?= e($livraison['vente_numero']) ?> <?= etiquette_statut('livraison', $statut) ?></h1>
        <p class="page-sous-titre">
            Commande <?php if ($lien_vente): ?><a href="<?= e($lien_vente) ?>"><?= e($livraison['vente_numero']) ?></a><?php else: ?><?= e($livraison['vente_numero']) ?><?php endif; ?>
            <?php if ($vente): ?> · <?= etiquette_statut('commande', $vente['statut']) ?> <?= etiquette_statut('paiement', $vente['statut_paiement']) ?><?php endif; ?>
        </p>
    </div>
    <?php if ($gerer && !$annulee): ?>
    <div class="page-actions">
        <?php if ($statut === 'a_preparer'): ?>
            <?php $geste('preparer', 'Marquer prête'); ?>
        <?php elseif ($statut === 'prete'): ?>
            <?php if ($livraison['livreur_id'] && $confirmee): ?>
                <?php $geste('partir', 'Départ en livraison', 'bouton', 'Faire partir la livraison ? Les articles sortent du stock et sont confiés à ' . $livraison['livreur_nom'] . '.'); ?>
            <?php endif; ?>
        <?php elseif ($statut === 'en_cours'): ?>
            <button type="button" class="bouton" data-ouvrir="#remise"><?= icone('coche', 18) ?> Confirmer la remise</button>
            <button type="button" class="bouton bouton-danger bouton-contour" data-ouvrir="#echec">Déclarer un échec</button>
        <?php elseif ($statut === 'echec'): ?>
            <?php $geste('retenter', 'Nouvelle tentative'); ?>
            <?php $geste('retour', 'Retour en boutique', 'bouton bouton-contour', 'Déclarer le retour en boutique ? Les articles ne reviendront en stock qu\'après leur contrôle.'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="pile espace-bas">
    <?php if ($annulee): ?>
    <div class="note note-danger"><?= icone('erreur') ?><div class="note-corps"><p><strong>La vente est annulée.</strong> Cette livraison ne doit plus partir.</p></div></div>
    <?php elseif ($avant_depart && !$confirmee): ?>
    <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Commande pas encore confirmée.</strong> Le départ sera possible une fois la commande confirmée (c'est la confirmation qui réserve les articles).</p></div></div>
    <?php endif; ?>
    <?php if ($statut === 'prete' && !$livraison['livreur_id']): ?>
    <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Aucun livreur.</strong> Affectez un livreur pour que la livraison puisse partir.</p></div></div>
    <?php endif; ?>
    <?php if ($chez_livreur): ?>
    <div class="note note-info"><?= icone('info') ?><div class="note-corps"><p><strong>Articles confiés à <?= e($livraison['livreur_nom'] ?? 'un livreur') ?>.</strong> Ils sont sortis du stock et ne sont pas encore remis au client.</p></div></div>
    <?php endif; ?>
    <?php if ($statut === 'echec'): ?>
    <div class="note note-danger"><?= icone('erreur') ?><div class="note-corps"><p><strong>Livraison échouée.</strong> <?= e($livraison['motif_echec']) ?>. Décidez d'une nouvelle tentative ou du retour en boutique.</p></div></div>
    <?php endif; ?>
    <?php if ($statut === 'retour'): ?>
    <div class="note note-info"><?= icone('info') ?><div class="note-corps">
        <p><strong>Retour en boutique déclaré.</strong>
        <?php if ($retour && $retour['statut'] === 'controle'): ?>
            Le retour a été contrôlé : les articles en bon état sont revenus en stock.
        <?php else: ?>
            Les articles ne reviennent en stock qu'après le contrôle du retour.
        <?php endif; ?>
        <?php if ($retour && peut('ventes.voir')): ?>
            <a href="<?= e(url('retour', ['id' => $retour['id']])) ?>"><?= $retour['statut'] === 'controle' ? 'Voir le retour' : 'Contrôler le retour' ?></a>
        <?php endif; ?></p>
    </div></div>
    <?php endif; ?>
    <?php if ($statut === 'livree' && !$annulee): ?>
        <?php if ($reste > 0.004): ?>
        <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
            <p><strong>Livrée, mais pas entièrement payée.</strong> Il reste <?= argent($reste, $devise) ?> à encaisser : la commande reste ouverte tant que son paiement est incomplet.
            <?php if ($lien_vente && peut('paiements.encaisser')): ?><a href="<?= e($lien_vente) ?>">Encaisser en caisse</a><?php endif; ?></p>
        </div></div>
        <?php else: ?>
        <div class="note note-succes"><?= icone('succes') ?><div class="note-corps"><p><strong>Livrée et entièrement payée.</strong></p></div></div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="colonnes">
    <div class="pile">
        <div class="carte">
            <div class="carte-tete">
                <h2>Coordonnées</h2>
                <?php if ($gerer && $avant_depart): ?>
                <button type="button" class="bouton bouton-petit bouton-contour" data-ouvrir="#corriger"><?= icone('modifier', 16) ?> Corriger</button>
                <?php endif; ?>
            </div>
            <dl class="fiche">
                <div><dt>Client</dt><dd><?= e($livraison['client_nom']) ?></dd></div>
                <div><dt>Téléphone</dt><dd><?= tel($livraison['telephone']) ?></dd></div>
                <div><dt>Adresse</dt><dd><?= e($livraison['adresse'] ?: '—') ?></dd></div>
                <div><dt>Commune · quartier</dt><dd><?= e(Livraison::lieu($livraison) ?: '—') ?></dd></div>
                <div><dt>Repère</dt><dd><?= e($livraison['repere'] ?: '—') ?></dd></div>
                <div><dt>Point GPS</dt><dd>
                    <?php if ($carte): ?>
                        <a href="<?= e($carte) ?>" class="chiffre"><?= e((float) $livraison['gps_lat']) ?>, <?= e((float) $livraison['gps_lng']) ?></a>
                    <?php else: ?>—<?php endif; ?>
                </dd></div>
                <div><dt>Date prévue</dt><dd><?= e(Livraison::datePrevue($livraison['date_prevue']) ?: 'Non fixée') ?></dd></div>
                <?php if ($livraison['date_remise']): ?>
                <div><dt>Remise le</dt><dd><?= e(date_heure($livraison['date_remise'])) ?></dd></div>
                <?php endif; ?>
                <div><dt>Frais de livraison</dt><dd><?= argent($livraison['frais'], $devise) ?></dd></div>
            </dl>
        </div>

        <div class="carte carte-sans-marge">
            <div class="carte-tete">
                <h2>Articles de la commande</h2>
                <?php if ($chez_livreur): ?><?= etiquette('Confiés au livreur', 'accent') ?><?php endif; ?>
            </div>
            <div class="tableau-cadre">
                <table class="tableau tableau-compact">
                    <thead>
                        <tr><th>Article</th><th class="num">Qté</th><?php if ($chez_livreur): ?><th class="num">Chez le livreur</th><?php endif; ?><th class="num">Prix unitaire</th><th class="num">Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lignes as $ligne): ?>
                        <tr>
                            <td class="principal"><?= e($ligne['designation']) ?></td>
                            <td data-libelle="Quantité" class="num"><?= nombre($ligne['quantite']) ?></td>
                            <?php if ($chez_livreur): ?>
                            <td data-libelle="Chez le livreur" class="num gras"><?= nombre(max(0, (int) $ligne['quantite_sortie'] - (int) $ligne['quantite_retournee'])) ?></td>
                            <?php endif; ?>
                            <td data-libelle="Prix unitaire" class="num"><?= argent($ligne['prix_unitaire'], $devise) ?></td>
                            <td data-libelle="Total" class="num gras"><?= argent((float) $ligne['prix_unitaire'] * (int) $ligne['quantite'], $devise) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($vente): ?>
            <div class="carte-pied">
                <dl class="totaux">
                    <?php if ((float) $vente['remise'] > 0): ?><div><dt>Remise</dt><dd>− <?= argent($vente['remise'], $devise) ?></dd></div><?php endif; ?>
                    <div><dt>Frais de livraison</dt><dd><?= argent($vente['frais_livraison'], $devise) ?></dd></div>
                    <div class="totaux-total"><dt>Total de la commande</dt><dd><?= argent($vente['total'], $devise) ?></dd></div>
                    <div class="totaux-solde"><dt>Déjà encaissé</dt><dd><?= argent((float) $vente['montant_encaisse'] - (float) $vente['montant_rembourse'], $devise) ?></dd></div>
                    <?php if ($reste > 0.004): ?>
                    <div class="totaux-reste"><dt>Montant à encaisser</dt><dd><?= argent($reste, $devise) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($livraison['preuve_type']): ?>
        <div class="carte">
            <div class="carte-tete"><h2>Preuve de remise</h2><?= etiquette(Livraison::PREUVES[$livraison['preuve_type']] ?? $livraison['preuve_type'], 'succes') ?></div>
            <dl class="fiche">
                <div><dt>Remise le</dt><dd><?= e(date_heure($livraison['date_remise'])) ?></dd></div>
                <?php if ($livraison['preuve_detail'] !== ''): ?>
                <div><dt><?= $livraison['preuve_type'] === 'signature' ? 'Reçu par' : 'Détail' ?></dt><dd><?= e($livraison['preuve_detail']) ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($preuves): ?>
            <div class="livraisons-photos espace-haut">
                <?php foreach ($preuves as $piece): ?>
                <a href="<?= e(Depot::url((int) $piece['id'])) ?>" target="_blank" rel="noopener" data-sans-chargement><img src="<?= e(Depot::url((int) $piece['id'])) ?>" alt="Photo de la remise" loading="lazy"></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="carte<?= $paiements ? ' carte-sans-marge' : '' ?>">
            <div class="carte-tete">
                <h2>Encaissements du livreur</h2>
                <?php if (peut('reversements.recevoir') && $paiements): ?><a href="<?= e(url('reversements')) ?>" class="petit">Reversements</a><?php endif; ?>
            </div>
            <?php if (!$paiements): ?>
            <p class="discret sans-marge">Le livreur n'a rien encaissé pour cette livraison.</p>
            <?php else: ?>
            <div class="tableau-cadre">
                <table class="tableau tableau-compact">
                    <thead><tr><th>Date</th><th>Livreur</th><th>Moyen</th><th class="num">Montant</th></tr></thead>
                    <tbody>
                        <?php foreach ($paiements as $paiement): ?>
                        <tr>
                            <td class="principal"><?= e(date_heure($paiement['date_paiement'])) ?></td>
                            <td data-libelle="Livreur"><?= e($paiement['livreur_nom'] ?? '—') ?></td>
                            <td data-libelle="Moyen"><?= e(MOYENS_PAIEMENT[$paiement['moyen']] ?? $paiement['moyen']) ?><?php if ($paiement['reference'] !== ''): ?><small><?= e($paiement['reference']) ?></small><?php endif; ?></td>
                            <td data-libelle="Montant" class="num gras"><?= argent($paiement['montant'], $paiement['devise']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="carte-pied"><p class="petit discret sans-marge">Cet argent est chez le livreur : il n'entre en caisse qu'à son reversement.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="pile">
        <?php if ($gerer && !in_array($statut, ['livree', 'retour'], true) && !$annulee): ?>
        <div class="carte carte-accent centre">
            <p class="petit gras sans-marge">Code de remise</p>
            <p class="livraisons-code" aria-label="Code de remise"><?= e($livraison['code_remise']) ?></p>
            <p class="petit discret sans-marge">À communiquer au client : le livreur le lui demandera à la remise.</p>
        </div>
        <?php endif; ?>

        <div class="carte">
            <div class="carte-tete"><h2>Livreur</h2></div>
            <?php if ($livraison['livreur_id']): ?>
            <p class="sans-marge"><strong><?= e($livraison['livreur_nom']) ?></strong><br><?= tel($livraison['livreur_telephone']) ?></p>
            <?php else: ?>
            <p class="discret sans-marge">Aucun livreur affecté.</p>
            <?php endif; ?>
            <?php if ($gerer && $avant_depart && !$annulee): ?>
                <?php if (!$livreurs): ?>
                <p class="petit texte-alerte espace-haut sans-marge">Aucun compte actif n'a le rôle « Livreur ». Créez-en un dans Paramètres › Utilisateurs.</p>
                <?php else: ?>
                <form method="post" action="<?= e(url('livraison-action')) ?>" class="pile pile-serree espace-haut">
                    <?= csrf_champ() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="action" value="affecter">
                    <div class="champ">
                        <label for="livreur_id"><?= $livraison['livreur_id'] ? 'Changer de livreur' : 'Affecter à' ?></label>
                        <select id="livreur_id" name="livreur_id">
                            <option value="">Aucun livreur</option>
                            <?php foreach ($livreurs as $livreur): ?>
                            <option value="<?= (int) $livreur['id'] ?>"<?= (int) $livreur['id'] === (int) $livraison['livreur_id'] ? ' selected' : '' ?>><?= e($livreur['nom_complet']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="bouton bouton-secondaire bouton-plein" data-en-ligne>Affecter</button>
                </form>
                <?php endif; ?>
            <?php elseif ($gerer && !$avant_depart && !in_array($statut, ['livree', 'retour'], true)): ?>
            <p class="petit discret espace-haut sans-marge">La livraison est partie : le livreur ne peut plus être changé.</p>
            <?php endif; ?>
        </div>

        <div class="carte">
            <div class="carte-tete"><h2>Suivi</h2></div>
            <?php require __DIR__ . '/_chronologie.php'; ?>
        </div>
    </div>
</div>

<?php if ($gerer && $avant_depart): ?>
<dialog class="modale" id="corriger" aria-labelledby="corriger-titre"<?= $action_revenue === 'corriger' ? ' data-ouverte' : '' ?>>
    <?php $c = $action_revenue === 'corriger' ? $saisie : $livraison; ?>
    <form method="post" action="<?= e(url('livraison-action')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="corriger">
        <div class="modale-tete">
            <h2 id="corriger-titre">Corriger la livraison</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps">
            <div class="champs">
                <div class="champ">
                    <label for="c-nom">Client <span class="requis" aria-hidden="true">*</span></label>
                    <input type="text" id="c-nom" name="client_nom" maxlength="120" value="<?= e($c['client_nom'] ?? '') ?>" required>
                </div>
                <div class="champ">
                    <label for="c-tel">Téléphone <span class="requis" aria-hidden="true">*</span></label>
                    <input type="tel" id="c-tel" name="telephone" inputmode="tel" maxlength="20" value="<?= e($action_revenue === 'corriger' ? ($c['telephone'] ?? '') : telephone_affiche($livraison['telephone'])) ?>" required>
                </div>
                <div class="champ champ-large">
                    <label for="c-adresse">Adresse</label>
                    <input type="text" id="c-adresse" name="adresse" maxlength="255" value="<?= e($c['adresse'] ?? '') ?>">
                </div>
                <div class="champ">
                    <label for="c-commune">Commune</label>
                    <input type="text" id="c-commune" name="commune" maxlength="80" value="<?= e($c['commune'] ?? '') ?>">
                </div>
                <div class="champ">
                    <label for="c-quartier">Quartier</label>
                    <input type="text" id="c-quartier" name="quartier" maxlength="80" value="<?= e($c['quartier'] ?? '') ?>">
                </div>
                <div class="champ champ-large">
                    <label for="c-repere">Repère</label>
                    <input type="text" id="c-repere" name="repere" maxlength="255" value="<?= e($c['repere'] ?? '') ?>">
                </div>
                <div class="champ">
                    <label for="c-lat">Latitude GPS <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="c-lat" name="gps_lat" inputmode="decimal" maxlength="12" value="<?= e(($c['gps_lat'] ?? '') === '' || $c['gps_lat'] === null ? '' : (float) str_replace(',', '.', (string) $c['gps_lat'])) ?>" placeholder="-2.5083">
                </div>
                <div class="champ">
                    <label for="c-lng">Longitude GPS <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="c-lng" name="gps_lng" inputmode="decimal" maxlength="12" value="<?= e(($c['gps_lng'] ?? '') === '' || $c['gps_lng'] === null ? '' : (float) str_replace(',', '.', (string) $c['gps_lng'])) ?>" placeholder="28.8608">
                </div>
                <div class="champ champ-large">
                    <label for="c-date">Date et heure prévues <span class="facultatif">(facultatif)</span></label>
                    <input type="datetime-local" id="c-date" name="date_prevue" class="champ-moyen" value="<?= e(!empty($c['date_prevue']) ? substr(str_replace(' ', 'T', (string) $c['date_prevue']), 0, 16) : '') ?>">
                </div>
            </div>
        </div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Enregistrer</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($gerer && $statut === 'en_cours' && !$annulee): ?>
<dialog class="modale" id="remise" aria-labelledby="remise-titre"<?= $action_revenue === 'remettre' ? ' data-ouverte' : '' ?>>
    <div class="modale-tete">
        <h2 id="remise-titre">Confirmer la remise au client</h2>
        <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
    </div>
    <div class="modale-corps">
        <?php require __DIR__ . '/_remise.php'; ?>
    </div>
</dialog>

<dialog class="modale" id="echec" aria-labelledby="echec-titre"<?= $action_revenue === 'echec' ? ' data-ouverte' : '' ?>>
    <div class="modale-tete">
        <h2 id="echec-titre">Déclarer un échec de livraison</h2>
        <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
    </div>
    <div class="modale-corps">
        <?php require __DIR__ . '/_echec.php'; ?>
    </div>
</dialog>
<?php endif; ?>

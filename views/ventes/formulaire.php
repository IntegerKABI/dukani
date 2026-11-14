<?php
/**
 * Saisie d'une vente : nouvelle commande, ou modification d'une commande encore en attente.
 * Variables : $vente (?array : null à la création), $valeurs (en-tête : canal, mode_remise, client_id, client_nom,
 *   client_telephone, devise, taux, remise, frais_livraison, notes, adresse, commune, quartier, repere, date_prevue,
 *   paiement_moyen, paiement_caisse_id, paiement_montant, paiement_reference), $lignes ([variante_id, libelle, quantite,
 *   prix, disponible, reference, prix_catalogue] : lignes déjà saisies), $caisses (Tresorerie::caisses, vide sans
 *   paiements.encaisser), $plafond_remise (?float : pourcentage maximal de remise, null = sans plafond).
 * Scripts : lignes.js (lignes d'articles) et ventes.js (client, remise, frais, total, vente comptoir).
 */
$modification = $vente !== null;
$retour = $modification ? url('vente', ['id' => $vente['id']]) : url('ventes');
$prix_libre = peut('prix.modifier');
$comptoir = !$modification && peut('paiements.encaisser');
$livraison = $valeurs['mode_remise'] === 'livraison';
$montant_champ = function ($montant): string {
    if (!is_numeric($montant)) {
        return (string) $montant;
    }
    return rtrim(rtrim(number_format((float) $montant, 2, ',', ''), '0'), ',');
};
// Une ligne d'articles : $i est son indice (« __i__ » dans le modèle recopié par lignes.js), $l ses valeurs.
$ligne = function ($i, array $l = []) use ($prix_libre, $montant_champ): void { ?>
            <div class="ligne-saisie" data-ligne<?= isset($l['disponible']) ? ' data-disponible="' . (int) $l['disponible'] . '"' : '' ?><?= isset($l['reference']) ? ' data-reference="' . e($l['reference']) . '"' : '' ?><?= isset($l['prix_catalogue']) ? ' data-prix-catalogue="' . e($l['prix_catalogue']) . '"' : '' ?>>
                <div class="ligne-article">
                    <span class="ligne-libelle">Article</span>
                    <div class="selecteur-article" data-article>
                        <input type="hidden" name="lignes[<?= e($i) ?>][variante_id]" value="<?= e($l['variante_id'] ?? '') ?>" data-article-id data-brouillon-garde>
                        <input type="search" name="lignes[<?= e($i) ?>][libelle]" value="<?= e($l['libelle'] ?? '') ?>" placeholder="Nom, référence ou code-barres" autocomplete="off" aria-label="Article" data-article-saisie>
                    </div>
                    <span class="ligne-info" data-article-info><?= isset($l['disponible']) ? e(($l['reference'] ?? '') !== '' ? 'Réf. ' . $l['reference'] . ' · ' : '') . (int) $l['disponible'] . ((int) $l['disponible'] > 1 ? ' disponibles' : ' disponible') : '' ?></span>
                </div>
                <div class="ligne-qte"><span class="ligne-libelle">Qté</span><input type="number" name="lignes[<?= e($i) ?>][quantite]" value="<?= e($l['quantite'] ?? '1') ?>" min="1" step="1" inputmode="numeric" aria-label="Quantité" data-qte></div>
                <div class="ligne-prix"><span class="ligne-libelle">Prix unitaire</span><input type="text" name="lignes[<?= e($i) ?>][prix]" value="<?= e($montant_champ($l['prix'] ?? '')) ?>" inputmode="decimal" aria-label="Prix unitaire" data-prix<?= $prix_libre ? '' : ' readonly tabindex="-1"' ?>></div>
                <div class="ligne-total"><span class="ligne-libelle">Total</span><output data-total-ligne></output></div>
                <button type="button" class="bouton bouton-icone bouton-discret ligne-retirer" data-retirer-ligne aria-label="Retirer la ligne"><?= icone('supprimer') ?></button>
            </div>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $modification ? e($vente['numero']) : 'Ventes' ?></a>
        <h1><?= $modification ? 'Modifier la commande ' . e($vente['numero']) : 'Nouvelle vente' ?></h1>
        <p class="page-sous-titre"><?= $modification ? 'Commande en attente : rien n\'est encore réservé dans le stock.' : 'Vente au comptoir ou commande reçue par téléphone ou WhatsApp.' ?></p>
    </div>
</div>

<form method="post" action="<?= e($modification ? url('vente-modifier', ['id' => $vente['id']]) : url('vente-nouvelle')) ?>"
      data-brouillon="<?= e($modification ? 'vente-' . $vente['id'] : 'vente-nouvelle') ?>" data-ventes-formulaire
      data-devise-principale="<?= e(devise_principale()) ?>"<?= $plafond_remise !== null ? ' data-plafond-remise="' . e($plafond_remise) . '"' : '' ?>>
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <?php if ($modification): ?><input type="hidden" name="id" value="<?= (int) $vente['id'] ?>"><?php endif; ?>

    <div class="colonnes">
        <div class="pile">
            <section class="carte" aria-labelledby="titre-commande">
                <div class="carte-tete"><h2 id="titre-commande">Commande</h2></div>
                <div class="champs">
                    <div class="champ">
                        <label for="canal">Canal</label>
                        <select id="canal" name="canal">
                            <?php foreach (Vente::CANAUX as $cle => $libelle): ?>
                            <option value="<?= e($cle) ?>"<?= $valeurs['canal'] === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <fieldset class="champ">
                        <legend class="libelle">Remise des articles</legend>
                        <div class="segments">
                            <label><input type="radio" name="mode_remise" value="boutique"<?= $livraison ? '' : ' checked' ?> data-ventes-mode><span><?= icone('boutique', 18) ?> En boutique</span></label>
                            <label><input type="radio" name="mode_remise" value="livraison"<?= $livraison ? ' checked' : '' ?> data-ventes-mode><span><?= icone('camion', 18) ?> Livraison</span></label>
                        </div>
                    </fieldset>
                    <div class="champ">
                        <label for="devise">Devise de la vente</label>
                        <select id="devise" name="devise" data-ventes-devise>
                            <?php foreach (DEVISES as $cle => $symbole): ?>
                            <option value="<?= e($cle) ?>"<?= $valeurs['devise'] === $cle ? ' selected' : '' ?>><?= e($cle) ?> (<?= e($symbole) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="taux">Taux du jour</label>
                        <div class="champ-monnaie">
                            <input type="text" id="taux" name="taux" value="<?= e($montant_champ($valeurs['taux'])) ?>" inputmode="decimal" aria-describedby="taux-aide"<?= $prix_libre ? '' : ' readonly' ?> data-ventes-taux>
                            <span class="devise">FC pour 1 $</span>
                        </div>
                        <p class="aide" id="taux-aide"><?= $prix_libre ? 'Sert à convertir les prix du catalogue dans la devise de la vente.' : 'Fixé dans les paramètres de la boutique.' ?></p>
                    </div>
                </div>
            </section>

            <div class="lignes-saisie" id="lignes" data-lignes data-devise-champ="#devise" data-taux-champ="#taux" data-prix="prix_vente" data-controle-stock>
                <div class="lignes-tete"><span>Article</span><span>Qté</span><span>Prix unitaire</span><span>Total</span><span></span></div>
                <div data-lignes-corps>
                    <?php foreach (array_values($lignes) as $i => $l) { $ligne($i, $l); } ?>
                </div>
                <template data-lignes-modele>
                    <?php $ligne('__i__'); ?>
                </template>
                <p class="lignes-vide" data-lignes-vide hidden>Aucun article. Ajoutez une première ligne.</p>
                <div class="lignes-pied">
                    <button type="button" class="bouton bouton-petit bouton-contour" data-ajouter-ligne><?= icone('plus', 16) ?> Ajouter un article</button>
                    <span>Sous-total : <strong class="chiffre" data-total></strong></span>
                </div>
            </div>
            <?php if (!$prix_libre): ?>
            <p class="aide">Les prix sont ceux du catalogue, convertis dans la devise de la vente : ils sont recalculés à l'enregistrement.</p>
            <?php endif; ?>

            <section class="carte" aria-labelledby="titre-client">
                <div class="carte-tete"><h2 id="titre-client">Client</h2><span class="discret petit" data-ventes-client-etat></span></div>
                <div class="champs">
                    <div class="champ champ-large" data-sans-brouillon>
                        <label for="client-recherche">Rechercher un client déjà enregistré</label>
                        <div class="selecteur-article" data-ventes-client>
                            <input type="search" id="client-recherche" placeholder="Nom ou téléphone" autocomplete="off" data-ventes-client-saisie aria-describedby="client-aide">
                        </div>
                        <p class="aide" id="client-aide">Ou saisissez son nom et son numéro ci-dessous : il sera ajouté aux clients. Facultatif pour une vente au comptoir.</p>
                    </div>
                    <input type="hidden" name="client_id" value="<?= e($valeurs['client_id']) ?>" data-ventes-client-id data-brouillon-garde>
                    <div class="champ">
                        <label for="client_nom">Nom du client <span class="requis" aria-hidden="true" data-ventes-requis<?= $livraison ? '' : ' hidden' ?>>*</span></label>
                        <input type="text" id="client_nom" name="client_nom" value="<?= e($valeurs['client_nom']) ?>" maxlength="120" autocomplete="off" data-ventes-client-nom>
                    </div>
                    <div class="champ">
                        <label for="client_telephone">Téléphone <span class="requis" aria-hidden="true" data-ventes-requis<?= $livraison ? '' : ' hidden' ?>>*</span></label>
                        <input type="tel" id="client_telephone" name="client_telephone" value="<?= e($valeurs['client_telephone']) ?>" inputmode="tel" maxlength="24" autocomplete="off" placeholder="097 65 26 633" data-ventes-client-telephone>
                    </div>
                </div>

                <div class="ventes-livraison" data-ventes-livraison<?= $livraison ? '' : ' hidden' ?>>
                    <hr>
                    <h3><?= icone('camion', 18) ?> Livraison</h3>
                    <div class="champs">
                        <div class="champ champ-large">
                            <label for="adresse">Adresse <span class="requis" aria-hidden="true">*</span></label>
                            <input type="text" id="adresse" name="adresse" value="<?= e($valeurs['adresse']) ?>" maxlength="255" placeholder="Avenue et numéro">
                        </div>
                        <div class="champ">
                            <label for="commune">Commune <span class="requis" aria-hidden="true">*</span></label>
                            <input type="text" id="commune" name="commune" value="<?= e($valeurs['commune']) ?>" maxlength="80">
                        </div>
                        <div class="champ">
                            <label for="quartier">Quartier <span class="requis" aria-hidden="true">*</span></label>
                            <input type="text" id="quartier" name="quartier" value="<?= e($valeurs['quartier']) ?>" maxlength="80">
                        </div>
                        <div class="champ champ-large">
                            <label for="repere">Repère pour le livreur <span class="facultatif">(facultatif)</span></label>
                            <input type="text" id="repere" name="repere" value="<?= e($valeurs['repere']) ?>" maxlength="255" placeholder="En face de la pharmacie, portail bleu…">
                        </div>
                        <div class="champ">
                            <label for="date_prevue">Livraison prévue le <span class="facultatif">(facultatif)</span></label>
                            <input type="datetime-local" id="date_prevue" name="date_prevue" value="<?= e($valeurs['date_prevue']) ?>">
                        </div>
                        <div class="champ">
                            <label for="frais_livraison">Frais de livraison</label>
                            <div class="champ-monnaie">
                                <input type="text" id="frais_livraison" name="frais_livraison" value="<?= e($montant_champ($valeurs['frais_livraison'])) ?>" inputmode="decimal" placeholder="0" data-ventes-frais>
                                <span class="devise" data-ventes-devise-libelle><?= e($valeurs['devise']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="carte">
                <div class="champ">
                    <label for="notes">Notes <span class="facultatif">(facultatif)</span></label>
                    <textarea id="notes" name="notes" maxlength="500" placeholder="Taille à vérifier, heure de passage, message du client…"><?= e($valeurs['notes']) ?></textarea>
                </div>
            </section>
        </div>

        <aside class="pile">
            <section class="carte" aria-labelledby="titre-total">
                <div class="carte-tete"><h2 id="titre-total">Total</h2></div>
                <div class="champ">
                    <label for="remise">Remise accordée</label>
                    <div class="champ-monnaie">
                        <input type="text" id="remise" name="remise" value="<?= e($montant_champ($valeurs['remise'])) ?>" inputmode="decimal" placeholder="0" aria-describedby="remise-aide" data-ventes-remise>
                        <span class="devise" data-ventes-devise-libelle><?= e($valeurs['devise']) ?></span>
                    </div>
                    <p class="aide" id="remise-aide" data-ventes-remise-aide><?php if ($plafond_remise === null): ?>Toute remise est notée dans le journal.<?php elseif ($plafond_remise > 0): ?>Au plus <?= e(nombre($plafond_remise, fmod($plafond_remise, 1.0) ? 2 : 0)) ?> % du sous-total ; au-delà, demandez à un gérant.<?php else: ?>Seul un gérant peut accorder une remise.<?php endif; ?></p>
                </div>
                <dl class="totaux espace-haut">
                    <div><dt>Sous-total</dt><dd data-ventes-sous-total>—</dd></div>
                    <div data-ventes-ligne-remise hidden><dt>Remise</dt><dd data-ventes-total-remise></dd></div>
                    <div data-ventes-ligne-frais hidden><dt>Frais de livraison</dt><dd data-ventes-total-frais></dd></div>
                    <div class="totaux-total"><dt>Total</dt><dd data-ventes-total>—</dd></div>
                </dl>
            </section>

            <?php if ($comptoir): ?>
            <section class="carte ventes-comptoir" aria-labelledby="titre-comptoir" data-ventes-comptoir<?= $livraison ? ' hidden' : '' ?>>
                <div class="carte-tete"><h2 id="titre-comptoir">Encaissement au comptoir</h2></div>
                <p class="aide espace-bas">Utilisé par le bouton « Vente comptoir » : la vente est confirmée, remise au client et encaissée d'un seul geste.</p>
                <fieldset class="champ">
                    <legend class="libelle">Moyen de paiement</legend>
                    <div class="segments">
                        <?php foreach (MOYENS_PAIEMENT as $cle => $libelle): ?>
                        <label><input type="radio" name="paiement_moyen" value="<?= e($cle) ?>"<?= $valeurs['paiement_moyen'] === $cle ? ' checked' : '' ?> data-ventes-moyen><span><?= e($libelle) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div class="champ">
                    <label for="paiement_caisse_id">Caisse ou compte qui reçoit l'argent</label>
                    <select id="paiement_caisse_id" name="paiement_caisse_id" data-ventes-caisse>
                        <?php foreach ($caisses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" data-devise="<?= e($c['devise']) ?>" data-type="<?= e($c['type']) ?>"<?= (string) $valeurs['paiement_caisse_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?> (<?= e($c['devise']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="paiement_montant">Montant reçu <span class="facultatif">(vide = tout le total)</span></label>
                    <div class="champ-monnaie">
                        <input type="text" id="paiement_montant" name="paiement_montant" value="<?= e($valeurs['paiement_montant']) ?>" inputmode="decimal" aria-describedby="paiement-aide">
                        <span class="devise" data-ventes-devise-libelle><?= e($valeurs['devise']) ?></span>
                    </div>
                    <p class="aide" id="paiement-aide">Un montant inférieur au total est un acompte : la vente reste ouverte.</p>
                </div>
                <div class="champ">
                    <label for="paiement_reference">Référence <span class="facultatif">(facultatif)</span></label>
                    <input type="text" id="paiement_reference" name="paiement_reference" value="<?= e($valeurs['paiement_reference']) ?>" maxlength="80" placeholder="Numéro de transaction mobile money…">
                </div>
            </section>
            <?php endif; ?>
        </aside>
    </div>

    <div class="form-actions ventes-attente">
        <button class="bouton bouton-contour" name="suite" value="enregistrer" data-en-ligne><?= $modification ? 'Enregistrer les modifications' : 'Enregistrer en attente' ?></button>
        <span class="aide">En attente : rien n'est réservé dans le stock tant que la commande n'est pas confirmée.</span>
    </div>

    <div class="barre-action ventes-barre">
        <div class="barre-action-resume"><span>Total à payer</span><strong data-ventes-total>—</strong></div>
        <button class="bouton<?= $comptoir ? ' bouton-secondaire' : '' ?>" name="suite" value="confirmer" data-en-ligne>Enregistrer et confirmer</button>
        <?php if ($comptoir): ?>
        <button class="bouton" name="suite" value="comptoir" data-en-ligne data-ventes-bouton-comptoir<?= $livraison ? ' hidden' : '' ?>><?= icone('coche', 18) ?> Vente comptoir</button>
        <?php endif; ?>
    </div>
</form>

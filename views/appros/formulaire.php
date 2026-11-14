<?php
/**
 * Saisie d'un achat (création) ou modification d'un brouillon.
 * Variables : $appro (?array : null à la création), $cle (clé du formulaire et de son brouillon local : « appro-nouveau », « appro-12 »),
 *             $valeurs (date_achat, fournisseur_id, acheteur_id, devise, taux, methode_repartition, notes),
 *             $lignes [['variante_id', 'libelle', 'quantite', 'prix'], …], $frais [['type', 'libelle', 'montant'], …],
 *             $fournisseurs (id, nom), $agents (id, nom, fonction), $pieces (pièces déjà jointes), $couts (bool : couts.voir).
 * Scripts : lignes.js (lignes de saisie), appros.js (total articles + frais).
 */
$action = $appro ? url('appro-modifier', ['id' => $appro['id']]) : url('appro-nouveau');
$retour = $appro ? url('appro', ['id' => $appro['id']]) : url('appros');

/** Une ligne d'article : même HTML pour les lignes déjà saisies (indice 0, 1, 2…) et pour le modèle (indice « __i__ »). */
$ligne_article = function (string $i, array $l = []): void { ?>
    <div class="ligne-saisie" data-ligne>
        <div class="ligne-article">
            <span class="ligne-libelle">Article</span>
            <div class="selecteur-article" data-article>
                <input type="hidden" name="lignes[<?= e($i) ?>][variante_id]" value="<?= !empty($l['variante_id']) ? (int) $l['variante_id'] : '' ?>" data-article-id data-brouillon-garde>
                <input type="search" name="lignes[<?= e($i) ?>][libelle]" value="<?= e($l['libelle'] ?? '') ?>" placeholder="Nom, référence ou code-barres" autocomplete="off" aria-label="Article" data-article-saisie>
            </div>
            <span class="ligne-info" data-article-info></span>
        </div>
        <div class="ligne-qte"><span class="ligne-libelle">Qté</span><input type="number" name="lignes[<?= e($i) ?>][quantite]" value="<?= e($l['quantite'] ?? '1') ?>" min="1" step="1" inputmode="numeric" aria-label="Quantité achetée" data-qte></div>
        <div class="ligne-prix"><span class="ligne-libelle">Prix d'achat unitaire</span><input type="text" name="lignes[<?= e($i) ?>][prix]" value="<?= e($l['prix'] ?? '') ?>" inputmode="decimal" aria-label="Prix d'achat unitaire" data-prix></div>
        <div class="ligne-total"><span class="ligne-libelle">Total</span><output data-total-ligne></output></div>
        <button type="button" class="bouton bouton-icone bouton-discret ligne-retirer" data-retirer-ligne aria-label="Retirer la ligne"><?= icone('supprimer') ?></button>
    </div>
<?php };

/** Une ligne de frais (ligne libre, sans sélecteur d'articles : la quantité cachée vaut 1 pour le calcul du total). */
$ligne_frais = function (string $i, array $f = []): void { ?>
    <div class="ligne-saisie" data-ligne>
        <div class="ligne-article">
            <span class="ligne-libelle">Type de frais</span>
            <select name="frais[<?= e($i) ?>][type]" aria-label="Type de frais">
                <?php foreach (Appro::TYPES_FRAIS as $type => $libelle): ?>
                <option value="<?= e($type) ?>"<?= ($f['type'] ?? '') === $type ? ' selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="appros-frais-libelle"><span class="ligne-libelle">Précision</span><input type="text" name="frais[<?= e($i) ?>][libelle]" value="<?= e($f['libelle'] ?? '') ?>" maxlength="150" placeholder="Transporteur, n° de quittance…" aria-label="Précision sur le frais"></div>
        <div class="ligne-prix"><span class="ligne-libelle">Montant</span><input type="hidden" value="1" data-qte data-sans-brouillon><input type="text" name="frais[<?= e($i) ?>][montant]" value="<?= e($f['montant'] ?? '') ?>" inputmode="decimal" aria-label="Montant du frais" data-prix></div>
        <output class="masque-visuel" data-total-ligne></output>
        <button type="button" class="bouton bouton-icone bouton-discret ligne-retirer" data-retirer-ligne aria-label="Retirer le frais"><?= icone('supprimer') ?></button>
    </div>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e($retour) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> <?= $appro ? e($appro['numero']) : 'Approvisionnements' ?></a>
        <h1><?= $appro ? 'Modifier ' . e($appro['numero']) . ' ' . etiquette_statut('appro', 'brouillon') : 'Nouvel achat' ?></h1>
        <p class="page-sous-titre">Le stock n'augmente pas à l'achat : il augmentera à la réception, pour les quantités acceptées au contrôle.</p>
    </div>
</div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" data-brouillon="<?= e($cle) ?>" class="appros-formulaire">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>
    <input type="hidden" name="formulaire" value="<?= e($cle) ?>">

    <div class="carte espace-bas">
        <div class="champs champs-3">
            <div class="champ">
                <label for="date_achat">Date de l'achat <span class="requis" aria-hidden="true">*</span></label>
                <input type="date" id="date_achat" name="date_achat" value="<?= e($valeurs['date_achat']) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="champ">
                <label for="fournisseur_id">Fournisseur <span class="facultatif">(facultatif)</span></label>
                <select id="fournisseur_id" name="fournisseur_id">
                    <option value="">Non précisé</option>
                    <?php foreach ($fournisseurs as $f): ?>
                    <option value="<?= (int) $f['id'] ?>"<?= (int) $valeurs['fournisseur_id'] === (int) $f['id'] ? ' selected' : '' ?>><?= e($f['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$fournisseurs && peut('fournisseurs.gerer')): ?>
                <p class="aide">Aucun fournisseur enregistré : <a href="<?= e(url('fournisseur-nouveau')) ?>">en ajouter un</a>.</p>
                <?php endif; ?>
            </div>
            <div class="champ">
                <label for="acheteur_id">Agent acheteur <span class="facultatif">(facultatif)</span></label>
                <select id="acheteur_id" name="acheteur_id">
                    <option value="">Non précisé</option>
                    <?php foreach ($agents as $ag): ?>
                    <option value="<?= (int) $ag['id'] ?>"<?= (int) $valeurs['acheteur_id'] === (int) $ag['id'] ? ' selected' : '' ?>><?= e($ag['nom']) ?><?= !empty($ag['fonction']) ? ' — ' . e($ag['fonction']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="devise">Devise de l'achat <span class="requis" aria-hidden="true">*</span></label>
                <select id="devise" name="devise" required>
                    <?php foreach (DEVISES as $devise => $symbole): ?>
                    <option value="<?= e($devise) ?>"<?= $valeurs['devise'] === $devise ? ' selected' : '' ?>><?= e($devise) ?> (<?= e($symbole) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="taux">Taux du jour <span class="requis" aria-hidden="true">*</span></label>
                <div class="champ-monnaie">
                    <input type="text" id="taux" name="taux" value="<?= e($valeurs['taux']) ?>" inputmode="decimal" required aria-describedby="taux-aide">
                    <span class="devise">FC pour 1 $</span>
                </div>
                <p class="aide" id="taux-aide">Conservé avec l'achat : il sert à calculer le coût de revient en <?= e(devise_principale()) ?>.</p>
            </div>
            <div class="champ">
                <label for="methode_repartition">Répartition des frais</label>
                <select id="methode_repartition" name="methode_repartition" aria-describedby="methode-aide">
                    <?php foreach (Appro::METHODES as $methode => $libelle): ?>
                    <option value="<?= e($methode) ?>"<?= $valeurs['methode_repartition'] === $methode ? ' selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="aide" id="methode-aide">Façon de partager le transport, la manutention et la douane entre les articles pour leur coût de revient.</p>
            </div>
        </div>
    </div>

    <div class="section-titre"><h2>Articles achetés</h2></div>
    <div class="lignes-saisie" id="lignes" data-lignes data-devise-champ="#devise" data-taux-champ="#taux" data-prix="<?= $couts ? 'prix_achat' : 'aucun' ?>">
        <div class="lignes-tete"><span>Article</span><span>Qté</span><span>Prix d'achat unitaire</span><span>Total</span><span></span></div>
        <div data-lignes-corps>
            <?php foreach (array_values($lignes) as $i => $l) { $ligne_article((string) $i, $l); } ?>
        </div>
        <template data-lignes-modele>
            <?php $ligne_article('__i__'); ?>
        </template>
        <p class="lignes-vide" data-lignes-vide hidden>Aucun article. Ajoutez une première ligne.</p>
        <div class="lignes-pied">
            <button type="button" class="bouton bouton-petit bouton-contour" data-ajouter-ligne><?= icone('plus', 16) ?> Ajouter un article</button>
            <span>Total des articles : <strong class="chiffre" data-total></strong></span>
        </div>
    </div>

    <div class="section-titre"><h2>Frais d'approvisionnement</h2></div>
    <div class="lignes-saisie appros-frais" id="frais" data-lignes data-devise-champ="#devise" data-sans-ligne-initiale data-sans-fusion>
        <div class="lignes-tete"><span>Type</span><span>Précision</span><span>Montant</span><span></span></div>
        <div data-lignes-corps>
            <?php foreach (array_values($frais) as $i => $f) { $ligne_frais((string) $i, $f); } ?>
        </div>
        <template data-lignes-modele>
            <?php $ligne_frais('__i__'); ?>
        </template>
        <p class="lignes-vide" data-lignes-vide hidden>Aucun frais. Transport, manutention et douane s'ajoutent ici, ou plus tard depuis la fiche de l'achat.</p>
        <div class="lignes-pied">
            <button type="button" class="bouton bouton-petit bouton-contour" data-ajouter-ligne><?= icone('plus', 16) ?> Ajouter un frais</button>
            <span>Total des frais : <strong class="chiffre" data-total></strong></span>
        </div>
    </div>

    <div class="carte espace-haut">
        <div class="champs champs-1">
            <div class="champ">
                <label for="notes">Notes <span class="facultatif">(facultatif)</span></label>
                <textarea id="notes" name="notes" maxlength="500" rows="2"><?= e($valeurs['notes']) ?></textarea>
            </div>
            <div class="champ">
                <span class="libelle">Photos des factures ou reçus <span class="facultatif">(facultatif)</span></span>
                <label class="depot">
                    <input type="file" name="pieces[]" accept="image/*,application/pdf" multiple data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                    <span class="depot-icone"><?= icone('photo', 24) ?></span>
                    <span class="depot-texte"><strong>Ajouter des photos ou des PDF</strong><span data-depot-nom>JPG, PNG, WebP ou PDF, <?= e(taille_fichier((int) config('depot_taille_max'))) ?> au plus par fichier</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la pièce choisie" hidden>
                </label>
                <?php if ($pieces): ?>
                <p class="aide"><?= e(pluriel(count($pieces), 'pièce déjà jointe', 'pièces déjà jointes')) ?> à ce brouillon.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="barre-action">
        <div class="barre-action-resume"><span>Articles + frais</span><strong data-appros-total></strong></div>
        <button class="bouton bouton-contour" name="statut" value="brouillon" data-en-ligne>Enregistrer le brouillon</button>
        <button class="bouton" name="statut" value="achete" data-en-ligne>Valider l'achat</button>
    </div>
</form>

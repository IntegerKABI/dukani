<?php
/**
 * Saisie d'une dépense. Variables : $categories (id, nom), $caisses (actives, avec solde : pour « Payer maintenant »).
 */
$devise_saisie = ancien('devise', devise_principale());
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('depenses')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Dépenses</a>
        <h1>Nouvelle dépense</h1>
        <p class="page-sous-titre">Loyer, électricité, Internet, transport… Les achats de marchandises et les salaires se saisissent dans leurs rubriques.</p>
    </div>
</div>

<?php if (!$categories): ?>
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Aucune catégorie.</strong> <a href="<?= e(url('depense-categories')) ?>">Créez d'abord une catégorie de dépenses</a>.</p></div></div>
<?php endif; ?>

<form method="post" action="<?= e(url('depense-nouvelle')) ?>" class="carte moyen" enctype="multipart/form-data" data-brouillon="depense-nouvelle">
    <?= csrf_champ() ?><?= jeton_champ() ?>
    <div class="champs">
        <div class="champ">
            <label for="date-depense">Date <span class="requis" aria-hidden="true">*</span></label>
            <input type="date" id="date-depense" name="date_depense" value="<?= ancien('date_depense', date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="champ">
            <label for="categorie">Catégorie <span class="requis" aria-hidden="true">*</span></label>
            <select id="categorie" name="categorie_id" required>
                <option value="">Choisir…</option>
                <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= ancien('categorie_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="champ">
            <label for="beneficiaire">Bénéficiaire <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="beneficiaire" name="beneficiaire" maxlength="120" value="<?= ancien('beneficiaire') ?>" placeholder="À qui l'argent est dû">
        </div>
        <div class="champ">
            <label for="motif">Motif <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="motif" name="motif" maxlength="255" value="<?= ancien('motif') ?>" required placeholder="Exemple : loyer de novembre">
        </div>
        <div class="champ">
            <label for="montant">Montant <span class="requis" aria-hidden="true">*</span></label>
            <div class="champ-monnaie">
                <input type="text" id="montant" name="montant" inputmode="decimal" value="<?= ancien('montant') ?>" required>
                <select class="devise" name="devise" aria-label="Devise">
                    <?php foreach (array_keys(DEVISES) as $devise): ?>
                    <option<?= $devise_saisie === $devise ? ' selected' : '' ?>><?= e($devise) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="champ">
            <label for="taux">Taux du jour (francs pour 1 dollar)</label>
            <input type="text" id="taux" name="taux" inputmode="decimal" value="<?= ancien('taux', (string) (float) taux_du_jour()) ?>" aria-describedby="taux-aide">
            <p class="aide" id="taux-aide">Gardé avec la dépense pour les rapports ; sert aussi si elle est payée depuis une caisse de l'autre devise.</p>
        </div>
        <div class="champ champ-large">
            <label for="caisse">Payer maintenant</label>
            <select id="caisse" name="caisse_id" aria-describedby="caisse-aide" data-sans-brouillon>
                <option value="">Plus tard : la dépense reste à payer</option>
                <?php foreach ($caisses as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= ancien('caisse_id') === (string) $c['id'] ? ' selected' : '' ?>>Depuis « <?= e($c['nom']) ?> » — <?= argent($c['solde'], $c['devise']) ?> disponibles</option>
                <?php endforeach; ?>
            </select>
            <p class="aide" id="caisse-aide">Le montant entier sort alors de la caisse choisie, à la date de la dépense. Sinon, le règlement se fera depuis la fiche, en une ou plusieurs fois.</p>
        </div>
        <div class="champ champ-large">
            <span class="libelle">Pièce justificative <span class="facultatif">(facultatif)</span></span>
            <label class="depot">
                <input type="file" name="justificatif" accept="image/*,application/pdf" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                <span class="depot-icone"><?= icone('piece', 24) ?></span>
                <span class="depot-texte"><strong>Facture ou reçu</strong><span data-depot-nom>Photo ou PDF, <?= e(taille_fichier((int) config('depot_taille_max'))) ?> au plus</span></span>
                <img class="depot-apercu pousse" alt="Aperçu de la pièce choisie" hidden>
            </label>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne>Enregistrer la dépense</button>
        <a href="<?= e(url('depenses')) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>

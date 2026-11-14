<?php
/**
 * Catégories de dépenses. Variables : $categories (id, nom, utilisations : nombre de dépenses qui l'utilisent).
 */
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('depenses')) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Dépenses</a>
        <h1>Catégories de dépenses</h1>
        <p class="page-sous-titre">Elles classent les charges dans la liste et dans les rapports.</p>
    </div>
</div>

<div class="colonnes">
    <div class="carte carte-sans-marge">
        <?php if (!$categories): ?>
            <?php partiel('_vide', ['vide_titre' => 'Aucune catégorie', 'vide_texte' => 'Ajoutez une première catégorie pour classer vos dépenses.', 'vide_icone' => 'etiquette']); ?>
        <?php else: ?>
        <div class="tableau-cadre">
            <table class="tableau">
                <thead><tr><th>Catégorie</th><th class="num">Dépenses</th><th><span class="masque-visuel">Actions</span></th></tr></thead>
                <tbody>
                    <?php foreach ($categories as $c): ?>
                    <tr>
                        <td class="principal">
                            <form method="post" action="<?= e(url('depense-categories')) ?>" class="rangee">
                                <?= csrf_champ() ?>
                                <input type="hidden" name="action" value="renommer">
                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <input type="text" class="champ-moyen" name="nom" value="<?= e($c['nom']) ?>" maxlength="80" required aria-label="Nom de la catégorie <?= e($c['nom']) ?>">
                                <button class="bouton bouton-petit bouton-contour">Renommer</button>
                            </form>
                        </td>
                        <td data-libelle="Dépenses" class="num">
                            <?php if ((int) $c['utilisations'] > 0): ?>
                            <a href="<?= e(url('depenses', ['categorie_id' => $c['id'], 'periode' => 'annee'])) ?>"><?= nombre($c['utilisations']) ?></a>
                            <?php else: ?>0<?php endif; ?>
                        </td>
                        <td class="actions">
                            <?php if ((int) $c['utilisations'] === 0): ?>
                            <form method="post" action="<?= e(url('depense-categories')) ?>" data-confirmer="Supprimer la catégorie « <?= e($c['nom']) ?> » ?" data-confirmer-libelle="Supprimer">
                                <?= csrf_champ() ?>
                                <input type="hidden" name="action" value="supprimer">
                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <button class="bouton bouton-icone bouton-discret bouton-danger" aria-label="Supprimer la catégorie <?= e($c['nom']) ?>"><?= icone('supprimer') ?></button>
                            </form>
                            <?php else: ?>
                            <span class="petit discret">utilisée</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <form method="post" action="<?= e(url('depense-categories')) ?>" class="carte">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="ajouter">
        <div class="carte-tete"><h3>Nouvelle catégorie</h3></div>
        <div class="champ">
            <label for="nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" maxlength="80" value="<?= (ancienne_saisie()['action'] ?? '') === 'ajouter' ? ancien('nom') : '' ?>" required placeholder="Exemple : Entretien">
        </div>
        <div class="form-actions">
            <button class="bouton"><?= icone('plus', 18) ?> Ajouter</button>
        </div>
        <p class="aide">Une catégorie déjà utilisée ne se supprime pas : renommez-la.</p>
    </form>
</div>

<?php
/**
 * Comptes de la boutique (Paramètres › Utilisateurs).
 * Variables : $section ('utilisateurs'), $comptes (Utilisateur::tous() : id, nom_complet, telephone, email, roles, actif,
 *             cree_le, derniere_connexion), $moi (identifiant du compte connecté).
 */
$actifs = count(array_filter($comptes, fn($c) => $c['actif']));
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Utilisateurs</h1>
        <p class="page-sous-titre"><?= pluriel($actifs, 'compte actif', 'comptes actifs') ?><?= count($comptes) > $actifs ? ' · ' . pluriel(count($comptes) - $actifs, 'désactivé', 'désactivés') : '' ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('utilisateur')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouveau compte</a>
    </div>
</div>

<?php require __DIR__ . '/_navigation.php'; ?>

<p class="discret">Chaque personne a son propre compte, avec son numéro de téléphone, et peut cumuler plusieurs rôles. Ce qu'elle peut faire dépend de ses rôles.</p>

<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Personne</th><th>Rôles</th><th>État</th><th>Dernière connexion</th><th><span class="masque-visuel">Actions</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($comptes as $c): $roles = Utilisateur::roles($c); ?>
            <tr<?= $c['actif'] ? '' : ' class="ligne-inactive"' ?>>
                <td class="principal">
                    <a href="<?= e(url('utilisateur', ['id' => $c['id']])) ?>"><?= e($c['nom_complet']) ?></a><?= (int) $c['id'] === $moi ? ' <span class="discret petit">(vous)</span>' : '' ?>
                    <small><?= e(telephone_affiche($c['telephone'])) ?><?= $c['email'] ? ' · ' . e($c['email']) : '' ?></small>
                </td>
                <td data-libelle="Rôles">
                    <?php foreach ($roles as $role): ?>
                    <?= etiquette(Permission::ROLES_COURTS[$role] ?? $role, $role === 'admin' ? 'accent' : 'contour') ?>
                    <?php endforeach; ?>
                    <?php if (!$roles): ?><span class="discret">Aucun</span><?php endif; ?>
                </td>
                <td data-libelle="État"><?= $c['actif'] ? etiquette('Actif', 'succes') : etiquette('Désactivé', 'neutre') ?></td>
                <td data-libelle="Dernière connexion"><?= $c['derniere_connexion'] ? e(il_y_a($c['derniere_connexion'])) : '<span class="discret">Jamais</span>' ?></td>
                <td class="actions"><a href="<?= e(url('utilisateur', ['id' => $c['id']])) ?>" class="bouton bouton-petit bouton-contour"><?= (int) $c['id'] === $moi ? 'Voir' : 'Modifier' ?></a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php
/**
 * Journal des modifications sensibles (Paramètres › Journal).
 * Variables : $section ('journal'), $entrees (lignes du journal + « auteur »), $pagination,
 *             $periode (['du', 'au', 'cle', 'libelle'] ; cle « tout » : sans limite de date),
 *             $famille (famille d'actions choisie ou ''), $familles ([code => libellé] présentes dans le journal),
 *             $personne (identifiant choisi ou 0), $personnes (comptes de la boutique).
 * Filtres en GET : personne, type, periode (ou du + au) ; export=csv pour le fichier.
 */
$filtres_actifs = array_filter(['personne' => $personne ?: null, 'type' => $famille ?: null,
    'periode' => $periode['cle'] !== 'libre' && $periode['cle'] !== 'mois' ? $periode['cle'] : null,
    'du' => $periode['cle'] === 'libre' ? $periode['du'] : null, 'au' => $periode['cle'] === 'libre' ? $periode['au'] : null]);
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Journal</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'action', 'actions') ?> · <?= e(mb_strtolower($periode['libelle'])) ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('journal', $filtres_actifs + ['export' => 'csv'])) ?>" class="bouton bouton-contour" data-sans-chargement download><?= icone('export', 18) ?> Exporter (CSV)</a>
    </div>
</div>

<?php require __DIR__ . '/_navigation.php'; ?>

<p class="discret">Qui a fait quoi, et quand : connexions, prix, annulations, remboursements, ajustements de stock, clôtures, comptes et réglages. Le journal ne se modifie pas.</p>

<form method="get" action="<?= e(base_url()) ?>" class="outils parametres-filtres">
    <input type="hidden" name="page" value="journal">
    <select class="outils-filtre" name="personne" aria-label="Personne" data-envoi-auto>
        <option value="">Toutes les personnes</option>
        <?php foreach ($personnes as $p): ?>
        <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $personne ? ' selected' : '' ?>><?= e($p['nom_complet']) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="outils-filtre" name="type" aria-label="Type d'action" data-envoi-auto>
        <option value="">Toutes les actions</option>
        <?php foreach ($familles as $code => $libelle): ?>
        <option value="<?= e($code) ?>"<?= $code === $famille ? ' selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="outils-filtre" name="periode" aria-label="Période" data-envoi-auto>
        <?php foreach (PERIODES + ['tout' => 'Depuis le début'] as $cle => $libelle): ?>
        <option value="<?= e($cle) ?>"<?= $periode['cle'] === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?>
        <?php if ($periode['cle'] === 'libre'): ?><option value="" selected><?= e($periode['libelle']) ?></option><?php endif; ?>
    </select>
    <noscript><button class="bouton bouton-contour">Filtrer</button></noscript>
</form>

<details class="depliant espace-bas"<?= $periode['cle'] === 'libre' ? ' open' : '' ?>>
    <summary>Choisir des dates précises</summary>
    <form method="get" action="<?= e(base_url()) ?>" class="depliant-corps">
        <input type="hidden" name="page" value="journal">
        <?php if ($personne): ?><input type="hidden" name="personne" value="<?= (int) $personne ?>"><?php endif; ?>
        <?php if ($famille !== ''): ?><input type="hidden" name="type" value="<?= e($famille) ?>"><?php endif; ?>
        <div class="champs champs-3">
            <div class="champ">
                <label for="du">Du</label>
                <input type="date" id="du" name="du" value="<?= e($periode['du'] ?? '') ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="champ">
                <label for="au">Au</label>
                <input type="date" id="au" name="au" value="<?= e($periode['au'] ?? date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="champ parametres-champ-bouton">
                <button class="bouton bouton-contour">Afficher</button>
            </div>
        </div>
    </form>
</details>

<?php if (!$entrees): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune action sur cette période', 'vide_texte' => 'Élargissez la période ou retirez un filtre.', 'vide_icone' => 'horloge']); ?>
<?php else: ?>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Action</th><th>Date</th><th>Personne</th><th>Détails</th><th>Adresse IP</th></tr>
        </thead>
        <tbody>
            <?php foreach ($entrees as $j): $details = ParametreControleur::detailsLisibles($j['details']); ?>
            <tr>
                <td class="principal">
                    <?= e(ParametreControleur::libelleAction($j['action'])) ?>
                    <?php if ($j['objet'] !== '' && $j['objet_id']): ?><small><?= e(ucfirst($j['objet'])) ?> n° <?= (int) $j['objet_id'] ?></small><?php endif; ?>
                </td>
                <td data-libelle="Date"><time datetime="<?= e(str_replace(' ', 'T', $j['cree_le'])) ?>"><?= e(date_heure($j['cree_le'])) ?></time></td>
                <td data-libelle="Personne"><?= $j['auteur'] !== null ? e($j['auteur']) : '<span class="discret">Compte supprimé ou système</span>' ?></td>
                <td data-libelle="Détails">
                    <?php if ($details): ?>
                    <ul class="parametres-details">
                        <?php foreach ($details as $d): ?>
                        <li><span class="discret"><?= e($d['libelle']) ?> :</span>
                            <?php if ($d['avant'] !== null): ?><del><?= e($d['avant']) ?></del> <span aria-hidden="true">→</span><span class="masque-visuel">devient</span> <?php endif; ?><strong><?= e($d['apres']) ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><span class="discret">—</span><?php endif; ?>
                </td>
                <td data-libelle="Adresse IP" class="discret petit"><?= e($j['ip']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>

<?php
/**
 * Rapport détaillé d'un indicateur : chiffres clés avec leur définition, puis un ou plusieurs tableaux (une ligne par
 * opération), leurs totaux et leur export CSV.
 * Variables : $type (clé de Rapport::TYPES), $periode (periode_saisie()), $params_periode, $couts (bool : couts.voir),
 *             $tableaux (Rapport::detail()), $resume ([[libellé, valeur, définition, ton facultatif], …]).
 */
$p = devise_principale();
$instantane = in_array($type, Rapport::TYPES_INSTANTANES, true);
$types = array_filter(Rapport::TYPES, fn($cle) => $couts || !in_array($cle, Rapport::TYPES_COUTS, true), ARRAY_FILTER_USE_KEY);

/** Contenu HTML d'une cellule selon le format de sa colonne (voir Rapport::col). Tout ce qui vient de la base est échappé. */
$rapports_cellule = function (array $c, array $l) use ($p): string {
    $valeur = $l[$c['cle']] ?? null;
    if ($valeur === null || $valeur === '') {
        return '';
    }
    $format = $c['format'];
    if (str_starts_with($format, 'statut:')) {
        return etiquette_statut(substr($format, 7), (string) $valeur);
    }
    $texte = match ($format) {
        'date' => date_courte((string) $valeur),
        'dateheure' => date_heure((string) $valeur),
        'entier' => nombre($valeur),
        'taux' => nombre($valeur),
        'montant' => argent($valeur, $l[$c['devise'] ?? 'devise'] ?? $p),
        'principal' => argent($valeur, $p),
        default => (string) $valeur,
    };
    $html = e($texte);
    if (in_array($format, ['montant', 'principal'], true) && (float) $valeur < 0) {
        $html = '<span class="texte-danger">' . $html . '</span>';
    }
    // Lien vers la fiche de l'opération (routes des autres modules) quand son identifiant est connu.
    if (!empty($c['lien']) && !empty($l[$c['lien'][1]])) {
        return '<a href="' . e(url($c['lien'][0], ['id' => (int) $l[$c['lien'][1]]])) . '">' . $html . '</a>';
    }
    if (!empty($c['lien_ligne']) && !empty($l['route']) && !empty($l['id'])) {
        return '<a href="' . e(url((string) $l['route'], ['id' => (int) $l['id']])) . '">' . $html . '</a>';
    }
    return $html;
};
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('rapports', $params_periode)) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Rapports</a>
        <h1><?= e(Rapport::TYPES[$type]) ?></h1>
        <p class="page-sous-titre">
            <?php if ($instantane): ?>Soldes à ce jour, le <?= e(date_courte(date('Y-m-d'))) ?><?php else: ?><?= e($periode['libelle']) ?> · du <?= e(date_courte($periode['du'])) ?> au <?= e(date_courte($periode['au'])) ?><?php endif; ?>
            · totaux en <?= e($p) ?> (<?= e(DEVISES[$p] ?? $p) ?>), au taux de chaque opération
        </p>
    </div>
    <div class="page-actions">
        <button type="button" class="bouton bouton-contour" data-imprimer><?= icone('imprimer', 18) ?> Imprimer</button>
    </div>
</div>

<nav class="onglets" aria-label="Rapports">
    <?php foreach ($types as $type_cle => $type_libelle): ?>
    <a href="<?= e(url('rapport', ['type' => $type_cle] + $params_periode)) ?>"<?= $type_cle === $type ? ' class="actif" aria-current="page"' : '' ?>><?= e($type_libelle) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($instantane): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p>Ces soldes sont ceux d'aujourd'hui : ils ne dépendent pas de la période choisie.
    Chaque montant reste dans la devise de son document.</p></div></div>
<?php else: ?>
<?php $page_periode = 'rapport'; $params_fixes = ['type' => $type]; require __DIR__ . '/_periode.php'; ?>
<?php endif; ?>

<?php if ($resume): ?>
<div class="tuiles rapports-tuiles">
    <?php foreach ($resume as $tuile): ?>
    <div class="tuile<?= !empty($tuile[3]) ? ' tuile-' . e($tuile[3]) : '' ?>">
        <span class="tuile-libelle"><?= e($tuile[0]) ?></span>
        <span class="tuile-valeur"><?= e($tuile[1]) ?></span>
        <span class="rapports-definition"><?= e($tuile[2]) ?></span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($type === 'resultat'): ?>
<div class="note note-alerte espace-bas"><?= icone('alerte') ?><div class="note-corps"><p><strong>Estimation de gestion, pas un résultat comptable.</strong>
    Les avances aux agents, les règlements aux fournisseurs, les retraits du propriétaire, les transferts et les remboursements aux clients ne sont pas retranchés : ils sont déjà comptés ailleurs.</p></div></div>
<?php endif; ?>

<?php foreach ($tableaux as $tableau): ?>
    <?php require __DIR__ . '/_tableau.php'; ?>
<?php endforeach; ?>

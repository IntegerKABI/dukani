<?php
/**
 * Filtres d'une liste par statut : puces avec leur nombre, « Tous » en tête. À placer dans <div class="outils">.
 * Variables attendues :
 *   $filtres       ['en_attente' => 'En attente', 'confirmee' => 'Confirmées', …]
 *   $comptes       ['en_attente' => 4, 'confirmee' => 12, …] (nombre par filtre ; clé absente = 0)
 *   $filtre_actif  clé du filtre choisi, ou null
 *   $lien_filtre   fn(?string $cle): string   adresse de la liste pour ce filtre (null = tous)
 *   $filtres_tous  libellé de la première puce (facultatif, « Tous »)
 *   $filtres_total nombre affiché sur « Tous » (facultatif : somme des comptes)
 * Usage : partiel('_filtres', ['filtres' => Vente::STATUTS, 'comptes' => $comptes, 'filtre_actif' => $statut,
 *                              'lien_filtre' => fn(?string $cle) => url('ventes', array_filter(['statut' => $cle, 'q' => $recherche]))]);
 */
$filtres_comptes = $comptes ?? [];
$filtre_choisi = $filtre_actif ?? null;
?>
<nav class="filtres" aria-label="Filtrer la liste">
    <a href="<?= e($lien_filtre(null)) ?>"<?= $filtre_choisi === null || $filtre_choisi === '' ? ' class="actif" aria-current="true"' : '' ?>>
        <?= e($filtres_tous ?? 'Tous') ?> <span class="compteur"><?= nombre($filtres_total ?? array_sum($filtres_comptes)) ?></span>
    </a>
    <?php foreach ($filtres as $filtre_cle => $filtre_libelle): ?>
    <a href="<?= e($lien_filtre((string) $filtre_cle)) ?>"<?= (string) $filtre_choisi === (string) $filtre_cle ? ' class="actif" aria-current="true"' : '' ?>>
        <?= e($filtre_libelle) ?> <span class="compteur"><?= nombre($filtres_comptes[$filtre_cle] ?? 0) ?></span>
    </a>
    <?php endforeach; ?>
</nav>

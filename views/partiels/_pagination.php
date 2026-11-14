<?php
/**
 * Pagination d'une liste. Rien n'est affiché s'il n'y a qu'une page.
 * Variables attendues :
 *   $pg         = ['page' => 2, 'pages' => 7, 'total' => 164, 'par_page' => 25]  (le tableau renvoyé par pagination())
 *   $lien_page  = fn(int $n): string   adresse de la page n. Facultatif : par défaut, la page en cours avec tous ses
 *                 paramètres GET (recherche, filtres) et p = n.
 * Usage : partiel('_pagination', ['pg' => $pagination]);
 */
$pg_page = (int) ($pg['page'] ?? 1);
$pg_pages = (int) ($pg['pages'] ?? 1);
if ($pg_pages > 1):
    $pg_lien = $lien_page ?? function (int $n): string {
        $params = $_GET;
        unset($params['page'], $params['p']);
        return url(page_courante(), $params + ($n > 1 ? ['p' => $n] : []));
    };
    // Première, dernière, et une de chaque côté de la page en cours (tient sur 360 px).
    $pg_numeros = array_unique(array_merge([1], range(max(1, $pg_page - 1), min($pg_pages, $pg_page + 1)), [$pg_pages]));
    $pg_debut = ($pg_page - 1) * (int) ($pg['par_page'] ?? 0) + 1;
    $pg_fin = min((int) ($pg['total'] ?? 0), $pg_page * (int) ($pg['par_page'] ?? 0));
    ?>
<nav class="pagination" aria-label="Pages">
    <?php if ($pg_page > 1): ?>
        <a href="<?= e($pg_lien($pg_page - 1)) ?>" rel="prev" aria-label="Page précédente"><?= icone('chevron-gauche', 18) ?></a>
    <?php endif; ?>
    <?php $pg_avant = 0; foreach ($pg_numeros as $pg_n): ?>
        <?php if ($pg_n > $pg_avant + 1): ?><span class="pagination-saut" aria-hidden="true">…</span><?php endif; ?>
        <?php if ($pg_n === $pg_page): ?>
            <span class="actif" aria-current="page"><?= $pg_n ?></span>
        <?php else: ?>
            <a href="<?= e($pg_lien($pg_n)) ?>" aria-label="Page <?= $pg_n ?>"<?= $pg_n !== 1 && $pg_n !== $pg_pages ? ' class="pagination-voisine"' : '' ?>><?= $pg_n ?></a>
        <?php endif; ?>
    <?php $pg_avant = $pg_n; endforeach; ?>
    <?php if ($pg_page < $pg_pages): ?>
        <a href="<?= e($pg_lien($pg_page + 1)) ?>" rel="next" aria-label="Page suivante"><?= icone('chevron-droit', 18) ?></a>
    <?php endif; ?>
</nav>
<?php if (!empty($pg['total']) && !empty($pg['par_page'])): ?>
<p class="liste-resume centre espace-haut"><?= nombre($pg_debut) ?>–<?= nombre($pg_fin) ?> sur <?= nombre($pg['total']) ?></p>
<?php endif; ?>
<?php endif; ?>

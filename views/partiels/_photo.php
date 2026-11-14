<?php
/**
 * Photo libre de droits du catalogue views/partiels/photos.php : <img> en deux largeurs (srcset), suivi de son crédit.
 * Variables :
 *   $photo               clé du catalogue ('marchande-pagnes'…) ; une clé inconnue n'affiche rien.
 * Facultatives :
 *   $photo_classe        classes de l'image ('carrousel-image', 'auth-image'…) ;
 *   $photo_sizes         attribut sizes : largeur affichée ('100vw' par défaut) ;
 *   $photo_prioritaire   true : image visible dès l'ouverture de la page, chargée en priorité. Sinon loading="lazy" :
 *                        rien n'est téléchargé tant que l'image n'est pas affichée (pages légères) ;
 *   $photo_credit        balise du crédit ('figcaption' dans une <figure>, 'p' ailleurs). Vide : pas de crédit —
 *                        seulement si la licence n'en demande pas (CC0, domaine public).
 */
$photo_fiche = (require __DIR__ . '/photos.php')[$photo ?? ''] ?? null;
if ($photo_fiche === null) {
    return;
}
[$photo_petite, $photo_grande] = $photo_fiche['largeurs'];
$photo_adresse = fn(int $largeur): string => asset('img/carrousel/' . $photo . '-' . $largeur . '.webp');
$photo_balise = in_array($photo_credit ?? '', ['figcaption', 'p', 'small', 'span'], true) ? $photo_credit : '';
?>
<img class="<?= e(trim(($photo_classe ?? '') . ' ' . ($photo_fiche['cadrage'] ?? ''))) ?>" src="<?= e($photo_adresse($photo_petite)) ?>"
     srcset="<?= e($photo_adresse($photo_petite)) ?> <?= (int) $photo_petite ?>w, <?= e($photo_adresse($photo_grande)) ?> <?= (int) $photo_grande ?>w"
     sizes="<?= e($photo_sizes ?? '100vw') ?>" width="<?= (int) $photo_grande ?>" height="<?= (int) round($photo_grande * 9 / 16) ?>"
     alt="<?= e($photo_fiche['alt']) ?>"<?= !empty($photo_prioritaire) ? ' fetchpriority="high"' : ' loading="lazy"' ?> decoding="async">
<?php if ($photo_balise !== ''): ?>
<<?= $photo_balise ?> class="photo-credit"><a href="<?= e($photo_fiche['source']) ?>" rel="noopener">Photo : <?= e($photo_fiche['auteur']) ?> · <?= e($photo_fiche['licence']) ?><?= !empty($photo_fiche['modifiee']) ? ' · recadrée' : '' ?></a></<?= $photo_balise ?>>
<?php endif; ?>

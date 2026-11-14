<?php
/**
 * Carrousel de photos (composant commun : docs/DESIGN.md § 21, démonstration dans ?page=guide).
 * Sans script, la première diapositive est affichée et les commandes restent masquées ; assets/js/app.js fait le reste.
 * Variables :
 *   $carrousel_nom       nom du carrousel pour les lecteurs d'écran (« Dukani en images ») ;
 *   $carrousel_diapos    liste de diapositives, chacune :
 *                          'photo'      clé de views/partiels/photos.php ;
 *                          'titre_fort' début du titre, en gras ;
 *                          'titre'      suite du titre, en maigre (facultative) ;
 *                          'texte'      une phrase (facultative) ;
 *                          'boutons'    [['url' => …, 'libelle' => …, 'classe' => 'bouton-clair' (facultative)], …] (facultatif).
 * Facultatives :
 *   $carrousel_id        identifiant HTML ('carrousel' par défaut ; à changer s'il y en a deux dans la page) ;
 *   $carrousel_classe    variante ('carrousel-hero' : pleine largeur, en tête de page) ;
 *   $carrousel_h1        true : le titre de la première diapositive est le <h1> de la page ;
 *   $carrousel_niveau    niveau des autres titres (2 par défaut : <h2>) ;
 *   $carrousel_sizes     largeur affichée des photos, attribut sizes. Par défaut « (max-width: 719px) 240px, 100vw » :
 *                        sur téléphone on annonce 240 px exprès, pour que même un écran très dense (× 3) reçoive le
 *                        fichier de 720 px (60 Ko au plus) et non le grand ;
 *   $carrousel_delai     secondes entre deux diapositives (6 par défaut).
 */
$carrousel_id = preg_replace('/[^a-z0-9\-]/', '', (string) ($carrousel_id ?? 'carrousel')) ?: 'carrousel';
$carrousel_diapos = array_values($carrousel_diapos ?? []);
$carrousel_total = count($carrousel_diapos);
$carrousel_niveau = min(6, max(2, (int) ($carrousel_niveau ?? 2)));
$carrousel_titre_de = fn(array $d): string => trim(($d['titre_fort'] ?? '') . ' ' . ($d['titre'] ?? ''));
if ($carrousel_total === 0) {
    return;
}
?>
<section class="<?= e(trim('carrousel ' . ($carrousel_classe ?? ''))) ?>" id="<?= e($carrousel_id) ?>" data-carrousel="<?= (int) ($carrousel_delai ?? 6) ?>"
         aria-roledescription="carrousel" aria-label="<?= e($carrousel_nom ?? 'Photos') ?>">
    <?php if ($carrousel_total > 1): // Avant les diapositives : le bouton d'arrêt est ainsi le premier atteint au clavier. ?>
    <div class="carrousel-commandes" data-carrousel-commandes hidden>
        <div class="carrousel-puces" role="group" aria-label="Choisir une diapositive">
            <?php foreach ($carrousel_diapos as $carrousel_i => $carrousel_d): ?>
            <button type="button" class="carrousel-puce" data-carrousel-puce aria-controls="<?= e($carrousel_id) ?>-piste"
                    aria-label="Diapositive <?= $carrousel_i + 1 ?> : <?= e($carrousel_titre_de($carrousel_d)) ?>"<?= $carrousel_i === 0 ? ' aria-current="true"' : '' ?>></button>
            <?php endforeach; ?>
        </div>
        <button type="button" class="carrousel-bouton" data-carrousel-pause aria-label="Arrêter le défilement automatique">
            <span data-carrousel-icone="pause"><?= icone('pause') ?></span><span data-carrousel-icone="lecture" hidden><?= icone('lecture') ?></span>
        </button>
        <button type="button" class="carrousel-bouton" data-carrousel-precedent aria-controls="<?= e($carrousel_id) ?>-piste" aria-label="Diapositive précédente"><?= icone('chevron-gauche', 24) ?></button>
        <button type="button" class="carrousel-bouton" data-carrousel-suivant aria-controls="<?= e($carrousel_id) ?>-piste" aria-label="Diapositive suivante"><?= icone('chevron-droit', 24) ?></button>
    </div>
    <?php endif; ?>
    <div class="carrousel-piste" id="<?= e($carrousel_id) ?>-piste" data-carrousel-piste>
        <?php foreach ($carrousel_diapos as $carrousel_i => $carrousel_d):
            $carrousel_balise = ($carrousel_i === 0 && !empty($carrousel_h1)) ? 'h1' : 'h' . $carrousel_niveau; ?>
        <div class="carrousel-diapo<?= $carrousel_i === 0 ? ' actif' : '' ?>" data-carrousel-diapo role="group" aria-roledescription="diapositive"
             aria-label="<?= $carrousel_i + 1 ?> sur <?= $carrousel_total ?>">
            <figure class="carrousel-visuel">
                <?php partiel('_photo', ['photo' => $carrousel_d['photo'] ?? '', 'photo_classe' => 'carrousel-image', 'photo_sizes' => $carrousel_sizes ?? '(max-width: 719px) 240px, 100vw',
                                         'photo_prioritaire' => $carrousel_i === 0, 'photo_credit' => 'figcaption']); ?>
            </figure>
            <div class="carrousel-texte">
                <<?= $carrousel_balise ?> class="carrousel-titre"><strong><?= e($carrousel_d['titre_fort'] ?? '') ?></strong><?= !empty($carrousel_d['titre']) ? ' ' . e($carrousel_d['titre']) : '' ?></<?= $carrousel_balise ?>>
                <?php if (!empty($carrousel_d['texte'])): ?><p><?= e($carrousel_d['texte']) ?></p><?php endif; ?>
                <?php if (!empty($carrousel_d['boutons'])): ?>
                <div class="boutons">
                    <?php foreach ($carrousel_d['boutons'] as $carrousel_b): ?>
                    <a href="<?= e($carrousel_b['url']) ?>" class="<?= e(trim('bouton ' . ($carrousel_b['classe'] ?? ''))) ?>"><?= e($carrousel_b['libelle']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<?php
/**
 * Formulaire de recherche d'une liste (GET q, lu côté serveur par recherche_saisie()). À placer dans <div class="outils">.
 * Variables attendues :
 *   $page_liste   route de la liste (« ventes »)
 *   $recherche    texte recherché en cours (« » si aucun)
 *   $placeholder  « Nom, téléphone ou numéro de vente » (facultatif)
 *   $params       [cle => valeur] paramètres à conserver (filtre de statut, période…), facultatif
 * Usage : partiel('_recherche', ['page_liste' => 'ventes', 'recherche' => $recherche, 'placeholder' => 'Client ou numéro', 'params' => ['statut' => $statut]]);
 */
?>
<?php
// L'identifiant d'une fiche (recherche dans un inventaire) va dans l'adresse du formulaire (inventaire/3), pas en champ caché.
$rech_params = $params ?? [];
$rech_id = $rech_params['id'] ?? null;
unset($rech_params['id']);
?>
<form method="get" action="<?= e(url($page_liste ?? page_courante(), $rech_id ? ['id' => $rech_id] : [])) ?>" class="recherche" role="search">
    <?php foreach ($rech_params as $rech_cle => $rech_valeur): if ($rech_valeur === null || $rech_valeur === '' || is_array($rech_valeur)) continue; ?>
    <input type="hidden" name="<?= e($rech_cle) ?>" value="<?= e($rech_valeur) ?>">
    <?php endforeach; ?>
    <div class="champ-recherche">
        <?= icone('recherche', 18) ?>
        <input type="search" name="q" value="<?= e($recherche ?? '') ?>" maxlength="100" placeholder="<?= e($placeholder ?? 'Rechercher') ?>" aria-label="Rechercher" autocomplete="off" enterkeyhint="search">
    </div>
    <button class="bouton bouton-contour">Rechercher</button>
</form>

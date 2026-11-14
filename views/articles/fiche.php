<?php
/**
 * Fiche d'un article : photos, caractéristiques, variantes et leur stock.
 * Variables : $article (Article::trouver), $variantes (Article::variantes), $photos (Depot::liste),
 *             $utilisees [variante_id => true] (variantes qui ont déjà servi : archivables, plus supprimables).
 * Prix d'achat et coût de revient ne sont affichés qu'avec couts.voir.
 */
$gerer = peut('articles.gerer');
$couts = peut('couts.voir');
$historique = peut('stock.voir');
$id = (int) $article['id'];
$actives = array_filter($variantes, fn($v) => !$v['archive']);
$base = $article['archive'] ? $variantes : $actives;   // un article archivé montre le total de toutes ses variantes
$physique = array_sum(array_column($base, 'stock_physique'));
$reserve = array_sum(array_column($base, 'stock_reserve'));
$sous_seuil = count(array_filter($actives, fn($v) => (int) $v['seuil_alerte'] > 0 && (int) $v['disponible'] <= (int) $v['seuil_alerte']));
$prix = array_map('floatval', array_column($base, 'prix_vente'));
$action = function (string $nom, string $libelle, string $classe, string $confirmer = '', array $champs = []) use ($id): void { ?>
    <form method="post" action="<?= e(url('article-action')) ?>" class="articles-action"<?= $confirmer !== '' ? ' data-confirmer="' . e($confirmer) . '" data-confirmer-libelle="' . e($libelle) . '"' : '' ?>>
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="<?= e($nom) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <?php foreach ($champs as $champ => $valeur): ?><input type="hidden" name="<?= e($champ) ?>" value="<?= e($valeur) ?>"><?php endforeach; ?>
        <button class="<?= e($classe) ?>" data-en-ligne><?= e($libelle) ?></button>
    </form>
<?php };
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="<?= e(url('articles', $article['archive'] ? ['etat' => 'archives'] : [])) ?>" class="page-retour"><?= icone('fleche-gauche', 16) ?> Articles</a>
        <h1><?= e($article['designation']) ?><?= $article['archive'] ? ' ' . etiquette('Archivé', 'neutre') : '' ?></h1>
        <p class="page-sous-titre">Réf. <?= e($article['reference']) ?><?= $article['categorie'] !== null ? ' · ' . e($article['categorie']) : '' ?></p>
    </div>
    <?php if ($gerer): ?>
    <div class="page-actions">
        <a href="<?= e(url('article-modifier', ['id' => $id])) ?>" class="bouton"><?= icone('modifier', 18) ?> Modifier</a>
        <?php if ($article['archive']): ?>
            <?php $action('desarchiver', 'Remettre en service', 'bouton bouton-contour'); ?>
        <?php else: ?>
            <?php $action('archiver', 'Archiver', 'bouton bouton-contour', 'Archiver « ' . $article['designation'] . ' » ? Il ne sera plus proposé à la vente ni à l\'achat ; son historique est conservé.'); ?>
        <?php endif; ?>
        <?php if (!$utilisees): ?>
            <?php $action('supprimer', 'Supprimer', 'bouton bouton-danger bouton-contour', 'Supprimer définitivement « ' . $article['designation'] . ' », ses variantes et ses photos ? Cette action est irréversible.'); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($article['archive']): ?>
<div class="note note-info espace-bas"><?= icone('info') ?><div class="note-corps"><p><strong>Article archivé.</strong> Il n'apparaît plus dans les ventes, les achats ni les inventaires. Son historique reste consultable.</p></div></div>
<?php endif; ?>

<div class="tuiles">
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('stock', 16) ?> En boutique</span>
        <span class="tuile-valeur"><?= nombre($physique) ?></span>
        <span class="tuile-detail">stock physique</span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('cadenas', 16) ?> Réservé</span>
        <span class="tuile-valeur"><?= nombre($reserve) ?></span>
        <span class="tuile-detail">commandes confirmées</span>
    </div>
    <div class="tuile<?= $sous_seuil ? ' tuile-alerte' : '' ?>">
        <span class="tuile-libelle"><?= icone($sous_seuil ? 'alerte' : 'coche', 16) ?> Disponible</span>
        <span class="tuile-valeur"><?= nombre($physique - $reserve) ?></span>
        <span class="tuile-detail"><?= $sous_seuil ? pluriel($sous_seuil, 'variante', 'variantes') . ' à réapprovisionner' : 'à vendre' ?></span>
    </div>
    <div class="tuile">
        <span class="tuile-libelle"><?= icone('etiquette', 16) ?> Prix de vente</span>
        <span class="tuile-valeur"><?= $prix ? (max($prix) - min($prix) < 0.005 ? argent(min($prix)) : argent(min($prix)) . ' – ' . argent(max($prix))) : '—' ?></span>
        <span class="tuile-detail"><?= pluriel(count($actives), 'variante active', 'variantes actives') ?></span>
    </div>
</div>

<div class="carte espace-bas">
    <?php if ($photos): ?>
    <ul class="articles-photos">
        <?php foreach ($photos as $n => $photo): ?>
        <li>
            <a href="<?= e(Depot::url((int) $photo['id'])) ?>" target="_blank" rel="noopener" data-sans-chargement>
                <img src="<?= e(Depot::url((int) $photo['id'])) ?>" alt="Photo <?= $n + 1 ?> de <?= e($article['designation']) ?>" loading="lazy" width="96" height="96">
            </a>
            <?php if ($gerer): ?>
            <form method="post" action="<?= e(url('article-action')) ?>" data-confirmer="Supprimer cette photo ?" data-confirmer-libelle="Supprimer la photo" data-confirmer-danger>
                <?= csrf_champ() ?>
                <input type="hidden" name="action" value="supprimer-photo">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
                <button class="lien lien-danger petit" data-en-ligne>Supprimer</button>
            </form>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <dl class="fiche fiche-colonnes">
        <div><dt>Référence</dt><dd class="chiffre"><?= e($article['reference']) ?></dd></div>
        <div><dt>Catégorie</dt><dd><?= $article['categorie'] !== null ? e($article['categorie']) : '<span class="discret">Aucune</span>' ?></dd></div>
        <div><dt>Modèle</dt><dd><?= $article['modele'] !== '' ? e($article['modele']) : '<span class="discret">—</span>' ?></dd></div>
        <div><dt>Photos</dt><dd><?= $photos ? count($photos) : '<span class="discret">Aucune</span>' ?></dd></div>
        <div><dt>Créé le</dt><dd><?= e(date_courte($article['cree_le'])) ?></dd></div>
    </dl>
    <?php if ($article['description'] !== ''): ?>
    <p class="espace-haut"><?= e($article['description']) ?></p>
    <?php endif; ?>
</div>

<div class="section-titre">
    <h2>Variantes</h2>
    <?php if ($gerer): ?><a href="<?= e(url('article-modifier', ['id' => $id])) ?>#variantes" class="bouton bouton-petit bouton-contour"><?= icone('plus', 16) ?> Ajouter une variante</a><?php endif; ?>
</div>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr>
                <th>Taille / couleur</th><th>Code-barres</th><th class="num">Prix de vente</th>
                <?php if ($couts): ?><th class="num">Prix d'achat</th><th class="num">Coût de revient</th><?php endif; ?>
                <th class="num">Seuil</th><th class="num">En boutique</th><th class="num">Réservé</th><th class="num">Disponible</th>
                <th><span class="masque-visuel">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($variantes as $v):
                $vid = (int) $v['id'];
                $nom = implode(' / ', array_filter([$v['taille'], $v['couleur']], fn($x) => $x !== '')) ?: 'Modèle unique';
                $bas = !$v['archive'] && (int) $v['seuil_alerte'] > 0 && (int) $v['disponible'] <= (int) $v['seuil_alerte'];
                ?>
            <tr<?= $v['archive'] ? ' class="ligne-inactive"' : ($bas ? ' class="ligne-alerte"' : '') ?>>
                <td class="principal"><?= e($nom) ?><?= $v['archive'] ? ' ' . etiquette('Archivée', 'neutre') : '' ?></td>
                <td data-libelle="Code-barres" class="chiffre"><?= $v['code_barres'] !== null && $v['code_barres'] !== '' ? e($v['code_barres']) : '<span class="discret">—</span>' ?></td>
                <td data-libelle="Prix de vente" class="num gras"><?= argent($v['prix_vente']) ?></td>
                <?php if ($couts): ?>
                <td data-libelle="Prix d'achat" class="num"><?= argent($v['prix_achat']) ?></td>
                <td data-libelle="Coût de revient" class="num"><?= (float) $v['cout_revient'] > 0 ? argent(round((float) $v['cout_revient'], 2)) : '<span class="discret">—</span>' ?></td>
                <?php endif; ?>
                <td data-libelle="Seuil d'alerte" class="num"><?= (int) $v['seuil_alerte'] > 0 ? nombre($v['seuil_alerte']) : '<span class="discret">—</span>' ?></td>
                <td data-libelle="En boutique" class="num"><?= nombre($v['stock_physique']) ?></td>
                <td data-libelle="Réservé" class="num"><?= nombre($v['stock_reserve']) ?></td>
                <td data-libelle="Disponible" class="num gras<?= $bas ? ' texte-alerte' : '' ?>"><?= nombre($v['disponible']) ?></td>
                <td class="actions">
                    <?php if ($historique): ?>
                    <a href="<?= e(url('stock-variante', ['id' => $vid])) ?>" class="bouton bouton-petit bouton-contour"><?= icone('horloge', 16) ?> Historique</a>
                    <?php endif; ?>
                    <?php if ($gerer): ?>
                        <?php if ($v['archive']): ?>
                            <?php $action('desarchiver-variante', 'Remettre en service', 'bouton bouton-petit bouton-contour', '', ['variante_id' => $vid]); ?>
                        <?php elseif (count($actives) > 1): ?>
                            <?php $action('archiver-variante', 'Archiver', 'bouton bouton-petit bouton-contour', 'Archiver la variante « ' . $nom . ' » ? Elle ne sera plus proposée à la vente ni à l\'achat.', ['variante_id' => $vid]); ?>
                        <?php endif; ?>
                        <?php if (!isset($utilisees[$vid]) && count($variantes) > 1): ?>
                            <?php $action('supprimer-variante', 'Supprimer', 'bouton bouton-petit bouton-danger bouton-contour', 'Supprimer définitivement la variante « ' . $nom . ' » ? Cette action est irréversible.', ['variante_id' => $vid]); ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($gerer): ?>
<p class="aide espace-haut">Le stock ne se saisit pas ici : il augmente à la réception d'un approvisionnement et se corrige par un inventaire. Une variante déjà achetée, vendue ou inventoriée s'archive au lieu de se supprimer.</p>
<?php endif; ?>

# Dukani — référence de l'interface

Pour qui écrit une vue. Tout ce qui est décrit ici existe dans `assets/css/app.css` et `assets/js/app.js`, et se voit en vrai sur **`/guide`** (connecté). Copiez le HTML, changez le contenu.

## 1. Règles

1. **CSP stricte** (`style-src 'self'; script-src 'self'`). Interdits, sans exception : attribut `style="…"`, balise `<style>`, `<script>` en ligne, `onclick=` et autres `on…=`, `javascript:` dans un lien, ressource externe (CDN, police, image d'un autre site). Une largeur, une couleur, un espacement se règlent par une **classe**.
2. **Un complément propre à un module va dans `assets/css/<module>.css`** (et `assets/js/<module>.js`), **jamais dans `app.css`**. `<module>` est le premier segment du nom de la vue : `vue('ventes/liste')` charge d'office `css/ventes.css` et `js/ventes.js` s'ils existent. Préfixez vos classes par le module (`.ventes-…`). Exemple à suivre : `assets/css/guide.css`, `assets/js/guide.js`.
3. Avant d'écrire une classe, cherchez ici : le composant existe sans doute. Un composant utile à deux modules se demande au responsable de `app.css`.
4. **Mobile d'abord** : vérifiez chaque écran à 360 px, puis sur ordinateur. Cibles tactiles de 44 px (les composants le font déjà).
5. Tout est en **français** : classes, attributs `data-*`, commentaires, textes.
6. Toute valeur affichée passe par `e()`. Les montants par `argent()`, les nombres par `nombre()`, les dates par `date_courte()` / `date_heure()`.
7. Chaque partiel et chaque vue documente en tête les variables qu'il attend.

## 2. Squelette d'une page

`vue('ventes/liste', $donnees, 'Ventes')` affiche l'en-tête, la vue, le pied. La vue ne contient **que le contenu** : pas de `<html>`, pas de menu. Dans l'application, elle est placée dans `<main class="page">` (marges et largeur déjà réglées).

```php
<?php /** Liste des ventes. Variables : $ventes (lignes), $recherche (string), $statut (?string), $comptes, $pagination. */ ?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Ventes</h1>
        <p class="page-sous-titre"><?= pluriel($pagination['total'], 'vente', 'ventes') ?> ce mois-ci</p>
    </div>
    <div class="page-actions">
        <?php if (peut('ventes.creer')): ?>
        <a href="<?= e(url('vente-nouvelle')) ?>" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a>
        <?php endif; ?>
    </div>
</div>

<div class="outils">
    <?php partiel('_recherche', ['page_liste' => 'ventes', 'recherche' => $recherche, 'placeholder' => 'Client ou numéro', 'params' => ['statut' => $statut]]); ?>
    <?php partiel('_filtres', ['filtres' => $filtres, 'comptes' => $comptes, 'filtre_actif' => $statut,
                               'lien_filtre' => fn(?string $cle) => url('ventes', array_filter(['statut' => $cle, 'q' => $recherche]))]); ?>
</div>

<?php if (!$ventes): ?>
    <?php partiel('_vide', ['vide_titre' => 'Aucune vente', 'vide_texte' => 'Les ventes enregistrées apparaîtront ici.', 'vide_icone' => 'ventes']); ?>
<?php else: ?>
    <div class="tableau-cadre"><table class="tableau">…</table></div>
    <?php partiel('_pagination', ['pg' => $pagination]); ?>
<?php endif; ?>
```

Données facultatives de `vue()` lues par l'en-tête : `'scripts' => ['lignes']` (scripts de `assets/js/` à charger en plus), `'styles' => […]`, `'description_page' => '…'` (pages publiques), `'brouillon_efface' => 'cle'` (§ 15).

Gabarit `public` (accueil, connexion, inscription, hors ligne) : la vue gère ses propres `.conteneur` (composants des pages publiques : § 21).

## 3. Couleurs et variables

| Variable | Valeur | Usage |
|---|---|---|
| `--bleu` / `--bleu-fonce` | `#014086` / `#012E61` | navigation et sélection : liens, onglets, élément actif, anneau de focus (10,1:1 sur blanc) |
| `--bleu-pale` / `--bleu-clair` | `#E6ECF3` / `#C5D4E6` | fonds teintés, bordures d'accent |
| `--bleu-nuit` / `--texte-nuit` | `#0A2540` / `#C9D6E6` | barre latérale, pied de page, carrousels / texte courant posé dessus (10,5:1) |
| `--orange` / `--orange-survol` | `#EE7E01` / `#D67100` | l'action : bouton principal, repère de l'entrée active. **Fond seulement**, texte `--encre` dessus (5,6:1) |
| `--orange-fonce` / `--orange-pale` | `#A85100` / `#FDF0E0` | l'orange quand il faut l'écrire sur fond clair (5,5:1 sur blanc) / fond teinté |
| `--vert` / `--vert-fonce` / `--vert-pale` | `#A4C519` / `#007168` / `#F6F9E8` | raccourcis des pages publiques (fond, texte `--encre` : 7,8:1) / vert profond pour le texte et les icônes (5,9:1 sur blanc) / fond teinté |
| `--encre` / `--gris` | `#212529` / `#555555` | texte / texte secondaire |
| `--gris-doux` / `--bord` | `#8A8A8A` / `#DDDDDD` | bord des champs, icônes discrètes / séparateurs |
| `--fond` / `--fond-doux` | `#F1F1F1` / `#F8F8F8` | fond de l'application / en-têtes de tableau |
| `--succes`, `--alerte`, `--danger`, `--info`, `--violet`, `--neutre` | | texte d'état ; chacun a son `-fond` pâle ; succès, alerte, danger ont un `-vif` pour les barres |
| `--rayon` / `--rayon-petit` | `4px` / `2px` | cartes / boutons, champs, étiquettes : des formes franches, presque carrées |
| `--filet` | dégradé bleu, orange, vert | filet tricolore (`<hr class="filet-couleurs">`, haut de la barre latérale) |
| `--cible` | `44px` | hauteur minimale d'un élément à toucher |

Dans une feuille de module, utilisez ces variables, jamais une couleur en dur.

**Trois couleurs, trois rôles.** Orange = agir (un bouton principal par écran). Bleu = se repérer (liens, sélection, navigation). Vert = raccourcis et mises en avant des pages publiques. Deux pièges de contraste, à ne jamais contourner : **pas de texte blanc sur `--orange` (2,8:1) ni sur `--vert` (2,0:1)** — le texte y est `--encre` ; **pas de texte `--orange` sur fond clair** — prenez `--orange-fonce`.

## 4. Mise en page et utilitaires

| Classe | Effet |
|---|---|
| `.conteneur`, `.etroit` (480 px), `.moyen` (760 px) | largeur centrée (pages publiques ; `.moyen` sert aussi à limiter un formulaire) |
| `.grille` + `.grille-2` / `.grille-3` / `.grille-4` / `.grille-auto` | grille d'une colonne sur téléphone, 2-3-4 au-delà de 720 px |
| `.colonnes` | fiche détail : contenu principal + colonne de 340 px dès 960 px (2 enfants) |
| `.pile` (+ `.pile-serree`) | enfants empilés, espacés de 16 px (8 px) |
| `.rangee` (+ `.rangee-entre`), `.pousse` | enfants en ligne, centrés, qui passent à la ligne ; `.pousse` colle un enfant à droite |
| `.boutons` | groupe de boutons |
| `.discret`, `.petit`, `.gras`, `.centre`, `.droite` | texte secondaire, petit, gras, centré, à droite |
| `.chiffre`, `.num` | chiffres tabulaires, sans retour à la ligne (`.num` aligne à droite dans un tableau) |
| `.texte-succes`, `.texte-alerte`, `.texte-danger` | couleur d'état |
| `.espace-haut`, `.espace-haut-grand`, `.espace-bas`, `.espace-bas-grand`, `.sans-marge` | marges (16 / 32 px / aucune) |
| `.champ-court` (140 px), `.champ-moyen` (280 px) | largeur maximale d'un champ |
| `.mobile-seul`, `.bureau-seul` | visible sous / à partir de 720 px |
| `.masque-visuel` | lu par les lecteurs d'écran, invisible à l'œil |
| `.non-imprime`, `.imprime-seul` | masqué / affiché seulement à l'impression |
| `.separateur` (ou `<hr>`) | filet horizontal |

## 5. En-tête de page

```html
<div class="page-tete">
    <div class="page-tete-texte">
        <a href="…" class="page-retour"><?= icone('fleche-gauche', 16) ?> Ventes</a>   <!-- facultatif -->
        <h1>Vente V-00128 <?= etiquette('Confirmée', 'info') ?></h1>
        <p class="page-sous-titre">Enregistrée le 13/11/2026 par Aline B.</p>      <!-- facultatif -->
    </div>
    <div class="page-actions">… boutons …</div>                                    <!-- facultatif -->
</div>
```

Un seul `<h1>` par page. Sur téléphone, les actions passent sous le titre et se partagent la largeur. Titre de section avec action à droite : `<div class="section-titre"><h2>Paiements</h2><a class="bouton bouton-petit" …>…</a></div>`.

## 6. Boutons et liens

`<a class="bouton" href="…">` ou `<button class="bouton">` : même dessin.

| Classe | Usage |
|---|---|
| `.bouton` | action principale (une par écran) : orange plein, texte foncé |
| `.bouton-secondaire` | action secondaire mise en avant (fond bleu pâle) |
| `.bouton-bleu` | action principale posée sur un fond orange ou vert (bleu plein, texte blanc) |
| `.bouton-clair` | sur un fond sombre ou une photo : contour blanc |
| `.bouton-contour` | action neutre : Annuler, Exporter, Ouvrir |
| `.bouton-discret` | action tertiaire, icône seule dans une ligne |
| `.bouton-danger` (+ `.bouton-contour`) | action destructrice |
| `.bouton-petit`, `.bouton-grand`, `.bouton-plein` | tailles ; pleine largeur |
| `.bouton-icone` | icône seule, carrée — **`aria-label` obligatoire** |
| `.en-cours` | chargement (posé tout seul à l'envoi d'un formulaire) |
| `disabled` / `aria-disabled="true"` | désactivé |
| `.lien`, `.lien-danger` | `<button>` présenté comme un lien |

```html
<a href="…" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a>
<button type="button" class="bouton bouton-icone bouton-discret" aria-label="Supprimer"><?= icone('supprimer') ?></button>
<button class="bouton" data-en-ligne>Valider la vente</button>   <!-- désactivé tant qu'il n'y a pas d'Internet -->
```

Icônes : 18 px dans un bouton, 16 px dans un petit bouton, 20 px seules.

## 7. Formulaires

Les `<input>`, `<select>` et `<textarea>` sont stylés d'office : aucune classe à poser sur le champ. Chaque champ est enveloppé dans `.champ`.

```html
<form method="post" action="<?= e(url('client-nouveau')) ?>" class="carte">
    <?= csrf_champ() ?>
    <?= jeton_champ() ?>                               <!-- tout formulaire qui crée une écriture -->
    <div class="champs">                               <!-- 1 colonne sur téléphone, 2 dès 640 px ; .champs-3 : 3 ; .champs-1 : 1 -->
        <div class="champ">
            <label for="nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" value="<?= ancien('nom') ?>" required>
        </div>
        <div class="champ">
            <label for="tel">Téléphone <span class="facultatif">(facultatif)</span></label>
            <input type="tel" id="tel" name="telephone" value="<?= ancien('telephone') ?>" inputmode="tel" aria-describedby="tel-aide">
            <p class="aide" id="tel-aide">Exemple : 097 65 26 633.</p>
        </div>
        <div class="champ champ-large">                <!-- toute la largeur -->
            <label for="note">Note</label>
            <textarea id="note" name="note"><?= ancien('note') ?></textarea>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton">Enregistrer</button>
        <a href="<?= e(url('clients')) ?>" class="bouton bouton-contour">Annuler</a>
    </div>
</form>
```

Champ en erreur : `<div class="champ invalide">` + `aria-invalid="true"` sur le champ + `<p class="erreur" id="…">Message</p>` relié par `aria-describedby`.

**Champ monétaire** (devise accolée ; `inputmode="decimal"`, jamais `type="number"` pour un montant : la virgule doit passer) :

```html
<div class="champ">
    <label for="montant">Montant reçu</label>
    <div class="champ-monnaie">
        <input type="text" id="montant" name="montant" inputmode="decimal" value="<?= ancien('montant') ?>">
        <span class="devise">USD</span>
        <!-- ou, pour choisir la devise : <select class="devise" name="devise" aria-label="Devise"><option>USD</option><option>CDF</option></select> -->
    </div>
</div>
```

**Recherche** : `<div class="champ-recherche"><?= icone('recherche', 18) ?><input type="search" …></div>` (le partiel `_recherche` le fait pour une liste).

**Mot de passe** avec œil :

```html
<div class="champ-secret">
    <input type="password" id="mdp" name="mot_de_passe" required autocomplete="current-password">
    <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
</div>
```

**Cases, radios, interrupteur** :

```html
<label class="case"><input type="checkbox" name="suivi" value="1" checked> <span>Suivre le stock</span></label>
<div class="case-ligne">                               <!-- plusieurs cases ou radios sur une ligne -->
    <label class="case"><input type="radio" name="remise" value="boutique" checked> <span>À la boutique</span></label>
    <label class="case"><input type="radio" name="remise" value="livraison"> <span>En livraison</span></label>
</div>
<label class="interrupteur"><input type="checkbox" name="actif" value="1" checked> <span>Compte actif</span></label>
```

**Choix exclusif en segments** (moyen de paiement, devise) :

```html
<fieldset class="champ">
    <legend class="libelle">Moyen de paiement</legend>
    <div class="segments">
        <?php foreach (MOYENS_PAIEMENT as $cle => $libelle): ?>
        <label><input type="radio" name="moyen" value="<?= e($cle) ?>"<?= $cle === 'especes' ? ' checked' : '' ?>><span><?= e($libelle) ?></span></label>
        <?php endforeach; ?>
    </div>
</fieldset>
```

Un libellé qui n'est pas un `<label>` (groupe de cases) : `<span class="libelle">…</span>`. Groupe de champs titré : `<fieldset><legend>La boutique</legend><div class="champs">…</div></fieldset>`.

**Photo ou justificatif** (`data-apercu` affiche l'image choisie ; le formulaire doit avoir `enctype="multipart/form-data"`) :

```html
<label class="depot">
    <input type="file" name="photo" accept="image/*" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
    <span class="depot-icone"><?= icone('photo', 24) ?></span>
    <span class="depot-texte"><strong>Choisir une photo</strong><span data-depot-nom>JPG ou PNG, 8 Mo au plus</span></span>
    <img class="depot-apercu pousse" alt="Aperçu de la photo choisie" hidden>
</label>
```

`data-apercu="#id"` vise une image placée ailleurs. Pour prendre la photo au téléphone : `capture="environment"`. Photo déjà enregistrée : mettez son adresse dans `src` et retirez `hidden`.

## 8. Tableaux de données

Sous 720 px, **chaque ligne devient une carte** : le libellé de chaque valeur vient de `data-libelle` sur le `<td>`. Sans `data-libelle`, la valeur s'affiche seule.

```html
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Vente</th><th>Client</th><th>Paiement</th><th class="num">Total</th><th><span class="masque-visuel">Actions</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($ventes as $v): ?>
            <tr>
                <td class="principal"><a href="<?= e(url('vente', ['id' => $v['id']])) ?>"><?= e($v['numero']) ?></a></td>
                <td data-libelle="Client"><?= e($v['client']) ?><small><?= e(telephone_affiche($v['telephone'])) ?></small></td>
                <td data-libelle="Paiement"><?= etiquette('Partiel', 'alerte') ?></td>
                <td data-libelle="Total" class="num gras"><?= argent($v['total'], $v['devise']) ?></td>
                <td class="actions"><a href="…" class="bouton bouton-petit bouton-contour">Ouvrir</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
```

| Classe | Sur | Effet |
|---|---|---|
| `.principal` | 1er `<td>` | titre de la carte sur téléphone (gras, sans libellé) |
| `.num` | `<th>`, `<td>` | aligné à droite, chiffres tabulaires |
| `.actions` | dernier `<td>` | boutons à droite |
| `<small>` ou `.sous` | dans un `<td>` | seconde ligne grise |
| `.cellule-article` | `<div>` dans un `<td>` | vignette + texte côte à côte |
| `.ligne-alerte`, `.ligne-inactive` | `<tr>` | liseré ambre (stock bas…) ; ligne grisée (archivé) |
| `.tableau-compact` | `<table>` | lignes resserrées |
| `<tfoot>` | | ligne de totaux |

Tableau qui doit rester un tableau sur téléphone (beaucoup de colonnes de chiffres) : défilement de côté avec **les deux** classes `<div class="tableau-cadre defile"><table class="tableau tableau-defile">`.

Filtre instantané des lignes déjà affichées : `<input type="search" data-filtre="#mon-tableau" aria-label="Filtrer">` ; ligne facultative affichée quand rien ne correspond : `<tr data-filtre-vide hidden><td class="principal discret" colspan="5">Aucune ligne ne correspond.</td></tr>`. (`data-filtre` marche aussi sur une liste : il filtre les enfants, ou les éléments marqués `data-filtrable`.)

## 9. Cartes, listes, tuiles

```html
<div class="carte">
    <div class="carte-tete"><h3>Dernières ventes</h3><a href="…" class="petit">Tout voir</a></div>
    … contenu …
    <div class="carte-pied">…</div>                    <!-- facultatif -->
</div>
```

Variantes : `.carte-accent` (encart mis en avant), `.carte-plate` (sans ombre), `.carte-sans-marge` (le contenu touche les bords : liste, tableau).

**Liste de lignes** (titre et sous-titre à gauche, valeur à droite) :

```html
<ul class="liste-lignes">
    <li>
        <span class="vignette">C</span>                 <!-- ou <img class="vignette" src="…" alt="">, ou <span class="avatar">AB</span> -->
        <span class="ligne-texte"><strong>Chemise blanche — M</strong><span>Aline B. · il y a 5 min</span></span>
        <span class="ligne-valeur"><?= argent(18.5, 'USD') ?><span>payé</span></span>
    </li>
    <li><a href="…"><span class="ligne-texte"><strong>Ligne cliquable</strong><span>Détail</span></span><?= icone('chevron-droit', 18) ?></a></li>
</ul>
```

`.vignette-grande` : photo de 96 px (fiche article). `.avatar` : pastille ronde aux initiales.

**Tuiles d'indicateur** (2 par ligne sur téléphone) :

```html
<div class="tuiles">
    <div class="tuile">                                 <!-- ou <a href="…" class="tuile"> -->
        <span class="tuile-libelle"><?= icone('ventes', 16) ?> Ventes du jour</span>
        <span class="tuile-valeur"><?= argent($total, 'USD') ?></span>
        <span class="tuile-detail">12 ventes · <?= argent($total_cdf, 'CDF') ?></span>
        <span class="tuile-variation hausse">▲ 12 % <span class="discret">vs mois dernier</span></span>   <!-- ou .baisse -->
    </div>
</div>
```

Variantes : `.tuile-accent` (l'indicateur principal, une seule), `.tuile-alerte` (à surveiller), `.tuile-danger` (anomalie), `.tuile-large` (toute la largeur sur téléphone).

## 10. Étiquettes de statut

`<?= etiquette('Payé', 'succes') ?>` produit `<span class="etiquette etiquette-succes">Payé</span>`. Tons : `succes`, `alerte`, `danger`, `info`, `accent` (aplat bleu plein, texte blanc), `violet`, `neutre`, `contour`. Sans point : ajoutez `.sans-point` (HTML à la main). Compteur : `<span class="compteur">12</span>`, `.compteur-alerte` en rouge.

**Correspondance à respecter partout** (mêmes clés que la base) :

| Domaine | Statut → ton |
|---|---|
| Commande (`ventes.statut`) | `en_attente` → alerte · `confirmee` → info · `cloturee` → succes · `annulee` → danger |
| Paiement (`statut_paiement`) | `non_paye` → danger · `partiel` → alerte · `paye` → succes · `rembourse_partiel` → violet · `rembourse` → violet |
| Livraison (`statut_livraison`) | `a_preparer` → neutre · `prete` → info · `en_cours` → accent · `livree` → succes · `echec` → danger · `retour` → violet |
| Approvisionnement | `brouillon` → contour · `achete` → info · `en_acheminement` → accent · `recu_partiel` → alerte · `recu_total` → succes · `annule` → danger |
| Dépense, rémunération | `a_payer` → danger · `partiel` → alerte · `payee` → succes · `annulee` → neutre |
| Inventaire, retour | `brouillon` / `declare` → contour · `valide` / `controle` → succes · `annule` → neutre |

Règle générale : vert = terminé et bon, orange = incomplet, à suivre, rouge = bloqué ou perdu, bleu pâle = validé, en attente de la suite, bleu plein = en mouvement, violet = argent ou marchandise qui revient, gris = pas commencé, contour = brouillon.

## 11. Onglets, filtres, barre d'outils, pagination, état vide

**Onglets** (sections d'une même fiche ; des liens, la page se recharge) :

```html
<nav class="onglets" aria-label="Sections de la vente">
    <a href="…" class="actif" aria-current="page">Résumé</a>
    <a href="…">Paiements <span class="compteur">2</span></a>
</nav>
```

**Barre d'outils d'une liste** : `<div class="outils">` contenant, dans l'ordre, la recherche, d'éventuelles listes déroulantes (`<select class="outils-filtre" name="periode" data-envoi-auto>` dans un formulaire GET : la liste se recharge au choix), le bouton d'action, puis les filtres (ils prennent toute la ligne).

Partiels (`views/partiels/`, variables documentées en tête de chaque fichier) :

| Partiel | Variables |
|---|---|
| `_recherche` | `page_liste`, `recherche`, `placeholder` (facultatif), `params` (paramètres GET à conserver, facultatif) — envoie `q`, lu par `recherche_saisie()` |
| `_filtres` | `filtres` `['cle' => 'Libellé']`, `comptes` `['cle' => n]`, `filtre_actif` (`?string`), `lien_filtre` `fn(?string $cle): string` ; facultatifs : `filtres_tous` (« Tous »), `filtres_total` |
| `_pagination` | `pg` (résultat de `pagination()`), `lien_page` `fn(int $n): string` (facultatif : par défaut la page en cours, ses paramètres GET et `p`) |
| `_vide` | `vide_titre`, `vide_texte` (facultatif), `vide_action` `['url' => …, 'libelle' => …]` (facultatif), `vide_icone` (facultatif) |

Résumé au-dessus d'une liste filtrée : `<p class="liste-resume"><strong>12</strong> ventes · confirmées <a href="…">Effacer les filtres</a></p>`.

État vide à la main : `<div class="etat-vide"><span class="etat-vide-icone"><?= icone('ventes', 26) ?></span><h2>…</h2><p>…</p><a class="bouton" href="…">…</a></div>`. N'affichez l'action que si `peut(…)`.

## 12. Messages

**Flash** (après une action, en haut de la page suivante) : côté serveur `flash('succes' | 'erreur' | 'info' | 'alerte', 'Texte')` — l'en-tête les affiche, rien à écrire dans la vue. Succès et informations se referment seuls. Côté script : `Dukani.flash('erreur', 'Texte')`.

**Note** (message qui reste dans la page) :

```html
<div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Reste à recevoir.</strong> 8 pièces ne sont pas arrivées.</p></div></div>
```

Variantes : `.note-succes`, `.note-alerte`, `.note-danger`, `.note-info` (icônes `succes`, `alerte`, `erreur`, `info`).

Rédaction : dites ce qui s'est passé et quoi faire, sans jargon. « Stock insuffisant : il reste 2 pièces. », pas « Erreur de validation ».

## 13. Fenêtre modale et confirmation

```html
<button type="button" class="bouton" data-ouvrir="#encaisser">Encaisser</button>

<dialog class="modale" id="encaisser" aria-labelledby="encaisser-titre">     <!-- .modale-large : 760 px -->
    <form method="post" action="<?= e(url('paiement-nouveau')) ?>">
        <?= csrf_champ() ?><?= jeton_champ() ?>
        <div class="modale-tete">
            <h2 id="encaisser-titre">Encaisser un paiement</h2>
            <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
        </div>
        <div class="modale-corps pile">… champs …</div>
        <div class="modale-pied">
            <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
            <button class="bouton" data-en-ligne>Encaisser</button>
        </div>
    </form>
</dialog>
```

Sur téléphone, la fenêtre monte du bas de l'écran. Échap ou un toucher à côté la referment. Pour la rouvrir au chargement (formulaire revenu en erreur) : `<dialog class="modale" data-ouverte …>`. Une modale sert à une saisie courte (un paiement, un motif) ; un formulaire long a sa propre page.

**Confirmation** d'une action irréversible : `data-confirmer="Question ?"` sur le `<form>`, sur son bouton d'envoi ou sur un lien. Libellé du bouton : `data-confirmer-libelle="Annuler la vente"`. Le bouton de confirmation est rouge si l'élément (ou le bouton d'envoi) a `.bouton-danger` / `.lien-danger`, ou l'attribut `data-confirmer-danger`.

```html
<form method="post" action="<?= e(url('vente-annuler')) ?>" data-confirmer="Annuler la vente V-00128 ? Le stock réservé sera libéré." data-confirmer-libelle="Annuler la vente">
    <?= csrf_champ() ?><input type="hidden" name="id" value="128">
    <button class="bouton bouton-danger bouton-contour">Annuler la vente</button>
</form>
```

Une suppression ou une annulation est toujours un **POST** (formulaire), jamais un lien.

## 14. Fiche détail, chronologie, progression

**Fiche** (libellé à gauche, valeur à droite) :

```html
<dl class="fiche">
    <div><dt>Client</dt><dd>Aline Bahati</dd></div>
    <div><dt>Paiement</dt><dd><?= etiquette('Partiel', 'alerte') ?></dd></div>
</dl>
```

`.fiche.fiche-colonnes` : libellé au-dessus de la valeur, plusieurs colonnes (caractéristiques d'un article).

**Chronologie** (statuts horodatés ; classes d'un `<li>` : `fait`, `actuel`, `echec`, `a-venir`) :

```html
<ol class="chronologie">
    <li class="fait"><span class="chronologie-titre">Commande enregistrée</span><time datetime="2026-11-13T10:42">13/11/2026 à 10 h 42</time><p>Par Aline B.</p></li>
    <li class="actuel"><span class="chronologie-titre">Livraison en cours</span><time datetime="…">…</time></li>
    <li class="a-venir"><span class="chronologie-titre">Livrée</span><span class="chronologie-detail">À venir</span></li>
</ol>
```

**Progression** (`<progress>` natif : aucune largeur en ligne ; classes `succes`, `alerte`, `danger`) :

```html
<div class="progression">
    <div class="progression-tete"><span>Reçu du fournisseur</span><span>32 / 40 pièces</span></div>
    <progress value="32" max="40">80 %</progress>
</div>
```

Niveau dont la couleur dépend d'un seuil (stock) : `<meter min="0" max="20" low="5" high="10" optimum="20" value="3">3 sur 20</meter>` (vert au-dessus de `high`, orange entre les deux, rouge sous `low`).

**Dépliant** : `<details class="depliant"><summary>Frais d'approvisionnement</summary><div class="depliant-corps">…</div></details>`.

## 15. Lignes de saisie, totaux, barre d'actions, brouillon

Formulaire de vente, d'achat ou d'inventaire. Chargez le script : `vue('ventes/nouvelle', [..., 'scripts' => ['lignes']])`.

```html
<form method="post" action="<?= e(url('vente-nouvelle')) ?>" data-brouillon="vente-nouvelle">
    <?= csrf_champ() ?><?= jeton_champ() ?>
    <div class="lignes-saisie" id="lignes" data-lignes data-devise="<?= e(devise_principale()) ?>" data-prix="prix_vente" data-controle-stock>
        <div class="lignes-tete"><span>Article</span><span>Qté</span><span>Prix unitaire</span><span>Total</span><span></span></div>
        <div data-lignes-corps>
            <?php /* lignes déjà saisies (retour après erreur : ancienne_saisie()) : même HTML que le modèle, indices 0, 1, 2… */ ?>
        </div>
        <template data-lignes-modele>
            <div class="ligne-saisie" data-ligne>
                <div class="ligne-article">
                    <span class="ligne-libelle">Article</span>
                    <div class="selecteur-article" data-article>
                        <input type="hidden" name="lignes[__i__][variante_id]" data-article-id data-brouillon-garde>
                        <input type="search" name="lignes[__i__][libelle]" placeholder="Nom, référence ou code-barres" autocomplete="off" aria-label="Article" data-article-saisie>
                    </div>
                    <span class="ligne-info" data-article-info></span>
                </div>
                <div class="ligne-qte"><span class="ligne-libelle">Qté</span><input type="number" name="lignes[__i__][quantite]" value="1" min="1" step="1" inputmode="numeric" aria-label="Quantité" data-qte></div>
                <div class="ligne-prix"><span class="ligne-libelle">Prix unitaire</span><input type="text" name="lignes[__i__][prix]" inputmode="decimal" aria-label="Prix unitaire" data-prix></div>
                <div class="ligne-total"><span class="ligne-libelle">Total</span><output data-total-ligne></output></div>
                <button type="button" class="bouton bouton-icone bouton-discret ligne-retirer" data-retirer-ligne aria-label="Retirer la ligne"><?= icone('supprimer') ?></button>
            </div>
        </template>
        <p class="lignes-vide" data-lignes-vide hidden>Aucun article. Ajoutez une première ligne.</p>
        <div class="lignes-pied">
            <button type="button" class="bouton bouton-petit bouton-contour" data-ajouter-ligne><?= icone('plus', 16) ?> Ajouter un article</button>
            <span>Total : <strong class="chiffre" data-total></strong></span>
        </div>
    </div>

    <div class="barre-action">
        <div class="barre-action-resume"><span>Total à payer</span><strong data-total-de="#lignes"></strong></div>
        <button class="bouton" data-en-ligne>Valider la vente</button>
    </div>
</form>
```

Ce que fait `lignes.js` :

- `__i__` devient l'indice de la ligne ; les indices restent **0, 1, 2… sans trou** après un retrait (côté PHP : `$_POST['lignes'][0]['quantite']`). Le champ `libelle` n'est là que pour l'affichage et le brouillon : le serveur l'ignore et relit l'article par `variante_id`.
- Le champ de recherche interroge `articles-recherche?q=…` (nom, référence, code-barres). Flèches et Entrée au clavier ; une **douchette** convient (code + Entrée choisit l'article). Un article déjà présent voit sa quantité augmenter au lieu d'être répété.
- Au choix d'un article : identifiant, libellé, prix (converti dans la devise du document), « Réf. · n disponibles ». Totaux de ligne et total général recalculés à chaque frappe (`[data-total]` dans le bloc, `[data-total-de="#id"]` ailleurs).

| Attribut du bloc `data-lignes` | Effet |
|---|---|
| `data-devise="USD"` ou `data-devise-champ="#devise"` | devise d'affichage (fixe, ou lue dans un champ). Changer de devise ne convertit pas les prix déjà saisis |
| `data-prix="prix_vente"` \| `prix_achat` \| `aucun` | prix proposé au choix d'un article (`prix_achat` exige `couts.voir`) |
| `data-taux-champ="#taux"` | taux à utiliser (sinon celui renvoyé par la recherche) |
| `data-controle-stock` | signale en rouge une quantité supérieure au disponible (le serveur reste seul juge) |
| `data-ajout-auto` | nouvelle ligne vide après chaque article choisi (saisie à la douchette) |
| `data-sans-ligne-initiale`, `data-sans-fusion` | pas de première ligne vide ; pas de fusion des doublons |

Événements pour votre `assets/js/<module>.js` : `dukani:lignes` sur le bloc (`detail` : `total`, `nombre`, `devise`) à chaque changement — pour calculer remise, acompte, reste ; `dukani:article` sur la ligne (`detail` : l'article renvoyé par la recherche). Fonctions : `Dukani.lignes.ajouter(bloc)`, `.retirer(ligne)`, `.calculer(bloc)`.

Une ligne sans sélecteur d'articles (frais, lignes libres) : gardez `data-ligne`, `data-qte`, `data-prix`, `data-total-ligne` et mettez le champ que vous voulez dans `.ligne-article`.

**Totaux** :

```html
<dl class="totaux">
    <div><dt>Sous-total</dt><dd><?= argent(90, 'USD') ?></dd></div>
    <div><dt>Remise</dt><dd>− <?= argent(5, 'USD') ?></dd></div>
    <div class="totaux-total"><dt>Total</dt><dd><?= argent(85, 'USD') ?></dd></div>
    <div class="totaux-secondaire"><dt>Soit, au taux de 2 800</dt><dd><?= argent(238000, 'CDF') ?></dd></div>
    <div class="totaux-solde"><dt>Payé</dt><dd><?= argent(40, 'USD') ?></dd></div>        <!-- vert -->
    <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent(45, 'USD') ?></dd></div>  <!-- rouge -->
</dl>
```

**Barre d'actions** `.barre-action` : dernier enfant du `<form>`. Collée en bas de l'écran sur téléphone (au-dessus de la navigation), en fin de formulaire sur ordinateur. Contient un ou deux boutons, précédés au besoin de `.barre-action-resume` (`<span>` libellé + `<strong>` montant).

**Brouillon** `data-brouillon="cle"` sur un `<form>` :

- la saisie est enregistrée sur l'appareil à chaque modification et restaurée au retour sur la page ; un bandeau « Brouillon enregistré sur cet appareil · 14:32 » avec « Effacer » s'affiche en tête du formulaire (pour le placer ailleurs : `<p class="brouillon-etat" data-brouillon-etat hidden></p>`) ;
- la clé est rangée par compte et par boutique : pas de mélange sur un téléphone partagé. Une clé par formulaire (`vente-nouvelle`, `appro-12`) ;
- **jamais enregistrés** : mots de passe, fichiers, champs cachés (`csrf`, `jeton`). Un champ caché à garder porte `data-brouillon-garde` ; un champ ou un bloc à exclure porte `data-sans-brouillon` ;
- **après un envoi réussi, le serveur fait oublier le brouillon** : avant la redirection, `$_SESSION['brouillons_effaces'][] = 'vente-nouvelle';` (l'en-tête pose alors `data-brouillon-efface` sur `<body>`), ou bien `'brouillon_efface' => 'vente-nouvelle'` dans les données de `vue()`, ou encore un élément `<div data-brouillon-efface="vente-nouvelle" hidden></div>` dans la page d'arrivée. Sans cela, le brouillon reviendrait au prochain formulaire ;
- au retour après une erreur de validation, le brouillon est restauré par-dessus la saisie renvoyée par le serveur (c'est la même).

## 16. Reçu et impression

À l'impression, la navigation, les flashs, les boutons, les filtres, les onglets, la pagination et les barres d'actions disparaissent d'office. Bouton : `<button type="button" class="bouton bouton-contour" data-imprimer><?= icone('imprimer', 18) ?> Imprimer</button>`.

```html
<div class="recu">
    <div class="recu-tete"><strong><?= e(boutique()['nom']) ?></strong><p>Adresse · téléphone</p></div>
    <dl class="recu-meta">
        <div><dt>Reçu</dt><dd>R-00231</dd></div>
        <div><dt>Date</dt><dd>13/11/2026 à 10 h 45</dd></div>
    </dl>
    <table class="recu-lignes">
        <thead><tr><th>Article</th><th class="num">Qté</th><th class="num">Prix</th><th class="num">Total</th></tr></thead>
        <tbody><tr><td>Chemise blanche — M</td><td class="num">2</td><td class="num">18,50</td><td class="num">37,00</td></tr></tbody>
    </table>
    <dl class="totaux">…</dl>
    <div class="recu-pied"><p>Merci de votre confiance.</p></div>
</div>
```

Colonne de 380 px à l'écran, 72 mm sur papier (imprimante de tickets comme A4). Entourez de `.non-imprime` ce qui ne doit pas sortir, de `.imprime-seul` ce qui ne doit sortir que sur papier.

## 17. Comportements (`assets/js/app.js`)

Aucun script dans les vues : tout se déclare par attribut.

| Attribut | Sur | Effet |
|---|---|---|
| *(rien)* | tout `<form>` | **anti double-envoi** : à l'envoi, les boutons se désactivent, celui qui a été pressé passe en chargement. Le serveur garde le dernier mot avec `jeton_champ()` |
| `data-sans-blocage` | `<form>` | pas de verrou (formulaire envoyé par `fetch` dans un script de module) |
| `data-telechargement` | `<form>` | la réponse est un fichier : le formulaire se libère après 3 s |
| `data-sans-chargement` ou `download` | `<a>` | lien vers un fichier (export CSV, PDF) : pas de barre de chargement |
| `data-confirmer="…"` (+ `data-confirmer-libelle`, `data-confirmer-danger`) | `<form>`, bouton d'envoi, `<a>` | confirmation avant d'agir |
| `data-ouvrir="#id"` / `data-fermer` | bouton | ouvre / ferme un `<dialog class="modale">` |
| `data-ouverte` | `<dialog>` | ouverte au chargement |
| `data-brouillon="cle"` | `<form>` | brouillon local (§ 15) |
| `data-en-ligne` | bouton, lien | désactivé hors connexion. À poser sur **tout bouton qui valide une écriture** |
| `data-filtre="#cible"` | `<input>` | filtre instantané d'un tableau ou d'une liste |
| `data-apercu` (+ `data-taille-max`) | `<input type="file">` | aperçu de la photo, nom et poids du fichier, refus au-delà de la taille |
| `data-voir-mdp` | bouton dans `.champ-secret` | affiche / masque le mot de passe |
| `data-envoi-auto` | `<select>` | envoie son formulaire au changement |
| `data-imprimer` | bouton | `window.print()` |
| `data-fermer-flash` | bouton | ferme un flash (posé par l'en-tête) |
| `data-carrousel="secondes"` | `<section class="carrousel">` | carrousel de photos : commandes, défilement, clavier, glissement (posé par le partiel `_carrousel`, § 21) |
| `data-menu-site` | bouton de l'en-tête public | ouvre et referme la navigation sur téléphone (posé par l'en-tête) |

Hors connexion : un bandeau s'affiche, les `[data-en-ligne]` se désactivent, un formulaire POST n'est pas envoyé (message à la place) ; la saisie reste dans la page et dans le brouillon.

**`window.Dukani`** pour les scripts de module :

```js
Dukani.argent(1250.5, 'USD')        // « 1 250,50 $ » — mêmes règles que argent() en PHP ; 'CDF' : sans décimales
Dukani.nombre('1 250,50')           // 1250.5 (0 si ce n'est pas un nombre)
Dukani.url('vente', { id: 3 })      // adresse d'une page
Dukani.flash('succes', 'Texte')     // notification
Dukani.modale('#id')                // ouvre ; Dukani.fermerModale('#id')
Dukani.confirmer('Question ?', { libelle: 'Supprimer', danger: true }).then((oui) => { … })
Dukani.enLigne()                    // booléen
Dukani.deverrouiller(form)          // rend un formulaire à nouveau envoyable (après un fetch)
Dukani.brouillon.effacer('cle')
Dukani.lignes                       // si lignes.js est chargé
```

Dans un script de module : un seul fichier, `(() => { 'use strict'; … })();`, écouteurs délégués sur `document`, aucune écriture de `style` en chaîne (`element.style.x = …` est toléré par la CSP, mais préférez une classe).

## 18. Icônes

`<?= icone('nom', 20) ?>` : SVG en ligne, trait de la couleur du texte, ignoré des lecteurs d'écran (un bouton sans texte porte donc `aria-label`). Le jeu est dans `views/partiels/icones.php` ; un nom inconnu n'affiche rien.

- Menu : `tableau`, `articles`, `appros`, `stock`, `ventes`, `clients`, `livraisons`, `caisse`, `depenses`, `agents`, `fournisseurs`, `rapports`, `parametres`
- Actions : `plus`, `moins`, `coche`, `recherche`, `modifier`, `supprimer`, `archiver`, `telecharger`, `export`, `imprimer`, `filtre`, `calendrier`, `fermer`, `menu`, `points`, `deconnexion`, `retour`, `synchroniser`
- États : `alerte`, `succes`, `info`, `erreur`, `hors-ligne`
- Objets : `utilisateur`, `boutique`, `photo`, `piece`, `telephone`, `lieu`, `horloge`, `argent`, `camion`, `code-barres`, `etiquette`, `oeil`, `cadenas`
- Flèches : `fleche-droite`, `fleche-gauche`, `chevron-bas`, `chevron-droit`, `chevron-gauche`
- Carrousel : `pause`, `lecture`

Une icône de plus : même grille de 24, trait de 1.8, formes simples ; ajoutez-la à `icones.php` (elle apparaît seule dans le guide).

## 19. Coque, PWA et hors connexion

- Ordinateur (≥ 960 px) : barre latérale fixe. Téléphone : barre supérieure, tiroir de menu, navigation basse (4 premières entrées de `menu_application()` + « Plus »). Le menu vient de `menu_application()` : une nouvelle rubrique s'y déclare, pas dans le gabarit ; son champ `compteur` affiche une pastille.
- `sw.js` ne garde en cache **que** `assets/` et la page de repli hors connexion. **Jamais** une page de l'application, une réponse à un POST, du JSON ni un fichier déposé : ne changez pas cela (téléphones partagés).
- Chaque ressource passe par `asset('…')` (adresse versionnée) : c'est ce qui évite un fichier périmé.
- Pages d'erreur ou d'information plein écran : `<div class="etat-page"><span class="etat-page-icone"><?= icone('cadenas', 34) ?></span><h1>…</h1><p>…</p><div class="boutons">…</div></div>` (ou `<span class="etat-page-code">404</span>`).

## 20. Avant de livrer une vue

- [ ] Aucun `style=`, `<style>`, `<script>` en ligne, `on…=` ; console sans erreur ni violation CSP.
- [ ] Lisible et utilisable à 360 px, sans défilement horizontal ; correcte sur ordinateur.
- [ ] Un seul `<h1>` ; chaque champ a son `<label>` (ou `aria-label`) ; chaque bouton-icône a son `aria-label`.
- [ ] Tableau : `data-libelle` sur chaque `<td>`, `.principal` sur le premier.
- [ ] Formulaire POST : `csrf_champ()`, `jeton_champ()` s'il crée une écriture, `data-en-ligne` sur le bouton de validation, `ancien()` pour la saisie.
- [ ] Action irréversible : POST + `data-confirmer`.
- [ ] Statuts : `etiquette()` avec le ton du tableau du § 10.
- [ ] Ce qui est interdit à un rôle n'est pas affiché (`peut()`), et reste refusé côté serveur.
- [ ] Styles propres au module dans `assets/css/<module>.css`, préfixés ; rien ajouté à `app.css`.
- [ ] Pas de texte blanc sur orange ou sur vert, pas de texte orange vif sur fond clair (§ 3).

## 21. Carrousel, photos et pages publiques

**Carrousel** : partiel `_carrousel` (HTML), section 17 de `app.css`, `initCarrousel` dans `app.js`. À voir dans `/guide`, en vrai sur la page d'accueil.

```php
<?php partiel('_carrousel', [
    'carrousel_nom' => 'Dukani en images',              // nom lu par les lecteurs d'écran
    'carrousel_diapos' => [
        ['photo' => 'marchande-pagnes',                 // clé de views/partiels/photos.php
         'titre_fort' => 'Votre boutique,', 'titre' => 'bien tenue.',     // début en gras, suite en maigre
         'texte' => 'Une phrase.',                      // facultatif
         'boutons' => [['url' => url('inscription'), 'libelle' => 'Créer ma boutique'],
                       ['url' => '#fonctions', 'libelle' => 'Voir les fonctions', 'classe' => 'bouton-clair']]],   // facultatif
        // … 3 à 5 diapositives
    ],
    // facultatifs : 'carrousel_classe' => 'carrousel-hero' (pleine largeur, en tête de page), 'carrousel_h1' => true (le 1er titre est le <h1>),
    // 'carrousel_niveau' => 3 (balise des autres titres), 'carrousel_id' => 'mon-carrousel' (s'il y en a deux), 'carrousel_delai' => 8, 'carrousel_sizes' => '…'
]); ?>
```

Ce que le composant garantit — à conserver si vous le modifiez :

- **Sans script**, la première diapositive est affichée et les commandes restent masquées (`hidden`) : rien de cassé, rien d'inerte.
- **Commandes** : de vrais `<button>` — une puce par diapositive (`aria-current`), précédent, suivant, arrêt du défilement. Le bouton d'arrêt vient en premier dans l'ordre du clavier. Touches ← → Début Fin quand le focus est dans le carrousel ; glissement du doigt sur téléphone.
- **Défilement automatique** toutes les 6 s (`data-carrousel="secondes"`), suspendu au survol, quand le focus est dans le carrousel et quand l'onglet est caché ; la reprise repart du temps restant. Il **ne démarre pas** si l'appareil demande moins d'animations (`prefers-reduced-motion`) ou d'économiser les données.
- **Animation** : fondu enchaîné des photos (la diapositive quittée reste dessous le temps du fondu, `--fondu`), zoom lent sur la photo affichée, texte qui sort puis entre en cascade (titre, phrase, boutons) dans le sens du défilement (`data-sens`), barre de progression sur la puce active, figée pendant une pause. Deux textes ne sont jamais lisibles en même temps. Rien de tout cela avec `prefers-reduced-motion`.
- **Poids** : une diapositive masquée est en `display: none`, sa photo (`loading="lazy"`) n'est pas téléchargée. Seule la première photo part à l'ouverture (`fetchpriority="high"`) ; la suivante est demandée une fois la page chargée, puis une à la fois.
- **Mise en page** par la largeur du bloc, pas de l'écran (requête de conteneur) : sous 640 px la photo est au-dessus du texte ; au-delà le texte passe sur la photo, à gauche, sur un voile sombre. Le texte est donc toujours lisible, quelle que soit la photo.

**Photos** : `views/partiels/photos.php` est le catalogue (fichiers, texte alternatif, auteur, licence, source). Une photo s'affiche avec le partiel `_photo`, jamais avec un `<img>` écrit à la main :

```php
<figure class="…"><?php partiel('_photo', ['photo' => 'tissus-batik', 'photo_classe' => 'auth-image', 'photo_sizes' => '(min-width: 960px) 480px, 1px', 'photo_credit' => 'figcaption']); ?></figure>
```

- Deux largeurs par photo dans `assets/img/carrousel/` : `<nom>-720.webp` (60 Ko au plus) et `<nom>-1280.webp` ou `-1600.webp` (180 Ko au plus), au format 16:9. La page d'accueil promet des pages légères : ne dépassez pas ces poids.
- Sources admises : Unsplash, Pexels, Pixabay, Wikimedia Commons, sous une licence qui permet l'usage commercial et la modification. Pas de marque visible, pas d'enfant en gros plan.
- Chaque photo est inscrite dans **`docs/CREDITS.md`** (fichier, auteur, page source, licence, date). Le **crédit s'affiche sur la photo** (`photo_credit`) : obligatoire pour une licence CC BY ou CC BY-SA.
- Les photos illustrent un métier : ne les présentez jamais comme des clients ou des utilisateurs de Dukani.
- `sw.js` ne les met pas en cache d'avance.

**Pages publiques** (section 16 de `app.css`, gabarit `public`) :

| Classe | Rôle |
|---|---|
| `.site-barre`, `.site-tete-ligne`, `.site-nav`, `.site-action` | en-tête : barre utilitaire grise, rangée blanche, navigation (panneau déroulant sous 960 px, `data-menu-site`), bouton d'action orange |
| `.raccourcis` > `.raccourcis-liste` > `a.raccourci` | tuiles d'accès rapide vertes sous le carrousel : icône de 30 px, `<strong>` titre, `<span>` phrase |
| `.section` (+ `.section-claire`, `.bandeau-nuit`), `.section-tete`, `.surtitre` | bandes de contenu ; titre centré dont le début est en gras : `<h2><strong>Début</strong> suite</h2>` |
| `.vitrine`, `.points-forts`, `.apercu` | texte et aperçu d'écran côte à côte ; liste de points cochés |
| `.fonctions` > `.fonction`, `.etapes`, `.atouts` | grille de fonctions, étapes numérotées, encadrés du bandeau sombre |
| `.appel` | bande orange de fin de page (texte foncé, bouton `.bouton-bleu`) |
| `.site-pied` | pied de page : `.filet-couleurs`, colonnes de liens sur bleu nuit, ligne blanche |
| `.auth` > `.auth-grille` (+ `.auth-grille-large`) > `.auth-visuel` + `.auth-carte` | connexion, inscription : formulaire seul sur téléphone, panneau photo à gauche dès 960 px |

Règle de rédaction des pages publiques : rien que des faits sur le logiciel — pas de témoignage, pas de chiffre de clientèle, pas de logo de partenaire.

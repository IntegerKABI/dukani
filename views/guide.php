<?php
/**
 * Guide de style vivant (?page=guide, compte connecté) : tous les composants de assets/css/app.css avec de faux contenus.
 * Aucune variable attendue. Le HTML à copier et les variantes sont décrits dans docs/DESIGN.md.
 * Ses quelques styles propres (nuancier, grille d'icônes) sont dans assets/css/guide.css : l'exemple à suivre pour un module.
 * Le carrousel de démonstration reprend les photos des pages publiques (views/partiels/photos.php).
 */
$guide_icones = array_keys(require __DIR__ . '/partiels/icones.php');
$guide_sections = [
    'couleurs' => 'Couleurs', 'boutons' => 'Boutons', 'formulaires' => 'Formulaires', 'tuiles' => 'Tuiles', 'tableaux' => 'Tableaux',
    'cartes' => 'Cartes', 'etiquettes' => 'Étiquettes', 'listes' => 'Outils de liste', 'messages' => 'Messages', 'modales' => 'Modales',
    'fiches' => 'Fiche et suivi', 'saisie' => 'Saisie d\'articles', 'impression' => 'Reçu', 'carrousel' => 'Carrousel', 'icones' => 'Icônes',
];
$guide_statuts = [
    'Commande' => [['En attente', 'alerte'], ['Confirmée', 'info'], ['Clôturée', 'succes'], ['Annulée', 'danger']],
    'Paiement' => [['Non payé', 'danger'], ['Partiel', 'alerte'], ['Payé', 'succes'], ['Remboursé en partie', 'violet'], ['Remboursé', 'violet']],
    'Livraison' => [['À préparer', 'neutre'], ['Prête', 'info'], ['En cours', 'accent'], ['Livrée', 'succes'], ['Échec', 'danger'], ['Retour', 'violet']],
    'Approvisionnement' => [['Brouillon', 'contour'], ['Acheté', 'info'], ['En acheminement', 'accent'], ['Reçu partiel', 'alerte'], ['Reçu total', 'succes'], ['Annulé', 'danger']],
];
$guide_ventes = [
    ['V-00128', 'Aline Bahati', '+243 97 12 34 567', 86.5, 'USD', ['Confirmée', 'info'], ['Partiel', 'alerte'], ['En cours', 'accent']],
    ['V-00127', 'Client de passage', '', 24, 'USD', ['Clôturée', 'succes'], ['Payé', 'succes'], ['Livrée', 'succes']],
    ['V-00126', 'Jean-Marc Kalume', '+243 99 87 65 432', 185000, 'CDF', ['En attente', 'alerte'], ['Non payé', 'danger'], ['À préparer', 'neutre']],
    ['V-00125', 'Espérance Zawadi', '+243 81 22 33 444', 42, 'USD', ['Annulée', 'danger'], ['Remboursé', 'violet'], ['Retour', 'violet']],
];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Guide de style</h1>
        <p class="page-sous-titre">Tous les composants de l'interface, avec de faux contenus. Le HTML à copier est dans <code>docs/DESIGN.md</code>.</p>
    </div>
    <div class="page-actions">
        <a href="#icones" class="bouton bouton-contour"><?= icone('oeil', 18) ?> Icônes</a>
        <button type="button" class="bouton" data-ouvrir="#guide-modale"><?= icone('plus', 18) ?> Action principale</button>
    </div>
</div>

<nav class="filtres espace-bas-grand" aria-label="Sections du guide">
    <?php foreach ($guide_sections as $guide_ancre => $guide_titre): ?>
    <a href="#<?= e($guide_ancre) ?>"><?= e($guide_titre) ?></a>
    <?php endforeach; ?>
</nav>

<?php // ------------------------------------------------------------------------------------------ Couleurs ?>
<section class="guide-section" id="couleurs">
    <h2>Couleurs et typographie</h2>
    <div class="guide-nuancier">
        <?php foreach (['bleu' => 'Bleu · navigation', 'bleu-fonce' => 'Bleu foncé', 'bleu-nuit' => 'Bleu nuit', 'bleu-pale' => 'Bleu pâle', 'orange' => 'Orange · action',
                        'orange-fonce' => 'Orange foncé · texte', 'vert' => 'Vert · raccourcis', 'vert-fonce' => 'Vert profond · texte', 'encre' => 'Encre · texte', 'gris' => 'Gris · secondaire', 'fond' => 'Fond', 'succes' => 'Succès', 'alerte' => 'Alerte', 'danger' => 'Danger', 'info' => 'Info', 'violet' => 'Violet'] as $guide_cle => $guide_nom): ?>
        <div class="guide-couleur"><span class="guide-pastille guide-<?= e($guide_cle) ?>"></span><strong><?= e($guide_nom) ?></strong><code>--<?= e($guide_cle) ?></code></div>
        <?php endforeach; ?>
    </div>
    <div class="carte espace-haut">
        <?php // Exemple de titre : un <p> qui en reprend l'apparence (guide.css), pour que la page garde UN seul <h1>, le sien. ?>
        <p class="guide-titre-1">Titre de page (h1)</p>
        <h2>Titre de section (h2)</h2>
        <h3>Titre de carte (h3)</h3>
        <p>Texte courant. <a href="#couleurs">Un lien</a>, du <strong>texte important</strong>, et <span class="discret">du texte secondaire (.discret)</span>.</p>
        <p class="petit sans-marge">Petit texte (.petit). Les montants s'alignent grâce aux chiffres tabulaires :
            <span class="chiffre"><?= argent(1250.5, 'USD') ?></span> · <span class="chiffre"><?= argent(3501400, 'CDF') ?></span></p>
    </div>
</section>

<?php // ------------------------------------------------------------------------------------------- Boutons ?>
<section class="guide-section" id="boutons">
    <h2>Boutons et liens</h2>
    <div class="carte pile">
        <div class="boutons">
            <button type="button" class="bouton">Principal</button>
            <button type="button" class="bouton bouton-secondaire">Secondaire</button>
            <button type="button" class="bouton bouton-contour">Contour</button>
            <button type="button" class="bouton bouton-discret">Discret</button>
            <button type="button" class="bouton bouton-danger">Danger</button>
            <button type="button" class="bouton bouton-danger bouton-contour">Danger contour</button>
            <button type="button" class="bouton bouton-bleu">Bleu (.bouton-bleu)</button>
        </div>
        <div class="boutons guide-sombre">
            <button type="button" class="bouton">Principal sur fond sombre</button>
            <button type="button" class="bouton bouton-clair">Clair (.bouton-clair)</button>
        </div>
        <div class="boutons">
            <button type="button" class="bouton"><?= icone('plus', 18) ?> Avec icône</button>
            <button type="button" class="bouton bouton-petit">Petit</button>
            <button type="button" class="bouton bouton-petit bouton-contour"><?= icone('telecharger', 16) ?> Exporter</button>
            <button type="button" class="bouton bouton-grand">Grand</button>
            <button type="button" class="bouton bouton-icone bouton-contour" aria-label="Modifier"><?= icone('modifier') ?></button>
            <button type="button" class="bouton bouton-icone bouton-discret" aria-label="Supprimer"><?= icone('supprimer') ?></button>
            <button type="button" class="bouton bouton-icone bouton-petit bouton-contour" aria-label="Imprimer"><?= icone('imprimer', 16) ?></button>
        </div>
        <div class="boutons">
            <button type="button" class="bouton" disabled>Désactivé</button>
            <button type="button" class="bouton en-cours" aria-busy="true">Chargement</button>
            <button type="button" class="bouton bouton-contour en-cours" aria-busy="true">Chargement</button>
            <button type="button" class="bouton" data-en-ligne>Exige Internet (data-en-ligne)</button>
            <button type="button" class="lien">Bouton en forme de lien</button>
            <button type="button" class="lien lien-danger">Lien danger</button>
        </div>
        <button type="button" class="bouton bouton-plein">Pleine largeur (.bouton-plein)</button>
    </div>
</section>

<?php // --------------------------------------------------------------------------------------- Formulaires ?>
<section class="guide-section" id="formulaires">
    <h2>Formulaires</h2>
    <form method="post" action="<?= e(url('guide')) ?>#formulaires" class="carte">
        <?= csrf_champ() ?>
        <div class="champs">
            <div class="champ">
                <label for="g-nom">Désignation <span class="requis" aria-hidden="true">*</span></label>
                <input type="text" id="g-nom" name="g_nom" value="Chemise blanche" required>
            </div>
            <div class="champ">
                <label for="g-categorie">Catégorie</label>
                <select id="g-categorie" name="g_categorie">
                    <option>Chemises</option><option>Robes</option><option>Pantalons</option>
                </select>
            </div>
            <div class="champ">
                <label for="g-prix">Prix de vente</label>
                <div class="champ-monnaie">
                    <input type="text" id="g-prix" name="g_prix" inputmode="decimal" value="18,50">
                    <span class="devise">USD</span>
                </div>
                <p class="aide">Champ monétaire : la devise est accolée.</p>
            </div>
            <div class="champ">
                <label for="g-montant">Montant reçu</label>
                <div class="champ-monnaie">
                    <input type="text" id="g-montant" name="g_montant" inputmode="decimal" value="50 000">
                    <select class="devise" name="g_devise" aria-label="Devise"><option>CDF</option><option>USD</option></select>
                </div>
                <p class="aide">Variante avec choix de la devise.</p>
            </div>
            <div class="champ invalide">
                <label for="g-tel">Téléphone</label>
                <input type="tel" id="g-tel" name="g_tel" value="097 12" aria-invalid="true" aria-describedby="g-tel-erreur">
                <p class="erreur" id="g-tel-erreur">Le numéro n'est pas valide (exemple : 097 65 26 633).</p>
            </div>
            <div class="champ">
                <label for="g-date">Date <span class="facultatif">(facultatif)</span></label>
                <input type="date" id="g-date" name="g_date" value="2026-11-13">
            </div>
            <div class="champ">
                <label for="g-off">Champ désactivé</label>
                <input type="text" id="g-off" value="Non modifiable" disabled>
            </div>
            <div class="champ">
                <label for="g-mdp">Mot de passe</label>
                <div class="champ-secret">
                    <input type="password" id="g-mdp" name="g_mdp" value="secret-demo" autocomplete="off">
                    <button type="button" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><?= icone('oeil') ?></button>
                </div>
            </div>
            <div class="champ champ-large">
                <label for="g-note">Note</label>
                <textarea id="g-note" name="g_note" placeholder="Une précision pour l'équipe…"></textarea>
            </div>
            <fieldset class="champ champ-large">
                <legend class="libelle">Moyen de paiement (.segments)</legend>
                <div class="segments">
                    <label><input type="radio" name="g_moyen" value="especes" checked><span><?= icone('argent', 18) ?> Espèces</span></label>
                    <label><input type="radio" name="g_moyen" value="mobile_money"><span><?= icone('telephone', 18) ?> Mobile money</span></label>
                    <label><input type="radio" name="g_moyen" value="virement"><span>Virement</span></label>
                </div>
            </fieldset>
            <div class="champ">
                <span class="libelle">Cases et radios</span>
                <label class="case"><input type="checkbox" name="g_case" checked> <span>Suivre le stock de cet article</span></label>
                <div class="case-ligne">
                    <label class="case"><input type="radio" name="g_remise" checked> <span>À la boutique</span></label>
                    <label class="case"><input type="radio" name="g_remise"> <span>En livraison</span></label>
                </div>
            </div>
            <div class="champ">
                <span class="libelle">Interrupteur</span>
                <label class="interrupteur"><input type="checkbox" name="g_actif" checked> <span>Compte actif</span></label>
                <label class="interrupteur"><input type="checkbox" name="g_notif"> <span>Alerte de stock bas</span></label>
            </div>
            <div class="champ champ-large">
                <span class="libelle">Photo ou justificatif (.depot, aperçu par data-apercu)</span>
                <label class="depot">
                    <input type="file" name="g_photo" accept="image/*" data-apercu data-taille-max="<?= (int) config('depot_taille_max') ?>">
                    <span class="depot-icone"><?= icone('photo', 24) ?></span>
                    <span class="depot-texte"><strong>Choisir une photo</strong><span data-depot-nom>JPG ou PNG, 8 Mo au plus</span></span>
                    <img class="depot-apercu pousse" alt="Aperçu de la photo choisie" hidden>
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button class="bouton">Enregistrer (anti double-envoi)</button>
            <a href="#formulaires" class="bouton bouton-contour">Annuler</a>
        </div>
    </form>
</section>

<?php // -------------------------------------------------------------------------------------------- Tuiles ?>
<section class="guide-section" id="tuiles">
    <h2>Tuiles d'indicateur</h2>
    <div class="tuiles">
        <div class="tuile tuile-accent">
            <span class="tuile-libelle"><?= icone('ventes', 16) ?> Ventes du jour</span>
            <span class="tuile-valeur"><?= argent(486, 'USD') ?></span>
            <span class="tuile-detail">12 ventes · <?= argent(1360800, 'CDF') ?></span>
        </div>
        <div class="tuile">
            <span class="tuile-libelle">Encaissé ce mois</span>
            <span class="tuile-valeur"><?= argent(7420.5, 'USD') ?></span>
            <span class="tuile-variation hausse">▲ 12 % <span class="discret">vs mois dernier</span></span>
        </div>
        <div class="tuile">
            <span class="tuile-libelle">Dépenses du mois</span>
            <span class="tuile-valeur"><?= argent(1830, 'USD') ?></span>
            <span class="tuile-variation baisse">▼ 4 % <span class="discret">vs mois dernier</span></span>
        </div>
        <a href="#tableaux" class="tuile tuile-alerte">
            <span class="tuile-libelle"><?= icone('alerte', 16) ?> Stock bas</span>
            <span class="tuile-valeur">4</span>
            <span class="tuile-detail">variantes à réapprovisionner</span>
        </a>
        <div class="tuile tuile-danger">
            <span class="tuile-libelle">Écart de caisse</span>
            <span class="tuile-valeur"><?= argent(-12, 'USD') ?></span>
            <span class="tuile-detail">clôture d'hier</span>
        </div>
    </div>
</section>

<?php // ------------------------------------------------------------------------------------------ Tableaux ?>
<section class="guide-section" id="tableaux">
    <h2>Tableau de données</h2>
    <p class="discret">Sous 720 px, chaque ligne devient une carte : le libellé vient de <code>data-libelle</code>. Le champ ci-dessous filtre les lignes à la frappe (<code>data-filtre</code>).</p>
    <div class="outils">
        <div class="champ-recherche">
            <?= icone('recherche', 18) ?>
            <input type="search" placeholder="Filtrer ce tableau…" aria-label="Filtrer le tableau" data-filtre="#guide-tableau">
        </div>
    </div>
    <div class="tableau-cadre">
        <table class="tableau" id="guide-tableau">
            <thead>
                <tr><th>Vente</th><th>Client</th><th>Commande</th><th>Paiement</th><th>Livraison</th><th class="num">Total</th><th><span class="masque-visuel">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php foreach ($guide_ventes as [$g_num, $g_client, $g_tel, $g_total, $g_devise, $g_commande, $g_paiement, $g_livraison]): ?>
                <tr>
                    <td class="principal"><a href="#tableaux"><?= e($g_num) ?></a></td>
                    <td data-libelle="Client"><?= e($g_client) ?><?php if ($g_tel): ?><small><?= e($g_tel) ?></small><?php endif; ?></td>
                    <td data-libelle="Commande"><?= etiquette(...$g_commande) ?></td>
                    <td data-libelle="Paiement"><?= etiquette(...$g_paiement) ?></td>
                    <td data-libelle="Livraison"><?= etiquette(...$g_livraison) ?></td>
                    <td data-libelle="Total" class="num gras"><?= argent($g_total, $g_devise) ?></td>
                    <td class="actions">
                        <a href="#tableaux" class="bouton bouton-petit bouton-contour">Ouvrir</a>
                        <button type="button" class="bouton bouton-petit bouton-icone bouton-discret" aria-label="Imprimer le reçu de <?= e($g_num) ?>"><?= icone('imprimer', 16) ?></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr data-filtre-vide hidden><td class="principal discret" colspan="7">Aucune ligne ne correspond au filtre.</td></tr>
            </tbody>
            <tfoot>
                <tr><td class="principal">Total de la page</td><td></td><td></td><td></td><td></td><td data-libelle="USD" class="num"><?= argent(152.5, 'USD') ?></td><td></td></tr>
            </tfoot>
        </table>
    </div>

    <h3 class="espace-haut-grand">Tableau compact qui défile (.tableau-defile)</h3>
    <div class="tableau-cadre defile">
        <table class="tableau tableau-defile tableau-compact">
            <thead><tr><th>Variante</th><th class="num">Physique</th><th class="num">Réservé</th><th class="num">Disponible</th><th class="num">Seuil</th></tr></thead>
            <tbody>
                <tr><td>Chemise blanche — M</td><td class="num">14</td><td class="num">2</td><td class="num gras">12</td><td class="num">5</td></tr>
                <tr class="ligne-alerte"><td>Robe wax — L / Bleu</td><td class="num">3</td><td class="num">1</td><td class="num gras texte-alerte">2</td><td class="num">4</td></tr>
                <tr class="ligne-inactive"><td>Jean slim — 32 (archivé)</td><td class="num">0</td><td class="num">0</td><td class="num">0</td><td class="num">0</td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php // -------------------------------------------------------------------------------------------- Cartes ?>
<section class="guide-section" id="cartes">
    <h2>Cartes et listes</h2>
    <div class="grille grille-3">
        <div class="carte">
            <div class="carte-tete"><h3>Carte simple</h3><a href="#cartes" class="petit">Tout voir</a></div>
            <p>Un bloc de contenu sur fond blanc. L'en-tête de carte accepte une action à droite.</p>
            <div class="carte-pied"><span class="discret petit">Pied de carte (.carte-pied)</span></div>
        </div>
        <div class="carte carte-sans-marge">
            <div class="carte-tete"><h3>Dernières ventes</h3><span class="compteur">3</span></div>
            <ul class="liste-lignes">
                <li><span class="vignette">C</span><span class="ligne-texte"><strong>Chemise blanche — M</strong><span>Aline B. · il y a 5 min</span></span><span class="ligne-valeur"><?= argent(18.5, 'USD') ?></span></li>
                <li><span class="avatar">JK</span><span class="ligne-texte"><strong>Jean-Marc Kalume</strong><span>2 articles · acompte</span></span><span class="ligne-valeur"><?= argent(64, 'USD') ?><span><?= argent(20, 'USD') ?> payés</span></span></li>
                <li><a href="#cartes"><span class="vignette">R</span><span class="ligne-texte"><strong>Ligne cliquable</strong><span>Un lien sur toute la ligne</span></span><?= icone('chevron-droit', 18) ?></a></li>
            </ul>
        </div>
        <div class="carte carte-accent">
            <h3>Carte accent</h3>
            <p>Pour un encart à mettre en avant : prochaine étape, conseil de prise en main.</p>
            <a href="#cartes" class="bouton bouton-petit">Continuer</a>
        </div>
    </div>
</section>

<?php // ---------------------------------------------------------------------------------------- Étiquettes ?>
<section class="guide-section" id="etiquettes">
    <h2>Étiquettes de statut</h2>
    <div class="carte">
        <dl class="fiche">
            <?php foreach ($guide_statuts as $guide_domaine => $guide_liste): ?>
            <div>
                <dt><?= e($guide_domaine) ?></dt>
                <dd class="rangee guide-droite"><?php foreach ($guide_liste as $guide_statut): ?><?= etiquette(...$guide_statut) ?> <?php endforeach; ?></dd>
            </div>
            <?php endforeach; ?>
            <div>
                <dt>Sans point, compteurs</dt>
                <dd class="rangee guide-droite"><span class="etiquette etiquette-accent sans-point">Nouveau</span> <span class="compteur">12</span> <span class="compteur compteur-alerte">3</span></dd>
            </div>
        </dl>
    </div>
</section>

<?php // ----------------------------------------------------------------------------------- Outils de liste ?>
<section class="guide-section" id="listes">
    <h2>Onglets, barre d'outils, filtres, pagination, état vide</h2>
    <nav class="onglets" aria-label="Sections de la fiche">
        <a href="#listes" class="actif" aria-current="page">Résumé</a>
        <a href="#listes">Paiements <span class="compteur">2</span></a>
        <a href="#listes">Livraison</a>
        <a href="#listes">Historique</a>
    </nav>
    <div class="outils">
        <?php partiel('_recherche', ['page_liste' => 'guide', 'recherche' => recherche_saisie(), 'placeholder' => 'Client, téléphone ou numéro de vente']); ?>
        <select class="outils-filtre" aria-label="Période">
            <?php foreach (PERIODES as $guide_cle => $guide_nom): ?><option value="<?= e($guide_cle) ?>"><?= e($guide_nom) ?></option><?php endforeach; ?>
        </select>
        <a href="#listes" class="bouton"><?= icone('plus', 18) ?> Nouvelle vente</a>
        <?php partiel('_filtres', [
            'filtres' => ['en_attente' => 'En attente', 'confirmee' => 'Confirmées', 'cloturee' => 'Clôturées', 'annulee' => 'Annulées'],
            'comptes' => ['en_attente' => 4, 'confirmee' => 12, 'cloturee' => 148, 'annulee' => 0],
            'filtre_actif' => 'confirmee',
            'lien_filtre' => fn(?string $cle) => url('guide', array_filter(['statut' => $cle])) . '#listes',
        ]); ?>
    </div>
    <p class="liste-resume"><strong>12</strong> ventes · confirmées <a href="#listes">Effacer les filtres</a></p>
    <?php partiel('_vide', ['vide_titre' => 'Aucune vente pour l\'instant', 'vide_texte' => 'Les ventes enregistrées apparaîtront ici, avec leur paiement et leur livraison.',
                           'vide_action' => ['url' => '#listes', 'libelle' => 'Enregistrer une vente'], 'vide_icone' => 'ventes']); ?>
    <?php partiel('_pagination', ['pg' => ['page' => 3, 'pages' => 7, 'total' => 164, 'par_page' => 25], 'lien_page' => fn(int $n) => url('guide', ['p' => $n]) . '#listes']); ?>
</section>

<?php // ------------------------------------------------------------------------------------------ Messages ?>
<section class="guide-section" id="messages">
    <h2>Flashs, notes et bandeau hors ligne</h2>
    <p class="discret">Les flashs du serveur s'affichent en haut de page (<code>flash('succes', '…')</code>). Côté script : <code>Dukani.flash(type, message)</code>.</p>
    <div class="boutons espace-bas">
        <button type="button" class="bouton bouton-petit bouton-contour" data-guide-flash="succes">Flash succès</button>
        <button type="button" class="bouton bouton-petit bouton-contour" data-guide-flash="erreur">Flash erreur</button>
        <button type="button" class="bouton bouton-petit bouton-contour" data-guide-flash="alerte">Flash alerte</button>
        <button type="button" class="bouton bouton-petit bouton-contour" data-guide-flash="info">Flash info</button>
    </div>
    <div class="pile pile-serree">
        <div class="note note-succes"><?= icone('succes') ?><div class="note-corps"><p>Note de succès : la caisse est clôturée, sans écart.</p></div></div>
        <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps"><p><strong>Reste à recevoir.</strong> 8 pièces de cet achat ne sont pas encore arrivées.</p></div></div>
        <div class="note note-danger"><?= icone('erreur') ?><div class="note-corps"><p>Note de danger : stock insuffisant pour 2 lignes.</p></div></div>
        <div class="note note-info"><?= icone('info') ?><div class="note-corps"><p>Note d'information : le taux du jour est de 2 800 FC pour 1 $.</p></div></div>
        <div class="guide-cadre">
            <div class="hors-ligne"><?= icone('hors-ligne') ?><span>Hors connexion : vous pouvez préparer un brouillon, la validation attendra le retour d'Internet.</span></div>
        </div>
    </div>
</section>

<?php // ------------------------------------------------------------------------------------------- Modales ?>
<section class="guide-section" id="modales">
    <h2>Fenêtre modale et confirmation</h2>
    <div class="carte">
        <div class="boutons">
            <button type="button" class="bouton bouton-contour" data-ouvrir="#guide-modale">Ouvrir une modale (data-ouvrir)</button>
            <form method="get" action="<?= e(base_url()) ?>" data-confirmer="Annuler la vente V-00128 ? Le stock réservé sera libéré." data-confirmer-libelle="Annuler la vente">
                <input type="hidden" name="page" value="guide">
                <button class="bouton bouton-danger bouton-contour">Action à confirmer (data-confirmer)</button>
            </form>
            <a href="<?= e(url('guide')) ?>#modales" class="bouton bouton-discret" data-confirmer="Quitter cette page ?">Lien à confirmer</a>
        </div>
    </div>
    <dialog class="modale" id="guide-modale" aria-labelledby="guide-modale-titre">
        <form method="post" action="<?= e(url('guide')) ?>#modales">
            <?= csrf_champ() ?>
            <div class="modale-tete">
                <h2 id="guide-modale-titre">Encaisser un paiement</h2>
                <button type="button" class="bouton bouton-icone bouton-discret" data-fermer aria-label="Fermer"><?= icone('fermer') ?></button>
            </div>
            <div class="modale-corps pile">
                <div class="champ">
                    <label for="gm-montant">Montant reçu</label>
                    <div class="champ-monnaie"><input type="text" id="gm-montant" name="gm_montant" inputmode="decimal" value="20"><span class="devise">USD</span></div>
                </div>
                <dl class="totaux">
                    <div><dt>Total de la vente</dt><dd><?= argent(86.5, 'USD') ?></dd></div>
                    <div><dt>Déjà payé</dt><dd><?= argent(40, 'USD') ?></dd></div>
                    <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent(46.5, 'USD') ?></dd></div>
                </dl>
            </div>
            <div class="modale-pied">
                <button type="button" class="bouton bouton-contour" data-fermer>Annuler</button>
                <button class="bouton" data-en-ligne>Encaisser</button>
            </div>
        </form>
    </dialog>
</section>

<?php // -------------------------------------------------------------------------------------------- Fiches ?>
<section class="guide-section" id="fiches">
    <h2>Fiche détail, chronologie, progression</h2>
    <div class="page-tete">
        <div class="page-tete-texte">
            <a href="#fiches" class="page-retour"><?= icone('fleche-gauche', 16) ?> Ventes</a>
            <p class="guide-titre-1">Vente V-00128 <?= etiquette('Confirmée', 'info') ?></p>
            <p class="page-sous-titre">Enregistrée le 13/11/2026 à 10 h 42 par Aline B.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="bouton bouton-contour" data-imprimer><?= icone('imprimer', 18) ?> Imprimer</button>
            <button type="button" class="bouton" data-ouvrir="#guide-modale"><?= icone('argent', 18) ?> Encaisser</button>
        </div>
    </div>
    <div class="colonnes">
        <div class="pile">
            <div class="carte">
                <div class="carte-tete"><h3>Client et remise</h3></div>
                <dl class="fiche">
                    <div><dt>Client</dt><dd>Aline Bahati</dd></div>
                    <div><dt>Téléphone</dt><dd>+243 97 12 34 567</dd></div>
                    <div><dt>Remise</dt><dd>Livraison · quartier Ndendere</dd></div>
                    <div><dt>Paiement</dt><dd><?= etiquette('Partiel', 'alerte') ?></dd></div>
                </dl>
            </div>
            <div class="carte">
                <div class="carte-tete"><h3>Fiche en colonnes (.fiche-colonnes)</h3></div>
                <dl class="fiche fiche-colonnes">
                    <div><dt>Référence</dt><dd>CH-BLA-M</dd></div>
                    <div><dt>Code-barres</dt><dd class="chiffre">6001234567890</dd></div>
                    <div><dt>Prix de vente</dt><dd><?= argent(18.5, 'USD') ?></dd></div>
                    <div><dt>Coût de revient</dt><dd><?= argent(11.2, 'USD') ?></dd></div>
                </dl>
            </div>
            <div class="carte pile">
                <div class="carte-tete"><h3>Progression</h3></div>
                <div class="progression">
                    <div class="progression-tete"><span>Reçu du fournisseur</span><span>32 / 40 pièces</span></div>
                    <progress value="32" max="40">80 %</progress>
                </div>
                <div class="progression">
                    <div class="progression-tete"><span>Payé par le client</span><span><?= argent(40, 'USD') ?> / <?= argent(86.5, 'USD') ?></span></div>
                    <progress class="alerte" value="40" max="86.5">46 %</progress>
                </div>
                <div class="progression">
                    <div class="progression-tete"><span>Livraisons réussies</span><span>100 %</span></div>
                    <progress class="succes" value="1" max="1">100 %</progress>
                </div>
                <div class="progression">
                    <div class="progression-tete"><span>Niveau de stock (meter : couleur selon le seuil)</span><span>3 / 20</span></div>
                    <meter min="0" max="20" low="5" high="10" optimum="20" value="3">3 sur 20</meter>
                </div>
                <div class="progression">
                    <div class="progression-tete"><span>Niveau de stock</span><span>14 / 20</span></div>
                    <meter min="0" max="20" low="5" high="10" optimum="20" value="14">14 sur 20</meter>
                </div>
            </div>
            <details class="depliant">
                <summary>Dépliant : frais d'approvisionnement</summary>
                <div class="depliant-corps">
                    <dl class="totaux">
                        <div><dt>Transport</dt><dd><?= argent(35, 'USD') ?></dd></div>
                        <div><dt>Douane</dt><dd><?= argent(60, 'USD') ?></dd></div>
                    </dl>
                </div>
            </details>
        </div>
        <div class="pile">
            <div class="carte">
                <div class="carte-tete"><h3>Suivi</h3></div>
                <ol class="chronologie">
                    <li class="fait"><span class="chronologie-titre">Commande enregistrée</span><time datetime="2026-11-13T10:42">13/11/2026 à 10 h 42</time><p>Par Aline B., au téléphone.</p></li>
                    <li class="fait"><span class="chronologie-titre">Acompte reçu</span><time datetime="2026-11-13T10:45">13/11/2026 à 10 h 45</time><p><?= argent(40, 'USD') ?> en mobile money.</p></li>
                    <li class="actuel"><span class="chronologie-titre">Livraison en cours</span><time datetime="2026-11-13T14:10">13/11/2026 à 14 h 10</time><p>Confiée à Patrick M.</p></li>
                    <li class="echec"><span class="chronologie-titre">Échec (variante .echec)</span><span class="chronologie-detail">Client absent</span></li>
                    <li class="a-venir"><span class="chronologie-titre">Livrée, solde encaissé</span><span class="chronologie-detail">À venir</span></li>
                </ol>
            </div>
            <div class="carte">
                <div class="carte-tete"><h3>Totaux</h3></div>
                <dl class="totaux">
                    <div><dt>Sous-total</dt><dd><?= argent(90, 'USD') ?></dd></div>
                    <div><dt>Remise</dt><dd>− <?= argent(5, 'USD') ?></dd></div>
                    <div><dt>Livraison</dt><dd><?= argent(1.5, 'USD') ?></dd></div>
                    <div class="totaux-total"><dt>Total</dt><dd><?= argent(86.5, 'USD') ?></dd></div>
                    <div class="totaux-secondaire"><dt>Soit, au taux de 2 800</dt><dd><?= argent(242200, 'CDF') ?></dd></div>
                    <div class="totaux-solde"><dt>Payé</dt><dd><?= argent(40, 'USD') ?></dd></div>
                    <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent(46.5, 'USD') ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</section>

<?php // -------------------------------------------------------------------------------------------- Saisie ?>
<section class="guide-section" id="saisie">
    <h2>Lignes de saisie, totaux, brouillon et barre d'actions</h2>
    <p class="discret">Formulaire de démonstration : la saisie est gardée en brouillon sur l'appareil (<code>data-brouillon</code>), la recherche d'articles interroge
        <code>?page=articles-recherche</code>, et la barre d'actions reste collée en bas de l'écran sur téléphone.</p>
    <form method="post" action="<?= e(url('guide')) ?>#saisie" data-brouillon="guide-vente">
        <?= csrf_champ() ?>
        <div class="champs espace-bas">
            <div class="champ">
                <label for="gv-client">Client</label>
                <input type="text" id="gv-client" name="gv_client" placeholder="Nom du client">
            </div>
            <div class="champ">
                <label for="gv-devise">Devise de la vente</label>
                <select id="gv-devise" name="gv_devise"><option value="USD">USD</option><option value="CDF">CDF</option></select>
            </div>
        </div>
        <div class="lignes-saisie" id="gv-lignes" data-lignes data-devise-champ="#gv-devise" data-prix="prix_vente" data-controle-stock>
            <div class="lignes-tete"><span>Article</span><span>Qté</span><span>Prix unitaire</span><span>Total</span><span></span></div>
            <div data-lignes-corps>
                <div class="ligne-saisie" data-ligne data-disponible="12" data-reference="CH-BLA-M">
                    <div class="ligne-article">
                        <span class="ligne-libelle">Article</span>
                        <div class="selecteur-article" data-article>
                            <input type="hidden" name="lignes[0][variante_id]" value="1" data-article-id data-brouillon-garde>
                            <input type="search" name="lignes[0][libelle]" value="Chemise blanche — M" placeholder="Nom, référence ou code-barres" autocomplete="off" aria-label="Article" data-article-saisie>
                        </div>
                        <span class="ligne-info" data-article-info>Réf. CH-BLA-M · 12 disponibles</span>
                    </div>
                    <div class="ligne-qte"><span class="ligne-libelle">Qté</span><input type="number" name="lignes[0][quantite]" value="2" min="1" step="1" inputmode="numeric" aria-label="Quantité" data-qte></div>
                    <div class="ligne-prix"><span class="ligne-libelle">Prix unitaire</span><input type="text" name="lignes[0][prix]" value="18,50" inputmode="decimal" aria-label="Prix unitaire" data-prix></div>
                    <div class="ligne-total"><span class="ligne-libelle">Total</span><output data-total-ligne></output></div>
                    <button type="button" class="bouton bouton-icone bouton-discret ligne-retirer" data-retirer-ligne aria-label="Retirer la ligne"><?= icone('supprimer') ?></button>
                </div>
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
                <span>Total des lignes : <strong class="chiffre" data-total></strong></span>
            </div>
        </div>
        <div class="barre-action">
            <div class="barre-action-resume"><span>Total à payer</span><strong data-total-de="#gv-lignes"></strong></div>
            <button class="bouton" data-en-ligne>Valider la vente</button>
        </div>
    </form>
</section>

<?php // ---------------------------------------------------------------------------------------- Impression ?>
<section class="guide-section" id="impression">
    <h2>Reçu et impression</h2>
    <p class="discret">À l'impression, la navigation, les boutons et les filtres disparaissent. <code>.non-imprime</code> masque un bloc, <code>.imprime-seul</code> ne l'affiche que sur papier.</p>
    <div class="boutons espace-bas non-imprime">
        <button type="button" class="bouton bouton-contour" data-imprimer><?= icone('imprimer', 18) ?> Imprimer cette page (data-imprimer)</button>
    </div>
    <div class="recu">
        <div class="recu-tete">
            <strong>Boutique Élégance</strong>
            <p>Avenue du Lac, Bukavu · +243 97 00 00 000</p>
        </div>
        <dl class="recu-meta">
            <div><dt>Reçu</dt><dd>R-00231</dd></div>
            <div><dt>Date</dt><dd>13/11/2026 à 10 h 45</dd></div>
            <div><dt>Client</dt><dd>Aline Bahati</dd></div>
            <div><dt>Vendeur</dt><dd>Aline B.</dd></div>
        </dl>
        <table class="recu-lignes">
            <thead><tr><th>Article</th><th class="num">Qté</th><th class="num">Prix</th><th class="num">Total</th></tr></thead>
            <tbody>
                <tr><td>Chemise blanche — M</td><td class="num">2</td><td class="num">18,50</td><td class="num">37,00</td></tr>
                <tr><td>Robe wax — L / Bleu</td><td class="num">1</td><td class="num">49,50</td><td class="num">49,50</td></tr>
            </tbody>
        </table>
        <dl class="totaux">
            <div class="totaux-total"><dt>Total</dt><dd><?= argent(86.5, 'USD') ?></dd></div>
            <div><dt>Payé ce jour (mobile money)</dt><dd><?= argent(40, 'USD') ?></dd></div>
            <div class="totaux-reste"><dt>Reste à payer</dt><dd><?= argent(46.5, 'USD') ?></dd></div>
        </dl>
        <div class="recu-pied"><p>Merci de votre confiance.</p></div>
    </div>
</section>

<?php // ----------------------------------------------------------------------------------------- Carrousel ?>
<section class="guide-section" id="carrousel">
    <h2>Carrousel</h2>
    <p class="discret">Partiel <code>_carrousel</code> : flèches, puces, bouton d'arrêt, touches ← →, glissement du doigt. Le défilement s'arrête au survol et au focus,
        et ne démarre pas si l'appareil demande moins d'animations. Sans script, la première diapositive reste affichée.</p>
    <?php partiel('_carrousel', [
        'carrousel_id' => 'guide-carrousel', 'carrousel_nom' => 'Exemple de carrousel', 'carrousel_niveau' => 3, 'carrousel_sizes' => '(max-width: 719px) 240px, (min-width: 1240px) 1176px, 100vw',
        'carrousel_diapos' => [
            ['photo' => 'vetements-portant', 'titre_fort' => 'Un titre en gras,', 'titre' => 'puis sa suite en maigre.', 'texte' => 'Une phrase, pas davantage : la diapositive suivante arrive dans six secondes.',
             'boutons' => [['url' => '#carrousel', 'libelle' => 'Action principale'], ['url' => '#carrousel', 'libelle' => 'Action secondaire', 'classe' => 'bouton-clair']]],
            ['photo' => 'vendeuse-marche', 'titre_fort' => 'Deuxième diapositive,', 'titre' => 'sans bouton.', 'texte' => 'Sa photo n\'est téléchargée qu\'à l\'approche de son tour.'],
            ['photo' => 'tissus-batik', 'titre_fort' => 'Troisième diapositive'],
        ],
    ]); ?>
</section>

<?php // -------------------------------------------------------------------------------------------- Icônes ?>
<section class="guide-section" id="icones">
    <h2>Icônes</h2>
    <p class="discret"><code>&lt;?= icone('nom', 20) ?&gt;</code> : trait de la couleur du texte. Jeu défini dans <code>views/partiels/icones.php</code>.</p>
    <ul class="guide-icones">
        <?php foreach ($guide_icones as $guide_nom): ?>
        <li><?= icone($guide_nom, 24) ?><code><?= e($guide_nom) ?></code></li>
        <?php endforeach; ?>
    </ul>
</section>

<?php
/**
 * Paramètres de la boutique, par onglets (?onglet=).
 * Variables : $section et $onglet (boutique | devises | regles | caisses), $boutique (ligne de la boutique),
 *             $saisie (saisie revenue en erreur, avec sa clé « action », ou []),
 *             onglet caisses : $comptes (Compte::tous()), $compte (compte choisi par ?compte=ID, avec « a_servi », ou null).
 * Envoi : POST url('parametres') — champ « action » : boutique | devises | regles | caisse-ajouter | caisse-modifier |
 *         caisse-solde | caisse-desactiver | caisse-reactiver.
 */
$valeur = fn(string $action, string $champ, $defaut = '') => e(($saisie['action'] ?? '') === $action && isset($saisie[$champ]) && !is_array($saisie[$champ])
    ? $saisie[$champ] : $defaut);
$nombre_saisie = fn($n) => str_replace('.', ',', (string) (float) $n);
$devise = (string) $boutique['devise_principale'];
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Paramètres</h1>
        <p class="page-sous-titre"><?= e($boutique['nom']) ?> · devise principale <?= e($devise) ?></p>
    </div>
</div>

<?php require __DIR__ . '/_navigation.php'; ?>

<?php if ($onglet === 'boutique'): ?>
<form method="post" action="<?= e(url('parametres')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <input type="hidden" name="action" value="boutique">
    <div class="carte-tete"><h2>La boutique</h2></div>
    <p class="discret">Ces coordonnées figurent sur les reçus remis aux clients.</p>
    <div class="champs">
        <div class="champ champ-large">
            <label for="nom">Nom de la boutique <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="nom" name="nom" value="<?= $valeur('boutique', 'nom', $boutique['nom']) ?>" maxlength="120" required>
        </div>
        <div class="champ">
            <label for="telephone">Téléphone <span class="facultatif">(facultatif)</span></label>
            <input type="tel" id="telephone" name="telephone" value="<?= $valeur('boutique', 'telephone', telephone_affiche($boutique['telephone'])) ?>" inputmode="tel" maxlength="20" autocomplete="off">
        </div>
        <div class="champ">
            <label for="email">E-mail <span class="facultatif">(facultatif)</span></label>
            <input type="email" id="email" name="email" value="<?= $valeur('boutique', 'email', $boutique['email']) ?>" maxlength="150" autocomplete="off">
        </div>
        <div class="champ champ-large">
            <label for="adresse">Adresse <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="adresse" name="adresse" value="<?= $valeur('boutique', 'adresse', $boutique['adresse']) ?>" maxlength="255">
        </div>
        <div class="champ">
            <label for="ville">Ville <span class="facultatif">(facultatif)</span></label>
            <input type="text" id="ville" name="ville" value="<?= $valeur('boutique', 'ville', $boutique['ville']) ?>" maxlength="80">
        </div>
        <div class="champ champ-large">
            <label for="mentions_recu">Mentions du reçu <span class="facultatif">(facultatif)</span></label>
            <textarea id="mentions_recu" name="mentions_recu" maxlength="255" rows="2" aria-describedby="mentions-aide"><?= $valeur('boutique', 'mentions_recu', $boutique['mentions_recu']) ?></textarea>
            <p class="aide" id="mentions-aide">Imprimées en bas de chaque reçu : RCCM, Id. nat., numéro d'impôt, conditions d'échange, mot de remerciement.</p>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne>Enregistrer</button>
    </div>
</form>

<?php elseif ($onglet === 'devises'): ?>
<div class="pile moyen">
    <div class="carte">
        <div class="carte-tete"><h2>Devise principale</h2></div>
        <dl class="fiche">
            <div><dt>Devise principale</dt><dd><?= e($devise) ?> (<?= e(DEVISES[$devise] ?? $devise) ?>)</dd></div>
            <div><dt>Autre devise acceptée</dt><dd><?= $devise === 'USD' ? 'CDF (FC)' : 'USD ($)' ?></dd></div>
        </dl>
        <div class="note note-info espace-haut"><?= icone('info') ?><div class="note-corps">
            <p>La devise principale a été choisie à la création de la boutique et <strong>ne se modifie plus</strong> : tous les prix du catalogue,
               les coûts de revient et les rapports y sont exprimés. Les ventes, achats et paiements peuvent toujours se faire dans l'autre devise.</p>
        </div></div>
    </div>

    <form method="post" action="<?= e(url('parametres')) ?>" class="carte">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="devises">
        <div class="carte-tete"><h2>Taux du jour</h2></div>
        <div class="champ">
            <label for="taux_usd_cdf">1 dollar (USD) vaut</label>
            <div class="champ-monnaie champ-moyen">
                <input type="text" id="taux_usd_cdf" name="taux_usd_cdf" inputmode="decimal" required aria-describedby="taux-aide"
                       value="<?= $valeur('devises', 'taux_usd_cdf', $nombre_saisie($boutique['taux_usd_cdf'])) ?>">
                <span class="devise">FC</span>
            </div>
            <p class="aide" id="taux-aide">Ce taux est proposé à la saisie de chaque vente, achat, paiement ou dépense, où il peut encore être ajusté.</p>
        </div>
        <div class="note note-info"><?= icone('info') ?><div class="note-corps">
            <p><strong>Chaque opération garde son propre taux.</strong> Changer le taux du jour ne modifie ni les opérations déjà enregistrées
               ni les rapports passés : ils sont convertis au taux saisi le jour de chaque opération.</p>
        </div></div>
        <div class="form-actions">
            <button class="bouton" data-en-ligne>Enregistrer le taux</button>
        </div>
    </form>
</div>

<?php elseif ($onglet === 'regles'): ?>
<form method="post" action="<?= e(url('parametres')) ?>" class="carte moyen">
    <?= csrf_champ() ?>
    <input type="hidden" name="action" value="regles">
    <div class="carte-tete"><h2>Règles de gestion</h2></div>
    <div class="pile">
        <div class="champ">
            <label for="remise_max_vendeur">Remise maximale accordée par un vendeur</label>
            <div class="champ-monnaie champ-moyen">
                <input type="text" id="remise_max_vendeur" name="remise_max_vendeur" inputmode="decimal" required aria-describedby="remise-aide"
                       value="<?= $valeur('regles', 'remise_max_vendeur', $nombre_saisie($boutique['remise_max_vendeur'])) ?>">
                <span class="devise">%</span>
            </div>
            <p class="aide" id="remise-aide">En pourcentage du total de la vente. Au-delà, il faut un gérant ou le propriétaire. 0 : les vendeurs n'accordent aucune remise.</p>
        </div>

        <fieldset class="champ">
            <legend class="libelle">Répartition des frais d'approvisionnement (méthode par défaut)</legend>
            <?php $repartition = $valeur('regles', 'repartition_frais', $boutique['repartition_frais']); ?>
            <div class="segments">
                <?php foreach (ParametreControleur::REPARTITIONS as $cle => $libelle): ?>
                <label><input type="radio" name="repartition_frais" value="<?= e($cle) ?>"<?= $repartition === $cle ? ' checked' : '' ?>><span><?= e($libelle) ?></span></label>
                <?php endforeach; ?>
            </div>
            <p class="aide">Transport, manutention et douane d'un achat sont ajoutés au coût de revient des articles reçus.
               <strong>À la valeur</strong> : un article cher porte plus de frais. <strong>À la quantité</strong> : chaque pièce porte la même part.
               La méthode peut être changée sur chaque approvisionnement, où elle reste visible.</p>
        </fieldset>

        <dl class="fiche">
            <div><dt>Méthode de coût du stock</dt><dd>Coût moyen pondéré</dd></div>
        </dl>
        <p class="aide sans-marge">À chaque réception, le coût de revient d'un article devient la moyenne, pondérée par les quantités, de l'ancien
           stock et de ce qui vient d'entrer (frais compris). C'est ce coût qui sert au calcul de la marge. Cette méthode est la seule proposée.</p>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne>Enregistrer</button>
    </div>
</form>

<?php else: /* caisses */ ?>
<?php if ($compte): ?>
<div class="carte carte-accent espace-bas" id="compte">
    <div class="carte-tete">
        <h2><?= e($compte['nom']) ?> <?= $compte['actif'] ? '' : etiquette('Désactivé', 'neutre') ?></h2>
        <a href="<?= e(url('parametres', ['onglet' => 'caisses'])) ?>" class="bouton bouton-petit bouton-contour">Fermer</a>
    </div>
    <form method="post" action="<?= e(url('parametres')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="caisse-modifier">
        <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
        <div class="champs champs-3">
            <div class="champ">
                <label for="compte-nom">Nom</label>
                <input type="text" id="compte-nom" name="nom" value="<?= $valeur('caisse-modifier', 'nom', $compte['nom']) ?>" maxlength="80" required>
            </div>
            <?php if ($compte['a_servi']): ?>
            <div class="champ">
                <span class="libelle">Type</span>
                <p class="sans-marge"><?= e(Tresorerie::TYPES[$compte['type']] ?? $compte['type']) ?></p>
            </div>
            <div class="champ">
                <span class="libelle">Devise</span>
                <p class="sans-marge"><?= e($compte['devise']) ?></p>
            </div>
            <?php else: ?>
            <div class="champ">
                <label for="compte-type">Type</label>
                <select id="compte-type" name="type">
                    <?php foreach (Tresorerie::TYPES as $cle => $libelle): ?>
                    <option value="<?= e($cle) ?>"<?= $compte['type'] === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="compte-devise">Devise</label>
                <select id="compte-devise" name="devise">
                    <?php foreach (DEVISES as $cle => $symbole): ?>
                    <option value="<?= e($cle) ?>"<?= $compte['devise'] === $cle ? ' selected' : '' ?>><?= e($cle) ?> (<?= e($symbole) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($compte['a_servi']): ?>
        <p class="aide">Ce compte a déjà des mouvements : son type et sa devise ne changent plus. Seul son nom peut être corrigé.</p>
        <?php endif; ?>
        <div class="form-actions">
            <button class="bouton" data-en-ligne>Enregistrer</button>
        </div>
    </form>

    <?php if ((int) $compte['mouvements'] === 0 && $compte['actif']): ?>
    <hr>
    <form method="post" action="<?= e(url('parametres')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="caisse-solde">
        <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
        <div class="champ">
            <label for="compte-solde">Solde de départ</label>
            <div class="champ-monnaie champ-moyen">
                <input type="text" id="compte-solde" name="solde_initial" inputmode="decimal" required aria-describedby="compte-solde-aide"
                       value="<?= $valeur('caisse-solde', 'solde_initial') ?>">
                <span class="devise"><?= e($compte['devise']) ?></span>
            </div>
            <p class="aide" id="compte-solde-aide">Ce que ce compte contient aujourd'hui, avant toute opération dans Dukani. Il ne se saisit qu'une fois.</p>
        </div>
        <div class="form-actions">
            <button class="bouton bouton-secondaire" data-en-ligne data-confirmer="Enregistrer ce solde de départ ? Il ne pourra plus être modifié." data-confirmer-libelle="Enregistrer le solde">Enregistrer le solde de départ</button>
        </div>
    </form>
    <?php endif; ?>

    <hr>
    <?php if ($compte['actif']): ?>
    <form method="post" action="<?= e(url('parametres')) ?>" data-confirmer="Désactiver « <?= e($compte['nom']) ?> » ? Il ne sera plus proposé à la saisie ; son historique est conservé." data-confirmer-libelle="Désactiver">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="caisse-desactiver">
        <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
        <div class="rangee rangee-entre">
            <p class="discret sans-marge">Solde actuel : <strong><?= argent($compte['solde'], $compte['devise']) ?></strong>. Un compte se désactive quand son solde est nul.</p>
            <button class="bouton bouton-danger bouton-contour bouton-petit" data-en-ligne>Désactiver ce compte</button>
        </div>
    </form>
    <?php else: ?>
    <form method="post" action="<?= e(url('parametres')) ?>">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="caisse-reactiver">
        <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
        <div class="rangee rangee-entre">
            <p class="discret sans-marge">Ce compte est désactivé : il n'est plus proposé à la saisie.</p>
            <button class="bouton bouton-secondaire bouton-petit" data-en-ligne>Réactiver ce compte</button>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="section-titre"><h2>Caisses et comptes</h2></div>
<p class="discret">Là où se trouve l'argent de la boutique : caisses en espèces, comptes mobile money, comptes bancaires. Chaque compte est dans une seule devise.</p>
<div class="tableau-cadre">
    <table class="tableau">
        <thead>
            <tr><th>Compte</th><th>Type</th><th>Devise</th><th class="num">Solde</th><th>État</th><th><span class="masque-visuel">Actions</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($comptes as $c): ?>
            <tr<?= $c['actif'] ? '' : ' class="ligne-inactive"' ?>>
                <td class="principal"><?= e($c['nom']) ?></td>
                <td data-libelle="Type"><?= e(Tresorerie::TYPES[$c['type']] ?? $c['type']) ?></td>
                <td data-libelle="Devise"><?= e($c['devise']) ?></td>
                <td data-libelle="Solde" class="num gras"><?= argent($c['solde'], $c['devise']) ?></td>
                <td data-libelle="État"><?= $c['actif'] ? etiquette('Actif', 'succes') : etiquette('Désactivé', 'neutre') ?></td>
                <td class="actions"><a href="<?= e(url('parametres', ['onglet' => 'caisses', 'compte' => $c['id']])) ?>#compte" class="bouton bouton-petit bouton-contour">Modifier</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<form method="post" action="<?= e(url('parametres')) ?>" class="carte espace-haut-grand">
    <?= csrf_champ() ?><?= jeton_champ() ?>
    <input type="hidden" name="action" value="caisse-ajouter">
    <div class="carte-tete"><h2>Ajouter une caisse ou un compte</h2></div>
    <div class="champs">
        <div class="champ">
            <label for="ajout-nom">Nom <span class="requis" aria-hidden="true">*</span></label>
            <input type="text" id="ajout-nom" name="nom" value="<?= $valeur('caisse-ajouter', 'nom') ?>" maxlength="80" required placeholder="Exemple : Compte Equity USD">
        </div>
        <div class="champ">
            <label for="ajout-type">Type</label>
            <?php $type_saisi = $valeur('caisse-ajouter', 'type', 'caisse'); ?>
            <select id="ajout-type" name="type">
                <?php foreach (Tresorerie::TYPES as $cle => $libelle): ?>
                <option value="<?= e($cle) ?>"<?= $type_saisi === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="champ">
            <label for="ajout-solde">Solde initial <span class="facultatif">(facultatif)</span></label>
            <?php $devise_saisie = $valeur('caisse-ajouter', 'devise', $devise); ?>
            <div class="champ-monnaie">
                <input type="text" id="ajout-solde" name="solde_initial" inputmode="decimal" value="<?= $valeur('caisse-ajouter', 'solde_initial') ?>" aria-describedby="ajout-solde-aide">
                <select class="devise" name="devise" aria-label="Devise du compte">
                    <?php foreach (DEVISES as $cle => $symbole): ?>
                    <option value="<?= e($cle) ?>"<?= $devise_saisie === $cle ? ' selected' : '' ?>><?= e($cle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p class="aide" id="ajout-solde-aide">Ce que le compte contient déjà aujourd'hui. La devise choisie est celle du compte.</p>
        </div>
    </div>
    <div class="form-actions">
        <button class="bouton" data-en-ligne><?= icone('plus', 18) ?> Ajouter le compte</button>
    </div>
</form>
<?php endif; ?>

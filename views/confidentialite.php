<?php
/**
 * Confidentialité (page publique, gabarit « public »). Aucune variable attendue.
 * Règle de rédaction : dire exactement ce que fait le logiciel, rien de plus. Ce texte décrit Dukani tel qu'il est
 * livré ; la personne qui héberge une instance doit le compléter (qui elle est, où est son serveur, comment la
 * joindre, combien de temps elle garde les sauvegardes) : passages marqués « À PRÉCISER PAR L'HÉBERGEUR ».
 */
$conf_nom = (string) config('app_nom');
$conf_email = (string) config('contact_email');
?>
<div class="conteneur moyen espace-haut-grand espace-bas-grand">
    <h1>Confidentialité</h1>
    <p class="discret">Ce que <?= e($conf_nom) ?> enregistre, où, et qui peut le consulter. <?= e($conf_nom) ?> est un logiciel libre : chacun peut vérifier
       dans son code source ce qui est écrit ici.</p>

    <div class="note note-info"><?= icone('info') ?><div class="note-corps">
        <p><strong>En bref.</strong> Vos données servent à tenir votre boutique, et à rien d'autre : pas de publicité, pas de traceur, pas de revente,
           aucune ressource chargée depuis un autre site.</p>
    </div></div>

    <h2 class="espace-haut-grand">Les données enregistrées</h2>
    <dl class="fiche">
        <div><dt>Votre compte</dt><dd>Nom, numéro de téléphone, adresse e-mail (facultative), rôles, date de la dernière connexion. Le mot de passe n'est jamais conservé en clair : seule une empreinte irréversible l'est.</dd></div>
        <div><dt>Votre boutique</dt><dd>Nom, coordonnées, réglages, articles, stock, achats, ventes, paiements, livraisons, caisse, dépenses, agents et leurs rémunérations.</dd></div>
        <div><dt>Les clients de la boutique</dt><dd>Ce que la boutique saisit pour servir un client : nom, téléphone, e-mail, adresse, commune, quartier, repère, notes et, pour une livraison, point GPS facultatif et preuve de remise.</dd></div>
        <div><dt>Les fournisseurs</dt><dd>Nom, téléphone, e-mail, adresse et notes saisis par la boutique.</dd></div>
        <div><dt>Les fichiers déposés</dt><dd>Photos d'articles, factures, reçus et preuves de remise. Ils sont rangés hors de portée du web et ne s'ouvrent qu'aux personnes autorisées de la boutique.</dd></div>
        <div><dt>Le journal</dt><dd>Les actions sensibles (connexions, prix, annulations, remboursements, ajustements de stock, clôtures, comptes, réglages) avec leur auteur, leur date et l'adresse IP d'où elles ont été faites.</dd></div>
        <div><dt>Les essais de connexion</dt><dd>Pour bloquer les tentatives répétées, une empreinte du numéro essayé et de l'adresse IP est gardée un jour au plus, sans le numéro ni l'adresse eux-mêmes.</dd></div>
        <div><dt>La fréquentation</dt><dd>Pour suivre l'usage de la plateforme, chaque page affichée est comptée : le nom de la page (jamais son adresse complète ni une recherche), le jour, le type d'appareil (téléphone, tablette, ordinateur), le nom du site d'où vient le visiteur et, pour un compte connecté, sa boutique.
            Un visiteur est reconnu pour la journée seulement, par une empreinte de son compte ou, hors connexion, de son adresse IP et de son navigateur, calculée avec une clé tirée au hasard chaque jour et détruite le lendemain : ni l'adresse IP ni le navigateur ne sont enregistrés, et personne ne peut ensuite relier ces chiffres à une personne ni suivre un visiteur d'un jour à l'autre.
            Ces chiffres anonymes sont gardés <?= (int) round((int) (config('visites_conservation_jours') ?? 730) / 30.4) ?> mois au plus.</dd></div>
    </dl>

    <h2 class="espace-haut-grand">Sur votre appareil</h2>
    <ul>
        <li><strong>Un seul cookie</strong>, nommé « dukani » : il garde votre session ouverte. Il n'est lu par aucun autre site et disparaît à la déconnexion ou après huit heures sans activité.</li>
        <li><strong>Les brouillons</strong> : une saisie en cours (vente, achat…) est gardée dans le navigateur de l'appareil pour ne pas être perdue lors d'une coupure. Elle ne quitte l'appareil qu'au moment où vous validez, et s'efface après l'enregistrement.</li>
        <li><strong>L'habillage de l'application</strong> (feuilles de style, scripts, icônes) est gardé en cache pour que les pages s'ouvrent vite. Aucune page contenant des données d'une boutique n'est gardée en cache.</li>
        <li><strong>Appareil photo et position</strong> ne sont demandés que lorsque vous prenez une photo ou relevez le point GPS d'une livraison ; vous pouvez refuser.</li>
    </ul>

    <h2 class="espace-haut-grand">Où sont les données</h2>
    <p>Sur le serveur de la personne ou de l'organisation qui héberge cette installation de <?= e($conf_nom) ?>, dans une base de données et un dossier de fichiers.
       Des sauvegardes complètes en sont faites pour pouvoir les restaurer après une panne.</p>
    <p class="carte carte-plate"><strong>À PRÉCISER PAR L'HÉBERGEUR :</strong> nom et adresse de l'hébergeur de cette installation, pays du serveur, lieu et durée de conservation des sauvegardes.</p>

    <h2 class="espace-haut-grand">Qui y a accès</h2>
    <ul>
        <li><strong>Les personnes de la boutique</strong>, chacune selon son rôle : un vendeur ne voit ni les coûts ni les rapports, un livreur ne voit que ses livraisons. Les rôles sont attribués par le propriétaire de la boutique.</li>
        <li><strong>Aucune autre boutique</strong> : sur une installation qui en accueille plusieurs, chaque boutique est isolée des autres.</li>
        <li><strong>L'administrateur de la plateforme</strong> voit, dans l'application, la liste des boutiques (nom, contact, nombre de comptes et de ventes, date de dernière activité) et peut suspendre l'accès d'une boutique. Il voit aussi les chiffres de fréquentation décrits plus haut (nombre de visiteurs et de pages vues, boutiques les plus actives). Il n'a pas d'écran pour consulter leurs données de gestion.</li>
        <li><strong>L'hébergeur</strong>, parce qu'il administre le serveur, a techniquement accès à la base de données et aux sauvegardes : c'est à lui que la boutique confie ses données.</li>
    </ul>
    <p>Les données ne sont ni vendues, ni louées, ni transmises à des tiers par le logiciel. <?= e($conf_nom) ?> n'envoie rien à ses auteurs, n'affiche pas de publicité
       et n'utilise aucun outil de mesure d'audience extérieur : la fréquentation est comptée par le logiciel lui-même, sur ce serveur, sans cookie.</p>

    <h2 class="espace-haut-grand">Vos données restent les vôtres</h2>
    <ul>
        <li><strong>Les emporter</strong> : le propriétaire d'une boutique peut télécharger à tout moment toutes les données de sa boutique (Paramètres › Sauvegarde).</li>
        <li><strong>Les corriger</strong> : chacun modifie son nom, son numéro, son e-mail et son mot de passe dans « Mon compte » ; la boutique corrige les fiches de ses clients.</li>
        <li><strong>Les faire supprimer</strong> : un client s'adresse à la boutique qui a saisi ses coordonnées ; une boutique qui veut fermer son espace s'adresse à l'hébergeur. Les écritures comptables déjà enregistrées (ventes, paiements) sont conservées par la boutique pour sa gestion.</li>
    </ul>

    <h2 class="espace-haut-grand">Nous joindre</h2>
    <?php if ($conf_email !== ''): ?>
    <p>Pour toute question sur vos données : <a href="mailto:<?= e($conf_email) ?>"><?= e($conf_email) ?></a>.</p>
    <?php else: ?>
    <p class="carte carte-plate"><strong>À PRÉCISER PAR L'HÉBERGEUR :</strong> adresse à laquelle écrire pour toute question sur les données (réglage <code>contact_email</code>).</p>
    <?php endif; ?>
    <p class="discret petit">Texte fourni avec <?= e($conf_nom) ?>, à adapter par l'hébergeur de chaque installation, qui en est responsable.</p>
</div>

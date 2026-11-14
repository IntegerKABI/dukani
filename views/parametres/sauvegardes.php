<?php
/**
 * Paramètres › Sauvegarde : ce qui protège les données, et téléchargement des données de SA boutique (portabilité).
 * Variables : $section ('sauvegardes'), $derniere (dernière sauvegarde complète du serveur visible d'ici :
 *             ['date' => 'AAAA-MM-JJ HH:MM:SS', 'taille' => octets, 'fichiers' => chemin|null…] ou null),
 *             $exports (5 derniers téléchargements : cree_le, auteur), $a_garder (nombre de sauvegardes conservées).
 * Envoi : POST url('sauvegardes') → fichier JSON (Content-Disposition: attachment).
 */
$age_jours = $derniere && $derniere['date'] ? (int) floor((time() - strtotime($derniere['date'])) / 86400) : null;
?>
<div class="page-tete">
    <div class="page-tete-texte">
        <h1>Sauvegarde</h1>
        <p class="page-sous-titre">Protéger les données de la boutique, et en garder une copie à vous</p>
    </div>
</div>

<?php require __DIR__ . '/_navigation.php'; ?>

<div class="grille grille-2">
    <div class="carte">
        <div class="carte-tete"><h2>Télécharger les données de ma boutique</h2></div>
        <p>Un fichier contenant <strong>tout ce que votre boutique a enregistré</strong> : articles, stock et mouvements, achats, ventes, paiements,
           clients, fournisseurs, livraisons, caisses, dépenses, agents, comptes des utilisateurs et journal.</p>
        <ul class="parametres-conseils">
            <li>Uniquement votre boutique : jamais les données d'une autre.</li>
            <li>Les mots de passe ne sont jamais exportés.</li>
            <li>Les photos et justificatifs n'y sont pas : le fichier en donne seulement la liste.</li>
            <li>Format JSON, lisible par un informaticien ou un autre logiciel : vos données restent les vôtres.</li>
        </ul>
        <form method="post" action="<?= e(url('sauvegardes')) ?>" data-telechargement class="espace-haut">
            <?= csrf_champ() ?>
            <button class="bouton" data-en-ligne><?= icone('telecharger', 18) ?> Télécharger mes données</button>
        </form>
        <p class="aide">Ce fichier contient les coordonnées de vos clients : rangez-le en lieu sûr (clé USB, disque chiffré) et ne le partagez pas. Chaque téléchargement est inscrit au journal.</p>
        <?php if ($exports): ?>
        <div class="carte-pied">
            <span class="libelle">Derniers téléchargements</span>
            <ul class="parametres-liste-simple">
                <?php foreach ($exports as $x): ?>
                <li><?= e(date_heure($x['cree_le'])) ?> <span class="discret">· <?= e($x['auteur'] ?? 'compte supprimé') ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <div class="carte">
        <div class="carte-tete"><h2>La sauvegarde complète du serveur</h2></div>
        <div class="note note-alerte"><?= icone('alerte') ?><div class="note-corps">
            <p><strong>Le fichier ci-contre n'est pas la sauvegarde complète.</strong> Il sert à emporter vos données ; il ne permet pas, à lui seul,
               de remettre l'application en marche après une panne.</p>
        </div></div>
        <dl class="fiche espace-haut">
            <div><dt>Qui</dt><dd>La personne qui héberge cette installation de Dukani</dd></div>
            <div><dt>Quoi</dt><dd>Toute la base de données, plus les photos et justificatifs</dd></div>
            <div><dt>Quand</dt><dd>Chaque nuit, par une tâche planifiée du serveur</dd></div>
            <div><dt>Combien</dt><dd>Les <?= (int) $a_garder ?> dernières sont conservées</dd></div>
            <div><dt>Où</dt><dd>Sur le serveur, puis copiées ailleurs par l'hébergeur</dd></div>
            <div><dt>Dernière sauvegarde</dt><dd>
                <?php if ($derniere && $derniere['date']): ?>
                    <?= e(date_heure($derniere['date'])) ?>
                    <?= etiquette($age_jours <= 1 ? 'À jour' : 'Il y a ' . $age_jours . ' jours', $age_jours <= 1 ? 'succes' : ($age_jours <= 3 ? 'alerte' : 'danger')) ?>
                    <small class="discret"><?= e(taille_fichier((int) $derniere['taille'])) ?><?= $derniere['fichiers'] ? ', fichiers compris' : ', base seule' ?></small>
                <?php else: ?>
                    <?= etiquette('Aucune trouvée', 'danger') ?>
                <?php endif; ?>
            </dd></div>
        </dl>
        <?php if (!$derniere): ?>
        <p class="aide">Aucune sauvegarde complète n'est visible depuis l'application. Si vous hébergez vous-même Dukani, mettez en place la tâche
           planifiée décrite dans <code>docs/SAUVEGARDE.md</code> ; sinon, demandez à votre hébergeur où et quand il sauvegarde.</p>
        <?php elseif ($age_jours > 1): ?>
        <p class="aide">La dernière sauvegarde a plus d'un jour : prévenez la personne qui héberge l'application.</p>
        <?php endif; ?>
        <p class="aide">Mise en place, copie hors du serveur, restauration et vérification : guide <code>docs/SAUVEGARDE.md</code> fourni avec le code source
           (scripts <code>sauvegarder.php</code> et <code>restaurer.php</code>). Une sauvegarde n'a de valeur que si sa restauration a été essayée.</p>
    </div>
</div>

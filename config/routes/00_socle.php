<?php
// Routes du socle : pages publiques, comptes et services communs.
// Chaque module ajoute son propre fichier dans ce dossier (ex. ventes.php) qui renvoie ['page' => ['Controleur', 'action'], …].
return [
    'accueil'            => ['CompteControleur', 'accueil'],
    'inscription'        => ['CompteControleur', 'inscription'],
    'connexion'          => ['CompteControleur', 'connexion'],
    'deconnexion'        => ['CompteControleur', 'deconnexion'],
    'profil'             => ['CompteControleur', 'profil'],
    'hors-ligne'         => ['CompteControleur', 'horsLigne'],
    'fichier'            => ['SocleControleur', 'fichier'],
    'articles-recherche' => ['SocleControleur', 'rechercheArticles'],
    'guide'              => ['SocleControleur', 'guide'],
    'plateforme'         => ['SocleControleur', 'plateforme'],
    'plateforme-visites' => ['SocleControleur', 'visites'],
];

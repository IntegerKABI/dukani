<?php
// Routes du module Paramètres : réglages de la boutique, comptes et rôles, journal, export des données, confidentialité.
// (« profil » et « plateforme » sont des routes du socle ; ce module n'en fournit que les vues.)
return [
    'parametres'      => ['ParametreControleur', 'parametres'],       // ?onglet=boutique|devises|regles|caisses (&compte=ID)
    'utilisateurs'    => ['ParametreControleur', 'utilisateurs'],
    'utilisateur'     => ['ParametreControleur', 'utilisateur'],      // ?id=… ; sans id : nouveau compte
    'journal'         => ['ParametreControleur', 'journal'],          // ?personne=&type=&periode=|du=&au= ; &export=csv
    'sauvegarde'      => ['ParametreControleur', 'sauvegardes'],   // pas « sauvegardes » : nom du dossier protégé
    'confidentialite' => ['ParametreControleur', 'confidentialite'],  // page publique
];

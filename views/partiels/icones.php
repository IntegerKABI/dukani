<?php
/**
 * Jeu d'icônes de Dukani, utilisé par icone('nom', taille) (core).
 * Chaque entrée est le contenu interne d'un <svg viewBox="0 0 24 24"> dessiné au trait : sans remplissage, trait
 * currentColor d'épaisseur 1.8, extrémités et angles arrondis (attributs posés par icone() sur la balise <svg>).
 * Les rares points pleins portent fill="currentColor" stroke="none".
 * Pour ajouter une icône : rester sur la grille de 24, marges de 3 à 4 unités, formes simples lisibles à 18 px.
 */
return [
    // ---------------------------------------------------------------- Menu de l'application
    'tableau' => '<rect x="3.5" y="3.5" width="7" height="9" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.5"/><rect x="13.5" y="11.5" width="7" height="9" rx="1.5"/><rect x="3.5" y="15.5" width="7" height="5" rx="1.5"/>',
    'articles' => '<path d="M8.5 3.5 4 6l-1.5 4 3 1.2V20a.5.5 0 0 0 .5.5h12a.5.5 0 0 0 .5-.5v-8.8l3-1.2L20 6l-4.5-2.5a3.5 3.5 0 0 1-7 0Z"/>',
    'appros' => '<path d="M12 3v9m0 0L8.5 8.5M12 12l3.5-3.5"/><path d="M4 13.5V19A1.5 1.5 0 0 0 5.5 20.5h13A1.5 1.5 0 0 0 20 19v-5.5"/><path d="M4 13.5h4.5l1 2.5h5l1-2.5H20"/>',
    'stock' => '<path d="M3.5 8.5 12 4l8.5 4.5v7L12 20l-8.5-4.5v-7Z"/><path d="M3.5 8.5 12 13l8.5-4.5M12 13v7"/>',
    'ventes' => '<path d="M5 8h14l-1 11.6a1 1 0 0 1-1 .9H7a1 1 0 0 1-1-.9L5 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
    'clients' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 19.5c.4-3.3 2.9-5.5 6-5.5s5.6 2.2 6 5.5"/><path d="M15.5 5.2a3.2 3.2 0 0 1 0 5.9M17.5 14.5c1.9.7 3.2 2.5 3.5 5"/>',
    'livraisons' => '<circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M8.5 18H15a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h6.5"/>',
    'caisse' => '<rect x="3.5" y="12" width="17" height="8.5" rx="1.5"/><path d="M6.5 12V5.5a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1V12"/><path d="M9 7.5h3M10 16.2h4"/>',
    'depenses' => '<path d="M6 3.5h12v17l-2-1.3-2 1.3-2-1.3-2 1.3-2-1.3-2 1.3v-17Z"/><path d="M9 8.5h6M9 12h6"/>',
    'agents' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.6 3.3-6 7-6s6.5 2.4 7 6"/><path d="m12 14 1.2 2.2-1.2 2.3-1.2-2.3L12 14Z"/>',
    'fournisseurs' => '<path d="M3.5 20.5V9l5 3V9l5 3V4.5h6v16h-16Z"/><path d="M8 16.5h2M13 16.5h2"/>',
    'rapports' => '<path d="M4 20.5h16"/><path d="M7 17v-5M12 17V6M17 17V9"/>',
    'parametres' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',

    // ---------------------------------------------------------------- Actions
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'moins' => '<path d="M5 12h14"/>',
    'coche' => '<path d="m5 12.5 4.5 4.5L19 7"/>',
    'recherche' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
    'modifier' => '<path d="m4 20 .8-4L16 4.8a1.8 1.8 0 0 1 2.6 0l.6.6a1.8 1.8 0 0 1 0 2.6L8 19.2 4 20Z"/><path d="m14.5 6.5 3 3"/>',
    'supprimer' => '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l.8 12a1.5 1.5 0 0 0 1.5 1.5h6.4a1.5 1.5 0 0 0 1.5-1.5l.8-12"/><path d="M10 11v5.5M14 11v5.5"/>',
    'archiver' => '<rect x="3.5" y="4.5" width="17" height="4.5" rx="1"/><path d="M5 9v9.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V9M10 13h4"/>',
    'telecharger' => '<path d="M12 4v11m0 0-4-4m4 4 4-4M4.5 19.5h15"/>',
    'export' => '<path d="M12 15V4m0 0L8 8m4-4 4 4"/><path d="M5 13v5.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V13"/>',
    'imprimer' => '<path d="M7 8.5V4h10v4.5"/><rect x="3.5" y="8.5" width="17" height="8" rx="1.5"/><path d="M7 14h10v6H7z"/>',
    'filtre' => '<path d="M4 6h16M7 12h10M10 18h4"/>',
    'calendrier' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
    'fermer' => '<path d="m6 6 12 12M18 6 6 18"/>',
    'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    'points' => '<circle cx="5.5" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="18.5" cy="12" r="1.3" fill="currentColor" stroke="none"/>',
    'deconnexion' => '<path d="M10 4.5H6A1.5 1.5 0 0 0 4.5 6v12A1.5 1.5 0 0 0 6 19.5h4"/><path d="m15 8 4 4-4 4M19 12H9.5"/>',
    'retour' => '<path d="M9 14 4.5 9.5 9 5"/><path d="M4.5 9.5H14a5.5 5.5 0 0 1 0 11h-3"/>',
    'synchroniser' => '<path d="M19.5 12a7.5 7.5 0 0 1-13 5.1M4.5 12a7.5 7.5 0 0 1 13-5.1"/><path d="M17.5 3.5v3.4h-3.4M6.5 20.5v-3.4h3.4"/>',
    'pause' => '<path d="M8.5 5.5v13M15.5 5.5v13"/>',
    'lecture' => '<path d="M8 5.5v13l10.5-6.5L8 5.5Z"/>',

    // ---------------------------------------------------------------- États
    'alerte' => '<path d="M12 4 2.8 19.5h18.4L12 4Z"/><path d="M12 10v4.5"/><circle cx="12" cy="17" r=".9" fill="currentColor" stroke="none"/>',
    'succes' => '<circle cx="12" cy="12" r="8.5"/><path d="m8.2 12.3 2.6 2.6 5-5.4"/>',
    'info' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5"/><circle cx="12" cy="7.8" r=".9" fill="currentColor" stroke="none"/>',
    'erreur' => '<circle cx="12" cy="12" r="8.5"/><path d="m9 9 6 6M15 9l-6 6"/>',
    'hors-ligne' => '<path d="M3 9a13 13 0 0 1 4-2.6M10.5 5.2A13 13 0 0 1 21 9M6.5 12.5a8 8 0 0 1 3-1.8M14 10.6a8 8 0 0 1 3.5 1.9M9.7 16a3.5 3.5 0 0 1 4.6 0"/><circle cx="12" cy="19" r=".9" fill="currentColor" stroke="none"/><path d="m4 4 16 16"/>',

    // ---------------------------------------------------------------- Objets
    'utilisateur' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.6 3.3-6 7-6s6.5 2.4 7 6"/>',
    'boutique' => '<path d="M4 10.5v9a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-9"/><path d="M3 9.5 5 4h14l2 5.5a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0Z"/><path d="M10 20.5V15h4v5.5"/>',
    'photo' => '<path d="M4 8.5A1.5 1.5 0 0 1 5.5 7H8l1.5-2.5h5L16 7h2.5A1.5 1.5 0 0 1 20 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 17.5v-9Z"/><circle cx="12" cy="13" r="3.2"/>',
    'piece' => '<path d="m19 11.5-6.8 6.8a4.2 4.2 0 0 1-6-6L13 5.5a2.8 2.8 0 0 1 4 4l-6.8 6.8a1.4 1.4 0 0 1-2-2L14.5 8"/>',
    'telephone' => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.5h2"/>',
    'lieu' => '<path d="M12 21s6.5-5.6 6.5-11A6.5 6.5 0 0 0 5.5 10c0 5.4 6.5 11 6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>',
    'horloge' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
    'argent' => '<rect x="3" y="6.5" width="18" height="11" rx="1.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 10v4M17.5 10v4"/>',
    'camion' => '<path d="M9 16.5h4.5v-10h-11v10H5"/><path d="M13.5 10h4l3 3.2v3.3H19M15 16.5h-1.5"/><circle cx="7" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/>',
    'code-barres' => '<path d="M4 6v12M7 6v12M10.5 6v12M13 6v12M16.5 6v12M20 6v12"/>',
    'etiquette' => '<path d="M3.5 4.5h8l9 9-7.5 7.5-9.5-9.5v-7Z"/><circle cx="8" cy="9" r="1.4"/>',
    'oeil' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>',
    'cadenas' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>',

    // ---------------------------------------------------------------- Flèches
    'fleche-droite' => '<path d="M5 12h14m0 0-5-5m5 5-5 5"/>',
    'fleche-gauche' => '<path d="M19 12H5m0 0 5-5m-5 5 5 5"/>',
    'chevron-bas' => '<path d="m6 9.5 6 6 6-6"/>',
    'chevron-droit' => '<path d="m9.5 6 6 6-6 6"/>',
    'chevron-gauche' => '<path d="m14.5 6-6 6 6 6"/>',
];

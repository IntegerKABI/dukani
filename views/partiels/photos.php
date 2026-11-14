<?php
/**
 * Catalogue des photos libres de droits des pages publiques (assets/img/carrousel/), lu par les partiels _photo et
 * _carrousel. Chaque photo existe en deux largeurs, au format 16:9 : <nom>-<largeur>.webp.
 * Clés : largeurs (petite, grande), alt (description en français), cadrage (classe facultative : 'cadrage-haut' quand le
 * sujet est en haut de l'image), auteur, licence, source (page d'origine), modifiee (true : recadrée — à dire dans le
 * crédit, la licence CC BY-SA le demande).
 * Une photo de plus : la traiter comme les autres (720 px ≤ 60 Ko, grande ≤ 180 Ko), l'inscrire ici ET dans
 * docs/CREDITS.md. Le crédit s'affiche sur la photo : ne pas le retirer pour une licence CC BY ou CC BY-SA.
 */
return [
    'marchande-pagnes' => [
        'largeurs' => [720, 1280],
        'alt' => 'Une commerçante souriante devant un mur de pagnes wax aux couleurs vives.',
        'cadrage' => 'cadrage-haut',
        'auteur' => 'Melchisedek ABAKA',
        'licence' => 'CC BY-SA 4.0',
        'source' => 'https://commons.wikimedia.org/wiki/File:An_old_woman_selling_pagnes_in_ivory_coast.jpg',
        'modifiee' => true,
    ],
    'vetements-portant' => [
        'largeurs' => [720, 1600],
        'alt' => 'Tuniques et pantalons aux motifs colorés suspendus à des cintres, à l\'entrée d\'une boutique.',
        'auteur' => 'Kateregga1',
        'licence' => 'CC BY-SA 4.0',
        'source' => 'https://commons.wikimedia.org/wiki/File:Assorted_clothes_for_sale.JPG',
        'modifiee' => true,
    ],
    'vendeuse-marche' => [
        'largeurs' => [720, 1600],
        'alt' => 'Une vendeuse sourit derrière son étal de pantalons pliés, sur un marché.',
        'auteur' => 'Biva2017',
        'licence' => 'CC BY-SA 4.0',
        'source' => 'https://commons.wikimedia.org/wiki/File:Clothes_shop.jpg',
        'modifiee' => true,
    ],
    'livreur-moto' => [
        'largeurs' => [720, 1600],
        'alt' => 'Un livreur à moto transporte de gros sacs de marchandises dans une rue commerçante.',
        'cadrage' => 'cadrage-haut',
        'auteur' => 'Thiam Babel Design',
        'licence' => 'CC BY-SA 4.0',
        'source' => 'https://commons.wikimedia.org/wiki/File:Un_conducteur_de_moto_transportant_des_sac_de_l%C3%A9gumes.jpg',
        'modifiee' => true,
    ],
    'tissus-batik' => [
        'largeurs' => [720, 1280],
        'alt' => 'Des tissus batik orange, bleus et violets suspendus côte à côte.',
        'auteur' => 'NiiAdziri',
        'licence' => 'CC BY-SA 4.0',
        'source' => 'https://commons.wikimedia.org/wiki/File:Batik_in_Accra_Ghana.JPG',
        'modifiee' => true,
    ],
];

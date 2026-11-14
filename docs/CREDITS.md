# Dukani — crédits des photos

Les photos des pages publiques (carrousel de l'accueil, panneaux de la connexion et de l'inscription, démonstration du guide) viennent de **Wikimedia Commons**, sous des licences libres qui permettent l'usage commercial et la modification. Elles sont rangées dans `assets/img/carrousel/` et décrites, pour l'affichage, dans `views/partiels/photos.php`.

Toutes ont été **modifiées** : recadrées au format 16:9, redimensionnées en deux largeurs et compressées en WebP ; les deux photos de tissus (`marchande-pagnes`, `tissus-batik`) ont en plus reçu un lissage léger avant compression, pour tenir le poids visé. Deux recadrages écartent des inscriptions visibles sur l'original (enseigne, autocollants de marque).

Les licences CC BY-SA demandent de citer l'auteur et la licence, de signaler les modifications, et de partager les versions modifiées sous la même licence : **les fichiers de `assets/img/carrousel/` restent donc sous la licence de leur original** (et non sous la licence du code de Dukani). Le crédit est affiché sur chaque photo (lien vers la page source) par le partiel `_photo`.

Ces photos illustrent le commerce de vêtements : les personnes qu'on y voit ne sont ni des clientes ni des utilisatrices de Dukani, et n'ont aucun lien avec le logiciel.

| Fichiers (`assets/img/carrousel/`) | Titre d'origine | Auteur | Page source | Licence | Téléchargée le | Modifications |
|---|---|---|---|---|---|---|
| `marchande-pagnes-720.webp`, `marchande-pagnes-1280.webp` | An old woman selling pagnes in ivory coast | Melchisedek ABAKA | <https://commons.wikimedia.org/wiki/File:An_old_woman_selling_pagnes_in_ivory_coast.jpg> | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | 2026-11-14 | recadrée, redimensionnée, lissée, compressée |
| `vetements-portant-720.webp`, `vetements-portant-1600.webp` | Assorted clothes for sale | Kateregga1 | <https://commons.wikimedia.org/wiki/File:Assorted_clothes_for_sale.JPG> | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | 2026-11-14 | recadrée (haut de l'image écarté : inscriptions), redimensionnée, compressée |
| `vendeuse-marche-720.webp`, `vendeuse-marche-1600.webp` | Clothes shop | Biva2017 | <https://commons.wikimedia.org/wiki/File:Clothes_shop.jpg> | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | 2026-11-14 | recadrée, redimensionnée, compressée |
| `livreur-moto-720.webp`, `livreur-moto-1600.webp` | Un conducteur de moto transportant des sac de légumes | Thiam Babel Design | <https://commons.wikimedia.org/wiki/File:Un_conducteur_de_moto_transportant_des_sac_de_l%C3%A9gumes.jpg> | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | 2026-11-14 | recadrée (bas de l'image écarté : autocollants de marque), redimensionnée, compressée |
| `tissus-batik-720.webp`, `tissus-batik-1280.webp` | Batik in Accra Ghana | NiiAdziri | <https://commons.wikimedia.org/wiki/File:Batik_in_Accra_Ghana.JPG> | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) | 2026-11-14 | recadrée, redimensionnée, lissée, compressée |

Auteur et licence sont ceux qu'indiquait la page de chaque fichier sur Wikimedia Commons le jour du téléchargement.

## Ajouter ou remplacer une photo

1. Source admise : Unsplash, Pexels, Pixabay ou Wikimedia Commons, sous une licence qui permet l'usage commercial et la modification (pour Commons : CC0, domaine public, CC BY ou CC BY-SA). Pas de marque visible, pas d'enfant en gros plan.
2. Format 16:9, deux largeurs : 720 px (60 Ko au plus) et 1280 ou 1600 px (180 Ko au plus), en WebP.
3. Une entrée dans `views/partiels/photos.php` (texte alternatif en français, auteur, licence, page source) et une ligne dans le tableau ci-dessus.
4. Une photo retirée du site : supprimez ses fichiers, son entrée et sa ligne.

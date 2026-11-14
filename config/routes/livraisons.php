<?php
// Routes du module Livraisons : écrans du gérant (liste, fiche, reversements) et espace du livreur (ses missions seulement).
return [
    'livraisons'          => ['LivraisonControleur', 'liste'],          // ?vue=confies : articles en cours de livraison, par livreur
    'livraison'           => ['LivraisonControleur', 'fiche'],
    'livraison-action'    => ['LivraisonControleur', 'action'],         // POST : préparer, affecter, corriger, partir, remettre, échec, retour
    'reversements'        => ['LivraisonControleur', 'reversements'],   // GET : situation et historique ; POST : recevoir un reversement
    'mes-livraisons'      => ['LivraisonControleur', 'mesLivraisons'],
    'ma-livraison'        => ['LivraisonControleur', 'maLivraison'],
    'ma-livraison-action' => ['LivraisonControleur', 'monAction'],      // POST : partir, remettre, encaisser, échec, nouvelle tentative, retour
];

<?php
// Routes du module Ventes : commandes, encaissements, reçus, retours et remboursements.
return [
    'ventes'           => ['VenteControleur', 'liste'],
    'vente'            => ['VenteControleur', 'fiche'],
    'vente-nouvelle'   => ['VenteControleur', 'nouvelle'],
    'vente-modifier'   => ['VenteControleur', 'modifier'],
    'vente-action'     => ['VenteControleur', 'action'],       // POST : confirmer, remettre, annuler, clôturer
    'vente-paiement'   => ['VenteControleur', 'paiement'],     // POST : encaisser
    'vente-rembourser' => ['VenteControleur', 'rembourser'],   // POST : rembourser le client
    'vente-recu'       => ['VenteControleur', 'recu'],         // PDF (&telecharger=1 pour l'enregistrer)
    'retours'          => ['VenteControleur', 'retours'],
    'retour'           => ['VenteControleur', 'retour'],       // ?vente=… : déclarer ; ?id=… : voir et contrôler
];

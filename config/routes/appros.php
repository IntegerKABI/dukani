<?php
// Routes du module Approvisionnements : achats, frais, réceptions contrôlées, règlements des fournisseurs.
return [
    'appros'          => ['ApproControleur', 'liste'],
    'appro'           => ['ApproControleur', 'fiche'],          // ?id=…
    'appro-nouveau'   => ['ApproControleur', 'nouveau'],
    'appro-modifier'  => ['ApproControleur', 'modifier'],       // ?id=… (brouillon seulement)
    'appro-action'    => ['ApproControleur', 'action'],         // POST : valider, acheminer, annuler, frais, frais-retirer, payer, pieces
    'appro-reception' => ['ApproControleur', 'reception'],      // ?id=… : réception et contrôle
];

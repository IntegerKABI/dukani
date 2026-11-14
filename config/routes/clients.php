<?php
// Routes des clients.
return [
    'clients'           => ['ClientControleur', 'liste'],
    'client'            => ['ClientControleur', 'fiche'],
    'client-nouveau'    => ['ClientControleur', 'nouveau'],
    'client-modifier'   => ['ClientControleur', 'modifier'],
    'client-action'     => ['ClientControleur', 'action'],
    'clients-recherche' => ['ClientControleur', 'recherche'],
];

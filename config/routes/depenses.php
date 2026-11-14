<?php
// Routes du module Dépenses (autres charges).
return [
    'depenses'           => ['DepenseControleur', 'liste'],
    'depense'            => ['DepenseControleur', 'fiche'],
    'depense-nouvelle'   => ['DepenseControleur', 'nouvelle'],
    'depense-action'     => ['DepenseControleur', 'action'],
    'depense-categories' => ['DepenseControleur', 'categories'],
];

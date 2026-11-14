<?php
// Routes des fournisseurs.
return [
    'fournisseurs'         => ['FournisseurControleur', 'liste'],
    'fournisseur'          => ['FournisseurControleur', 'fiche'],
    'fournisseur-nouveau'  => ['FournisseurControleur', 'nouveau'],
    'fournisseur-modifier' => ['FournisseurControleur', 'modifier'],
    'fournisseur-action'   => ['FournisseurControleur', 'action'],
];

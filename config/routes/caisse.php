<?php
// Routes du module Caisse : vue d'ensemble, journal, opérations manuelles, clôture quotidienne.
return [
    'caisse'           => ['CaisseControleur', 'ensemble'],
    'caisse-journal'   => ['CaisseControleur', 'journal'],
    'caisse-operation' => ['CaisseControleur', 'operation'],
    'caisse-cloture'   => ['CaisseControleur', 'cloture'],
    'caisse-clotures'  => ['CaisseControleur', 'clotures'],
];

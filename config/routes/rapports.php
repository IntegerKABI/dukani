<?php
// Routes des rapports : synthèse de la période (et son PDF), rapports détaillés (et leurs exports CSV).
return [
    'rapports' => ['RapportControleur', 'synthese'],
    'rapport'  => ['RapportControleur', 'detail'],
];

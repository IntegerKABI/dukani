<?php
// Routes du module Agents et rémunérations.
return [
    'agents'         => ['AgentControleur', 'liste'],
    'agent'          => ['AgentControleur', 'fiche'],
    'agent-nouveau'  => ['AgentControleur', 'nouveau'],
    'agent-modifier' => ['AgentControleur', 'modifier'],
    'agent-action'   => ['AgentControleur', 'action'],
    'remuneration'   => ['AgentControleur', 'remuneration'],
];

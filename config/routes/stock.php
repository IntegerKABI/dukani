<?php
// Routes du module Stock : état par variante, journal des mouvements, pertes et ajustements, inventaires.
return [
    'stock'            => ['StockControleur', 'etat'],           // &export=csv
    'stock-variante'   => ['StockControleur', 'variante'],       // ?id=… : une variante et tous ses mouvements
    'stock-mouvements' => ['StockControleur', 'mouvements'],     // &export=csv
    'stock-ajuster'    => ['StockControleur', 'ajuster'],        // perte, dommage, ajustement (stock.ajuster)
    'inventaires'      => ['StockControleur', 'inventaires'],
    'inventaire'       => ['StockControleur', 'inventaire'],     // ?id=… ; POST : creer, saisir, valider, annuler
];

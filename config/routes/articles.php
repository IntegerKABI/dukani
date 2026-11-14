<?php
// Routes du catalogue : articles, variantes et catégories.
return [
    'articles'         => ['ArticleControleur', 'liste'],
    'article'          => ['ArticleControleur', 'fiche'],
    'article-nouveau'  => ['ArticleControleur', 'nouveau'],
    'article-modifier' => ['ArticleControleur', 'modifier'],
    'article-action'   => ['ArticleControleur', 'action'],
    'categories'       => ['ArticleControleur', 'categories'],
];

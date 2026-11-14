<?php
/**
 * Catalogue : articles, variantes, photos et catégories.
 * Le stock ne se modifie jamais ici (models/Stock.php) : une variante naît à zéro, les réceptions la remplissent.
 */
class ArticleControleur {
    public function liste(): void {
        exiger_permission('articles.voir');
        $recherche = recherche_saisie();
        $archives = ($_GET['etat'] ?? '') === 'archives';
        $categorie_id = (int) ($_GET['categorie'] ?? 0) ?: null;
        $comptes = Article::compterParEtat($recherche, $categorie_id);
        $pagination = pagination($comptes[$archives ? 'archives' : 'actifs']);
        $articles = Article::lister($archives, $recherche, $categorie_id, $pagination['par_page'], $pagination['decalage']);
        vue('articles/liste', [
            'articles' => $articles, 'photos' => Depot::premieres('article', array_column($articles, 'id')),
            'recherche' => $recherche, 'archives' => $archives, 'categorie_id' => $categorie_id,
            'categories' => Categorie::toutes(), 'comptes' => $comptes, 'pagination' => $pagination,
        ], 'Articles');
    }

    public function fiche(): void {
        exiger_permission('articles.voir');
        $article = Article::trouver((int) ($_GET['id'] ?? 0));
        if (!$article) {
            page_introuvable();
        }
        $variantes = Article::variantes((int) $article['id']);
        vue('articles/fiche', [
            'article' => $article, 'variantes' => $variantes, 'photos' => Depot::liste('article', (int) $article['id']),
            'utilisees' => Article::utilisations(array_column($variantes, 'id')),
        ], $article['designation']);
    }

    public function nouveau(): void {
        exiger_permission('articles.gerer');
        if (!est_post()) {
            $this->formulaire(null);
            return;
        }
        csrf_verifier();
        try {
            [$deja, $id] = Operation::unique('article-nouveau', fn() => Article::enregistrer($_POST, (array) ($_POST['variantes'] ?? [])));
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('article-nouveau'));
        }
        if ($deja) {
            flash('info', 'Cet article était déjà enregistré.');
            rediriger($id ? url('article', ['id' => $id]) : url('articles'));
        }
        oublier_saisie();
        $article = Article::trouver((int) $id);
        $this->recevoirPhotos((int) $id);
        flash('succes', 'Article « ' . $article['designation'] . ' » enregistré (réf. ' . $article['reference'] . '). Son stock est à zéro : il augmentera à la réception des marchandises.');
        rediriger(url('article', ['id' => $id]));
    }

    public function modifier(): void {
        exiger_permission('articles.gerer');
        $article = Article::trouver((int) ($_GET['id'] ?? 0));
        if (!$article) {
            page_introuvable();
        }
        $id = (int) $article['id'];
        if (!est_post()) {
            $this->formulaire($article);
            return;
        }
        csrf_verifier();
        try {
            [$deja] = Operation::unique('article-modifier', fn() => Article::enregistrer($_POST, (array) ($_POST['variantes'] ?? []), $id));
        } catch (ErreurMetier $e) {
            $this->refuser($e, url('article-modifier', ['id' => $id]));
        }
        if ($deja) {
            flash('info', 'Ces modifications étaient déjà enregistrées.');
            rediriger(url('article', ['id' => $id]));
        }
        oublier_saisie();
        $this->recevoirPhotos($id);
        flash('succes', 'Article mis à jour.');
        rediriger(url('article', ['id' => $id]));
    }

    /** Archiver ou remettre en service un article ou une variante, supprimer une photo, supprimer définitivement ce qui n'a jamais servi. */
    public function action(): void {
        exiger_permission('articles.gerer');
        csrf_verifier();
        $article = Article::trouver((int) ($_POST['id'] ?? 0));
        if (!$article) {
            page_introuvable();
        }
        $id = (int) $article['id'];
        $variante_id = (int) ($_POST['variante_id'] ?? 0);
        $retour = url('article', ['id' => $id]);
        try {
            switch ((string) ($_POST['action'] ?? '')) {
                case 'archiver':
                    Article::archiver($id, true);
                    flash('succes', 'Article archivé : il n\'est plus proposé à la vente ni à l\'achat. Son historique est conservé.');
                    break;
                case 'desarchiver':
                    Article::archiver($id, false);
                    flash('succes', 'Article remis en service.');
                    break;
                case 'supprimer':
                    Article::supprimer($id);
                    flash('succes', 'Article « ' . $article['designation'] . ' » supprimé.');
                    $retour = url('articles');
                    break;
                case 'archiver-variante':
                case 'desarchiver-variante':
                case 'supprimer-variante':
                    // La variante doit être celle de l'article affiché : l'identifiant reçu n'est pas cru sur parole.
                    $variante = Article::variante($variante_id);
                    if (!$variante || (int) $variante['article_id'] !== $id) {
                        throw new ErreurMetier('Variante introuvable.');
                    }
                    if ($_POST['action'] === 'supprimer-variante') {
                        Article::supprimerVariante($variante_id);
                        flash('succes', 'Variante « ' . designation_variante($variante) . ' » supprimée.');
                    } else {
                        Article::archiverVariante($variante_id, $_POST['action'] === 'archiver-variante');
                        flash('succes', $_POST['action'] === 'archiver-variante' ? 'Variante archivée.' : 'Variante remise en service.');
                    }
                    break;
                case 'supprimer-photo':
                    $photo = Depot::trouver((int) ($_POST['photo_id'] ?? 0));
                    if (!$photo || $photo['objet'] !== 'article' || (int) $photo['objet_id'] !== $id) {
                        throw new ErreurMetier('Photo introuvable.');
                    }
                    Depot::supprimer((int) $photo['id']);
                    flash('succes', 'Photo supprimée.');
                    break;
                default:
                    throw new ErreurMetier('Action inconnue.');
            }
        } catch (ErreurMetier $e) {
            flash('erreur', $e->getMessage());
        }
        rediriger($retour);
    }

    /** Catégories : liste, ajout, renommage, suppression (les articles gardent leur fiche, sans catégorie). */
    public function categories(): void {
        exiger_permission('articles.gerer');
        if (!est_post()) {
            vue('articles/categories', ['categories' => Categorie::toutes()], 'Catégories');
            return;
        }
        csrf_verifier();
        $id = (int) ($_POST['id'] ?? 0);
        try {
            switch ((string) ($_POST['action'] ?? '')) {
                case 'ajouter':
                    Categorie::enregistrer((string) ($_POST['nom'] ?? ''));
                    flash('succes', 'Catégorie ajoutée.');
                    break;
                case 'renommer':
                    Categorie::enregistrer((string) ($_POST['nom'] ?? ''), $id);
                    flash('succes', 'Catégorie renommée.');
                    break;
                case 'supprimer':
                    $categorie = Categorie::trouver($id);
                    if (!$categorie) {
                        throw new ErreurMetier('Catégorie introuvable.');
                    }
                    Categorie::supprimer($id);
                    flash('succes', 'Catégorie « ' . $categorie['nom'] . ' » supprimée. Ses articles n\'ont plus de catégorie.');
                    break;
                default:
                    throw new ErreurMetier('Action inconnue.');
            }
        } catch (ErreurMetier $e) {
            flash('erreur', $e->getMessage());
        }
        rediriger(url('categories'));
    }

    // ------------------------------------------------------------------ Interne

    /** Formulaire de création ($article null) ou de modification, prérempli par la saisie refusée s'il y en a une. */
    private function formulaire(?array $article): void {
        $cle = 'article-' . ($article['id'] ?? 'nouveau');
        $saisie = ancienne_saisie();
        oublier_saisie();
        if (($saisie['formulaire'] ?? '') !== $cle) {
            $saisie = null;   // saisie d'un autre formulaire, abandonné en erreur
        }
        $valeurs = [];
        foreach (['reference', 'designation', 'categorie_id', 'modele', 'description'] as $champ) {
            $valeurs[$champ] = (string) (is_scalar($saisie[$champ] ?? null) ? $saisie[$champ] : ($article[$champ] ?? ''));
        }
        $existantes = $article ? array_column(Article::variantes((int) $article['id']), null, 'id') : [];
        $lignes = [];
        if ($saisie !== null) {
            foreach ((array) ($saisie['variantes'] ?? []) as $l) {
                if (!is_array($l)) {
                    continue;
                }
                $vid = (int) ($l['id'] ?? 0);
                if ($vid && !isset($existantes[$vid])) {
                    continue;
                }
                $ligne = ['id' => $vid, 'stock_physique' => $existantes[$vid]['stock_physique'] ?? 0, 'archive' => $existantes[$vid]['archive'] ?? 0];
                foreach (['taille', 'couleur', 'code_barres', 'prix_achat', 'prix_vente', 'seuil_alerte'] as $champ) {
                    $ligne[$champ] = is_scalar($l[$champ] ?? null) ? (string) $l[$champ] : '';
                }
                $lignes[] = $ligne;
            }
        } else {
            foreach ($existantes as $v) {
                $lignes[] = ['id' => (int) $v['id'], 'taille' => $v['taille'], 'couleur' => $v['couleur'], 'code_barres' => (string) $v['code_barres'],
                             'prix_achat' => self::montantChamp($v['prix_achat']), 'prix_vente' => self::montantChamp($v['prix_vente']),
                             'seuil_alerte' => (string) (int) $v['seuil_alerte'], 'stock_physique' => (int) $v['stock_physique'], 'archive' => (int) $v['archive']];
            }
        }
        // Sans prix.modifier, le prix de vente d'une variante existante est affiché tel qu'il est en base, quoi qu'on ait saisi.
        foreach ($lignes as &$ligne) {
            if ($ligne['id'] && !peut('prix.modifier')) {
                $ligne['prix_vente'] = self::montantChamp($existantes[$ligne['id']]['prix_vente']);
            }
            if ($ligne['id'] && !peut('couts.voir')) {
                $ligne['prix_achat'] = '';
            }
        }
        unset($ligne);
        if (!$lignes) {
            $lignes[] = ['id' => 0, 'taille' => '', 'couleur' => '', 'code_barres' => '', 'prix_achat' => '', 'prix_vente' => '', 'seuil_alerte' => '', 'stock_physique' => 0, 'archive' => 0];
        }
        vue('articles/formulaire', [
            'article' => $article, 'valeurs' => $valeurs, 'lignes' => $lignes, 'cle_formulaire' => $cle,
            'categories' => Categorie::toutes(), 'photos' => $article ? Depot::liste('article', (int) $article['id']) : [],
        ], $article ? 'Modifier l\'article' : 'Nouvel article');
    }

    /** Saisie refusée : on revient au formulaire, la saisie conservée, une notification par erreur. */
    private function refuser(ErreurMetier $e, string $retour): void {
        garder_saisie();
        foreach (explode("\n", $e->getMessage()) as $message) {
            flash('erreur', $message);
        }
        rediriger($retour);
    }

    /** Photos jointes au formulaire (prises ou importées depuis le téléphone). Une photo refusée n'annule pas l'article. */
    private function recevoirPhotos(int $article_id): void {
        $envois = count(Depot::envois('photos'));
        if ($envois === 0) {
            return;
        }
        $places = Article::PHOTOS_MAX - count(Depot::liste('article', $article_id));
        if ($places <= 0) {
            flash('alerte', 'Cet article a déjà ' . Article::PHOTOS_MAX . ' photos : supprimez-en une avant d\'en ajouter.');
            return;
        }
        try {
            Depot::enregistrerEnvois('photos', 'article', $article_id, Depot::IMAGES, $places);
            if ($envois > $places) {
                flash('alerte', 'Seules ' . $places . ' photo(s) ont été gardées : un article en a ' . Article::PHOTOS_MAX . ' au plus.');
            }
        } catch (ErreurMetier $e) {
            flash('alerte', 'L\'article est enregistré, mais une photo n\'a pas été gardée. ' . $e->getMessage());
        }
    }

    /** Montant tel qu'on le saisit dans un champ : « 12 », « 12,50 ». */
    private static function montantChamp($montant): string {
        $montant = (float) $montant;
        return abs($montant - round($montant)) < 0.005 ? (string) (int) round($montant) : number_format($montant, 2, ',', '');
    }
}

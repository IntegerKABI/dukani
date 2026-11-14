<?php
/**
 * Sauvegarde, restauration et portabilité des données.
 *
 * Deux choses distinctes :
 *   1. La SAUVEGARDE COMPLÈTE du serveur (toutes les boutiques) : scripts/sauvegarder.php et scripts/restaurer.php,
 *      lancés par la personne qui héberge l'instance (tâche planifiée). Une sauvegarde = deux fichiers de même horodatage
 *      dans Sauvegarde::dossier() : <base>_AAAAMMJJ-HHMMSS.sql.gz (la base) et …_fichiers.tar.gz (photos et justificatifs).
 *      Ce sont des formats ordinaires : sans Dukani, « gunzip < x.sql.gz | mysql base » et « tar -xzf » suffisent.
 *   2. L'EXPORT DES DONNÉES D'UNE BOUTIQUE (portabilité) : Sauvegarde::exporterBoutique(), un fichier JSON que le
 *      propriétaire télécharge depuis Paramètres › Sauvegarde. Jamais les mots de passe, jamais une autre boutique.
 *
 * La base est exportée par mysqldump quand il est disponible, sinon en PHP pur (hébergements mutualisés où proc_open est
 * interdit). Dans les deux cas : une instruction par ligne et, en dernière ligne, le nombre de lignes de chaque table
 * (« -- Dukani-verification: {…} ») que la restauration compare à ce qu'elle retrouve.
 */
class Sauvegarde {
    /** Colonnes jamais exportées vers le propriétaire d'une boutique. */
    const COLONNES_SECRETES = ['mot_de_passe'];

    const MARQUE_VERIFICATION = '-- Dukani-verification: ';

    // ------------------------------------------------------------------ Dossier, liste, rotation

    /** Dossier des sauvegardes : config('dossier_sauvegardes'), sinon sauvegardes/ à côté du dossier des fichiers déposés. */
    public static function dossier(): string {
        $dossier = (string) config('dossier_sauvegardes');
        if ($dossier === '') {
            $dossier = dirname(dossier_prive()) . '/sauvegardes';
        }
        return rtrim(str_replace('\\', '/', $dossier), '/');
    }

    /**
     * Sauvegardes présentes dans le dossier, la plus récente d'abord :
     * [['horodatage' => '20261113-231500', 'date' => 'AAAA-MM-JJ HH:MM:SS', 'base' => chemin|null, 'fichiers' => chemin|null, 'taille' => octets], …].
     * Seuls les fichiers de la base configurée sont listés : plusieurs instances peuvent partager un dossier.
     */
    public static function liste(?string $dossier = null, ?string $base = null): array {
        $dossier = $dossier ?? self::dossier();
        $base = $base ?? (string) config('db')['nom'];
        $jeux = [];
        foreach (@scandir($dossier) ?: [] as $nom) {
            if (!preg_match('/^' . preg_quote($base, '/') . '_(\d{8}-\d{6})(\.sql\.gz|_fichiers\.tar\.gz)$/', $nom, $m)) {
                continue;
            }
            $d = DateTimeImmutable::createFromFormat('Ymd-His', $m[1]);
            $jeux[$m[1]] = $jeux[$m[1]] ?? ['horodatage' => $m[1], 'date' => $d ? $d->format('Y-m-d H:i:s') : '', 'base' => null, 'fichiers' => null, 'taille' => 0];
            $jeux[$m[1]][$m[2] === '.sql.gz' ? 'base' : 'fichiers'] = $dossier . '/' . $nom;
            $jeux[$m[1]]['taille'] += (int) @filesize($dossier . '/' . $nom);
        }
        krsort($jeux);
        return array_values($jeux);
    }

    /** Rotation : garde les $garder sauvegardes les plus récentes, supprime les autres. Renvoie les fichiers supprimés. */
    public static function roter(int $garder, ?string $dossier = null, ?string $base = null): array {
        $supprimes = [];
        foreach (array_slice(self::liste($dossier, $base), max(1, $garder)) as $jeu) {
            foreach (['base', 'fichiers'] as $cle) {
                if ($jeu[$cle] !== null && @unlink($jeu[$cle])) {
                    $supprimes[] = $jeu[$cle];
                }
            }
        }
        return $supprimes;
    }

    // ------------------------------------------------------------------ Sauvegarde complète

    /**
     * Crée une sauvegarde complète. Options : 'dossier', 'php' (true : sans mysqldump), 'sans_fichiers' (true),
     * 'garder' (nombre de sauvegardes conservées ; 0 : pas de rotation).
     * Renvoie ['base' => chemin, 'fichiers' => chemin|null, 'methode' => 'mysqldump'|'php', 'tables' => [table => lignes],
     *          'pieces' => nombre de fichiers archivés, 'supprimes' => [chemins retirés par la rotation]].
     * Lève une RuntimeException en cas d'échec : aucun fichier incomplet ne reste dans le dossier.
     */
    public static function creer(array $options = [], ?callable $dire = null): array {
        $dire = $dire ?? function (string $message): void {
        };
        $dossier = rtrim(str_replace('\\', '/', (string) ($options['dossier'] ?? self::dossier())), '/');
        if (!is_dir($dossier) && !@mkdir($dossier, 0750, true)) {
            throw new RuntimeException("Impossible de créer le dossier des sauvegardes : $dossier");
        }
        if (!is_writable($dossier)) {
            throw new RuntimeException("Le dossier des sauvegardes n'est pas accessible en écriture : $dossier");
        }
        // Le dossier ne doit jamais être servi par le web, où qu'il soit placé.
        if (!is_file($dossier . '/.htaccess')) {
            @file_put_contents($dossier . '/.htaccess', "Require all denied\n");
        }
        $base = (string) config('db')['nom'];
        $prefixe = $dossier . '/' . $base . '_' . date('Ymd-His');
        $resultat = ['base' => $prefixe . '.sql.gz', 'fichiers' => null, 'methode' => 'php', 'tables' => [], 'pieces' => 0, 'supprimes' => []];

        $mysqldump = empty($options['php']) ? self::programme('mysqldump') : null;
        $partiel = $resultat['base'] . '.partiel';
        try {
            if ($mysqldump !== null) {
                $dire("Export de la base « $base » avec mysqldump…");
                $resultat['tables'] = self::exporterAvecMysqldump($partiel, $mysqldump);
                $resultat['methode'] = 'mysqldump';
            } else {
                $dire("Export de la base « $base » en PHP (mysqldump indisponible ou écarté)…");
                $resultat['tables'] = self::exporterEnPhp($partiel);
            }
            if (!rename($partiel, $resultat['base'])) {
                throw new RuntimeException('Impossible de finaliser le fichier ' . $resultat['base']);
            }
        } catch (Throwable $e) {
            @unlink($partiel);
            throw $e;
        }

        $source = dossier_prive();
        if (empty($options['sans_fichiers']) && is_dir($source)) {
            $dire('Archivage des fichiers déposés (photos, justificatifs)…');
            $archive = $prefixe . '_fichiers.tar.gz';
            try {
                $resultat['pieces'] = self::archiverDossier($source, $archive);
                $resultat['fichiers'] = $archive;
            } catch (Throwable $e) {
                @unlink($archive);
                @unlink($archive . '.partiel');
                @unlink($resultat['base']);   // une sauvegarde à moitié faite ne doit pas passer pour complète
                throw $e;
            }
        }

        $garder = (int) ($options['garder'] ?? config('sauvegardes_a_garder') ?? 14);
        if ($garder > 0) {
            $resultat['supprimes'] = self::roter($garder, $dossier, $base);
        }
        return $resultat;
    }

    /**
     * Export par mysqldump : instantané cohérent (--single-transaction) sans bloquer l'application, utf8mb4, une ligne
     * par enregistrement (--skip-extended-insert) pour compter ce qui est écrit. Le mot de passe passe par un fichier
     * d'options temporaire : il n'apparaît pas dans la liste des processus.
     */
    private static function exporterAvecMysqldump(string $chemin, string $programme): array {
        $options = self::fichierOptions();
        $erreurs = tempnam(sys_get_temp_dir(), 'dke');
        $gz = gzopen($chemin, 'wb6');
        if (!$gz) {
            @unlink($options);
            @unlink($erreurs);
            throw new RuntimeException("Impossible d'écrire $chemin");
        }
        try {
            $commande = [$programme, '--defaults-extra-file=' . $options, '--single-transaction', '--quick', '--skip-lock-tables',
                         '--no-tablespaces', '--default-character-set=utf8mb4', '--skip-extended-insert', '--no-autocommit',
                         '--hex-blob', (string) config('db')['nom']];
            $processus = proc_open($commande, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $erreurs, 'w']], $tubes);
            if (!is_resource($processus)) {
                throw new RuntimeException('mysqldump n\'a pas pu être lancé.');
            }
            fclose($tubes[0]);
            $tables = [];
            while (($ligne = fgets($tubes[1])) !== false) {
                // Sous Windows, mysqldump termine ses lignes par CR LF sur la sortie standard : on revient à LF.
                $ligne = rtrim($ligne, "\r\n");
                if (str_starts_with($ligne, 'INSERT INTO `')) {
                    $table = substr($ligne, 13, strpos($ligne, '`', 13) - 13);
                    $tables[$table] = ($tables[$table] ?? 0) + 1;
                } elseif (preg_match('/^CREATE TABLE `([^`]+)`/', $ligne, $m)) {
                    $tables[$m[1]] = $tables[$m[1]] ?? 0;
                }
                gzwrite($gz, $ligne . "\n");
            }
            fclose($tubes[1]);
            $code = proc_close($processus);
            $message = trim((string) @file_get_contents($erreurs));
            if ($code !== 0) {
                throw new RuntimeException('mysqldump a échoué (code ' . $code . ')' . ($message !== '' ? ' : ' . $message : ''));
            }
            if (!$tables) {
                throw new RuntimeException('mysqldump n\'a exporté aucune table' . ($message !== '' ? ' : ' . $message : '.'));
            }
            ksort($tables);
            gzwrite($gz, self::ligneVerification($tables, 'mysqldump'));
            return $tables;
        } finally {
            gzclose($gz);
            @unlink($options);
            @unlink($erreurs);
        }
    }

    /**
     * Export en PHP pur (PDO) : même instantané cohérent (transaction en lecture répétable), SHOW CREATE TABLE puis un
     * INSERT par ligne. Pour les hébergements où mysqldump ou proc_open sont indisponibles.
     */
    private static function exporterEnPhp(string $chemin): array {
        $db = config('db');
        $pdo = new PDO("mysql:host={$db['hote']};dbname={$db['nom']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true,
        ]);
        $gz = gzopen($chemin, 'wb6');
        if (!$gz) {
            throw new RuntimeException("Impossible d'écrire $chemin");
        }
        try {
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $noms = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0);
            gzwrite($gz, "-- Dukani — sauvegarde de la base « {$db['nom']} » (export PHP), " . date('Y-m-d H:i:s') . "\n"
                       . "/*!40101 SET NAMES utf8mb4 */;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
            $tables = [];
            foreach ($noms as $table) {
                $nom = '`' . str_replace('`', '``', $table) . '`';
                $creation = $pdo->query("SHOW CREATE TABLE $nom")->fetch(PDO::FETCH_NUM)[1];
                gzwrite($gz, "DROP TABLE IF EXISTS $nom;\n$creation;\n");
                $tables[$table] = 0;
                // Lecture au fil de l'eau : une grande table ne passe jamais entière en mémoire.
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $st = $pdo->query("SELECT * FROM $nom");
                $ouverte = false;
                while (($ligne = $st->fetch(PDO::FETCH_NUM)) !== false) {
                    if (!$ouverte) {
                        gzwrite($gz, "set autocommit=0;\n");
                        $ouverte = true;
                    }
                    $valeurs = [];
                    foreach ($ligne as $valeur) {
                        if ($valeur === null) {
                            $valeurs[] = 'NULL';
                        } elseif ($valeur !== '' && !mb_check_encoding($valeur, 'UTF-8')) {
                            $valeurs[] = '0x' . bin2hex($valeur);   // donnée binaire
                        } else {
                            $valeurs[] = $pdo->quote($valeur);
                        }
                    }
                    gzwrite($gz, "INSERT INTO $nom VALUES (" . implode(',', $valeurs) . ");\n");
                    $tables[$table]++;
                }
                $st->closeCursor();
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                gzwrite($gz, ($ouverte ? "commit;\n" : '') . "\n");
            }
            $pdo->exec('COMMIT');
            if (!$tables) {
                throw new RuntimeException('La base ne contient aucune table.');
            }
            ksort($tables);
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n" . self::ligneVerification($tables, 'php'));
            return $tables;
        } finally {
            gzclose($gz);
        }
    }

    private static function ligneVerification(array $tables, string $methode): string {
        return self::MARQUE_VERIFICATION . json_encode(['base' => (string) config('db')['nom'], 'date' => date('Y-m-d H:i:s'),
                                                         'methode' => $methode, 'tables' => $tables], JSON_UNESCAPED_UNICODE) . "\n";
    }

    // ------------------------------------------------------------------ Restauration

    /**
     * Restaure une sauvegarde (.sql.gz ou .sql) dans la base $base, créée au besoin. Les tables de la sauvegarde
     * REMPLACENT celles du même nom. Options : 'php' (true : sans le client mysql).
     * Renvoie le compte rendu de Sauvegarde::verifier().
     */
    public static function restaurer(string $fichier, string $base, array $options = [], ?callable $dire = null): array {
        $dire = $dire ?? function (string $message): void {
        };
        if (!is_file($fichier) || !is_readable($fichier)) {
            throw new RuntimeException("Fichier de sauvegarde introuvable : $fichier");
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $base)) {
            throw new RuntimeException("Nom de base invalide : $base");
        }
        $db = config('db');
        $serveur = new PDO("mysql:host={$db['hote']};charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        try {
            $serveur->exec("CREATE DATABASE IF NOT EXISTS `$base` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            // Hébergement mutualisé : pas le droit de créer une base ; elle doit alors exister (créée dans le panneau).
        }
        $serveur = null;

        $mysql = empty($options['php']) ? self::programme('mysql') : null;
        if ($mysql !== null) {
            $dire("Restauration dans « $base » avec le client mysql…");
            $attendu = self::restaurerAvecMysql($fichier, $base, $mysql);
            $methode = 'mysql';
        } else {
            $dire("Restauration dans « $base » en PHP (client mysql indisponible ou écarté)…");
            $attendu = self::restaurerEnPhp($fichier, $base);
            $methode = 'php';
        }
        return ['methode' => $methode] + self::verifier($base, $attendu);
    }

    /** Envoie le contenu décompressé au client mysql. Renvoie les comptes attendus lus en fin de fichier, ou null. */
    private static function restaurerAvecMysql(string $fichier, string $base, string $programme): ?array {
        $options = self::fichierOptions();
        $sortie = tempnam(sys_get_temp_dir(), 'dks');
        $erreurs = tempnam(sys_get_temp_dir(), 'dke');
        $gz = gzopen($fichier, 'rb');
        try {
            if (!$gz) {
                throw new RuntimeException("Impossible de lire $fichier");
            }
            $processus = proc_open([$programme, '--defaults-extra-file=' . $options, '--default-character-set=utf8mb4', $base],
                                   [0 => ['pipe', 'r'], 1 => ['file', $sortie, 'w'], 2 => ['file', $erreurs, 'w']], $tubes);
            if (!is_resource($processus)) {
                throw new RuntimeException('Le client mysql n\'a pas pu être lancé.');
            }
            $attendu = null;
            while (($ligne = gzgets($gz)) !== false) {
                if (str_starts_with($ligne, self::MARQUE_VERIFICATION)) {
                    $attendu = json_decode(substr($ligne, strlen(self::MARQUE_VERIFICATION)), true);
                }
                if (@fwrite($tubes[0], $ligne) === false) {
                    break;   // le client s'est arrêté sur une erreur : son message est lu plus bas
                }
            }
            fclose($tubes[0]);
            $code = proc_close($processus);
            if ($code !== 0) {
                throw new RuntimeException('La restauration a échoué (mysql, code ' . $code . ') : ' . trim((string) @file_get_contents($erreurs)));
            }
            return is_array($attendu) ? $attendu : null;
        } finally {
            if ($gz) {
                gzclose($gz);
            }
            @unlink($options);
            @unlink($sortie);
            @unlink($erreurs);
        }
    }

    /**
     * Restauration en PHP pur : relit une sauvegarde écrite par ce module (une instruction se termine en fin de ligne
     * par « ; », aucun retour à la ligne brut dans les données).
     */
    private static function restaurerEnPhp(string $fichier, string $base): ?array {
        $db = config('db');
        $pdo = new PDO("mysql:host={$db['hote']};dbname=$base;charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $gz = gzopen($fichier, 'rb');
        if (!$gz) {
            throw new RuntimeException("Impossible de lire $fichier");
        }
        try {
            $attendu = null;
            $instruction = '';
            $numero = 0;
            while (($ligne = gzgets($gz)) !== false) {
                $numero++;
                $ligne = rtrim($ligne, "\r\n");
                if ($instruction === '') {
                    if (str_starts_with($ligne, self::MARQUE_VERIFICATION)) {
                        $attendu = json_decode(substr($ligne, strlen(self::MARQUE_VERIFICATION)), true);
                    }
                    if ($ligne === '' || str_starts_with($ligne, '--') || str_starts_with($ligne, '#')) {
                        continue;
                    }
                }
                $instruction .= ($instruction === '' ? '' : "\n") . $ligne;
                if (str_ends_with($ligne, ';')) {
                    try {
                        $pdo->exec($instruction);
                    } catch (PDOException $e) {
                        throw new RuntimeException("La restauration a échoué à la ligne $numero : " . $e->getMessage());
                    }
                    $instruction = '';
                }
            }
            if (trim($instruction) !== '') {
                throw new RuntimeException('Fichier de sauvegarde tronqué : la dernière instruction est incomplète.');
            }
            return is_array($attendu) ? $attendu : null;
        } finally {
            gzclose($gz);
        }
    }

    /** Nombre de lignes de chaque table d'une base : [table => lignes]. */
    public static function compterLignes(string $base): array {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $base)) {
            throw new RuntimeException("Nom de base invalide : $base");
        }
        $db = config('db');
        $pdo = new PDO("mysql:host={$db['hote']};dbname=$base;charset=utf8mb4", $db['utilisateur'], $db['mot_de_passe'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $comptes = [];
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0) as $table) {
            $comptes[$table] = (int) $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $table) . '`')->fetchColumn();
        }
        ksort($comptes);
        return $comptes;
    }

    /**
     * Compare la base restaurée à ce que la sauvegarde annonçait. $attendu : contenu de la ligne de vérification, ou null
     * (sauvegarde venue d'ailleurs : on ne peut que compter).
     * Renvoie ['tables' => [table => lignes trouvées], 'attendu' => [table => lignes]|null, 'ecarts' => [table => [attendu|null, trouvé|null]],
     *          'conforme' => bool|null (null : rien à comparer), 'date' => date de la sauvegarde|null].
     */
    public static function verifier(string $base, ?array $attendu): array {
        $trouve = self::compterLignes($base);
        $prevu = is_array($attendu['tables'] ?? null) ? $attendu['tables'] : null;
        $ecarts = [];
        if ($prevu !== null) {
            foreach ($prevu as $table => $lignes) {
                if (!array_key_exists($table, $trouve) || (int) $trouve[$table] !== (int) $lignes) {
                    $ecarts[$table] = [(int) $lignes, $trouve[$table] ?? null];
                }
            }
            foreach (array_diff_key($trouve, $prevu) as $table => $lignes) {
                $ecarts[$table] = [null, $lignes];   // table présente dans la base mais absente de la sauvegarde
            }
        }
        return ['tables' => $trouve, 'attendu' => $prevu, 'ecarts' => $ecarts, 'conforme' => $prevu === null ? null : !$ecarts,
                'date' => $attendu['date'] ?? null];
    }

    // ------------------------------------------------------------------ Programmes mysqldump / mysql

    /**
     * Chemin de 'mysqldump' ou de 'mysql' : celui de la configuration, sinon le PATH, XAMPP ou /usr/bin.
     * null s'il est introuvable ou si l'hébergeur interdit de lancer un programme (proc_open) : le repli PHP prend le relais.
     */
    public static function programme(string $nom): ?string {
        if (!function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return null;
        }
        $regle = (string) config($nom);
        $autres = $nom === 'mysqldump' ? ['mysqldump', 'mariadb-dump'] : ['mysql', 'mariadb'];
        $candidats = $regle !== '' ? [$regle] : $autres;
        if ($regle === '') {
            foreach ($autres as $programme) {
                $candidats[] = 'C:/xampp/mysql/bin/' . $programme . '.exe';
                $candidats[] = '/usr/bin/' . $programme;
                $candidats[] = '/usr/local/bin/' . $programme;
                $candidats[] = '/opt/lampp/bin/' . $programme;
            }
        }
        foreach ($candidats as $candidat) {
            // Un chemin complet doit exister ; un simple nom est essayé tel quel (recherche dans le PATH).
            if (preg_match('#[/\\\\]#', $candidat) && !is_file($candidat)) {
                continue;
            }
            $processus = @proc_open([$candidat, '--version'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
            if (!is_resource($processus)) {
                continue;
            }
            fclose($tubes[0]);
            stream_get_contents($tubes[1]);
            stream_get_contents($tubes[2]);
            fclose($tubes[1]);
            fclose($tubes[2]);
            if (proc_close($processus) === 0) {
                return $candidat;
            }
        }
        return null;
    }

    /** Fichier d'options temporaire ([client] user, password, host), lisible par le seul compte qui lance le script. */
    private static function fichierOptions(): string {
        $db = config('db');
        $chemin = tempnam(sys_get_temp_dir(), 'dkn');
        @chmod($chemin, 0600);
        $citer = fn($valeur) => '"' . addcslashes((string) $valeur, "\\\"") . '"';
        file_put_contents($chemin, "[client]\nuser=" . $citer($db['utilisateur']) . "\npassword=" . $citer($db['mot_de_passe'])
                                 . "\nhost=" . $citer($db['hote']) . "\n");
        return $chemin;
    }

    // ------------------------------------------------------------------ Archive des fichiers déposés (tar + gzip, sans dépendance)

    /**
     * Archive tout un dossier en .tar.gz (format ustar, lisible par « tar -xzf » partout). Renvoie le nombre de fichiers.
     * Les chemins sont relatifs au dossier archivé (« b3/ab12….jpg »).
     */
    public static function archiverDossier(string $source, string $archive): int {
        $source = rtrim(str_replace('\\', '/', (string) realpath($source)), '/');
        if ($source === '' || !is_dir($source)) {
            throw new RuntimeException('Dossier à archiver introuvable.');
        }
        $gz = gzopen($archive . '.partiel', 'wb6');
        if (!$gz) {
            throw new RuntimeException("Impossible d'écrire $archive");
        }
        $n = 0;
        try {
            $parcours = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
            foreach ($parcours as $element) {
                if (!$element->isFile()) {
                    continue;
                }
                $chemin = str_replace('\\', '/', $element->getPathname());
                $relatif = ltrim(substr($chemin, strlen($source)), '/');
                $taille = (int) $element->getSize();
                gzwrite($gz, self::enteteTar($relatif, $taille, (int) $element->getMTime()));
                $flux = fopen($chemin, 'rb');
                if (!$flux) {
                    throw new RuntimeException("Fichier illisible : $relatif");
                }
                $ecrit = 0;
                while (!feof($flux)) {
                    $bloc = (string) fread($flux, 1048576);
                    $ecrit += strlen($bloc);
                    gzwrite($gz, $bloc);
                }
                fclose($flux);
                if ($ecrit !== $taille) {
                    throw new RuntimeException("Le fichier $relatif a changé pendant l'archivage : relancez la sauvegarde.");
                }
                if ($taille % 512 !== 0) {
                    gzwrite($gz, str_repeat("\0", 512 - $taille % 512));
                }
                $n++;
            }
            gzwrite($gz, str_repeat("\0", 1024));   // fin d'archive : deux blocs vides
        } catch (Throwable $e) {
            gzclose($gz);
            @unlink($archive . '.partiel');
            throw $e;
        }
        gzclose($gz);
        if (!rename($archive . '.partiel', $archive)) {
            throw new RuntimeException("Impossible de finaliser $archive");
        }
        return $n;
    }

    private static function enteteTar(string $nom, int $taille, int $date): string {
        $prefixe = '';
        if (strlen($nom) > 100) {
            // Nom long : le début du chemin va dans le champ « prefix » (155 octets), coupé sur un « / ».
            $coupe = strrpos(substr($nom, 0, 156), '/');
            if ($coupe === false || strlen($nom) - $coupe - 1 > 100) {
                throw new RuntimeException("Chemin trop long pour l'archive : $nom");
            }
            $prefixe = substr($nom, 0, $coupe);
            $nom = substr($nom, $coupe + 1);
        }
        $entete = pack('a100a8a8a8a12a12', $nom, '0000644', '0000000', '0000000', sprintf('%011o', $taille), sprintf('%011o', $date))
                . '        ' . '0' . pack('a100a6a2a32a32a8a8a155a12', '', 'ustar', '00', '', '', '0000000', '0000000', $prefixe, '');
        $somme = 0;
        for ($i = 0; $i < 512; $i++) {
            $somme += ord($entete[$i]);
        }
        return substr_replace($entete, sprintf('%06o', $somme) . "\0 ", 148, 8);
    }

    /**
     * Seuls noms que l'application écrit dans le dossier des fichiers déposés : « b<boutique>/<32 caractères
     * hexadécimaux>.<jpg|png|webp|pdf> » (Depot) et le .htaccess de la racine. Une archive restaurée n'y dépose rien d'autre :
     * ni script, ni .htaccess de sous-dossier, ni fichier d'un autre type, même si elle a été retouchée.
     */
    const NOMS_ARCHIVE = '#^(?:\.htaccess|b[0-9]+/[a-f0-9]{32}\.(?:jpg|png|webp|pdf))$#';

    /**
     * Extrait une archive .tar.gz produite par archiverDossier() dans $destination (créé au besoin).
     * Refuse tout chemin qui sortirait du dossier de destination (l'extraction s'arrête). N'écrit que les fichiers dont
     * le nom est de la forme NOMS_ARCHIVE : tout autre nom est ignoré, et compté dans $ignores pour le compte rendu.
     * Renvoie le nombre de fichiers écrits.
     */
    public static function extraireArchive(string $archive, string $destination, ?int &$ignores = null): int {
        $ignores = 0;
        $gz = @gzopen($archive, 'rb');
        if (!$gz) {
            throw new RuntimeException("Archive illisible : $archive");
        }
        $destination = rtrim(str_replace('\\', '/', $destination), '/');
        if (!is_dir($destination) && !@mkdir($destination, 0750, true)) {
            gzclose($gz);
            throw new RuntimeException("Impossible de créer $destination");
        }
        $n = 0;
        try {
            while (true) {
                $entete = (string) gzread($gz, 512);
                if (strlen($entete) < 512 || trim($entete, "\0") === '') {
                    break;
                }
                $champs = unpack('a100nom/a8mode/a8uid/a8gid/a12taille/a12date/a8somme/a1type/a100lien/a6magie/a2version/a32u/a32g/a8ma/a8mi/a155prefixe', $entete);
                $somme = 0;
                for ($i = 0; $i < 512; $i++) {
                    $somme += ($i >= 148 && $i < 156) ? 32 : ord($entete[$i]);
                }
                // Seuls les chiffres octaux sont lus : un en-tête abîmé ne doit produire qu'un refus net.
                $octal = fn(string $champ): int => (int) octdec(preg_replace('/[^0-7]/', '', $champ));
                if ($somme !== $octal($champs['somme'])) {
                    throw new RuntimeException('Archive endommagée (somme de contrôle incorrecte).');
                }
                $nom = rtrim($champs['nom'], "\0");
                if (rtrim($champs['prefixe'], "\0") !== '') {
                    $nom = rtrim($champs['prefixe'], "\0") . '/' . $nom;
                }
                $nom = str_replace('\\', '/', $nom);
                $taille = $octal($champs['taille']);
                $blocs = (int) ceil($taille / 512) * 512;
                $type = $champs['type'];
                if ($type !== '0' && $type !== "\0" && $type !== '') {
                    // Dossier, lien… : rien à écrire (les dossiers sont créés avec leurs fichiers), on saute le contenu.
                    for ($reste = $blocs; $reste > 0; $reste -= 1048576) {
                        gzread($gz, min(1048576, $reste));
                    }
                    continue;
                }
                if ($nom === '' || $nom[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $nom) || preg_match('/^[A-Za-z]:/', $nom) || str_contains($nom, "\0")) {
                    throw new RuntimeException("Chemin refusé dans l'archive : $nom");
                }
                if (!preg_match(self::NOMS_ARCHIVE, $nom)) {
                    // Nom que l'application n'écrit jamais : son contenu est sauté, rien n'est créé.
                    for ($reste = $blocs; $reste > 0; $reste -= 1048576) {
                        gzread($gz, min(1048576, $reste));
                    }
                    $ignores++;
                    continue;
                }
                $cible = $destination . '/' . $nom;
                if (!is_dir(dirname($cible)) && !@mkdir(dirname($cible), 0750, true)) {
                    throw new RuntimeException('Impossible de créer ' . dirname($cible));
                }
                $flux = fopen($cible, 'wb');
                if (!$flux) {
                    throw new RuntimeException("Impossible d'écrire $cible");
                }
                for ($reste = $taille; $reste > 0;) {
                    $bloc = (string) gzread($gz, min(1048576, $reste));
                    if ($bloc === '') {
                        fclose($flux);
                        throw new RuntimeException('Archive tronquée.');
                    }
                    fwrite($flux, $bloc);
                    $reste -= strlen($bloc);
                }
                fclose($flux);
                if ($blocs > $taille) {
                    gzread($gz, $blocs - $taille);
                }
                $n++;
            }
        } finally {
            gzclose($gz);
        }
        return $n;
    }

    // ------------------------------------------------------------------ Portabilité : les données d'UNE boutique

    /**
     * Écrit dans $flux (php://output, php://memory…) toutes les données de la boutique en cours, en JSON :
     * chaque table portant boutique_id (filtrée sur cette boutique), la ligne de la boutique elle-même, et les tables
     * filles sans boutique_id, rattachées par leurs clés étrangères (lignes de réception, d'inventaire, de retour,
     * événements de livraison…). Les tables sont découvertes dans la base : celle qu'un module ajoute est exportée d'office.
     * Jamais exportés : les mots de passe (COLONNES_SECRETES), les tables sans lien avec une boutique (essais de connexion).
     * Les fichiers déposés (photos, justificatifs) ne sont pas dans le JSON : seule leur liste (pieces_jointes) y figure.
     * Renvoie [table => nombre de lignes].
     */
    public static function exporterBoutique($flux): array {
        $boutique_id = boutique_id();
        $boutique = Boutique::trouver($boutique_id);

        // Colonnes de chaque table.
        $colonnes = [];
        $st = bdd()->query("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION");
        foreach ($st->fetchAll() as $ligne) {
            $colonnes[$ligne['t']][] = $ligne['c'];
        }
        $st = bdd()->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'");
        $colonnes = array_intersect_key($colonnes, array_flip($st->fetchAll(PDO::FETCH_COLUMN, 0)));

        // Condition de chaque table : la boutique elle-même, puis tout ce qui porte boutique_id.
        $conditions = [];
        foreach ($colonnes as $table => $liste) {
            if ($table === 'boutiques') {
                $conditions[$table] = '`id` = ?';
            } elseif (in_array('boutique_id', $liste, true)) {
                $conditions[$table] = '`boutique_id` = ?';
            }
        }
        // Tables filles : rattachées, de proche en proche, à une table déjà filtrée par une clé étrangère.
        $liens = bdd()->query("SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc
                               FROM information_schema.KEY_COLUMN_USAGE
                               WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
                               ORDER BY TABLE_NAME, CONSTRAINT_NAME")->fetchAll();
        do {
            $ajout = false;
            foreach ($liens as $lien) {
                if (!isset($conditions[$lien['t']]) && isset($conditions[$lien['rt']]) && isset($colonnes[$lien['t']])) {
                    $conditions[$lien['t']] = "`{$lien['c']}` IN (SELECT `{$lien['rc']}` FROM `{$lien['rt']}` WHERE {$conditions[$lien['rt']]})";
                    $ajout = true;
                }
            }
        } while ($ajout);
        ksort($conditions);

        $options = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        fwrite($flux, '{' . '"format":"dukani-boutique-1","application":' . json_encode((string) config('app_nom'), $options)
                    . ',"exporte_le":' . json_encode(date('c')) . ',"boutique":' . json_encode(['id' => $boutique_id, 'nom' => $boutique['nom'] ?? ''], $options)
                    . ',"remarques":' . json_encode(['Les mots de passe des comptes ne sont jamais exportés.',
                        'Les fichiers déposés (photos, justificatifs) ne sont pas inclus : la table pieces_jointes en donne la liste.',
                        'Montants : dans la devise de chaque ligne ; taux = francs congolais pour 1 dollar au jour de l\'opération.'], $options)
                    . ',"tables":{');
        $comptes = [];
        $premiere = true;
        foreach ($conditions as $table => $condition) {
            $visibles = array_values(array_diff($colonnes[$table], self::COLONNES_SECRETES));
            $tri = in_array('id', $visibles, true) ? ' ORDER BY `id`' : '';
            $st = bdd()->prepare('SELECT ' . implode(', ', array_map(fn($c) => "`$c`", $visibles)) . " FROM `$table` WHERE $condition$tri");
            $st->execute([$boutique_id]);
            fwrite($flux, ($premiere ? '' : ',') . json_encode($table) . ':[');
            $premiere = false;
            $comptes[$table] = 0;
            while (($ligne = $st->fetch()) !== false) {
                fwrite($flux, ($comptes[$table] ? ',' : '') . "\n" . json_encode($ligne, $options | JSON_INVALID_UTF8_SUBSTITUTE));
                $comptes[$table]++;
            }
            fwrite($flux, ($comptes[$table] ? "\n" : '') . ']');
        }
        fwrite($flux, '},"lignes":' . json_encode($comptes) . '}' . "\n");
        return $comptes;
    }
}

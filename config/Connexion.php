<?php
class Connexion {
    private static $instance = null;
    private $pdo = null;

    private function __construct() {
        $db = config('db');
        $dsn = "mysql:host={$db['hote']};dbname={$db['nom']};charset=utf8mb4";
        try {
            $this->pdo = new PDO($dsn, $db['utilisateur'], $db['mot_de_passe'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // NOW() et CURRENT_TIMESTAMP suivent le fuseau du site (config 'fuseau'), pas celui du serveur MariaDB.
            // Décalage numérique : les fuseaux nommés ne sont pas chargés sur tous les serveurs.
            $decalage = (new DateTimeImmutable('now', new DateTimeZone(config('fuseau'))))->format('P');
            $this->pdo->exec("SET time_zone = '$decalage'");
        } catch (PDOException $e) {
            error_log('Connexion BDD : ' . $e->getMessage());
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, "Connexion à la base impossible : " . $e->getMessage() . "\n");
                exit(1);
            }
            http_response_code(503);
            die('Service momentanément indisponible. Veuillez réessayer dans quelques minutes.');
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getPDO() {
        return $this->pdo;
    }
}

function bdd(): PDO {
    return Connexion::getInstance()->getPDO();
}

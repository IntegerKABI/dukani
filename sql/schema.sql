-- Dukani — schéma de la base de données (version 1, 13/11/2026)
-- Installation : php scripts/installer.php (crée la base du nom de la configuration puis exécute ce fichier).
-- Rejouable sans perte : uniquement des CREATE TABLE IF NOT EXISTS et, en fin de fichier, des ALTER … IF NOT EXISTS.
--
-- Règles communes à toutes les tables :
--   * boutique_id : chaque ligne appartient à UNE boutique (SaaS multi-boutiques) ; toute requête filtre dessus.
--   * Montants en DECIMAL(14,2) avec leur devise ('USD' ou 'CDF') et le taux du jour de l'opération
--     (taux = nombre de francs congolais pour 1 dollar), conservé pour les rapports.
--   * Les marchandises (stock_mouvements) et l'argent (caisse_mouvements) sont deux journaux distincts, tous deux
--     reliés à l'opération d'origine (origine, origine_id) et protégés contre les doublons par une clé unique (cle).

CREATE DATABASE IF NOT EXISTS dukani CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dukani;

-- ------------------------------------------------------------------ Boutiques et comptes

CREATE TABLE IF NOT EXISTS boutiques (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL DEFAULT '',
    adresse VARCHAR(255) NOT NULL DEFAULT '',
    ville VARCHAR(80) NOT NULL DEFAULT '',
    devise_principale ENUM('USD','CDF') NOT NULL DEFAULT 'USD',   -- devise des prix du catalogue et des rapports
    taux_usd_cdf DECIMAL(12,4) NOT NULL DEFAULT 2800,             -- taux du jour proposé à la saisie
    methode_cout ENUM('cmup') NOT NULL DEFAULT 'cmup',            -- coût moyen unitaire pondéré
    repartition_frais ENUM('valeur','quantite') NOT NULL DEFAULT 'valeur',  -- méthode par défaut des frais d'approvisionnement
    remise_max_vendeur DECIMAL(5,2) NOT NULL DEFAULT 0,           -- remise maximale (%) sans la permission remises.accorder
    mentions_recu VARCHAR(255) NOT NULL DEFAULT '',               -- RCCM, Id. nat., message de bas de reçu
    statut ENUM('active','suspendue') NOT NULL DEFAULT 'active',
    demo TINYINT(1) NOT NULL DEFAULT 0,                           -- boutique de démonstration (données fictives)
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NULL,                               -- NULL : administrateur de la plateforme
    nom_complet VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL UNIQUE,                       -- format international sans « + », ex. 243976526633
    email VARCHAR(150) NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    mdp_provisoire TINYINT(1) NOT NULL DEFAULT 0,                -- mot de passe donné par un administrateur : à changer à la première connexion
    roles SET('admin','gerant','vendeur','magasinier','livreur') NOT NULL DEFAULT '',   -- une personne peut cumuler
    plateforme TINYINT(1) NOT NULL DEFAULT 0,                    -- administrateur de la plateforme SaaS
    actif TINYINT(1) NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    derniere_connexion DATETIME NULL,
    INDEX idx_utilisateur_boutique (boutique_id),
    CONSTRAINT fk_utilisateur_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Essais limités (connexion, inscription) : voir models/Limiteur.php
CREATE TABLE IF NOT EXISTS tentatives (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cle CHAR(64) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tentative (cle, cree_le),
    INDEX idx_tentative_date (cree_le)
) ENGINE=InnoDB;

-- Jeton unique de chaque formulaire sensible : un double clic ou une nouvelle tentative réseau renvoie le même jeton,
-- refusé la seconde fois (models/Operation.php).
CREATE TABLE IF NOT EXISTS jetons_operation (
    jeton CHAR(32) NOT NULL PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    utilisateur_id INT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    reference VARCHAR(60) NULL,                                  -- identifiant de ce que l'opération a créé
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_jeton_date (cree_le)
) ENGINE=InnoDB;

-- Journal des modifications sensibles (models/Journal.php)
CREATE TABLE IF NOT EXISTS journal (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NULL,
    utilisateur_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,                                 -- ex. 'vente.annuler', 'prix.modifier'
    objet VARCHAR(40) NOT NULL DEFAULT '',                       -- ex. 'vente', 'variante'
    objet_id INT UNSIGNED NULL,
    details TEXT NULL,                                           -- JSON : avant / après, motif
    ip VARCHAR(45) NOT NULL DEFAULT '',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_journal (boutique_id, cree_le),
    INDEX idx_journal_objet (boutique_id, objet, objet_id)
) ENGINE=InnoDB;

-- Numérotation continue par boutique, série et année (models/Numero.php) : V-2026-00012, A-2026-00003…
CREATE TABLE IF NOT EXISTS compteurs (
    boutique_id INT UNSIGNED NOT NULL,
    serie VARCHAR(4) NOT NULL,
    annee SMALLINT UNSIGNED NOT NULL,
    dernier INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (boutique_id, serie, annee)
) ENGINE=InnoDB;

-- Photos d'articles et justificatifs (factures, reçus, preuves de remise), rangés hors du web (core/Depot.php)
CREATE TABLE IF NOT EXISTS pieces_jointes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    objet ENUM('article','appro','depense','caisse','remuneration','avance','livraison','agent') NOT NULL,
    objet_id INT UNSIGNED NOT NULL,
    fichier VARCHAR(120) NOT NULL,                               -- nom aléatoire sur le disque
    nom_origine VARCHAR(200) NOT NULL DEFAULT '',
    type_mime VARCHAR(60) NOT NULL,
    taille INT UNSIGNED NOT NULL,
    ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_piece (boutique_id, objet, objet_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Trésorerie (comptes et caisses)

CREATE TABLE IF NOT EXISTS caisses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    nom VARCHAR(80) NOT NULL,
    type ENUM('caisse','mobile_money','banque') NOT NULL DEFAULT 'caisse',
    devise ENUM('USD','CDF') NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_caisse (boutique_id, nom),
    CONSTRAINT fk_caisse_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS caisse_clotures (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    caisse_id INT UNSIGNED NOT NULL,
    date_cloture DATE NOT NULL,
    solde_theorique DECIMAL(14,2) NOT NULL,
    montant_compte DECIMAL(14,2) NOT NULL,
    ecart DECIMAL(14,2) NOT NULL,                                -- compté − théorique
    justification VARCHAR(255) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cloture (caisse_id, date_cloture),
    INDEX idx_cloture_boutique (boutique_id, date_cloture),
    CONSTRAINT fk_cloture_caisse FOREIGN KEY (caisse_id) REFERENCES caisses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Journal unique de l'argent : TOUT encaissement ou décaissement d'une caisse passe par ici, une seule fois
-- (models/Tresorerie.php). Jamais modifié ni supprimé : une erreur se corrige par un mouvement inverse.
CREATE TABLE IF NOT EXISTS caisse_mouvements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    caisse_id INT UNSIGNED NOT NULL,
    sens ENUM('entree','sortie') NOT NULL,
    montant DECIMAL(14,2) NOT NULL,                              -- toujours positif, dans la devise de la caisse
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    nature ENUM('solde_initial','vente','remboursement_client','reversement_livreur','achat','depense',
                'remuneration','avance_agent','apport','retrait','transfert','ecart_cloture') NOT NULL,
    origine VARCHAR(30) NOT NULL DEFAULT '',                     -- 'paiement', 'appro', 'depense', 'remuneration', 'avance', 'reversement', 'cloture', 'manuel'
    origine_id INT UNSIGNED NULL,
    motif VARCHAR(255) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,
    date_operation DATETIME NOT NULL,
    cle VARCHAR(80) NULL,                                        -- ex. 'paiement:55' : interdit un second mouvement pour la même opération
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mouvement_caisse (boutique_id, cle),
    INDEX idx_mouvement_caisse (caisse_id, date_operation),
    INDEX idx_mouvement_origine (boutique_id, origine, origine_id),
    INDEX idx_mouvement_nature (boutique_id, nature, date_operation),
    CONSTRAINT fk_mouvement_caisse FOREIGN KEY (caisse_id) REFERENCES caisses(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Catalogue

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    nom VARCHAR(80) NOT NULL,
    UNIQUE KEY uq_categorie (boutique_id, nom),
    CONSTRAINT fk_categorie_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS articles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    reference VARCHAR(40) NOT NULL,                              -- référence unique dans la boutique
    designation VARCHAR(150) NOT NULL,
    categorie_id INT UNSIGNED NULL,
    modele VARCHAR(80) NOT NULL DEFAULT '',
    description VARCHAR(500) NOT NULL DEFAULT '',
    archive TINYINT(1) NOT NULL DEFAULT 0,                       -- un article déjà utilisé est archivé, jamais supprimé
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_article_reference (boutique_id, reference),
    INDEX idx_article_designation (boutique_id, designation),
    CONSTRAINT fk_article_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE,
    CONSTRAINT fk_article_categorie FOREIGN KEY (categorie_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Chaque variante (« Chemise blanche — taille M ») a son propre stock. Les prix sont dans la devise principale de la boutique.
-- stock_physique et stock_reserve ne sont modifiés QUE par models/Stock.php, dans la même transaction que le mouvement.
-- Stock disponible = stock_physique − stock_reserve.
CREATE TABLE IF NOT EXISTS variantes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    article_id INT UNSIGNED NOT NULL,
    taille VARCHAR(30) NOT NULL DEFAULT '',
    couleur VARCHAR(40) NOT NULL DEFAULT '',
    code_barres VARCHAR(40) NULL,
    prix_achat DECIMAL(14,2) NOT NULL DEFAULT 0,                 -- dernier prix d'achat indicatif
    prix_vente DECIMAL(14,2) NOT NULL DEFAULT 0,
    seuil_alerte INT NOT NULL DEFAULT 0,
    stock_physique INT NOT NULL DEFAULT 0,
    stock_reserve INT NOT NULL DEFAULT 0,
    cout_revient DECIMAL(14,4) NOT NULL DEFAULT 0,               -- coût moyen pondéré, frais d'approvisionnement compris
    archive TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_variante (article_id, taille, couleur),
    UNIQUE KEY uq_variante_code (boutique_id, code_barres),
    INDEX idx_variante_boutique (boutique_id, archive),
    CONSTRAINT fk_variante_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
    CONSTRAINT ck_variante_stock CHECK (stock_reserve >= 0 AND stock_physique >= stock_reserve)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fournisseurs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL DEFAULT '',
    adresse VARCHAR(255) NOT NULL DEFAULT '',
    notes VARCHAR(500) NOT NULL DEFAULT '',
    archive TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_fournisseur (boutique_id, nom),
    CONSTRAINT fk_fournisseur_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL DEFAULT '',                   -- format 243XXXXXXXXX
    email VARCHAR(150) NOT NULL DEFAULT '',
    adresse VARCHAR(255) NOT NULL DEFAULT '',
    commune VARCHAR(80) NOT NULL DEFAULT '',
    quartier VARCHAR(80) NOT NULL DEFAULT '',
    repere VARCHAR(255) NOT NULL DEFAULT '',
    notes VARCHAR(500) NOT NULL DEFAULT '',
    archive TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_client (boutique_id, nom),
    INDEX idx_client_telephone (boutique_id, telephone),
    CONSTRAINT fk_client_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Agents (personnel) et rémunérations

CREATE TABLE IF NOT EXISTS agents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    utilisateur_id INT UNSIGNED NULL,                            -- compte de connexion de l'agent, s'il en a un
    nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL DEFAULT '',
    fonction VARCHAR(80) NOT NULL DEFAULT '',
    remuneration_convenue DECIMAL(14,2) NOT NULL DEFAULT 0,
    devise ENUM('USD','CDF') NOT NULL DEFAULT 'USD',
    periodicite ENUM('mensuelle','hebdomadaire','journaliere','a_la_tache') NOT NULL DEFAULT 'mensuelle',
    actif TINYINT(1) NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_agent (boutique_id, actif),
    CONSTRAINT fk_agent_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE,
    CONSTRAINT fk_agent_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Charge constatée pour une période. Reste à payer = total_du − avances imputées − montant_paye.
-- total_du = base + primes + commissions − retenues.
CREATE TABLE IF NOT EXISTS remunerations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    agent_id INT UNSIGNED NOT NULL,
    periode VARCHAR(20) NOT NULL,                                -- '2026-11' (mois), '2026-S46' (semaine) ou libellé court
    date_debut DATE NULL,
    date_fin DATE NULL,
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    base DECIMAL(14,2) NOT NULL DEFAULT 0,
    primes DECIMAL(14,2) NOT NULL DEFAULT 0,
    commissions DECIMAL(14,2) NOT NULL DEFAULT 0,
    retenues DECIMAL(14,2) NOT NULL DEFAULT 0,
    total_du DECIMAL(14,2) NOT NULL DEFAULT 0,
    avances_deduites DECIMAL(14,2) NOT NULL DEFAULT 0,           -- somme des avances imputées (déjà décaissées)
    montant_paye DECIMAL(14,2) NOT NULL DEFAULT 0,               -- somme des règlements (caisse_mouvements nature 'remuneration')
    statut ENUM('a_payer','partiel','payee') NOT NULL DEFAULT 'a_payer',
    notes VARCHAR(500) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_remuneration (agent_id, periode),
    INDEX idx_remuneration (boutique_id, statut),
    CONSTRAINT fk_remuneration_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Avance versée à un agent : UN décaissement au moment de l'avance (caisse_mouvements nature 'avance_agent',
-- cle 'avance:<id>'), puis imputation sur une rémunération sans nouveau décaissement.
CREATE TABLE IF NOT EXISTS agent_avances (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    agent_id INT UNSIGNED NOT NULL,
    date_avance DATE NOT NULL,
    montant DECIMAL(14,2) NOT NULL,
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    motif VARCHAR(255) NOT NULL DEFAULT '',
    remuneration_id INT UNSIGNED NULL,                           -- rémunération sur laquelle l'avance est imputée
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_avance (boutique_id, agent_id),
    CONSTRAINT fk_avance_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE,
    CONSTRAINT fk_avance_remuneration FOREIGN KEY (remuneration_id) REFERENCES remunerations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Approvisionnements

-- Reste dû au fournisseur = total_articles − total_refuse + total_frais − montant_paye (ce qui est refusé au contrôle
-- n'est pas dû ; négatif : avoir chez le fournisseur). Les règlements sont des caisse_mouvements (nature 'achat', origine 'appro').
CREATE TABLE IF NOT EXISTS appros (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    numero VARCHAR(20) NOT NULL,                                 -- A-2026-00001
    date_achat DATE NOT NULL,
    fournisseur_id INT UNSIGNED NULL,
    acheteur_id INT UNSIGNED NULL,                               -- agent acheteur (table agents)
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    statut ENUM('brouillon','achete','en_acheminement','recu_partiel','recu_total','annule') NOT NULL DEFAULT 'brouillon',
    methode_repartition ENUM('valeur','quantite') NOT NULL DEFAULT 'valeur',   -- répartition des frais sur les articles
    total_articles DECIMAL(14,2) NOT NULL DEFAULT 0,
    total_frais DECIMAL(14,2) NOT NULL DEFAULT 0,
    total_refuse DECIMAL(14,2) NOT NULL DEFAULT 0,               -- valeur des articles refusés au contrôle (Σ quantite_refusee × prix_unitaire), devise de l'achat
    montant_paye DECIMAL(14,2) NOT NULL DEFAULT 0,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_appro_numero (boutique_id, numero),
    INDEX idx_appro (boutique_id, statut, date_achat),
    CONSTRAINT fk_appro_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE,
    CONSTRAINT fk_appro_fournisseur FOREIGN KEY (fournisseur_id) REFERENCES fournisseurs(id) ON DELETE SET NULL,
    CONSTRAINT fk_appro_acheteur FOREIGN KEY (acheteur_id) REFERENCES agents(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appro_lignes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    appro_id INT UNSIGNED NOT NULL,
    variante_id INT UNSIGNED NOT NULL,
    quantite INT NOT NULL,                                       -- quantité achetée
    prix_unitaire DECIMAL(14,2) NOT NULL,                        -- dans la devise de l'approvisionnement
    quantite_recue INT NOT NULL DEFAULT 0,                       -- reçue ET acceptée : seule celle-ci est entrée en stock
    quantite_refusee INT NOT NULL DEFAULT 0,                     -- reçue mais refusée au contrôle (endommagée, non conforme)
    frais_unitaire DECIMAL(14,4) NOT NULL DEFAULT 0,             -- part des frais répartie sur une unité
    INDEX idx_appro_ligne (appro_id),
    CONSTRAINT fk_appro_ligne FOREIGN KEY (appro_id) REFERENCES appros(id) ON DELETE CASCADE,
    CONSTRAINT fk_appro_ligne_variante FOREIGN KEY (variante_id) REFERENCES variantes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appro_frais (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    appro_id INT UNSIGNED NOT NULL,
    type ENUM('transport','manutention','douane','autre') NOT NULL,
    libelle VARCHAR(150) NOT NULL DEFAULT '',
    montant DECIMAL(14,2) NOT NULL,                              -- dans la devise de l'approvisionnement
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_appro_frais (appro_id),
    CONSTRAINT fk_appro_frais FOREIGN KEY (appro_id) REFERENCES appros(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS receptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    appro_id INT UNSIGNED NOT NULL,
    date_reception DATETIME NOT NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reception (appro_id),
    CONSTRAINT fk_reception_appro FOREIGN KEY (appro_id) REFERENCES appros(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reception_lignes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reception_id INT UNSIGNED NOT NULL,
    appro_ligne_id INT UNSIGNED NOT NULL,
    quantite_acceptee INT NOT NULL DEFAULT 0,                    -- entrée en stock
    quantite_refusee INT NOT NULL DEFAULT 0,
    cout_unitaire DECIMAL(14,4) NOT NULL DEFAULT 0,              -- coût de revient unitaire en devise principale (prix + frais)
    observation VARCHAR(255) NOT NULL DEFAULT '',
    INDEX idx_reception_ligne (reception_id),
    CONSTRAINT fk_reception_ligne FOREIGN KEY (reception_id) REFERENCES receptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_reception_ligne_appro FOREIGN KEY (appro_ligne_id) REFERENCES appro_lignes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Stock

-- Journal unique des marchandises (models/Stock.php). Jamais modifié ni supprimé.
--   quantite     : effet sur le stock physique (+ entrée, − sortie)
--   effet_reserve: effet sur le stock réservé (+ réservation, − libération ou sortie d'une réservation)
CREATE TABLE IF NOT EXISTS stock_mouvements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    variante_id INT UNSIGNED NOT NULL,
    type ENUM('entree','reservation','liberation','sortie','retour','inventaire','perte','dommage','ajustement') NOT NULL,
    quantite INT NOT NULL DEFAULT 0,
    effet_reserve INT NOT NULL DEFAULT 0,
    physique_apres INT NOT NULL,
    reserve_apres INT NOT NULL,
    cout_unitaire DECIMAL(14,4) NULL,                            -- coût de revient unitaire au moment du mouvement
    motif VARCHAR(255) NOT NULL DEFAULT '',
    origine VARCHAR(30) NOT NULL DEFAULT '',                     -- 'reception', 'vente', 'livraison', 'retour', 'inventaire', 'manuel'
    origine_id INT UNSIGNED NULL,
    utilisateur_id INT UNSIGNED NULL,
    cle VARCHAR(80) NULL,                                        -- ex. 'vente-ligne:12:reservation' : pas de double mouvement
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mouvement_stock (boutique_id, cle),
    INDEX idx_mouvement_variante (variante_id, cree_le),
    INDEX idx_mouvement_stock_origine (boutique_id, origine, origine_id),
    INDEX idx_mouvement_stock_date (boutique_id, cree_le),
    CONSTRAINT fk_mouvement_variante FOREIGN KEY (variante_id) REFERENCES variantes(id)
) ENGINE=InnoDB;

-- Inventaire : saisi par le magasinier (brouillon), validé par une personne autorisée (stock.ajuster) avec un motif.
CREATE TABLE IF NOT EXISTS inventaires (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    numero VARCHAR(20) NOT NULL,                                 -- I-2026-00001
    date_inventaire DATE NOT NULL,
    statut ENUM('brouillon','valide','annule') NOT NULL DEFAULT 'brouillon',
    motif VARCHAR(255) NOT NULL DEFAULT '',
    cree_par INT UNSIGNED NULL,
    valide_par INT UNSIGNED NULL,
    valide_le DATETIME NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inventaire_numero (boutique_id, numero),
    CONSTRAINT fk_inventaire_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventaire_lignes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inventaire_id INT UNSIGNED NOT NULL,
    variante_id INT UNSIGNED NOT NULL,
    stock_theorique INT NOT NULL,                                -- stock physique au moment de la saisie
    stock_compte INT NULL,
    UNIQUE KEY uq_inventaire_ligne (inventaire_id, variante_id),
    CONSTRAINT fk_inventaire_ligne FOREIGN KEY (inventaire_id) REFERENCES inventaires(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventaire_ligne_variante FOREIGN KEY (variante_id) REFERENCES variantes(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Ventes, paiements, retours

-- Trois statuts INDÉPENDANTS : commande (statut), paiement (statut_paiement), livraison ou remise (statut_livraison).
-- total = sous_total − remise + frais_livraison.
-- Reste à payer = (total − total_retours) − (montant_encaisse − montant_rembourse) ; négatif = somme à rembourser au client.
CREATE TABLE IF NOT EXISTS ventes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    numero VARCHAR(20) NOT NULL,                                 -- V-2026-00001
    canal ENUM('boutique','telephone','whatsapp','autre') NOT NULL DEFAULT 'boutique',
    mode_remise ENUM('boutique','livraison') NOT NULL DEFAULT 'boutique',
    client_id INT UNSIGNED NULL,
    client_nom VARCHAR(120) NOT NULL DEFAULT '',                 -- copie au moment de la vente
    client_telephone VARCHAR(20) NOT NULL DEFAULT '',
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    sous_total DECIMAL(14,2) NOT NULL DEFAULT 0,
    remise DECIMAL(14,2) NOT NULL DEFAULT 0,
    frais_livraison DECIMAL(14,2) NOT NULL DEFAULT 0,
    total DECIMAL(14,2) NOT NULL DEFAULT 0,
    total_retours DECIMAL(14,2) NOT NULL DEFAULT 0,              -- valeur des articles retournés et contrôlés (vente nette = total − total_retours)
    montant_encaisse DECIMAL(14,2) NOT NULL DEFAULT 0,           -- somme des encaissements, dans la devise de la vente
    montant_rembourse DECIMAL(14,2) NOT NULL DEFAULT 0,          -- somme des remboursements
    statut ENUM('en_attente','confirmee','annulee','cloturee') NOT NULL DEFAULT 'en_attente',
    statut_paiement ENUM('non_paye','partiel','paye','rembourse_partiel','rembourse') NOT NULL DEFAULT 'non_paye',
    statut_livraison ENUM('a_preparer','prete','en_cours','livree','echec','retour') NOT NULL DEFAULT 'a_preparer',
    sortie_le DATETIME NULL,                                     -- sortie physique du stock (remise en boutique ou départ en livraison)
    vendeur_id INT UNSIGNED NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    motif_annulation VARCHAR(255) NOT NULL DEFAULT '',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirme_le DATETIME NULL,
    annule_le DATETIME NULL,
    cloture_le DATETIME NULL,
    UNIQUE KEY uq_vente_numero (boutique_id, numero),
    INDEX idx_vente (boutique_id, statut, cree_le),
    INDEX idx_vente_client (boutique_id, client_id),
    INDEX idx_vente_paiement (boutique_id, statut_paiement),
    CONSTRAINT fk_vente_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE,
    CONSTRAINT fk_vente_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vente_lignes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    vente_id INT UNSIGNED NOT NULL,
    variante_id INT UNSIGNED NOT NULL,
    designation VARCHAR(220) NOT NULL,                           -- copie : « Chemise blanche — M / Blanc »
    quantite INT NOT NULL,
    prix_unitaire DECIMAL(14,2) NOT NULL,                        -- dans la devise de la vente
    cout_unitaire DECIMAL(14,4) NOT NULL DEFAULT 0,              -- coût de revient (devise principale) figé à la sortie du stock
    quantite_reservee INT NOT NULL DEFAULT 0,
    quantite_sortie INT NOT NULL DEFAULT 0,
    quantite_retournee INT NOT NULL DEFAULT 0,                   -- retournée ET réintégrée ou constatée endommagée
    INDEX idx_vente_ligne (vente_id),
    INDEX idx_vente_ligne_variante (boutique_id, variante_id),
    CONSTRAINT fk_vente_ligne FOREIGN KEY (vente_id) REFERENCES ventes(id) ON DELETE CASCADE,
    CONSTRAINT fk_vente_ligne_variante FOREIGN KEY (variante_id) REFERENCES variantes(id)
) ENGINE=InnoDB;

-- Encaissements et remboursements d'une vente. Un paiement reçu en caisse crée UN caisse_mouvement (cle 'paiement:<id>').
-- Un paiement reçu par un livreur (recu_par = 'livreur') n'entre en caisse qu'au reversement.
CREATE TABLE IF NOT EXISTS paiements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    vente_id INT UNSIGNED NOT NULL,
    sens ENUM('encaissement','remboursement') NOT NULL DEFAULT 'encaissement',
    montant DECIMAL(14,2) NOT NULL,                              -- dans la devise du paiement
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    montant_vente DECIMAL(14,2) NOT NULL,                        -- converti dans la devise de la vente (sert au solde)
    moyen ENUM('especes','mobile_money','virement') NOT NULL DEFAULT 'especes',
    reference VARCHAR(80) NOT NULL DEFAULT '',
    recu_par ENUM('caisse','livreur') NOT NULL DEFAULT 'caisse',
    caisse_id INT UNSIGNED NULL,                                 -- NULL tant que l'argent est chez le livreur
    livreur_id INT UNSIGNED NULL,
    livraison_id INT UNSIGNED NULL,
    utilisateur_id INT UNSIGNED NULL,
    date_paiement DATETIME NOT NULL,
    jeton CHAR(32) NULL UNIQUE,                                  -- jeton du formulaire : seconde ligne de défense contre les doublons
    notes VARCHAR(255) NOT NULL DEFAULT '',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_paiement_vente (vente_id),
    INDEX idx_paiement_date (boutique_id, date_paiement),
    INDEX idx_paiement_livreur (boutique_id, livreur_id),
    CONSTRAINT fk_paiement_vente FOREIGN KEY (vente_id) REFERENCES ventes(id) ON DELETE CASCADE,
    CONSTRAINT fk_paiement_caisse FOREIGN KEY (caisse_id) REFERENCES caisses(id)
) ENGINE=InnoDB;

-- Retour client : déclaré, puis contrôlé. Seules les quantités contrôlées « réintégrées » reviennent en stock.
CREATE TABLE IF NOT EXISTS retours (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    vente_id INT UNSIGNED NOT NULL,
    livraison_id INT UNSIGNED NULL,                              -- retour né d'une livraison échouée ou refusée
    motif VARCHAR(255) NOT NULL DEFAULT '',
    statut ENUM('declare','controle') NOT NULL DEFAULT 'declare',
    declare_par INT UNSIGNED NULL,
    controle_par INT UNSIGNED NULL,
    controle_le DATETIME NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_retour (boutique_id, statut),
    INDEX idx_retour_vente (vente_id),
    CONSTRAINT fk_retour_vente FOREIGN KEY (vente_id) REFERENCES ventes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS retour_lignes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    retour_id INT UNSIGNED NOT NULL,
    vente_ligne_id INT UNSIGNED NOT NULL,
    quantite_declaree INT NOT NULL,
    quantite_reintegree INT NOT NULL DEFAULT 0,                  -- contrôlée, bon état : revient au stock
    quantite_endommagee INT NOT NULL DEFAULT 0,                  -- contrôlée, invendable : ne revient pas au stock
    INDEX idx_retour_ligne (retour_id),
    CONSTRAINT fk_retour_ligne FOREIGN KEY (retour_id) REFERENCES retours(id) ON DELETE CASCADE,
    CONSTRAINT fk_retour_ligne_vente FOREIGN KEY (vente_ligne_id) REFERENCES vente_lignes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Livraisons et reversements

CREATE TABLE IF NOT EXISTS livraisons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    vente_id INT UNSIGNED NOT NULL,
    client_nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(20) NOT NULL,
    adresse VARCHAR(255) NOT NULL DEFAULT '',
    commune VARCHAR(80) NOT NULL DEFAULT '',
    quartier VARCHAR(80) NOT NULL DEFAULT '',
    repere VARCHAR(255) NOT NULL DEFAULT '',
    gps_lat DECIMAL(10,7) NULL,
    gps_lng DECIMAL(10,7) NULL,
    livreur_id INT UNSIGNED NULL,                                -- utilisateur ayant le rôle livreur
    frais DECIMAL(14,2) NOT NULL DEFAULT 0,
    montant_a_encaisser DECIMAL(14,2) NOT NULL DEFAULT 0,        -- dans la devise de la vente
    devise ENUM('USD','CDF') NOT NULL,
    date_prevue DATETIME NULL,
    date_remise DATETIME NULL,
    statut ENUM('a_preparer','prete','en_cours','livree','echec','retour') NOT NULL DEFAULT 'a_preparer',
    code_remise CHAR(6) NOT NULL DEFAULT '',                     -- code communiqué au client, saisi par le livreur à la remise
    preuve_type ENUM('code','signature','photo','autre') NULL,
    preuve_detail VARCHAR(255) NOT NULL DEFAULT '',              -- nom du signataire, observation
    motif_echec VARCHAR(255) NOT NULL DEFAULT '',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_livraison_vente (vente_id),
    INDEX idx_livraison (boutique_id, statut),
    INDEX idx_livraison_livreur (boutique_id, livreur_id, statut),
    CONSTRAINT fk_livraison_vente FOREIGN KEY (vente_id) REFERENCES ventes(id) ON DELETE CASCADE,
    CONSTRAINT fk_livraison_livreur FOREIGN KEY (livreur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Statuts horodatés d'une livraison (le suivi GPS en temps réel est hors version 1).
CREATE TABLE IF NOT EXISTS livraison_evenements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    livraison_id INT UNSIGNED NOT NULL,
    statut VARCHAR(20) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_livraison_evenement (livraison_id, cree_le),
    CONSTRAINT fk_livraison_evenement FOREIGN KEY (livraison_id) REFERENCES livraisons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Argent remis par un livreur à la caisse (caisse_mouvements nature 'reversement_livreur', cle 'reversement:<id>').
-- Reste à reverser d'un livreur, par devise = Σ paiements reçus par lui − Σ reversements.
CREATE TABLE IF NOT EXISTS reversements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    livreur_id INT UNSIGNED NOT NULL,
    montant DECIMAL(14,2) NOT NULL,
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    caisse_id INT UNSIGNED NOT NULL,
    date_reversement DATETIME NOT NULL,
    notes VARCHAR(255) NOT NULL DEFAULT '',
    utilisateur_id INT UNSIGNED NULL,                            -- personne qui reçoit l'argent en caisse
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reversement (boutique_id, livreur_id),
    CONSTRAINT fk_reversement_livreur FOREIGN KEY (livreur_id) REFERENCES utilisateurs(id),
    CONSTRAINT fk_reversement_caisse FOREIGN KEY (caisse_id) REFERENCES caisses(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Dépenses (autres charges)

CREATE TABLE IF NOT EXISTS depense_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    nom VARCHAR(80) NOT NULL,
    UNIQUE KEY uq_depense_categorie (boutique_id, nom),
    CONSTRAINT fk_depense_categorie_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Charge constatée ; ses règlements sont des caisse_mouvements (nature 'depense', origine 'depense').
CREATE TABLE IF NOT EXISTS depenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    boutique_id INT UNSIGNED NOT NULL,
    date_depense DATE NOT NULL,
    beneficiaire VARCHAR(120) NOT NULL DEFAULT '',
    categorie_id INT UNSIGNED NULL,
    motif VARCHAR(255) NOT NULL,
    montant DECIMAL(14,2) NOT NULL,
    devise ENUM('USD','CDF') NOT NULL,
    taux DECIMAL(12,4) NOT NULL,
    montant_paye DECIMAL(14,2) NOT NULL DEFAULT 0,
    statut ENUM('a_payer','partiel','payee','annulee') NOT NULL DEFAULT 'a_payer',
    utilisateur_id INT UNSIGNED NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_depense (boutique_id, date_depense),
    INDEX idx_depense_statut (boutique_id, statut),
    CONSTRAINT fk_depense_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE,
    CONSTRAINT fk_depense_categorie FOREIGN KEY (categorie_id) REFERENCES depense_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Mesure d'audience de la plateforme (models/Visite.php)
-- Sans cookie ni traceur, et sans rien qui permette de retrouver une personne : ni adresse IP, ni navigateur, ni adresse
-- complète des pages. Lue seulement par l'administrateur de la plateforme (page « plateforme-visites »).

-- Un visiteur par jour : empreinte du jour (compte connecté, sinon adresse IP + navigateur) salée par visites_sels.
CREATE TABLE IF NOT EXISTS visites (
    jour DATE NOT NULL,
    visiteur CHAR(32) NOT NULL,                                  -- empreinte, impossible à recalculer une fois le sel du jour détruit
    connecte TINYINT(1) NOT NULL DEFAULT 0,                      -- 1 : compte d'une boutique connecté ; 0 : visiteur du site public
    boutique_id INT UNSIGNED NULL,                               -- boutique du compte connecté (NULL : site public)
    appareil ENUM('mobile','tablette','ordinateur') NOT NULL DEFAULT 'ordinateur',
    provenance VARCHAR(100) NULL,                                -- nom du site d'où arrive la première page du jour (NULL : accès direct)
    pages_vues INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (jour, visiteur),
    INDEX idx_visite_boutique (boutique_id, jour),
    CONSTRAINT fk_visite_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Pages vues par jour, par route (« vente », jamais « vente/12?q=… ») et par espace.
CREATE TABLE IF NOT EXISTS visites_pages (
    jour DATE NOT NULL,
    page VARCHAR(60) NOT NULL,
    espace ENUM('public','application') NOT NULL,
    vues INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (jour, page, espace)
) ENGINE=InnoDB;

-- Sel du jour, tiré au hasard ; celui des jours passés est effacé : leurs empreintes ne peuvent plus être reliées à personne.
CREATE TABLE IF NOT EXISTS visites_sels (
    jour DATE NOT NULL PRIMARY KEY,
    sel CHAR(64) NOT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ Mises à niveau (ALTER … IF NOT EXISTS, sans effet sur une base récente)

-- Mot de passe provisoire (créé ou réinitialisé par un administrateur) : la personne doit le changer à sa première connexion.
ALTER TABLE utilisateurs
    ADD COLUMN IF NOT EXISTS mdp_provisoire TINYINT(1) NOT NULL DEFAULT 0 AFTER mot_de_passe;

-- Valeur des articles refusés au contrôle d'une réception, dans la devise de l'achat : ce qui est refusé n'est pas dû au
-- fournisseur (reste dû = total_articles − total_refuse + total_frais − montant_paye). Tenue à jour par Appro::recevoir.
ALTER TABLE appros ADD COLUMN IF NOT EXISTS total_refuse DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_frais;
-- Base antérieure à cette colonne : les refus déjà enregistrés sont repris des lignes (sans effet quand tout est à jour).
UPDATE appros a
   SET a.total_refuse = (SELECT COALESCE(ROUND(SUM(l.quantite_refusee * l.prix_unitaire), 2), 0) FROM appro_lignes l WHERE l.appro_id = a.id)
 WHERE a.total_refuse = 0 AND EXISTS (SELECT 1 FROM appro_lignes l WHERE l.appro_id = a.id AND l.quantite_refusee > 0);

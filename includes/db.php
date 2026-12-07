<?php
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');

    $pdo->exec("CREATE TABLE IF NOT EXISTS Comptes (
        idCompte INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        typeCompte VARCHAR(20) NOT NULL,
        emailCompte VARCHAR(150) NOT NULL UNIQUE,
        motDePasseCompte VARCHAR(255) NOT NULL,
        CONSTRAINT chk_type_compte CHECK (typeCompte IN ('etudiant','entreprise','ecole'))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS Ecoles (
        idEcole INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        idCompte INT UNSIGNED NOT NULL UNIQUE,
        nomEcole VARCHAR(150) NOT NULL,
        adresseEcole VARCHAR(255) NOT NULL,
        telEcole VARCHAR(20) NULL,
        emailEcole VARCHAR(150) NOT NULL,
        descriptionEcole TEXT NULL,
        CONSTRAINT fk_ecoles_compte FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS Etudiants (
        idEtudiant INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        idCompte INT UNSIGNED NOT NULL UNIQUE,
        idEcole INT UNSIGNED NULL,
        nomEtudiant VARCHAR(100) NOT NULL,
        prenomEtudiant VARCHAR(100) NOT NULL,
        dateNaissance DATE NOT NULL,
        ecoleEtudiant VARCHAR(150) NOT NULL,
        formationEtudiant VARCHAR(150) NOT NULL,
        descriptionEtudiant TEXT NULL,
        cvEtudiant VARCHAR(255) NULL,
        lettreMotivationEtudiant VARCHAR(255) NULL,
        telEtudiant VARCHAR(20) NULL,
        emailEtudiant VARCHAR(150) NOT NULL,
        CONSTRAINT fk_etudiants_compte FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE,
        CONSTRAINT fk_etudiants_ecole FOREIGN KEY (idEcole) REFERENCES Ecoles(idEcole) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS Entreprises (
        idEntreprise INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        idCompte INT UNSIGNED NOT NULL UNIQUE,
        nomEntreprise VARCHAR(150) NOT NULL,
        adresseEntreprise VARCHAR(255) NOT NULL,
        secteurActiviteEntreprise VARCHAR(150) NOT NULL,
        descriptionEntreprise TEXT NULL,
        telEntreprise VARCHAR(20) NULL,
        emailEntreprise VARCHAR(150) NOT NULL,
        CONSTRAINT fk_entreprises_compte FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS Offres (
        idOffre INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        idEntreprise INT UNSIGNED NULL,
        idEcole INT UNSIGNED NULL,
        nomOffre VARCHAR(150) NOT NULL,
        descriptionOffre TEXT NULL,
        typeOffre VARCHAR(20) NOT NULL,
        remunerationOffre INT NOT NULL DEFAULT 0,
        statutOffre VARCHAR(20) NOT NULL DEFAULT 'en_attente',
        dateCreationOffre DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT chk_type_offre CHECK (typeOffre IN ('Stage','Alternance','Emploi')),
        CONSTRAINT fk_offres_entreprise FOREIGN KEY (idEntreprise) REFERENCES Entreprises(idEntreprise) ON DELETE CASCADE,
        CONSTRAINT fk_offres_ecole FOREIGN KEY (idEcole) REFERENCES Ecoles(idEcole) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $colonnesOffres = $pdo->query('SHOW COLUMNS FROM Offres')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('statutOffre', $colonnesOffres, true)) {
        $pdo->exec("ALTER TABLE Offres ADD statutOffre VARCHAR(20) NOT NULL DEFAULT 'validee'");
        $pdo->exec("ALTER TABLE Offres ALTER statutOffre SET DEFAULT 'en_attente'");
    }
    if (!in_array('idEcole', $colonnesOffres, true)) {
        $pdo->exec('ALTER TABLE Offres ADD idEcole INT UNSIGNED NULL');
    }
    if (!in_array('descriptionOffre', $colonnesOffres, true)) {
        $pdo->exec('ALTER TABLE Offres ADD descriptionOffre TEXT NULL AFTER nomOffre');
    }
    if (!in_array('dateCreationOffre', $colonnesOffres, true)) {
        $pdo->exec('ALTER TABLE Offres ADD dateCreationOffre DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    $infoEntreprise = $pdo->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Offres' AND COLUMN_NAME = 'idEntreprise'")->fetchColumn();
    if ($infoEntreprise === 'NO') {
        $pdo->exec('ALTER TABLE Offres MODIFY idEntreprise INT UNSIGNED NULL');
    }
    $fkEcole = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'Offres' AND CONSTRAINT_NAME = 'fk_offres_ecole'")->fetchColumn();
    if (!$fkEcole) {
        $pdo->exec('ALTER TABLE Offres ADD CONSTRAINT fk_offres_ecole FOREIGN KEY (idEcole) REFERENCES Ecoles(idEcole) ON DELETE CASCADE');
    }

    $colonnesEtudiants = $pdo->query('SHOW COLUMNS FROM Etudiants')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('descriptionEtudiant', $colonnesEtudiants, true)) {
        $pdo->exec('ALTER TABLE Etudiants ADD descriptionEtudiant TEXT NULL AFTER formationEtudiant');
    }
    if (!in_array('photoEtudiant', $colonnesEtudiants, true)) {
        $pdo->exec('ALTER TABLE Etudiants ADD photoEtudiant VARCHAR(255) NULL AFTER descriptionEtudiant');
    }
    if (!in_array('lettreMotivationEtudiant', $colonnesEtudiants, true)) {
        $pdo->exec('ALTER TABLE Etudiants ADD lettreMotivationEtudiant VARCHAR(255) NULL AFTER cvEtudiant');
    }
    if (!in_array('profilPublicEtudiant', $colonnesEtudiants, true)) {
        $pdo->exec('ALTER TABLE Etudiants ADD profilPublicEtudiant TINYINT(1) NOT NULL DEFAULT 1');
    }
    if (!in_array('infosPubliquesEtudiant', $colonnesEtudiants, true)) {
        $pdo->exec("ALTER TABLE Etudiants ADD infosPubliquesEtudiant VARCHAR(255) NULL DEFAULT 'ecole,formation,description'");
    }

    $colonnesEntreprises = $pdo->query('SHOW COLUMNS FROM Entreprises')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('descriptionEntreprise', $colonnesEntreprises, true)) {
        $pdo->exec('ALTER TABLE Entreprises ADD descriptionEntreprise TEXT NULL AFTER secteurActiviteEntreprise');
    }
    if (!in_array('photoEntreprise', $colonnesEntreprises, true)) {
        $pdo->exec('ALTER TABLE Entreprises ADD photoEntreprise VARCHAR(255) NULL AFTER descriptionEntreprise');
    }
    if (!in_array('profilPublicEntreprise', $colonnesEntreprises, true)) {
        $pdo->exec('ALTER TABLE Entreprises ADD profilPublicEntreprise TINYINT(1) NOT NULL DEFAULT 1');
    }
    if (!in_array('infosPubliquesEntreprise', $colonnesEntreprises, true)) {
        $pdo->exec("ALTER TABLE Entreprises ADD infosPubliquesEntreprise VARCHAR(255) NULL DEFAULT 'secteur,adresse,email,tel,description'");
    }

    $colonnesEcoles = $pdo->query('SHOW COLUMNS FROM Ecoles')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('descriptionEcole', $colonnesEcoles, true)) {
        $pdo->exec('ALTER TABLE Ecoles ADD descriptionEcole TEXT NULL AFTER emailEcole');
    }
    if (!in_array('photoEcole', $colonnesEcoles, true)) {
        $pdo->exec('ALTER TABLE Ecoles ADD photoEcole VARCHAR(255) NULL AFTER descriptionEcole');
    }
    if (!in_array('profilPublicEcole', $colonnesEcoles, true)) {
        $pdo->exec('ALTER TABLE Ecoles ADD profilPublicEcole TINYINT(1) NOT NULL DEFAULT 1');
    }
    if (!in_array('infosPubliquesEcole', $colonnesEcoles, true)) {
        $pdo->exec("ALTER TABLE Ecoles ADD infosPubliquesEcole VARCHAR(255) NULL DEFAULT 'adresse,email,tel,description'");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS Consulter (
        idEtudiant INT UNSIGNED NOT NULL,
        idOffre INT UNSIGNED NOT NULL,
        PRIMARY KEY (idEtudiant, idOffre),
        CONSTRAINT fk_consulter_etudiant FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
        CONSTRAINT fk_consulter_offre FOREIGN KEY (idOffre) REFERENCES Offres(idOffre) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS VuesOffres (
        idEtudiant INT UNSIGNED NOT NULL,
        idOffre INT UNSIGNED NOT NULL,
        dateVue TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (idEtudiant, idOffre),
        CONSTRAINT fk_vues_etudiant FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
        CONSTRAINT fk_vues_offre FOREIGN KEY (idOffre) REFERENCES Offres(idOffre) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS InteretsOffres (
        idEtudiant INT UNSIGNED NOT NULL,
        idOffre INT UNSIGNED NOT NULL,
        dateInteret TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        statutCandidature VARCHAR(20) NOT NULL DEFAULT 'en_attente',
        dateDecision TIMESTAMP NULL DEFAULT NULL,
        dateRdv DATETIME NULL DEFAULT NULL,
        lieuRdv VARCHAR(255) NULL DEFAULT NULL,
        noteEntreprise TEXT NULL DEFAULT NULL,
        dateRdvProposee DATETIME NULL DEFAULT NULL,
        lieuRdvPropose VARCHAR(255) NULL DEFAULT NULL,
        rdvConfirme TINYINT(1) NOT NULL DEFAULT 0,
        notifEtudiantLu TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (idEtudiant, idOffre),
        CONSTRAINT fk_interets_etudiant FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
        CONSTRAINT fk_interets_offre FOREIGN KEY (idOffre) REFERENCES Offres(idOffre) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $colonnesInterets = $pdo->query('SHOW COLUMNS FROM InteretsOffres')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('statutCandidature', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD statutCandidature VARCHAR(20) NOT NULL DEFAULT 'en_attente' AFTER dateInteret");
    }
    if (!in_array('dateDecision', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD dateDecision TIMESTAMP NULL DEFAULT NULL AFTER statutCandidature");
    }
    if (!in_array('dateRdv', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD dateRdv DATETIME NULL DEFAULT NULL AFTER dateDecision");
    }
    if (!in_array('lieuRdv', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD lieuRdv VARCHAR(255) NULL DEFAULT NULL AFTER dateRdv");
    }
    if (!in_array('noteEntreprise', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD noteEntreprise TEXT NULL DEFAULT NULL AFTER lieuRdv");
    }
    if (!in_array('dateRdvProposee', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD dateRdvProposee DATETIME NULL DEFAULT NULL AFTER noteEntreprise");
    }
    if (!in_array('lieuRdvPropose', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD lieuRdvPropose VARCHAR(255) NULL DEFAULT NULL AFTER dateRdvProposee");
    }
    if (!in_array('rdvConfirme', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD rdvConfirme TINYINT(1) NOT NULL DEFAULT 0 AFTER lieuRdvPropose");
    }
    if (!in_array('notifEtudiantLu', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD notifEtudiantLu TINYINT(1) NOT NULL DEFAULT 1 AFTER rdvConfirme");
    }
    if (!in_array('statutReussite', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD statutReussite VARCHAR(20) NULL DEFAULT NULL AFTER statutCandidature");
    }
    if (!in_array('dateReussite', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD dateReussite TIMESTAMP NULL DEFAULT NULL AFTER statutReussite");
    }
    if (!in_array('commentaireReussite', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD commentaireReussite TEXT NULL DEFAULT NULL AFTER dateReussite");
    }
    if (!in_array('supprimeEtudiant', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD supprimeEtudiant TINYINT(1) NOT NULL DEFAULT 0 AFTER notifEtudiantLu");
    }
    if (!in_array('supprimeEntreprise', $colonnesInterets, true)) {
        $pdo->exec("ALTER TABLE InteretsOffres ADD supprimeEntreprise TINYINT(1) NOT NULL DEFAULT 0 AFTER supprimeEtudiant");
    }

} catch (PDOException $e) {
    http_response_code(500);
    exit(
        '<h1>Connexion à MySQL impossible</h1>' .
        '<p>Vérifiez que MySQL est démarré et que les identifiants dans <code>includes/config.php</code> sont corrects.</p>' .
        '<p>Détail : ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
    );
}

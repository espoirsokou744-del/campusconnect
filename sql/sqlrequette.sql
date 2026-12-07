-- CampusConnect : script pour SQL Server (SQL Server Express / SSMS)
IF DB_ID('campusconnect') IS NULL
    CREATE DATABASE campusconnect;
GO
USE campusconnect;
GO

DROP TABLE IF EXISTS InteretsOffres;
DROP TABLE IF EXISTS VuesOffres;
DROP TABLE IF EXISTS Consulter;
DROP TABLE IF EXISTS Offres;
DROP TABLE IF EXISTS Etudiants;
DROP TABLE IF EXISTS Entreprises;
DROP TABLE IF EXISTS Ecoles;
DROP TABLE IF EXISTS Comptes;
GO

CREATE TABLE Comptes (
  idCompte INT IDENTITY(1,1) PRIMARY KEY,
  typeCompte VARCHAR(20) NOT NULL CHECK (typeCompte IN ('etudiant','entreprise','ecole')),
  emailCompte NVARCHAR(150) NOT NULL UNIQUE,
  motDePasseCompte VARCHAR(255) NOT NULL
);

CREATE TABLE Ecoles (
  idEcole INT IDENTITY(1,1) PRIMARY KEY,
  idCompte INT NOT NULL UNIQUE,
  nomEcole NVARCHAR(150) NOT NULL,
  adresseEcole NVARCHAR(255) NOT NULL,
  telEcole VARCHAR(20) NULL,
  emailEcole NVARCHAR(150) NOT NULL,
  descriptionEcole NVARCHAR(MAX) NULL,
  photoEcole VARCHAR(255) NULL,
  profilPublicEcole BIT NOT NULL DEFAULT 1,
  infosPubliquesEcole VARCHAR(255) NULL,
  FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE
);

CREATE TABLE Etudiants (
  idEtudiant INT IDENTITY(1,1) PRIMARY KEY,
  idCompte INT NOT NULL UNIQUE,
  idEcole INT NULL,
  nomEtudiant NVARCHAR(100) NOT NULL,
  prenomEtudiant NVARCHAR(100) NOT NULL,
  dateNaissance DATE NOT NULL,
  ecoleEtudiant NVARCHAR(150) NOT NULL,
  formationEtudiant NVARCHAR(150) NOT NULL,
  descriptionEtudiant NVARCHAR(MAX) NULL,
  photoEtudiant VARCHAR(255) NULL,
  profilPublicEtudiant BIT NOT NULL DEFAULT 1,
  infosPubliquesEtudiant VARCHAR(255) NULL,
  cvEtudiant VARCHAR(255) NULL,
  lettreMotivationEtudiant VARCHAR(255) NULL,
  telEtudiant VARCHAR(20) NULL,
  emailEtudiant NVARCHAR(150) NOT NULL,
  FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE,
  FOREIGN KEY (idEcole) REFERENCES Ecoles(idEcole)
);

CREATE TABLE Entreprises (
  idEntreprise INT IDENTITY(1,1) PRIMARY KEY,
  idCompte INT NOT NULL UNIQUE,
  nomEntreprise NVARCHAR(150) NOT NULL,
  adresseEntreprise NVARCHAR(255) NOT NULL,
  secteurActiviteEntreprise NVARCHAR(150) NOT NULL,
  descriptionEntreprise NVARCHAR(MAX) NULL,
  photoEntreprise VARCHAR(255) NULL,
  profilPublicEntreprise BIT NOT NULL DEFAULT 1,
  infosPubliquesEntreprise VARCHAR(255) NULL,
  telEntreprise VARCHAR(20) NULL,
  emailEntreprise NVARCHAR(150) NOT NULL,
  FOREIGN KEY (idCompte) REFERENCES Comptes(idCompte) ON DELETE CASCADE
);

CREATE TABLE Offres (
  idOffre INT IDENTITY(1,1) PRIMARY KEY,
  idEntreprise INT NULL,
  idEcole INT NULL,
  nomOffre NVARCHAR(150) NOT NULL,
  descriptionOffre NVARCHAR(MAX) NULL,
  typeOffre VARCHAR(20) NOT NULL CHECK (typeOffre IN ('Stage','Alternance','Emploi')),
  remunerationOffre INT NOT NULL DEFAULT 0,
  statutOffre VARCHAR(20) NOT NULL DEFAULT 'en_attente' CHECK (statutOffre IN ('en_attente','validee','refusee')),
  FOREIGN KEY (idEntreprise) REFERENCES Entreprises(idEntreprise) ON DELETE CASCADE,
  FOREIGN KEY (idEcole) REFERENCES Ecoles(idEcole) ON DELETE CASCADE,
  CONSTRAINT CK_Offres_Organisme CHECK (
    (idEntreprise IS NOT NULL AND idEcole IS NULL) OR
    (idEntreprise IS NULL AND idEcole IS NOT NULL)
  )
);

CREATE TABLE Consulter (
  idEtudiant INT NOT NULL,
  idOffre INT NOT NULL,
  PRIMARY KEY (idEtudiant, idOffre),
  FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
  FOREIGN KEY (idOffre) REFERENCES Offres(idOffre)
);

CREATE TABLE VuesOffres (
  idEtudiant INT NOT NULL,
  idOffre INT NOT NULL,
  dateVue DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
  PRIMARY KEY (idEtudiant, idOffre),
  FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
  FOREIGN KEY (idOffre) REFERENCES Offres(idOffre) ON DELETE CASCADE
);

CREATE TABLE InteretsOffres (
  idEtudiant INT NOT NULL,
  idOffre INT NOT NULL,
  dateInteret DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
  statutCandidature VARCHAR(20) NOT NULL DEFAULT 'en_attente' CHECK (statutCandidature IN ('en_attente','acceptee','refusee')),
  statutReussite VARCHAR(20) NULL CHECK (statutReussite IN ('reussie','echoue')),
  dateReussite DATETIME2 NULL,
  commentaireReussite NVARCHAR(MAX) NULL,
  dateDecision DATETIME2 NULL,
  dateRdv DATETIME2 NULL,
  lieuRdv NVARCHAR(255) NULL,
  noteEntreprise NVARCHAR(MAX) NULL,
  dateRdvProposee DATETIME2 NULL,
  lieuRdvPropose NVARCHAR(255) NULL,
  rdvConfirme BIT NOT NULL DEFAULT 0,
  notifEtudiantLu BIT NOT NULL DEFAULT 1,
  supprimeEtudiant BIT NOT NULL DEFAULT 0,
  supprimeEntreprise BIT NOT NULL DEFAULT 0,
  PRIMARY KEY (idEtudiant, idOffre),
  FOREIGN KEY (idEtudiant) REFERENCES Etudiants(idEtudiant) ON DELETE CASCADE,
  FOREIGN KEY (idOffre) REFERENCES Offres(idOffre) ON DELETE CASCADE
);
GO

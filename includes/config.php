<?php
const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'campusconnect';
const DB_USER = 'root';
const DB_PASS = '';

const TYPES = ['etudiant' => 'Étudiant', 'entreprise' => 'Entreprise', 'ecole' => 'École'];
const PROFILS = [
    'etudiant'   => ['Etudiants', "CONCAT(prenomEtudiant,' ',nomEtudiant)", 'idEtudiant'],
    'entreprise' => ['Entreprises', 'nomEntreprise', 'idEntreprise'],
    'ecole'      => ['Ecoles', 'nomEcole', 'idEcole'],
];

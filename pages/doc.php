<?php
if (!$u) { header('Location: index.php?page=connexion'); exit; }
$doc = $_GET['doc'] ?? 'cv';
if (!in_array($doc, ['cv', 'lm'], true)) {
    http_response_code(400);
    exit('Type de document invalide.');
}
$colonne = ($doc === 'lm') ? 'lettreMotivationEtudiant' : 'cvEtudiant';
$labelDoc = ($doc === 'lm') ? 'Lettre-motivation' : 'CV';
$fichier = null;
$idCible = 0;

if (!empty($_GET['public']) && $doc === 'cv') {
    $idEtudiant = filter_input(INPUT_GET, 'idEtudiant', FILTER_VALIDATE_INT);
    if (!$idEtudiant) {
        http_response_code(400);
        exit('Demande invalide.');
    }
    $idCible = $idEtudiant;
    $st = $pdo->prepare("SELECT cvEtudiant, profilPublicEtudiant, infosPubliquesEtudiant FROM Etudiants WHERE idEtudiant = ?");
    $st->execute([$idEtudiant]);
    $row = $st->fetch();
    $estProprio = ($u['type'] === 'etudiant' && (int)$u['idProfil'] === $idEtudiant);
    $infosPub = array_filter(explode(',', (string)($row['infosPubliquesEtudiant'] ?? '')), 'strlen');
    if ($row && ($estProprio || ((int)($row['profilPublicEtudiant'] ?? 1) === 1 && in_array('cv', $infosPub, true)))) {
        $fichier = $row['cvEtudiant'];
    }
} elseif ($u['type'] === 'etudiant') {
    $idCible = (int)$u['idProfil'];
    $st = $pdo->prepare("SELECT $colonne FROM Etudiants WHERE idEtudiant = ?");
    $st->execute([$idCible]);
    $fichier = $st->fetchColumn();
} elseif ($u['type'] === 'entreprise') {
    $idEtudiant = filter_input(INPUT_GET, 'idEtudiant', FILTER_VALIDATE_INT);
    $idOffre = filter_input(INPUT_GET, 'idOffre', FILTER_VALIDATE_INT);
    if (!$idEtudiant || !$idOffre) {
        http_response_code(400);
        exit('Demande invalide.');
    }
    $idCible = $idEtudiant;
    $st = $pdo->prepare("SELECT et.$colonne FROM InteretsOffres i
        JOIN Offres o ON o.idOffre = i.idOffre
        JOIN Etudiants et ON et.idEtudiant = i.idEtudiant
        WHERE i.idEtudiant = ? AND i.idOffre = ? AND o.idEntreprise = ? AND o.statutOffre = 'validee'");
    $st->execute([$idEtudiant, $idOffre, $u['idProfil']]);
    $fichier = $st->fetchColumn();
} else {
    http_response_code(403);
    exit('Accès refusé.');
}

if (!$fichier) {
    http_response_code(404);
    exit('Document indisponible.');
}
$nomFichier = basename($fichier);
$chemin = dirname(__DIR__) . '/uploads/' . $nomFichier;
if (!is_file($chemin)) {
    http_response_code(404);
    exit('Le fichier est introuvable sur le serveur.');
}
$ext = strtolower(pathinfo($nomFichier, PATHINFO_EXTENSION));
$types = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];
if (!isset($types[$ext])) {
    http_response_code(415);
    exit('Format de fichier non pris en charge.');
}
header('Content-Type: ' . $types[$ext]);
header('Content-Disposition: inline; filename="' . $labelDoc . '-etudiant-' . $idCible . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($chemin));
readfile($chemin);
exit;

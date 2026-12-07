<?php
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function user() { return $_SESSION['user'] ?? null; }
function csrf() { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_ok() { return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']); }

function ouvrir_session(PDO $pdo, array $compte): void {
    [$table, $nom, $pk] = PROFILS[$compte['typeCompte']];
    $colPhoto = $compte['typeCompte'] === 'entreprise' ? 'photoEntreprise' : ($compte['typeCompte'] === 'ecole' ? 'photoEcole' : 'photoEtudiant');
    $st = $pdo->prepare("SELECT $pk AS id, $nom AS nom, $colPhoto AS photo FROM $table WHERE idCompte = ?");
    $st->execute([$compte['idCompte']]);
    $p = $st->fetch();
    if (!$p) {
        throw new RuntimeException('Le profil associé à ce compte est introuvable.');
    }
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'idCompte' => $compte['idCompte'],
        'type' => $compte['typeCompte'],
        'idProfil' => $p['id'],
        'nom' => $p['nom'],
        'photo' => $p['photo'] ?? null
    ];
}

function gerer_upload_doc(string $inputName, ?string $ancienFichier, string &$erreur): ?string {
    if (empty($_FILES[$inputName]['name'])) {
        return $ancienFichier;
    }
    $f = $_FILES[$inputName];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
        $erreur = 'Le fichier sélectionné dépasse la taille maximale autorisée par le serveur (5 Mo max).';
        return $ancienFichier;
    }
    if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $erreur = 'Le téléversement du document a échoué (code ' . (int)($f['error'] ?? 0) . '). Veuillez réessayer.';
        return $ancienFichier;
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'doc', 'docx'], true)) {
        $erreur = 'Format de document non pris en charge (« .' . ($ext ?: 'inconnu') . ' »). Veuillez choisir un fichier PDF, DOC ou DOCX.';
        return $ancienFichier;
    }
    if ((int)($f['size'] ?? 0) <= 0 || (int)$f['size'] > 5_000_000) {
        $ko = max(1, (int)round(((int)($f['size'] ?? 0)) / 1024));
        $erreur = 'Le document est trop volumineux (' . $ko . ' Ko). La limite est fixée à 5 Mo (5 000 Ko).';
        return $ancienFichier;
    }
    $uploadDir = dirname(__DIR__) . '/uploads';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }
    $nouveauNom = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $uploadDir . '/' . $nouveauNom)) {
        $erreur = 'Impossible d’enregistrer le fichier sur le serveur.';
        return $ancienFichier;
    }
    if ($ancienFichier && is_file($uploadDir . '/' . basename($ancienFichier))) {
        @unlink($uploadDir . '/' . basename($ancienFichier));
    }
    return $nouveauNom;
}

function format_date_offre(?string $dateSql): string {
    if (!$dateSql) {
        return '';
    }
    try {
        $dt = new DateTime($dateSql);
        $now = new DateTime();
        $dtDay = (clone $dt)->setTime(0, 0, 0);
        $nowDay = (clone $now)->setTime(0, 0, 0);
        $diffDays = (int)$dtDay->diff($nowDay)->format('%a');

        if ($dtDay > $nowDay) {
            $diffDays = 0;
        }

        if ($diffDays === 0) {
            return 'Aujourd’hui';
        }
        if ($diffDays < 30) {
            return $diffDays . ($diffDays === 1 ? ' jour' : ' jours');
        }

        $mois = [
            1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
            5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
            9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
        ];
        $mNom = $mois[(int)$dt->format('n')] ?? $dt->format('m');
        return $mNom . ' ' . $dt->format('Y');
    } catch (Throwable $e) {
        return '';
    }
}

function gerer_upload_photo(string $inputName, ?string $ancienFichier, string &$erreur): ?string {
    if (empty($_FILES[$inputName]['name'])) {
        return $ancienFichier;
    }
    $f = $_FILES[$inputName];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
        $erreur = 'L’image sélectionnée dépasse la limite de taille du serveur (3 Mo max).';
        return $ancienFichier;
    }
    if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $erreur = 'Le téléversement de l’image a échoué (code ' . (int)($f['error'] ?? 0) . '). Veuillez réessayer.';
        return $ancienFichier;
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExt, true)) {
        $erreur = 'Format d’image non autorisé (« .' . ($ext ?: 'inconnu') . ' »). Formats acceptés : JPG, PNG, WEBP ou GIF.';
        return $ancienFichier;
    }
    if ((int)($f['size'] ?? 0) <= 0 || (int)$f['size'] > 3_000_000) {
        $ko = max(1, (int)round(((int)($f['size'] ?? 0)) / 1024));
        $erreur = 'L’image est trop lourde (' . $ko . ' Ko). Taille maximale autorisée : 3 Mo.';
        return $ancienFichier;
    }
    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
    $mime = $finfo ? finfo_file($finfo, $f['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if ($mime && !in_array($mime, $allowedMime, true)) {
        $erreur = 'Le contenu du fichier ne correspond pas à une image valide (' . $mime . ').';
        return $ancienFichier;
    }
    $photoDir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($photoDir)) {
        @mkdir($photoDir, 0775, true);
    }
    $nouveauNom = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $photoDir . '/' . $nouveauNom)) {
        $erreur = 'Impossible d’enregistrer la photo sur le serveur.';
        return $ancienFichier;
    }
    if ($ancienFichier && is_file($photoDir . '/' . basename($ancienFichier))) {
        @unlink($photoDir . '/' . basename($ancienFichier));
    }
    return $nouveauNom;
}

function photo_url(?string $fichier): ?string {
    if (!$fichier) {
        return null;
    }
    $safe = basename($fichier);
    if (!is_file(dirname(__DIR__) . '/uploads/avatars/' . $safe)) {
        return null;
    }
    return 'uploads/avatars/' . rawurlencode($safe);
}

function render_avatar(?string $fichier, string $nom, string $typeProfil = 'etudiant', string $sizeClass = 'avatar-md'): string {
    $url = photo_url($fichier);
    $shapeClass = in_array($typeProfil, ['entreprise', 'ecole'], true) ? 'avatar-logo' : 'avatar-headshot';
    if ($url) {
        return '<span class="avatar ' . e($sizeClass) . ' ' . e($shapeClass) . '"><img src="' . e($url) . '" alt="' . e($nom) . '"></span>';
    }
    $parts = preg_split('/\s+/u', trim($nom)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $initials .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
    }
    if ($initials === '') {
        $initials = $typeProfil === 'entreprise' ? 'EN' : ($typeProfil === 'ecole' ? 'EC' : 'ET');
    }
    return '<span class="avatar ' . e($sizeClass) . ' ' . e($shapeClass) . ' avatar-fallback" aria-hidden="true">' . e($initials) . '</span>';
}

function profil_public_url(string $typeProfil, int $idProfil): string {
    return 'index.php?page=profil_public&type=' . rawurlencode($typeProfil) . '&id=' . $idProfil;
}

function render_avatar_link(?string $fichier, string $nom, string $typeProfil, int $idProfil, string $sizeClass = 'avatar-md'): string {
    $avatar = render_avatar($fichier, $nom, $typeProfil, $sizeClass);
    if ($idProfil <= 0 || !in_array($typeProfil, ['etudiant', 'entreprise', 'ecole'], true)) {
        return $avatar;
    }
    $url = profil_public_url($typeProfil, $idProfil);
    $label = 'Voir le profil public de ' . $nom;
    return '<a class="avatar-link" href="' . e($url) . '" title="' . e($label) . '" aria-label="' . e($label) . '">' . $avatar . '</a>';
}

function normaliser_texte(string $texte): string {
    $lower = mb_strtolower(trim($texte), 'UTF-8');
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $lower);
    $clean = $ascii !== false ? $ascii : $lower;
    return preg_replace('/[^a-z0-9\s]+/u', ' ', $clean) ?? $clean;
}

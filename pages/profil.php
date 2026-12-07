<?php
$erreur = '';
$succes = '';
if ($u['type'] === 'etudiant') {
    $st = $pdo->prepare('SELECT * FROM Etudiants WHERE idEtudiant = ?');
} elseif ($u['type'] === 'entreprise') {
    $st = $pdo->prepare('SELECT * FROM Entreprises WHERE idEntreprise = ?');
} else {
    $st = $pdo->prepare('SELECT * FROM Ecoles WHERE idEcole = ?');
}
$st->execute([$u['idProfil']]);
$profil = $st->fetch();

$champsPublicsConfig = [
    'etudiant' => [
        'ecole' => 'École actuelle',
        'formation' => 'Formation / cursus',
        'age' => 'Âge',
        'email' => 'Adresse e-mail de contact',
        'tel' => 'Numéro de téléphone',
        'description' => 'Bloc de présentation / description',
        'cv' => 'Lien de consultation du CV',
    ],
    'entreprise' => [
        'secteur' => 'Secteur d’activité',
        'adresse' => 'Adresse du siège / établissement',
        'email' => 'Adresse e-mail de contact',
        'tel' => 'Numéro de téléphone',
        'description' => 'Bloc de présentation de l’entreprise',
    ],
    'ecole' => [
        'adresse' => 'Adresse de l’établissement',
        'email' => 'Adresse e-mail de contact',
        'tel' => 'Numéro de téléphone',
        'description' => 'Bloc de présentation de l’école',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $erreur = 'Session expirée. Rechargez la page.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nouveauMdp = $_POST['new_password'] ?? '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'L’adresse e-mail n’est pas valide.';
        } else {
            $checkEmail = $pdo->prepare('SELECT 1 FROM Comptes WHERE emailCompte = ? AND idCompte != ?');
            $checkEmail->execute([$email, $u['idCompte']]);
            if ($checkEmail->fetch()) $erreur = 'Cet e-mail est déjà utilisé par un autre compte.';
        }
        if (!$erreur && $nouveauMdp !== '' && strlen($nouveauMdp) < 6) {
            $erreur = 'Le nouveau mot de passe doit contenir au moins 6 caractères.';
        }

        $profilPublic = !empty($_POST['profil_public']) ? 1 : 0;
        $allowedKeys = array_keys($champsPublicsConfig[$u['type']]);
        $selectedKeys = array_values(array_intersect($allowedKeys, (array)($_POST['infos_publiques'] ?? [])));
        $infosPubliquesStr = implode(',', $selectedKeys);

        if (!$erreur) {
            if ($u['type'] === 'etudiant') {
                $nom = trim($_POST['nomEtudiant'] ?? '');
                $prenom = trim($_POST['prenomEtudiant'] ?? '');
                $dateNaissance = trim($_POST['dateNaissance'] ?? '');
                $ecole = trim($_POST['ecoleEtudiant'] ?? '');
                $formation = trim($_POST['formationEtudiant'] ?? '');
                $tel = trim($_POST['telEtudiant'] ?? '');
                $desc = trim($_POST['descriptionEtudiant'] ?? '');
                if ($nom === '' || $prenom === '' || $dateNaissance === '' || $ecole === '' || $formation === '') {
                    $erreur = 'Veuillez remplir tous les champs obligatoires.';
                } else {
                    $photo = $profil['photoEtudiant'] ?? null;
                    $cv = $profil['cvEtudiant'];
                    $lm = $profil['lettreMotivationEtudiant'];
                    if (!empty($_POST['supprimer_photo']) && $photo) {
                        @unlink(dirname(__DIR__) . '/uploads/avatars/' . basename($photo));
                        $photo = null;
                    }
                    if (!empty($_POST['supprimer_cv']) && $cv) {
                        @unlink(dirname(__DIR__) . '/uploads/' . basename($cv));
                        $cv = null;
                    }
                    if (!empty($_POST['supprimer_lm']) && $lm) {
                        @unlink(dirname(__DIR__) . '/uploads/' . basename($lm));
                        $lm = null;
                    }
                    $photo = gerer_upload_photo('photoEtudiant', $photo, $erreur);
                    if (!$erreur) $cv = gerer_upload_doc('cvEtudiant', $cv, $erreur);
                    if (!$erreur) $lm = gerer_upload_doc('lettreMotivationEtudiant', $lm, $erreur);

                    if (!$erreur) {
                        $pdo->beginTransaction();
                        $pdo->prepare('UPDATE Comptes SET emailCompte = ? WHERE idCompte = ?')->execute([$email, $u['idCompte']]);
                        if ($nouveauMdp !== '') {
                            $pdo->prepare('UPDATE Comptes SET motDePasseCompte = ? WHERE idCompte = ?')
                                ->execute([password_hash($nouveauMdp, PASSWORD_DEFAULT), $u['idCompte']]);
                        }
                        $pdo->prepare('UPDATE Etudiants SET nomEtudiant = ?, prenomEtudiant = ?, dateNaissance = ?, ecoleEtudiant = ?, formationEtudiant = ?, descriptionEtudiant = ?, photoEtudiant = ?, cvEtudiant = ?, lettreMotivationEtudiant = ?, telEtudiant = ?, emailEtudiant = ?, profilPublicEtudiant = ?, infosPubliquesEtudiant = ? WHERE idEtudiant = ?')
                            ->execute([$nom, $prenom, $dateNaissance, $ecole, $formation, $desc !== '' ? $desc : null, $photo, $cv, $lm, $tel !== '' ? $tel : null, $email, $profilPublic, $infosPubliquesStr, $u['idProfil']]);
                        $pdo->commit();
                        $_SESSION['user']['nom'] = $prenom . ' ' . $nom;
                        $_SESSION['user']['photo'] = $photo;
                        $u = user();
                        $succes = 'Votre profil étudiant a bien été mis à jour.';
                    }
                }
            } elseif ($u['type'] === 'entreprise') {
                $nom = trim($_POST['nomEntreprise'] ?? '');
                $adresse = trim($_POST['adresseEntreprise'] ?? '');
                $secteur = trim($_POST['secteurActiviteEntreprise'] ?? '');
                $tel = trim($_POST['telEntreprise'] ?? '');
                $desc = trim($_POST['descriptionEntreprise'] ?? '');
                if ($nom === '' || $adresse === '' || $secteur === '') {
                    $erreur = 'Veuillez remplir tous les champs obligatoires.';
                } else {
                    $photo = $profil['photoEntreprise'] ?? null;
                    if (!empty($_POST['supprimer_photo']) && $photo) {
                        @unlink(dirname(__DIR__) . '/uploads/avatars/' . basename($photo));
                        $photo = null;
                    }
                    $photo = gerer_upload_photo('photoEntreprise', $photo, $erreur);
                    if (!$erreur) {
                        $pdo->beginTransaction();
                        $pdo->prepare('UPDATE Comptes SET emailCompte = ? WHERE idCompte = ?')->execute([$email, $u['idCompte']]);
                        if ($nouveauMdp !== '') {
                            $pdo->prepare('UPDATE Comptes SET motDePasseCompte = ? WHERE idCompte = ?')
                                ->execute([password_hash($nouveauMdp, PASSWORD_DEFAULT), $u['idCompte']]);
                        }
                        $pdo->prepare('UPDATE Entreprises SET nomEntreprise = ?, adresseEntreprise = ?, secteurActiviteEntreprise = ?, descriptionEntreprise = ?, photoEntreprise = ?, telEntreprise = ?, emailEntreprise = ?, profilPublicEntreprise = ?, infosPubliquesEntreprise = ? WHERE idEntreprise = ?')
                            ->execute([$nom, $adresse, $secteur, $desc !== '' ? $desc : null, $photo, $tel !== '' ? $tel : null, $email, $profilPublic, $infosPubliquesStr, $u['idProfil']]);
                        $pdo->commit();
                        $_SESSION['user']['nom'] = $nom;
                        $_SESSION['user']['photo'] = $photo;
                        $u = user();
                        $succes = 'Le profil de votre entreprise a bien été mis à jour.';
                    }
                }
            } else {
                $nom = trim($_POST['nomEcole'] ?? '');
                $adresse = trim($_POST['adresseEcole'] ?? '');
                $tel = trim($_POST['telEcole'] ?? '');
                $desc = trim($_POST['descriptionEcole'] ?? '');
                if ($nom === '' || $adresse === '') {
                    $erreur = 'Veuillez remplir tous les champs obligatoires.';
                } else {
                    $photo = $profil['photoEcole'] ?? null;
                    if (!empty($_POST['supprimer_photo']) && $photo) {
                        @unlink(dirname(__DIR__) . '/uploads/avatars/' . basename($photo));
                        $photo = null;
                    }
                    $photo = gerer_upload_photo('photoEcole', $photo, $erreur);
                    if (!$erreur) {
                        $pdo->beginTransaction();
                        $pdo->prepare('UPDATE Comptes SET emailCompte = ? WHERE idCompte = ?')->execute([$email, $u['idCompte']]);
                        if ($nouveauMdp !== '') {
                            $pdo->prepare('UPDATE Comptes SET motDePasseCompte = ? WHERE idCompte = ?')
                                ->execute([password_hash($nouveauMdp, PASSWORD_DEFAULT), $u['idCompte']]);
                        }
                        $pdo->prepare('UPDATE Ecoles SET nomEcole = ?, adresseEcole = ?, telEcole = ?, emailEcole = ?, descriptionEcole = ?, photoEcole = ?, profilPublicEcole = ?, infosPubliquesEcole = ? WHERE idEcole = ?')
                            ->execute([$nom, $adresse, $tel !== '' ? $tel : null, $email, $desc !== '' ? $desc : null, $photo, $profilPublic, $infosPubliquesStr, $u['idProfil']]);
                        $pdo->commit();
                        $_SESSION['user']['nom'] = $nom;
                        $_SESSION['user']['photo'] = $photo;
                        $u = user();
                        $succes = 'Le profil de votre école a bien été mis à jour.';
                    }
                }
            }
            $st->execute([$u['idProfil']]);
            $profil = $st->fetch();
        }
    }
}

$colPublic = 'profilPublic' . ucfirst($u['type']);
$colInfos = 'infosPubliques' . ucfirst($u['type']);
$estPublicActuel = !isset($profil[$colPublic]) || (int)$profil[$colPublic] === 1;
$rawInfos = $profil[$colInfos] ?? null;
$infosActives = $rawInfos !== null
    ? array_filter(explode(',', (string)$rawInfos), 'strlen')
    : array_keys($champsPublicsConfig[$u['type']]);

$titrePage = 'Mon profil – CampusConnect';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="profil-topbar">
  <a href="index.php?page=accueil" class="back-link">← Retour à l'accueil</a>
  <a href="<?= e(profil_public_url($u['type'], (int)$u['idProfil'])) ?>" class="btn ghost">👁 Voir mon profil public</a>
</div>
<h1>Mon profil (<?= e(TYPES[$u['type']]) ?>)</h1>
<?php if ($erreur): ?><p class="msg err" role="alert"><?= e($erreur) ?></p><?php endif; ?>
<?php if ($succes): ?><p class="msg ok" role="status"><?= e($succes) ?></p><?php endif; ?>

<section class="review">
  <form method="post" action="index.php?page=profil" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">

    <?php if ($u['type'] === 'etudiant'): ?>
      <h2>Photo de profil & informations personnelles</h2>
      <div class="profile-photo-box">
        <?= render_avatar($profil['photoEtudiant'] ?? null, trim(($profil['prenomEtudiant'] ?? '') . ' ' . ($profil['nomEtudiant'] ?? '')), 'etudiant', 'avatar-lg') ?>
        <div class="profile-photo-fields">
          <label for="photoEtudiant">Ma photo de profil (JPG, PNG, WEBP – 3 Mo max)</label>
          <input id="photoEtudiant" name="photoEtudiant" type="file" accept=".jpg,.jpeg,.png,.webp,.gif">
          <?php if (!empty($profil['photoEtudiant'])): ?>
            <label class="inline-check"><input type="checkbox" name="supprimer_photo" value="1"> Supprimer ma photo actuelle</label>
          <?php endif; ?>
        </div>
      </div>
      <div class="row">
        <div><label for="prenomEtudiant">Prénom *</label><input id="prenomEtudiant" name="prenomEtudiant" value="<?= e($profil['prenomEtudiant']) ?>" required></div>
        <div><label for="nomEtudiant">Nom *</label><input id="nomEtudiant" name="nomEtudiant" value="<?= e($profil['nomEtudiant']) ?>" required></div>
      </div>
      <div class="row">
        <div><label for="dateNaissance">Date de naissance *</label><input id="dateNaissance" name="dateNaissance" type="date" value="<?= e($profil['dateNaissance']) ?>" required></div>
        <div><label for="telEtudiant">Téléphone</label><input id="telEtudiant" name="telEtudiant" type="tel" value="<?= e($profil['telEtudiant'] ?? '') ?>"></div>
      </div>
      <div class="row">
        <div><label for="ecoleEtudiant">École *</label><input id="ecoleEtudiant" name="ecoleEtudiant" value="<?= e($profil['ecoleEtudiant']) ?>" required></div>
        <div><label for="formationEtudiant">Formation *</label><input id="formationEtudiant" name="formationEtudiant" value="<?= e($profil['formationEtudiant']) ?>" required></div>
      </div>
      <label for="descriptionEtudiant">Bloc description / présentation (affiché sur votre profil selon votre choix)</label>
      <textarea id="descriptionEtudiant" name="descriptionEtudiant" rows="4" placeholder="Parlez de votre parcours, de vos compétences, du stage ou de l'alternance recherché(e)..."><?= e($profil['descriptionEtudiant'] ?? '') ?></textarea>

      <hr class="sep">
      <h2>Mes documents (CV & Lettre de motivation)</h2>
      <?php
        $cvChemin = !empty($profil['cvEtudiant']) ? dirname(__DIR__) . '/uploads/' . basename($profil['cvEtudiant']) : null;
        $cvExiste = $cvChemin && is_file($cvChemin);
        $cvExt = $cvExiste ? strtolower(pathinfo($cvChemin, PATHINFO_EXTENSION)) : '';
        $cvMeta = $cvExiste ? ('Mis à jour le ' . date('d/m/Y à H:i', filemtime($cvChemin)) . ' · ' . max(1, (int)round(filesize($cvChemin) / 1024)) . ' Ko') : '';

        $lmChemin = !empty($profil['lettreMotivationEtudiant']) ? dirname(__DIR__) . '/uploads/' . basename($profil['lettreMotivationEtudiant']) : null;
        $lmExiste = $lmChemin && is_file($lmChemin);
        $lmExt = $lmExiste ? strtolower(pathinfo($lmChemin, PATHINFO_EXTENSION)) : '';
        $lmMeta = $lmExiste ? ('Mis à jour le ' . date('d/m/Y à H:i', filemtime($lmChemin)) . ' · ' . max(1, (int)round(filesize($lmChemin) / 1024)) . ' Ko') : '';
      ?>
      <div class="doc-box">
        <div>
          <strong>CV actuel :</strong>
          <?php if ($cvExiste): ?>
            <p class="meta doc-meta"><?= e($cvMeta) ?></p>
            <a class="link" target="_blank" href="index.php?page=doc&doc=cv">📄 Ouvrir mon CV dans un nouvel onglet</a>
            <?php if ($cvExt === 'pdf'): ?>
              <details class="doc-preview-details">
                <summary class="btn ghost doc-preview-btn">Aperçu rapide du CV (PDF)</summary>
                <iframe class="doc-preview-frame" src="index.php?page=doc&doc=cv" title="Aperçu de mon CV"></iframe>
              </details>
            <?php endif; ?>
            <label class="inline-check"><input type="checkbox" name="supprimer_cv" value="1"> Supprimer le CV actuel</label>
          <?php else: ?><p class="meta doc-meta">Aucun CV enregistré.</p><?php endif; ?>
          <label for="cvEtudiant">Ajouter ou remplacer mon CV (PDF, DOC, DOCX – 5 Mo max)</label>
          <input id="cvEtudiant" name="cvEtudiant" type="file" accept=".pdf,.doc,.docx">
        </div>
        <div>
          <strong>Lettre de motivation actuelle :</strong>
          <?php if ($lmExiste): ?>
            <p class="meta doc-meta"><?= e($lmMeta) ?></p>
            <a class="link" target="_blank" href="index.php?page=doc&doc=lm">✉️ Ouvrir ma lettre dans un nouvel onglet</a>
            <?php if ($lmExt === 'pdf'): ?>
              <details class="doc-preview-details">
                <summary class="btn ghost doc-preview-btn">Aperçu rapide de la lettre (PDF)</summary>
                <iframe class="doc-preview-frame" src="index.php?page=doc&doc=lm" title="Aperçu de ma lettre de motivation"></iframe>
              </details>
            <?php endif; ?>
            <label class="inline-check"><input type="checkbox" name="supprimer_lm" value="1"> Supprimer la lettre actuelle</label>
          <?php else: ?><p class="meta doc-meta">Aucune lettre enregistrée.</p><?php endif; ?>
          <label for="lettreMotivationEtudiant">Ajouter ou remplacer ma lettre (PDF, DOC, DOCX – 5 Mo max)</label>
          <input id="lettreMotivationEtudiant" name="lettreMotivationEtudiant" type="file" accept=".pdf,.doc,.docx">
        </div>
      </div>
    <?php elseif ($u['type'] === 'entreprise'): ?>
      <h2>Logo de l’enseigne & informations</h2>
      <div class="profile-photo-box">
        <?= render_avatar($profil['photoEntreprise'] ?? null, $profil['nomEntreprise'] ?? '', 'entreprise', 'avatar-lg') ?>
        <div class="profile-photo-fields">
          <label for="photoEntreprise">Logo de l’entreprise (JPG, PNG, WEBP – 3 Mo max)</label>
          <input id="photoEntreprise" name="photoEntreprise" type="file" accept=".jpg,.jpeg,.png,.webp,.gif">
          <?php if (!empty($profil['photoEntreprise'])): ?>
            <label class="inline-check"><input type="checkbox" name="supprimer_photo" value="1"> Supprimer le logo actuel</label>
          <?php endif; ?>
        </div>
      </div>
      <div class="row">
        <div><label for="nomEntreprise">Nom *</label><input id="nomEntreprise" name="nomEntreprise" value="<?= e($profil['nomEntreprise']) ?>" required></div>
        <div><label for="secteurActiviteEntreprise">Secteur *</label><input id="secteurActiviteEntreprise" name="secteurActiviteEntreprise" value="<?= e($profil['secteurActiviteEntreprise']) ?>" required></div>
      </div>
      <div class="row">
        <div><label for="adresseEntreprise">Adresse *</label><input id="adresseEntreprise" name="adresseEntreprise" value="<?= e($profil['adresseEntreprise']) ?>" required></div>
        <div><label for="telEntreprise">Téléphone</label><input id="telEntreprise" name="telEntreprise" type="tel" value="<?= e($profil['telEntreprise'] ?? '') ?>"></div>
      </div>
      <label for="descriptionEntreprise">Bloc description de l’entreprise (affiché sur votre profil public)</label>
      <textarea id="descriptionEntreprise" name="descriptionEntreprise" rows="4" placeholder="Présentez votre entreprise, vos activités, vos valeurs..."><?= e($profil['descriptionEntreprise'] ?? '') ?></textarea>
    <?php else: ?>
      <h2>Logo de l’établissement & informations</h2>
      <div class="profile-photo-box">
        <?= render_avatar($profil['photoEcole'] ?? null, $profil['nomEcole'] ?? '', 'ecole', 'avatar-lg') ?>
        <div class="profile-photo-fields">
          <label for="photoEcole">Logo de l’école (JPG, PNG, WEBP – 3 Mo max)</label>
          <input id="photoEcole" name="photoEcole" type="file" accept=".jpg,.jpeg,.png,.webp,.gif">
          <?php if (!empty($profil['photoEcole'])): ?>
            <label class="inline-check"><input type="checkbox" name="supprimer_photo" value="1"> Supprimer le logo actuel</label>
          <?php endif; ?>
        </div>
      </div>
      <div class="row">
        <div><label for="nomEcole">Nom *</label><input id="nomEcole" name="nomEcole" value="<?= e($profil['nomEcole']) ?>" required></div>
        <div><label for="telEcole">Téléphone</label><input id="telEcole" name="telEcole" type="tel" value="<?= e($profil['telEcole'] ?? '') ?>"></div>
      </div>
      <label for="adresseEcole">Adresse *</label>
      <input id="adresseEcole" name="adresseEcole" value="<?= e($profil['adresseEcole']) ?>" required>
      <label for="descriptionEcole">Bloc description de l’école (affiché sur votre profil public)</label>
      <textarea id="descriptionEcole" name="descriptionEcole" rows="4" placeholder="Présentez votre établissement, vos filières, votre réseau..."><?= e($profil['descriptionEcole'] ?? '') ?></textarea>
    <?php endif; ?>

    <hr class="sep">
    <h2>Visibilité de mon profil public</h2>
    <p class="sub">Lorsque quelqu’un clique sur votre photo de profil, seules les informations cochées ci-dessous s’affichent.</p>
    <div class="privacy-box">
      <label class="inline-check privacy-master">
        <input type="checkbox" name="profil_public" value="1" <?= $estPublicActuel ? 'checked' : '' ?>>
        <strong>Rendre mon profil accessible en mode public</strong> (si décoché, les visiteurs verront uniquement votre nom et votre photo)
      </label>
      <div class="privacy-grid">
        <?php foreach ($champsPublicsConfig[$u['type']] as $cle => $libelle): ?>
          <label class="inline-check">
            <input type="checkbox" name="infos_publiques[]" value="<?= e($cle) ?>" <?= in_array($cle, $infosActives, true) ? 'checked' : '' ?>>
            <span><?= e($libelle) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <hr class="sep">
    <h2>Identifiants & contact</h2>
    <div class="row">
      <div><label for="email">E-mail *</label><input id="email" name="email" type="email" value="<?= e($profil['email' . ucfirst($u['type'])]) ?>" required></div>
      <div><label for="new_password">Nouveau mot de passe (optionnel)</label><input id="new_password" name="new_password" type="password" autocomplete="new-password"></div>
    </div>
    <button class="btn" type="submit">Enregistrer les modifications</button>
  </form>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

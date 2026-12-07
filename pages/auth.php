<?php
$page = in_array($page, ['connexion', 'inscription'], true) ? $page : 'connexion';
$erreur = '';

if ($page === 'connexion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $erreur = 'Session expirée. Rechargez la page.';
    } else {
        $st = $pdo->prepare('SELECT * FROM Comptes WHERE emailCompte = ?');
        $st->execute([strtolower(trim($_POST['email'] ?? ''))]);
        $compte = $st->fetch();
        if ($compte && password_verify($_POST['password'] ?? '', $compte['motDePasseCompte'])) {
            ouvrir_session($pdo, $compte);
            header('Location: index.php?page=accueil');
            exit;
        }
        $erreur = 'E-mail ou mot de passe incorrect.';
    }
}

if ($page === 'inscription') {
    $champs = [
        'etudiant' => [
            'nomEtudiant' => ['Nom', 'text', true], 'prenomEtudiant' => ['Prénom', 'text', true],
            'dateNaissance' => ['Date de naissance', 'date', true], 'ecoleEtudiant' => ['École', 'text', true],
            'formationEtudiant' => ['Formation', 'text', true], 'telEtudiant' => ['Téléphone', 'tel', false],
        ],
        'entreprise' => [
            'nomEntreprise' => ['Nom de l’entreprise', 'text', true], 'adresseEntreprise' => ['Adresse', 'text', true],
            'secteurActiviteEntreprise' => ['Secteur d’activité', 'text', true], 'telEntreprise' => ['Téléphone', 'tel', false],
        ],
        'ecole' => [
            'nomEcole' => ['Nom de l’école', 'text', true], 'adresseEcole' => ['Adresse', 'text', true],
            'telEcole' => ['Téléphone', 'tel', false],
        ],
    ];
    $type = isset($champs[$_GET['type'] ?? '']) ? $_GET['type'] : 'etudiant';
    [$table] = PROFILS[$type];
    $colEmail = 'email' . ucfirst($type);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $mdp = $_POST['password'] ?? '';
        $vals = [];
        foreach ($champs[$type] as $nom => [, , $oblig]) {
            $vals[$nom] = trim($_POST[$nom] ?? '');
            if ($oblig && $vals[$nom] === '') $erreur = 'Veuillez remplir tous les champs obligatoires.';
        }
        $existe = $pdo->prepare('SELECT 1 FROM Comptes WHERE emailCompte = ?');
        $existe->execute([$email]);

        if (!csrf_ok()) $erreur = 'Session expirée. Rechargez la page.';
        elseif (!$erreur && !filter_var($email, FILTER_VALIDATE_EMAIL)) $erreur = 'L’adresse e-mail n’est pas valide.';
        elseif (!$erreur && strlen($mdp) < 6) $erreur = 'Le mot de passe doit contenir au moins 6 caractères.';
        elseif (!$erreur && $existe->fetch()) $erreur = 'Un compte existe déjà avec cet e-mail.';

        if (!$erreur) {
            $colPhoto = $type === 'entreprise' ? 'photoEntreprise' : ($type === 'ecole' ? 'photoEcole' : 'photoEtudiant');
            $vals[$colPhoto] = gerer_upload_photo($colPhoto, null, $erreur);
        }
        if (!$erreur && $type === 'etudiant') {
            $vals['cvEtudiant'] = gerer_upload_doc('cvEtudiant', null, $erreur);
        }

        if (!$erreur) {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO Comptes (typeCompte, emailCompte, motDePasseCompte) VALUES (?,?,?)')
                ->execute([$type, $email, password_hash($mdp, PASSWORD_DEFAULT)]);
            $vals['idCompte'] = $pdo->lastInsertId();
            $vals[$colEmail] = $email;
            $cols = implode(',', array_keys($vals));
            $marq = implode(',', array_fill(0, count($vals), '?'));
            $pdo->prepare("INSERT INTO $table ($cols) VALUES ($marq)")->execute(array_values($vals));
            $pdo->commit();
            header('Location: index.php?page=connexion&inscrit=1');
            exit;
        }
    }
}

$titrePage = ($page === 'inscription' ? 'Créer un compte' : 'Connexion') . ' – CampusConnect';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="auth">
  <div class="pitch">
    <div class="logo">Campus<span>Connect</span></div>
    <div>
      <h1>Étudiants, entreprises, écoles : au même endroit.</h1>
      <p>Retrouvez les offres de stage et d’alternance, ou publiez les vôtres.</p>
    </div>
    <ul class="roles">
      <li><b>Étudiant</b>Consulte les offres et gère son profil/CV.</li>
      <li><b>Entreprise</b>Crée ses offres et voit les candidats intéressés.</li>
      <li><b>École</b>Valide et suit les offres du réseau.</li>
    </ul>
  </div>
  <div class="panel"><div class="box">
    <nav class="tabs">
      <a href="index.php?page=connexion" <?= $page === 'connexion' ? 'aria-current="page"' : '' ?>>Se connecter</a>
      <a href="index.php?page=inscription" <?= $page === 'inscription' ? 'aria-current="page"' : '' ?>>Créer un compte</a>
    </nav>

    <?php if ($page === 'connexion'): ?>
      <form method="post" action="index.php?page=connexion" novalidate>
        <h2>Bon retour</h2>
        <p class="sub">Connectez-vous avec l’e-mail de votre compte.</p>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>" required>
        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="btn" type="submit">Se connecter</button>
        <?php if ($erreur): ?><p class="msg err" role="alert"><?= e($erreur) ?></p>
        <?php elseif (isset($_GET['inscrit'])): ?><p class="msg ok">Compte créé. Vous pouvez vous connecter.</p><?php endif; ?>
      </form>
    <?php else: ?>
      <h2>Créer un compte</h2>
      <p class="sub">Choisissez votre profil, puis complétez vos informations.</p>
      <nav class="type" aria-label="Type de compte">
        <?php foreach (TYPES as $cle => $lib): ?>
          <a href="index.php?page=inscription&type=<?= $cle ?>" <?= $cle === $type ? 'aria-current="true"' : '' ?>><?= e($lib) ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="post" action="index.php?page=inscription&type=<?= e($type) ?>" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>" required>
        <label for="password">Mot de passe (6 caractères minimum)</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>
        <?php foreach ($champs[$type] as $nom => [$lib, $html, $oblig]): ?>
          <label for="<?= $nom ?>"><?= e($lib) ?><?= $oblig ? '' : ' (facultatif)' ?></label>
          <input id="<?= $nom ?>" name="<?= $nom ?>" type="<?= $html ?>" value="<?= e($_POST[$nom] ?? '') ?>" <?= $oblig ? 'required' : '' ?>>
        <?php endforeach; ?>
        <?php
          $photoField = $type === 'entreprise' ? 'photoEntreprise' : ($type === 'ecole' ? 'photoEcole' : 'photoEtudiant');
          $photoLabel = $type === 'etudiant' ? 'Photo de profil (facultatif – JPG, PNG, WEBP)' : 'Logo de l’enseigne (facultatif – JPG, PNG, WEBP)';
        ?>
        <label for="<?= $photoField ?>"><?= e($photoLabel) ?></label>
        <input id="<?= $photoField ?>" name="<?= $photoField ?>" type="file" accept=".jpg,.jpeg,.png,.webp,.gif">
        <?php if ($type === 'etudiant'): ?>
          <label for="cvEtudiant">CV (facultatif – PDF, DOC, DOCX)</label>
          <input id="cvEtudiant" name="cvEtudiant" type="file" accept=".pdf,.doc,.docx">
        <?php endif; ?>
        <button class="btn" type="submit">Créer mon compte</button>
        <?php if ($erreur): ?><p class="msg err" role="alert"><?= e($erreur) ?></p><?php endif; ?>
      </form>
    <?php endif; ?>
  </div></div>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

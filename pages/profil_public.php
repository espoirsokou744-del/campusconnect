<?php
$typeCible = $_GET['type'] ?? '';
$idCible = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$cible = null;
if ($idCible && in_array($typeCible, ['etudiant', 'entreprise', 'ecole'], true)) {
    if ($typeCible === 'etudiant') {
        $st = $pdo->prepare('SELECT * FROM Etudiants WHERE idEtudiant = ?');
    } elseif ($typeCible === 'entreprise') {
        $st = $pdo->prepare('SELECT * FROM Entreprises WHERE idEntreprise = ?');
    } else {
        $st = $pdo->prepare('SELECT * FROM Ecoles WHERE idEcole = ?');
    }
    $st->execute([$idCible]);
    $cible = $st->fetch();
}

$titrePage = 'Profil public – CampusConnect';
if ($cible) {
    $nomAffiche = $typeCible === 'etudiant'
        ? trim($cible['prenomEtudiant'] . ' ' . $cible['nomEtudiant'])
        : ($typeCible === 'entreprise' ? $cible['nomEntreprise'] : $cible['nomEcole']);
    $titrePage = $nomAffiche . ' – Profil public – CampusConnect';
}

require dirname(__DIR__) . '/includes/header.php';
?>
<a href="index.php?page=accueil" class="back-link">← Retour à l'accueil</a>

<?php if (!$cible): ?>
  <p class="msg err">Profil introuvable.</p>
<?php else:
  $estMoi = ($u['type'] === $typeCible && (int)$u['idProfil'] === (int)$idCible);
  $colPublic = 'profilPublic' . ucfirst($typeCible);
  $colInfos = 'infosPubliques' . ucfirst($typeCible);
  $estPublic = !isset($cible[$colPublic]) || (int)$cible[$colPublic] === 1;
  $rawInfos = $cible[$colInfos] ?? null;
  $defautInfos = $typeCible === 'etudiant'
      ? ['ecole', 'formation', 'description']
      : ($typeCible === 'entreprise' ? ['secteur', 'adresse', 'email', 'tel', 'description'] : ['adresse', 'email', 'tel', 'description']);
  $infosPubliques = $rawInfos !== null
      ? array_filter(explode(',', (string)$rawInfos), 'strlen')
      : $defautInfos;

  $photoCible = $typeCible === 'etudiant'
      ? ($cible['photoEtudiant'] ?? null)
      : ($typeCible === 'entreprise' ? ($cible['photoEntreprise'] ?? null) : ($cible['photoEcole'] ?? null));

  $peutVoir = $estPublic || $estMoi;
  $peut = static function (string $cle) use ($peutVoir, $infosPubliques): bool {
      return $peutVoir && in_array($cle, $infosPubliques, true);
  };

  // Offres publiées si entreprise ou école
  $offresPubliees = [];
  if ($typeCible === 'entreprise') {
      $stOff = $pdo->prepare("SELECT idOffre, nomOffre, typeOffre, remunerationOffre, dateCreationOffre FROM Offres WHERE idEntreprise = ? AND statutOffre = 'validee' ORDER BY idOffre DESC");
      $stOff->execute([$idCible]);
      $offresPubliees = $stOff->fetchAll();
  } elseif ($typeCible === 'ecole') {
      $stOff = $pdo->prepare("SELECT idOffre, nomOffre, typeOffre, remunerationOffre, dateCreationOffre FROM Offres WHERE idEcole = ? AND statutOffre = 'validee' ORDER BY idOffre DESC");
      $stOff->execute([$idCible]);
      $offresPubliees = $stOff->fetchAll();
  }
?>
  <section class="public-profile-card">
    <div class="public-profile-header">
      <?= render_avatar($photoCible, $nomAffiche, $typeCible, 'avatar-xl') ?>
      <div class="public-profile-title">
        <div class="card-top">
          <span class="pill"><?= e(TYPES[$typeCible]) ?></span>
          <?php if (!$estPublic): ?><span class="pill warn-pill">Profil privé</span><?php endif; ?>
        </div>
        <h1><?= e($nomAffiche) ?></h1>
        <?php if ($typeCible === 'etudiant' && ($peut('formation') || $peut('ecole'))): ?>
          <p class="org-title">
            <?php if ($peut('formation') && !empty($cible['formationEtudiant'])): ?>
              <strong><?= e($cible['formationEtudiant']) ?></strong>
            <?php endif; ?>
            <?php if ($peut('formation') && $peut('ecole') && !empty($cible['formationEtudiant']) && !empty($cible['ecoleEtudiant'])): ?> — <?php endif; ?>
            <?php if ($peut('ecole') && !empty($cible['ecoleEtudiant'])): ?>
              <?= e($cible['ecoleEtudiant']) ?>
            <?php endif; ?>
          </p>
        <?php elseif ($typeCible === 'entreprise' && $peut('secteur') && !empty($cible['secteurActiviteEntreprise'])): ?>
          <p class="org-title">Secteur : <strong><?= e($cible['secteurActiviteEntreprise']) ?></strong></p>
        <?php endif; ?>
      </div>
      <?php if ($estMoi): ?>
        <div class="public-profile-edit">
          <a class="btn ghost" href="index.php?page=profil">✏️ Modifier mon profil & ma visibilité</a>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$estPublic && !$estMoi): ?>
      <hr class="sep">
      <p class="empty">Cet utilisateur a choisi de garder ses informations personnelles privées.</p>
    <?php else: ?>
      <?php if ($estMoi && !$estPublic): ?>
        <p class="msg warn-msg">Votre profil est actuellement réglé en <strong>privé</strong> : les autres utilisateurs ne voient que votre nom et votre photo. Aperçu ci-dessous avec vos informations sélectionnées :</p>
      <?php endif; ?>

      <?php
        $itemsInfos = [];
        if ($typeCible === 'etudiant') {
            if ($peut('ecole') && !empty($cible['ecoleEtudiant'])) {
                $itemsInfos[] = ['École', $cible['ecoleEtudiant'], null];
            }
            if ($peut('formation') && !empty($cible['formationEtudiant'])) {
                $itemsInfos[] = ['Formation', $cible['formationEtudiant'], null];
            }
            if ($peut('age') && !empty($cible['dateNaissance'])) {
                try {
                    $age = (new DateTime($cible['dateNaissance']))->diff(new DateTime())->y;
                    $itemsInfos[] = ['Âge', $age . ' ans', null];
                } catch (Throwable $e) {}
            }
            if ($peut('email') && !empty($cible['emailEtudiant'])) {
                $itemsInfos[] = ['E-mail', $cible['emailEtudiant'], 'mailto:' . $cible['emailEtudiant']];
            }
            if ($peut('tel') && !empty($cible['telEtudiant'])) {
                $itemsInfos[] = ['Téléphone', $cible['telEtudiant'], 'tel:' . $cible['telEtudiant']];
            }
        } elseif ($typeCible === 'entreprise') {
            if ($peut('secteur') && !empty($cible['secteurActiviteEntreprise'])) {
                $itemsInfos[] = ['Secteur d’activité', $cible['secteurActiviteEntreprise'], null];
            }
            if ($peut('adresse') && !empty($cible['adresseEntreprise'])) {
                $itemsInfos[] = ['Adresse', $cible['adresseEntreprise'], null];
            }
            if ($peut('email') && !empty($cible['emailEntreprise'])) {
                $itemsInfos[] = ['E-mail', $cible['emailEntreprise'], 'mailto:' . $cible['emailEntreprise']];
            }
            if ($peut('tel') && !empty($cible['telEntreprise'])) {
                $itemsInfos[] = ['Téléphone', $cible['telEntreprise'], 'tel:' . $cible['telEntreprise']];
            }
        } else {
            if ($peut('adresse') && !empty($cible['adresseEcole'])) {
                $itemsInfos[] = ['Adresse', $cible['adresseEcole'], null];
            }
            if ($peut('email') && !empty($cible['emailEcole'])) {
                $itemsInfos[] = ['E-mail', $cible['emailEcole'], 'mailto:' . $cible['emailEcole']];
            }
            if ($peut('tel') && !empty($cible['telEcole'])) {
                $itemsInfos[] = ['Téléphone', $cible['telEcole'], 'tel:' . $cible['telEcole']];
            }
        }

        $descCible = $typeCible === 'etudiant'
            ? ($cible['descriptionEtudiant'] ?? '')
            : ($typeCible === 'entreprise' ? ($cible['descriptionEntreprise'] ?? '') : ($cible['descriptionEcole'] ?? ''));
        $afficherDesc = $peut('description') && trim((string)$descCible) !== '';
        $afficherCv = ($typeCible === 'etudiant' && $peut('cv') && !empty($cible['cvEtudiant']) && is_file(dirname(__DIR__) . '/uploads/' . basename($cible['cvEtudiant'])));
      ?>

      <?php if ($itemsInfos || $afficherCv): ?>
        <hr class="sep">
        <h2>Informations publiques</h2>
        <div class="public-info-grid">
          <?php foreach ($itemsInfos as [$lbl, $val, $href]): ?>
            <div class="public-info-item">
              <span class="public-info-label"><?= e($lbl) ?></span>
              <?php if ($href): ?>
                <?php if (in_array($lbl, ['E-mail', 'Téléphone'], true)): ?>
                  <div class="copy-row">
                    <a class="link" href="<?= e($href) ?>"><?= e($val) ?></a>
                    <button type="button" class="btn ghost btn-copy" data-copy="<?= e($val) ?>">Copier</button>
                  </div>
                <?php else: ?>
                  <a class="link" href="<?= e($href) ?>"><?= e($val) ?></a>
                <?php endif; ?>
              <?php else: ?>
                <strong><?= e($val) ?></strong>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($afficherCv): ?>
            <div class="public-info-item">
              <span class="public-info-label">Curriculum Vitae</span>
              <a class="btn ghost" target="_blank" href="index.php?page=doc&doc=cv&public=1&idEtudiant=<?= (int)$idCible ?>">📄 Consulter le CV</a>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <hr class="sep">
      <h2>À propos / Description</h2>
      <?php if ($afficherDesc): ?>
        <div class="public-desc-block"><?= nl2br(e($descCible)) ?></div>
      <?php else: ?>
        <p class="empty">Aucune description publique renseignée pour le moment.</p>
      <?php endif; ?>

      <?php if (!$itemsInfos && !$afficherDesc && !$afficherCv): ?>
        <p class="empty">Aucune information publique supplémentaire n’a été sélectionnée par ce profil.</p>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <?php if ($offresPubliees): ?>
    <section class="review">
      <h2>Offres publiées par <?= e($nomAffiche) ?> (<?= count($offresPubliees) ?>)</h2>
      <div class="offers">
        <?php foreach ($offresPubliees as $op):
          $dLabel = format_date_offre($op['dateCreationOffre'] ?? null);
        ?>
          <article class="offer offer-card" onclick="if(!event.target.closest('a,button,form')) window.location='index.php?page=offre&id=<?= (int)$op['idOffre'] ?>'">
            <div class="card-top">
              <span class="pill"><?= e($op['typeOffre']) ?></span>
              <?php if ($dLabel !== ''): ?><span class="meta">🕒 <?= e($dLabel) ?></span><?php endif; ?>
            </div>
            <h3><a href="index.php?page=offre&id=<?= (int)$op['idOffre'] ?>"><?= e($op['nomOffre']) ?></a></h3>
            <div class="pay"><?= $op['remunerationOffre'] ? e($op['remunerationOffre']) . ' € / mois' : 'Non rémunéré' ?></div>
            <div class="card-actions">
              <a class="btn ghost full-link" href="index.php?page=offre&id=<?= (int)$op['idOffre'] ?>">Consulter l’offre →</a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

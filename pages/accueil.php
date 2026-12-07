<?php
$q = trim($_GET['q'] ?? '');
$t = in_array($_GET['type'] ?? '', ['Stage', 'Alternance', 'Emploi'], true) ? $_GET['type'] : '';

$params = [];
$where = [];

if ($u['type'] === 'ecole') {
    $where[] = "(o.statutOffre = 'validee' OR o.statutOffre = 'en_attente')";
} elseif ($u['type'] === 'entreprise') {
    $where[] = "(o.statutOffre = 'validee' OR (o.idEntreprise = :owner AND o.statutOffre IN ('en_attente','refusee')))";
    $params[':owner'] = $u['idProfil'];
} else {
    $where[] = "o.statutOffre = 'validee'";
}

if ($t !== '') {
    $where[] = 'o.typeOffre = :t';
    $params[':t'] = $t;
}

$motsFiltre = [];
if ($q !== '') {
    $normQ = normaliser_texte($q);
    $motsFiltre = preg_split('/\s+/u', $normQ, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$motsFiltre) {
        $motsFiltre = preg_split('/\s+/u', mb_strtolower($q, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}

$sql = "SELECT o.*, COALESCE(e.nomEntreprise, ec.nomEcole) AS nomOrganisme,
               COALESCE(e.photoEntreprise, ec.photoEcole) AS photoOrganisme,
               COALESCE(e.secteurActiviteEntreprise, '') AS secteurOrganisme,
               COALESCE(e.adresseEntreprise, ec.adresseEcole, '') AS adresseOrganisme,
               CASE WHEN o.idEcole IS NOT NULL THEN 'ecole' ELSE 'entreprise' END AS codeOrganisme,
               CASE WHEN o.idEcole IS NOT NULL THEN 'École' ELSE 'Entreprise' END AS typeOrganisme
        FROM Offres o
        LEFT JOIN Entreprises e ON e.idEntreprise = o.idEntreprise
        LEFT JOIN Ecoles ec ON ec.idEcole = o.idEcole";
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY o.idOffre DESC";

$st = $pdo->prepare($sql);
$st->execute($params);
$offres = $st->fetchAll();
if ($motsFiltre) {
    $offres = array_values(array_filter($offres, static function ($row) use ($motsFiltre) {
        $haystack = normaliser_texte(implode(' ', [
            (string)($row['nomOffre'] ?? ''),
            (string)($row['descriptionOffre'] ?? ''),
            (string)($row['typeOffre'] ?? ''),
            (string)($row['nomOrganisme'] ?? ''),
            (string)($row['secteurOrganisme'] ?? ''),
            (string)($row['adresseOrganisme'] ?? ''),
            (string)($row['typeOrganisme'] ?? ''),
        ]));
        foreach ($motsFiltre as $mot) {
            if ($mot !== '' && mb_strpos($haystack, $mot, 0, 'UTF-8') === false) {
                return false;
            }
        }
        return true;
    }));
}

foreach ($offres as &$offre) {
    $compteurs = $pdo->prepare("SELECT
        (SELECT COUNT(*) FROM VuesOffres v WHERE v.idOffre = ?) AS nbVues,
        (SELECT COUNT(*) FROM InteretsOffres i WHERE i.idOffre = ? AND COALESCE(i.statutCandidature, 'en_attente') != 'refusee') AS nbInteresses");
    $compteurs->execute([$offre['idOffre'], $offre['idOffre']]);
    $stats = $compteurs->fetch();
    $offre['nbVues'] = (int)$stats['nbVues'];
    $offre['nbInteresses'] = (int)$stats['nbInteresses'];
    $offre['interesse'] = false;
    $offre['statutCandidature'] = null;
    if ($u['type'] === 'etudiant') {
        $check = $pdo->prepare('SELECT statutCandidature FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?');
        $check->execute([$u['idProfil'], $offre['idOffre']]);
        $stVal = $check->fetchColumn();
        $offre['statutCandidature'] = $stVal !== false ? $stVal : null;
        $offre['interesse'] = ($stVal !== false && $stVal !== 'refusee');
    }
}
unset($offre);

$titrePage = 'Accueil – CampusConnect';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Bonjour <?= e($u['nom']) ?></h1>

<?php if (in_array($u['type'], ['entreprise', 'ecole'], true)): ?>
  <details class="create" <?= $flash ? 'open' : '' ?>>
    <summary>Créer une offre</summary>
    <form method="post" action="index.php?page=accueil">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="creer_offre">
      <div class="row">
        <div><label for="nomOffre">Intitulé *</label><input id="nomOffre" name="nomOffre" required></div>
        <div><label for="typeOffre">Type *</label><select id="typeOffre" name="typeOffre"><option>Stage</option><option>Alternance</option><option>Emploi</option></select></div>
      </div>
      <label for="remunerationOffre">Rémunération (€ / mois)</label>
      <input id="remunerationOffre" name="remunerationOffre" type="number" min="0" step="10" value="0">
      <label for="descriptionOffre">Description de l’offre</label>
      <textarea id="descriptionOffre" name="descriptionOffre" rows="4"></textarea>
      <button class="btn" type="submit">Publier l’offre</button>
    </form>
  </details>
<?php endif; ?>

<?php if ($u['type'] === 'ecole'):
  $attente = $pdo->query("SELECT o.idOffre, o.idEntreprise, o.nomOffre, o.descriptionOffre, o.typeOffre, o.remunerationOffre, e.nomEntreprise, e.photoEntreprise
    FROM Offres o JOIN Entreprises e ON e.idEntreprise = o.idEntreprise
    WHERE o.statutOffre = 'en_attente' ORDER BY o.idOffre ASC")->fetchAll();
?>
  <section class="review">
    <h2>Offres en attente de validation</h2>
    <?php if (!$attente): ?><p class="empty">Aucune offre à valider.</p><?php endif; ?>
    <?php foreach ($attente as $a): ?>
      <article class="offer">
        <h3><a href="index.php?page=offre&id=<?= (int)$a['idOffre'] ?>"><?= e($a['nomOffre']) ?></a></h3>
        <div class="org-line"><?= render_avatar_link($a['photoEntreprise'] ?? null, $a['nomEntreprise'], 'entreprise', (int)$a['idEntreprise'], 'avatar-sm') ?><a class="meta link-subtle" href="<?= e(profil_public_url('entreprise', (int)$a['idEntreprise'])) ?>"><?= e($a['nomEntreprise']) ?></a><span class="meta"> (Entreprise) – <?= e($a['typeOffre']) ?></span></div>
        <div class="pay"><?= $a['remunerationOffre'] ? e($a['remunerationOffre']) . ' € / mois' : 'Non rémunéré' ?></div>
        <div class="row-actions">
          <a class="btn ghost" href="index.php?page=offre&id=<?= (int)$a['idOffre'] ?>">Voir le détail</a>
          <form method="post" action="index.php?page=accueil">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="traiter_offre">
            <input type="hidden" name="idOffre" value="<?= (int)$a['idOffre'] ?>">
            <input type="hidden" name="decision" value="validee">
            <button class="btn" type="submit">Valider l’offre</button>
          </form>
          <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Refuser cette offre ?')">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="traiter_offre">
            <input type="hidden" name="idOffre" value="<?= (int)$a['idOffre'] ?>">
            <input type="hidden" name="decision" value="refusee">
            <button class="btn reject" type="submit">Refuser</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if ($u['type'] === 'entreprise'):
  $mesAttentes = $pdo->prepare("SELECT idOffre, nomOffre, statutOffre FROM Offres WHERE idEntreprise = ? AND statutOffre IN ('en_attente','refusee') ORDER BY idOffre DESC");
  $mesAttentes->execute([$u['idProfil']]);
  $mesAttentes = $mesAttentes->fetchAll();
  if ($mesAttentes): ?>
    <section class="review"><h2>Suivi de mes offres</h2>
      <?php foreach ($mesAttentes as $m): ?><p><a href="index.php?page=offre&id=<?= (int)$m['idOffre'] ?>"><strong><?= e($m['nomOffre']) ?></strong></a> — <?= $m['statutOffre'] === 'en_attente' ? 'En attente de validation' : 'Refusée par une école' ?></p><?php endforeach; ?>
    </section>
  <?php endif;
endif; ?>

<?php if ($u['type'] === 'ecole'):
  $stInteretsEcole = $pdo->prepare("SELECT o.idOffre, o.nomOffre, o.typeOffre,
                                           et.idEtudiant, et.prenomEtudiant, et.nomEtudiant, et.emailEtudiant, et.formationEtudiant, et.ecoleEtudiant,
                                           i.dateInteret, i.statutCandidature, i.statutReussite, i.dateRdv
                                    FROM InteretsOffres i
                                    JOIN Offres o ON o.idOffre = i.idOffre
                                    JOIN Etudiants et ON et.idEtudiant = i.idEtudiant
                                    WHERE o.idEcole = ?
                                      AND COALESCE(i.statutCandidature, 'en_attente') != 'refusee'
                                      AND COALESCE(i.supprimeEntreprise, 0) = 0
                                    ORDER BY i.dateInteret DESC");
  $stInteretsEcole->execute([$u['idProfil']]);
  $interetsEcole = $stInteretsEcole->fetchAll();
  if ($interetsEcole): ?>
    <section class="review">
      <h2>Élèves intéressés par les offres de mon école (<?= count($interetsEcole) ?>)</h2>
      <div class="offers">
        <?php foreach ($interetsEcole as $ie):
          $dIe = format_date_offre($ie['dateInteret'] ?? null);
          $stIe = $ie['statutCandidature'] ?? 'en_attente';
        ?>
          <article class="offer cand-compact-card">
            <div class="card-top">
              <span class="pill"><?= e($ie['typeOffre']) ?></span>
              <span class="pill <?= $stIe === 'acceptee' ? 'ok-pill' : '' ?>"><?= $stIe === 'acceptee' ? 'Accepté(e)' : 'Intéressé(e)' ?></span>
              <?php if ($dIe !== ''): ?><span class="meta">🕒 <?= e($dIe) ?></span><?php endif; ?>
            </div>
            <h3><a class="link-subtle" href="<?= e(profil_public_url('etudiant', (int)$ie['idEtudiant'])) ?>"><?= e($ie['prenomEtudiant'] . ' ' . $ie['nomEtudiant']) ?></a></h3>
            <p class="meta">Offre : <a class="link" href="index.php?page=offre&id=<?= (int)$ie['idOffre'] ?>"><strong><?= e($ie['nomOffre']) ?></strong></a></p>
            <p class="meta"><?= e($ie['formationEtudiant']) ?> – <?= e($ie['ecoleEtudiant']) ?></p>
            <p class="cand-contact-item"><strong>E-mail :</strong> <a class="link" href="mailto:<?= e($ie['emailEtudiant']) ?>"><?= e($ie['emailEtudiant']) ?></a></p>
            <div class="card-actions">
              <a class="btn ghost full-link" href="index.php?page=offre&id=<?= (int)$ie['idOffre'] ?>">Gérer la candidature →</a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif;
endif; ?>

<?php if ($u['type'] === 'etudiant'):
  $stCand = $pdo->prepare("SELECT i.dateInteret, i.statutCandidature, i.statutReussite, i.dateReussite, i.commentaireReussite,
                                 i.dateDecision, i.dateRdv, i.lieuRdv, i.noteEntreprise,
                                 i.dateRdvProposee, i.lieuRdvPropose, i.rdvConfirme, i.notifEtudiantLu,
                                 i.supprimeEtudiant,
                                 o.idOffre, o.nomOffre, o.typeOffre, o.remunerationOffre, o.statutOffre,
                                 COALESCE(e.nomEntreprise, ec.nomEcole) AS nomOrganisme,
                                 COALESCE(e.photoEntreprise, ec.photoEcole) AS photoOrganisme,
                                 CASE WHEN o.idEcole IS NOT NULL THEN 'ecole' ELSE 'entreprise' END AS codeOrganisme,
                                 COALESCE(o.idEcole, o.idEntreprise) AS idOrganisme
                          FROM InteretsOffres i
                          JOIN Offres o ON o.idOffre = i.idOffre
                          LEFT JOIN Entreprises e ON e.idEntreprise = o.idEntreprise
                          LEFT JOIN Ecoles ec ON ec.idEcole = o.idEcole
                          WHERE i.idEtudiant = ?
                          ORDER BY i.dateInteret DESC");
  $stCand->execute([$u['idProfil']]);
  $toutesCandidatures = $stCand->fetchAll();

  $nonSupprimees = array_values(array_filter($toutesCandidatures, static function ($row) {
      return (int)($row['supprimeEtudiant'] ?? 0) === 0;
  }));
  $corbeilleEtudiant = array_values(array_filter($toutesCandidatures, static function ($row) {
      return (int)($row['supprimeEtudiant'] ?? 0) === 1;
  }));

  $candidaturesActives = array_values(array_filter($nonSupprimees, static function ($row) {
      return ($row['statutCandidature'] ?? 'en_attente') !== 'refusee';
  }));
  $candidaturesRefusees = array_values(array_filter($nonSupprimees, static function ($row) {
      return ($row['statutCandidature'] ?? 'en_attente') === 'refusee';
  }));
  $nonLus = array_values(array_filter($nonSupprimees, static function ($row) {
      $aStatut = in_array($row['statutCandidature'] ?? 'en_attente', ['acceptee', 'refusee'], true);
      $aReussite = in_array($row['statutReussite'] ?? '', ['reussie', 'echoue'], true);
      return ($aStatut || $aReussite) && (int)($row['notifEtudiantLu'] ?? 1) === 0;
  }));

  if ($nonLus): ?>
    <section class="review notif-banner">
      <div class="notif-head">
        <h2>🔔 Nouvelles réponses sur vos candidatures (<?= count($nonLus) ?>)</h2>
        <form method="post" action="index.php?page=accueil">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="marquer_notifs_lues">
          <button class="btn ghost" type="submit">Marquer comme lues</button>
        </form>
      </div>
      <?php foreach ($nonLus as $nl):
        $srNl = $nl['statutReussite'] ?? null;
      ?>
        <?php if ($srNl === 'reussie'): ?>
          <p class="msg ok">
            🏆 <strong><?= e($nl['nomOrganisme']) ?></strong> a <strong>officiellement accepté la réussite</strong> de votre rendu pour <a class="link" href="index.php?page=offre&id=<?= (int)$nl['idOffre'] ?>"><?= e($nl['nomOffre']) ?></a>.
            <?php if (!empty($nl['commentaireReussite'])): ?><br><span class="meta">Commentaire : <?= e($nl['commentaireReussite']) ?></span><?php endif; ?>
          </p>
        <?php elseif ($srNl === 'echoue'): ?>
          <p class="msg err">
            ⚠️ <strong><?= e($nl['nomOrganisme']) ?></strong> a <strong>officiellement refusé la réussite</strong> de votre rendu pour <a class="link" href="index.php?page=offre&id=<?= (int)$nl['idOffre'] ?>"><?= e($nl['nomOffre']) ?></a>.
            <?php if (!empty($nl['commentaireReussite'])): ?><br><span class="meta">Commentaire : <?= e($nl['commentaireReussite']) ?></span><?php endif; ?>
          </p>
        <?php elseif (($nl['statutCandidature'] ?? '') === 'acceptee'): ?>
          <p class="msg ok">
            <strong><?= e($nl['nomOrganisme']) ?></strong> a <strong>accepté</strong> votre intérêt pour l’offre <a class="link" href="index.php?page=offre&id=<?= (int)$nl['idOffre'] ?>"><?= e($nl['nomOffre']) ?></a>. Pensez à convenir d’une date de rendez-vous !
          </p>
        <?php else: ?>
          <p class="msg err">
            <strong><?= e($nl['nomOrganisme']) ?></strong> n’a pas retenu votre candidature pour <a class="link" href="index.php?page=offre&id=<?= (int)$nl['idOffre'] ?>"><?= e($nl['nomOffre']) ?></a> : vous avez été averti(e) et retiré(e) de la liste des candidats de cette offre.
            <?php if (!empty($nl['noteEntreprise'])): ?><br><span class="meta">Message de l’entreprise : <?= e($nl['noteEntreprise']) ?></span><?php endif; ?>
          </p>
        <?php endif; ?>
      <?php endforeach; ?>
    </section>
  <?php endif;

  if ($candidaturesActives): ?>
    <section class="review">
      <h2>Mes candidatures / Intérêts envoyés (<?= count($candidaturesActives) ?>)</h2>
      <div class="offers">
        <?php foreach ($candidaturesActives as $mc):
          $mcDate = format_date_offre($mc['dateInteret'] ?? null);
          $estDispo = ($mc['statutOffre'] === 'validee');
          $statutCand = $mc['statutCandidature'] ?? 'en_attente';
          $estAcceptee = ($statutCand === 'acceptee');
          $statutReussite = $mc['statutReussite'] ?? null;
          $rdvActuel = $mc['dateRdv'] ?: ($mc['dateRdvProposee'] ?? '');
          $lieuActuel = $mc['lieuRdv'] ?: ($mc['lieuRdvPropose'] ?? '');
          $inputRdvVal = '';
          if ($rdvActuel) {
              $dtRdv = date_create($rdvActuel);
              if ($dtRdv) $inputRdvVal = $dtRdv->format('Y-m-d\TH:i');
          }
          $peutMettreCorbeille = $estAcceptee || in_array($statutReussite, ['reussie', 'echoue'], true);
        ?>
          <article class="offer cand-compact-card">
            <div class="card-top">
              <span class="pill"><?= e($mc['typeOffre']) ?></span>
              <?php if ($statutReussite === 'reussie'): ?>
                <span class="pill ok-pill">Réussite acceptée</span>
              <?php elseif ($statutReussite === 'echoue'): ?>
                <span class="pill err-pill">Réussite refusée</span>
              <?php elseif ($estAcceptee): ?>
                <span class="pill ok-pill">Accepté(e) — RDV à convenir</span>
              <?php elseif (!$estDispo): ?>
                <span class="pill warn-pill">Offre indisponible</span>
              <?php else: ?>
                <span class="pill">En attente de réponse</span>
              <?php endif; ?>
              <?php if ($mcDate !== ''): ?><span class="meta">🕒 <?= e($mcDate) ?></span><?php endif; ?>
            </div>

            <h3><a href="index.php?page=offre&id=<?= (int)$mc['idOffre'] ?>"><?= e($mc['nomOffre']) ?></a></h3>
            <div class="org-line"><?= render_avatar_link($mc['photoOrganisme'] ?? null, $mc['nomOrganisme'], $mc['codeOrganisme'] ?? 'entreprise', (int)$mc['idOrganisme'], 'avatar-sm') ?><a class="meta link-subtle" href="<?= e(profil_public_url($mc['codeOrganisme'] ?? 'entreprise', (int)$mc['idOrganisme'])) ?>"><?= e($mc['nomOrganisme']) ?></a></div>
            <div class="pay"><?= $mc['remunerationOffre'] ? e($mc['remunerationOffre']) . ' € / mois' : 'Non rémunéré' ?></div>

            <?php if ($statutReussite === 'reussie'): ?>
              <div class="msg ok">
                🏆 Réussite officiellement <strong>acceptée</strong> par l’entreprise après le rendu.
                <?php if (!empty($mc['commentaireReussite'])): ?><br><span class="meta"><?= e($mc['commentaireReussite']) ?></span><?php endif; ?>
              </div>
            <?php elseif ($statutReussite === 'echoue'): ?>
              <div class="msg err">
                ⚠️ Réussite officiellement <strong>refusée</strong> par l’entreprise après le rendu.
                <?php if (!empty($mc['commentaireReussite'])): ?><br><span class="meta"><?= e($mc['commentaireReussite']) ?></span><?php endif; ?>
              </div>
            <?php endif; ?>

            <details class="cand-expand">
              <summary class="btn ghost cand-expand-btn">
                <span class="when-closed">Agrandir le suivi</span>
                <span class="when-open">Réduire</span>
              </summary>

              <div class="cand-details-body">
                <?php if ($estAcceptee): ?>
                  <div class="rdv-box">
                    <strong>📅 Rendez-vous avec l’entreprise :</strong>
                    <?php if (!empty($mc['dateRdv'])): ?>
                      <?php $dtConf = date_create($mc['dateRdv']); ?>
                      <p class="meta">
                        <?= (int)($mc['rdvConfirme'] ?? 0) === 1 ? '✓ Créneau fixé :' : 'Créneau en cours :' ?>
                        <strong><?= e($dtConf ? $dtConf->format('d/m/Y à H:i') : $mc['dateRdv']) ?></strong>
                        <?php if (!empty($mc['lieuRdv'])): ?> — <?= e($mc['lieuRdv']) ?><?php endif; ?>
                      </p>
                    <?php else: ?>
                      <p class="meta">Aucune date fixée pour le moment : proposez un créneau ci-dessous.</p>
                    <?php endif; ?>

                    <form method="post" action="index.php?page=accueil" class="rdv-form">
                      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                      <input type="hidden" name="action" value="convenir_rdv">
                      <input type="hidden" name="retour" value="accueil">
                      <input type="hidden" name="idOffre" value="<?= (int)$mc['idOffre'] ?>">
                      <label for="rdv_acc_<?= (int)$mc['idOffre'] ?>">Date et heure souhaitées *</label>
                      <input id="rdv_acc_<?= (int)$mc['idOffre'] ?>" name="dateRdv" type="datetime-local" value="<?= e($inputRdvVal) ?>" required>
                      <label for="lieu_acc_<?= (int)$mc['idOffre'] ?>">Lieu ou lien (visio, agence...)</label>
                      <input id="lieu_acc_<?= (int)$mc['idOffre'] ?>" name="lieuRdv" type="text" value="<?= e($lieuActuel) ?>" placeholder="Ex. Visio Teams, bureau Lille...">
                      <button class="btn" type="submit"><?= !empty($mc['dateRdv']) ? 'Mettre à jour le RDV' : 'Convenir d’une date de RDV' ?></button>
                    </form>
                  </div>
                <?php endif; ?>

                <div class="card-actions">
                  <a class="btn ghost full-link" href="index.php?page=offre&id=<?= (int)$mc['idOffre'] ?>">Voir l’offre</a>
                  <?php if ($estDispo && !$estAcceptee): ?>
                    <form method="post" action="index.php?page=offre&id=<?= (int)$mc['idOffre'] ?>">
                      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                      <input type="hidden" name="action" value="interet">
                      <input type="hidden" name="idOffre" value="<?= (int)$mc['idOffre'] ?>">
                      <input type="hidden" name="actionInteret" value="retirer">
                      <button class="btn ghost full-link" type="submit">Retirer mon intérêt</button>
                    </form>
                  <?php endif; ?>
                  <?php if ($peutMettreCorbeille): ?>
                    <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Déplacer cette candidature acceptée/évaluée dans la corbeille ?')">
                      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                      <input type="hidden" name="action" value="corbeille_candidature">
                      <input type="hidden" name="mode" value="mettre_corbeille">
                      <input type="hidden" name="idOffre" value="<?= (int)$mc['idOffre'] ?>">
                      <button class="btn reject full-link" type="submit">🗑 Mettre à la corbeille</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            </details>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif;

  if ($candidaturesRefusees): ?>
    <section class="review">
      <h2>Candidatures non retenues (<?= count($candidaturesRefusees) ?>)</h2>
      <p class="meta">Ces candidatures ont été refusées par l’entreprise et retirées de la liste active des candidats.</p>
      <?php foreach ($candidaturesRefusees as $mr): ?>
        <div class="refused-row">
          <div>
            <strong><?= e($mr['nomOffre']) ?></strong> — <span class="meta"><?= e($mr['nomOrganisme']) ?></span>
            <?php if (!empty($mr['noteEntreprise'])): ?><div class="meta">Motif / note : <?= e($mr['noteEntreprise']) ?></div><?php endif; ?>
          </div>
          <div class="refused-actions">
            <span class="pill err-pill">Refusée & retirée</span>
            <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Déplacer cette candidature refusée dans la corbeille ?')">
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
              <input type="hidden" name="action" value="corbeille_candidature">
              <input type="hidden" name="mode" value="mettre_corbeille">
              <input type="hidden" name="idOffre" value="<?= (int)$mr['idOffre'] ?>">
              <button class="btn ghost" type="submit">🗑 Corbeille</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif;

  if ($corbeilleEtudiant): ?>
    <details class="review trash-section">
      <summary class="trash-summary">🗑 Corbeille des candidatures (<?= count($corbeilleEtudiant) ?>)</summary>
      <p class="meta">Retrouvez ici vos candidatures acceptées ou refusées placées dans la corbeille.</p>
      <?php foreach ($corbeilleEtudiant as $cb):
        $srCb = $cb['statutReussite'] ?? null;
        $labelCb = $srCb === 'reussie' ? 'Réussite acceptée' : ($srCb === 'echoue' ? 'Réussite refusée' : (($cb['statutCandidature'] ?? '') === 'acceptee' ? 'Acceptée' : 'Refusée'));
      ?>
        <div class="refused-row">
          <div>
            <strong><?= e($cb['nomOffre']) ?></strong> — <span class="meta"><?= e($cb['nomOrganisme']) ?></span>
            <span class="pill"><?= e($labelCb) ?></span>
          </div>
          <div class="refused-actions">
            <form method="post" action="index.php?page=accueil">
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
              <input type="hidden" name="action" value="corbeille_candidature">
              <input type="hidden" name="mode" value="restaurer">
              <input type="hidden" name="idOffre" value="<?= (int)$cb['idOffre'] ?>">
              <button class="btn ghost" type="submit">Restaurer</button>
            </form>
            <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Supprimer définitivement cette candidature ?')">
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
              <input type="hidden" name="action" value="corbeille_candidature">
              <input type="hidden" name="mode" value="supprimer_definitif">
              <input type="hidden" name="idOffre" value="<?= (int)$cb['idOffre'] ?>">
              <button class="btn reject" type="submit">Supprimer</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </details>
  <?php endif;
endif; ?>

<form class="tools" method="get" action="index.php" id="filterForm">
  <input type="hidden" name="page" value="accueil">
  <div class="search-input-wrap">
    <input id="searchQueryInput" name="q" type="search" value="<?= e($q) ?>" placeholder="Rechercher une offre, une description, un secteur, une entreprise ou une école" aria-label="Rechercher">
    
  </div>
  <select name="type" id="filterTypeSelect" aria-label="Filtrer par type">
    <option value="">Tous les types</option>
    <?php foreach (['Stage', 'Alternance', 'Emploi'] as $x): ?>
      <option value="<?= e($x) ?>" <?= $x === $t ? 'selected' : '' ?>><?= e($x) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn ghost" type="submit">Rechercher</button>
  <a class="btn ghost" id="resetFiltersBtn" href="index.php?page=accueil" <?= ($q === '' && $t === '') ? 'hidden' : '' ?>>Réinitialiser</a>
</form>

<div class="offers">
  <?php foreach ($offres as $o):
    $dateLabel = format_date_offre($o['dateCreationOffre'] ?? null);
    $peutSupprimer = ($u['type'] === 'ecole') || ($u['type'] === 'entreprise' && (int)$o['idEntreprise'] === (int)$u['idProfil']);
  ?>
    <article class="offer offer-card" onclick="if(!event.target.closest('a,button,form')) window.location='index.php?page=offre&id=<?= (int)$o['idOffre'] ?>'">
      <div class="card-top">
        <span class="pill"><?= e($o['typeOffre']) ?></span>
        <?php if ($dateLabel !== ''): ?><span class="meta">🕒 <?= e($dateLabel) ?></span><?php endif; ?>
        <?php if ($o['interesse']): ?><span class="pill ok-pill">Intéressé(e)</span><?php endif; ?>
      </div>
      <h3><a href="index.php?page=offre&id=<?= (int)$o['idOffre'] ?>"><?= e($o['nomOffre']) ?></a></h3>
      <?php $orgId = !empty($o['idEcole']) ? (int)$o['idEcole'] : (int)($o['idEntreprise'] ?? 0); ?>
      <div class="org-line"><?= render_avatar_link($o['photoOrganisme'] ?? null, $o['nomOrganisme'], $o['codeOrganisme'] ?? 'entreprise', $orgId, 'avatar-sm') ?><a class="meta link-subtle" href="<?= e(profil_public_url($o['codeOrganisme'] ?? 'entreprise', $orgId)) ?>"><?= e($o['nomOrganisme']) ?> (<?= e($o['typeOrganisme']) ?>)</a></div>
      <?php if (!empty($o['descriptionOffre'])): ?><p class="excerpt"><?= e(mb_strimwidth($o['descriptionOffre'], 0, 120, '…')) ?></p><?php endif; ?>
      <div class="pay"><?= $o['remunerationOffre'] ? e($o['remunerationOffre']) . ' € / mois' : 'Non rémunéré' ?></div>
      <p class="meta stats">👁 <?= (int)$o['nbVues'] ?> vue(s) · <?= (int)$o['nbInteresses'] ?> intéressé(s)</p>
      <?php if ($u['type'] !== 'etudiant' && $o['statutOffre'] !== 'validee'): ?>
        <p class="msg <?= $o['statutOffre'] === 'refusee' ? 'err' : '' ?>"><?= $o['statutOffre'] === 'refusee' ? 'Offre refusée' : 'En attente de validation' ?></p>
      <?php endif; ?>
      <div class="card-actions">
        <a class="btn ghost full-link" href="index.php?page=offre&id=<?= (int)$o['idOffre'] ?>">Consulter l’offre →</a>
        <?php if ($peutSupprimer): ?>
          <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Supprimer cette offre ?')">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="supprimer_offre">
            <input type="hidden" name="idOffre" value="<?= (int)$o['idOffre'] ?>">
            <button class="btn reject full-link" type="submit">Supprimer</button>
          </form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <?php if (!$offres): ?><p class="empty">Aucune offre ne correspond à votre recherche<?php if ($q !== ''): ?> « <?= e($q) ?> »<?php endif; ?>.</p><?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

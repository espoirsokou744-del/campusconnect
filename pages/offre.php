<?php
$idOffre = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$st = $pdo->prepare("SELECT o.*,
           e.nomEntreprise, e.adresseEntreprise, e.secteurActiviteEntreprise, e.descriptionEntreprise, e.photoEntreprise, e.telEntreprise, e.emailEntreprise,
           ec.nomEcole, ec.adresseEcole, ec.descriptionEcole, ec.photoEcole, ec.telEcole, ec.emailEcole
    FROM Offres o
    LEFT JOIN Entreprises e ON e.idEntreprise = o.idEntreprise
    LEFT JOIN Ecoles ec ON ec.idEcole = o.idEcole
    WHERE o.idOffre = ?");
$st->execute([$idOffre ?: 0]);
$offre = $st->fetch();

$titrePage = ($offre ? $offre['nomOffre'] : 'Offre') . ' – CampusConnect';
require dirname(__DIR__) . '/includes/header.php';

if (!$offre) {
    echo '<p class="msg err">Offre introuvable.</p><a href="index.php?page=accueil" class="back-link">← Retour</a>';
} else {
    $estProprietaireEntreprise = ($u['type'] === 'entreprise' && (int)$offre['idEntreprise'] === (int)$u['idProfil']);
    $estProprietaireEcole = ($u['type'] === 'ecole' && (int)($offre['idEcole'] ?? 0) === (int)$u['idProfil']);
    $peutGererCandidats = ($estProprietaireEntreprise || $estProprietaireEcole);
    if ($offre['statutOffre'] !== 'validee' && (($u['type'] === 'etudiant') || ($u['type'] === 'entreprise' && !$estProprietaireEntreprise))) {
        echo '<p class="msg err">Accès non autorisé à cette offre.</p><a href="index.php?page=accueil" class="back-link">← Retour</a>';
    } else {
        if ($u['type'] === 'etudiant' && $offre['statutOffre'] === 'validee') {
            $pdo->prepare('INSERT IGNORE INTO VuesOffres (idEtudiant, idOffre) VALUES (?, ?)')->execute([$u['idProfil'], $idOffre]);
        }
        $compteurs = $pdo->prepare("SELECT
            (SELECT COUNT(*) FROM VuesOffres v WHERE v.idOffre = ?) AS nbVues,
            (SELECT COUNT(*) FROM InteretsOffres i WHERE i.idOffre = ? AND COALESCE(i.statutCandidature, 'en_attente') != 'refusee') AS nbInteresses");
        $compteurs->execute([$idOffre, $idOffre]);
        $stats = $compteurs->fetch();

        $interesse = false;
        $dateInteret = null;
        $candInfo = null;
        if ($u['type'] === 'etudiant') {
            $check = $pdo->prepare('SELECT dateInteret, statutCandidature, dateRdv, lieuRdv, noteEntreprise, dateRdvProposee, lieuRdvPropose, rdvConfirme FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?');
            $check->execute([$u['idProfil'], $idOffre]);
            $candInfo = $check->fetch();
            if ($candInfo) {
                $dateInteret = $candInfo['dateInteret'];
                $interesse = (($candInfo['statutCandidature'] ?? 'en_attente') !== 'refusee');
            }
        }

        $candidats = [];
        $corbeilleEntreprise = [];
        if ($peutGererCandidats) {
            $stCand = $pdo->prepare("SELECT et.idEtudiant, et.nomEtudiant, et.prenomEtudiant, et.formationEtudiant,
                                    et.ecoleEtudiant, et.descriptionEtudiant, et.photoEtudiant, et.emailEtudiant, et.telEtudiant,
                                    et.cvEtudiant, et.lettreMotivationEtudiant,
                                    i.dateInteret, i.statutCandidature, i.statutReussite, i.dateReussite, i.commentaireReussite,
                                    i.dateRdv, i.lieuRdv, i.noteEntreprise,
                                    i.dateRdvProposee, i.lieuRdvPropose, i.rdvConfirme, i.supprimeEntreprise
                             FROM InteretsOffres i
                             JOIN Etudiants et ON et.idEtudiant = i.idEtudiant
                             WHERE i.idOffre = ?
                               AND COALESCE(i.statutCandidature, 'en_attente') != 'refusee'
                               AND COALESCE(i.supprimeEntreprise, 0) = 0
                             ORDER BY i.dateInteret DESC");
            $stCand->execute([$idOffre]);
            $candidats = $stCand->fetchAll();

            $stTrashEnt = $pdo->prepare("SELECT et.idEtudiant, et.nomEtudiant, et.prenomEtudiant, et.emailEtudiant,
                                         i.statutCandidature, i.statutReussite
                                  FROM InteretsOffres i
                                  JOIN Etudiants et ON et.idEtudiant = i.idEtudiant
                                  WHERE i.idOffre = ?
                                    AND (COALESCE(i.statutCandidature, 'en_attente') = 'refusee' OR COALESCE(i.supprimeEntreprise, 0) = 1)
                                  ORDER BY i.dateInteret DESC");
            $stTrashEnt->execute([$idOffre]);
            $corbeilleEntreprise = $stTrashEnt->fetchAll();
        }

        $estEntreprise = !empty($offre['idEntreprise']);
        $nomOrganisme = $estEntreprise ? $offre['nomEntreprise'] : $offre['nomEcole'];
        $typeOrganisme = $estEntreprise ? 'Entreprise' : 'École';
        $emailContact = $estEntreprise ? $offre['emailEntreprise'] : $offre['emailEcole'];
        $telContact = $estEntreprise ? $offre['telEntreprise'] : $offre['telEcole'];
        $adresseOrganisme = $estEntreprise ? $offre['adresseEntreprise'] : $offre['adresseEcole'];
        $descOrganisme = $estEntreprise ? $offre['descriptionEntreprise'] : $offre['descriptionEcole'];
        $dateLabel = format_date_offre($offre['dateCreationOffre'] ?? null);
        $peutSupprimer = ($u['type'] === 'ecole') || ($u['type'] === 'entreprise' && (int)$offre['idEntreprise'] === (int)$u['idProfil']);
        ?>
        <a href="index.php?page=accueil" class="back-link">← Retour à toutes les offres</a>
        <div class="product-layout">
          <section class="product-main">
            <div class="card-top">
              <span class="pill"><?= e($offre['typeOffre']) ?></span>
              <span class="meta"><?= e($typeOrganisme) ?></span>
              <?php if ($dateLabel !== ''): ?><span class="meta">🕒 <?= e($dateLabel) ?></span><?php endif; ?>
            </div>
            <h1><?= e($offre['nomOffre']) ?></h1>
            <?php $idOrganisme = $estEntreprise ? (int)$offre['idEntreprise'] : (int)$offre['idEcole']; $codeOrg = $estEntreprise ? 'entreprise' : 'ecole'; ?>
            <div class="org-line org-title"><?= render_avatar_link($estEntreprise ? ($offre['photoEntreprise'] ?? null) : ($offre['photoEcole'] ?? null), $nomOrganisme, $codeOrg, $idOrganisme, 'avatar-md') ?><span>Proposée par <a class="link" href="<?= e(profil_public_url($codeOrg, $idOrganisme)) ?>"><strong><?= e($nomOrganisme) ?></strong></a></span></div>
            <div class="stats-bar">
              <span>👁 <strong><?= (int)$stats['nbVues'] ?></strong> vue(s)</span>
              <span>·</span>
              <span>🙋 <strong><?= (int)$stats['nbInteresses'] ?></strong> intéressé(s)</span>
            </div>
            <hr class="sep">
            <h2>Description de l’offre</h2>
            <?php if (!empty($offre['descriptionOffre'])): ?>
              <div class="offer-description"><?= nl2br(e($offre['descriptionOffre'])) ?></div>
            <?php else: ?>
              <p class="empty">Aucune description renseignée.</p>
            <?php endif; ?>
            <hr class="sep">
            <h2>À propos de <?= e($nomOrganisme) ?></h2>
            <?php if ($estEntreprise && !empty($offre['secteurActiviteEntreprise'])): ?>
              <p><strong>Secteur :</strong> <?= e($offre['secteurActiviteEntreprise']) ?></p>
            <?php endif; ?>
            <?php if (!empty($adresseOrganisme)): ?>
              <p><strong>Adresse :</strong> <?= e($adresseOrganisme) ?></p>
            <?php endif; ?>
            <?php if (!empty($descOrganisme)): ?>
              <p class="offer-description"><?= nl2br(e($descOrganisme)) ?></p>
            <?php endif; ?>
          </section>

          <aside class="product-buybox">
            <div class="buybox-price"><?= $offre['remunerationOffre'] ? e($offre['remunerationOffre']) . ' € <span>/ mois</span>' : 'Non rémunéré' ?></div>
            <p class="meta">Contrat : <strong><?= e($offre['typeOffre']) ?></strong></p>
            <div class="contact-card">
              <h3>Coordonnées de contact</h3>
              <div class="contact-field">
                <strong>E-mail :</strong>
                <?php if ($emailContact): ?>
                  <div class="copy-row">
                    <a class="link" href="mailto:<?= e($emailContact) ?>"><?= e($emailContact) ?></a>
                    <button type="button" class="btn ghost btn-copy" data-copy="<?= e($emailContact) ?>">Copier</button>
                  </div>
                <?php else: ?>
                  <span class="meta">Non renseigné</span>
                <?php endif; ?>
              </div>
              <div class="contact-field">
                <strong>Téléphone :</strong>
                <?php if ($telContact): ?>
                  <div class="copy-row">
                    <a class="link" href="tel:<?= e($telContact) ?>"><?= e($telContact) ?></a>
                    <button type="button" class="btn ghost btn-copy" data-copy="<?= e($telContact) ?>">Copier</button>
                  </div>
                <?php else: ?>
                  <span class="meta">Non renseigné</span>
                <?php endif; ?>
              </div>
            </div>

            <?php if ($u['type'] === 'etudiant' && $offre['statutOffre'] === 'validee'):
              $stCandEt = $candInfo['statutCandidature'] ?? null;
              if ($stCandEt === 'refusee'): ?>
                <div class="msg err">
                  Candidature non retenue : vous avez été averti(e) et retiré(e) de la liste pour cette offre.
                  <?php if (!empty($candInfo['noteEntreprise'])): ?><br><span class="meta">Note : <?= e($candInfo['noteEntreprise']) ?></span><?php endif; ?>
                </div>
              <?php elseif ($stCandEt === 'acceptee'):
                $rdvEtVal = '';
                $rdvRawEt = $candInfo['dateRdv'] ?: ($candInfo['dateRdvProposee'] ?? '');
                if ($rdvRawEt) {
                    $dtE = date_create($rdvRawEt);
                    if ($dtE) $rdvEtVal = $dtE->format('Y-m-d\TH:i');
                }
                $lieuEtVal = $candInfo['lieuRdv'] ?: ($candInfo['lieuRdvPropose'] ?? '');
              ?>
                <div class="msg ok">
                  🎉 Félicitations, votre candidature a été <strong>acceptée</strong> ! Convenez d’une date de rendez-vous avec l’entreprise.
                </div>
                <?php if (!empty($candInfo['dateRdv'])): $dtFix = date_create($candInfo['dateRdv']); ?>
                  <p class="meta">📅 RDV fixé : <strong><?= e($dtFix ? $dtFix->format('d/m/Y à H:i') : $candInfo['dateRdv']) ?></strong><?= !empty($candInfo['lieuRdv']) ? ' — ' . e($candInfo['lieuRdv']) : '' ?></p>
                <?php endif; ?>
                <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="rdv-form">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="action" value="convenir_rdv">
                  <input type="hidden" name="retour" value="offre">
                  <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                  <label for="rdv_offre_et">Convenir d’une date & heure de RDV *</label>
                  <input id="rdv_offre_et" name="dateRdv" type="datetime-local" value="<?= e($rdvEtVal) ?>" required>
                  <label for="lieu_offre_et">Lieu / modalité</label>
                  <input id="lieu_offre_et" name="lieuRdv" type="text" value="<?= e($lieuEtVal) ?>" placeholder="Ex. Entretien visio, agence...">
                  <button class="btn" type="submit"><?= !empty($candInfo['dateRdv']) ? 'Modifier la date de RDV' : 'Valider la date de RDV' ?></button>
                </form>
              <?php else: ?>
                <?php if ($interesse && $dateInteret): $dInt = format_date_offre($dateInteret); ?>
                  <p class="meta">✓ Intérêt envoyé<?= $dInt !== '' ? ' le ' . e($dInt) : '' ?> — En attente de réponse</p>
                <?php endif; ?>
                <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="action" value="interet">
                  <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="actionInteret" value="<?= $interesse ? 'retirer' : 'ajouter' ?>">
                  <button class="btn <?= $interesse ? 'ghost' : '' ?>" type="submit"><?= $interesse ? '✓ Intérêt envoyé (Retirer)' : 'Je suis intéressé(e)' ?></button>
                </form>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($u['type'] === 'ecole' && $offre['statutOffre'] === 'en_attente'): ?>
              <div class="row-actions">
                <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="action" value="traiter_offre">
                  <input type="hidden" name="retour" value="offre">
                  <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="decision" value="validee">
                  <button class="btn" type="submit">Valider</button>
                </form>
                <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="action" value="traiter_offre">
                  <input type="hidden" name="retour" value="offre">
                  <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                  <input type="hidden" name="decision" value="refusee">
                  <button class="btn reject" type="submit">Refuser</button>
                </form>
              </div>
            <?php endif; ?>

            <?php if ($peutGererCandidats): ?>
              <details class="create edit-offer-box" <?= (isset($_POST['action']) && $_POST['action'] === 'modifier_offre') ? 'open' : '' ?>>
                <summary>✏️ Modifier cette offre</summary>
                <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="rdv-form">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="action" value="modifier_offre">
                  <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                  <label for="edit_nomOffre">Intitulé *</label>
                  <input id="edit_nomOffre" name="nomOffre" value="<?= e($offre['nomOffre']) ?>" required>
                  <label for="edit_typeOffre">Type *</label>
                  <select id="edit_typeOffre" name="typeOffre">
                    <?php foreach (['Stage', 'Alternance', 'Emploi'] as $optType): ?>
                      <option value="<?= e($optType) ?>" <?= $offre['typeOffre'] === $optType ? 'selected' : '' ?>><?= e($optType) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <label for="edit_remunerationOffre">Rémunération (€ / mois)</label>
                  <input id="edit_remunerationOffre" name="remunerationOffre" type="number" min="0" step="10" value="<?= (int)($offre['remunerationOffre'] ?? 0) ?>">
                  <label for="edit_descriptionOffre">Description de l’offre</label>
                  <textarea id="edit_descriptionOffre" name="descriptionOffre" rows="4"><?= e($offre['descriptionOffre'] ?? '') ?></textarea>
                  <button class="btn" type="submit">Enregistrer les modifications</button>
                </form>
              </details>
            <?php endif; ?>

            <?php if ($peutSupprimer): ?>
              <form method="post" action="index.php?page=accueil" onsubmit="return confirm('Supprimer cette offre ?')">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="action" value="supprimer_offre">
                <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                <button class="btn reject" type="submit">Supprimer l’offre</button>
              </form>
            <?php endif; ?>
          </aside>
        </div>

        <?php if ($peutGererCandidats): ?>
          <section class="review">
            <h2>Étudiants intéressés par cette offre (<?= count($candidats) ?>)</h2>
            <?php if (!$candidats): ?><p class="empty">Aucun étudiant intéressé pour le moment.</p>
            <?php else: ?>
              <div class="offers">
                <?php
                  $keepOpenCandId = null;
                  if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['traiter_candidature', 'convenir_rdv', 'evaluer_reussite'], true)) {
                      $postedCandId = filter_input(INPUT_POST, 'idEtudiant', FILTER_VALIDATE_INT);
                      if ($postedCandId) {
                          $keepOpenCandId = $postedCandId;
                      }
                  }
                ?>
                <?php foreach ($candidats as $c):
                  $prenomCand = $c['prenomEtudiant'];
                  $nomCompletCand = $c['prenomEtudiant'] . ' ' . $c['nomEtudiant'];
                  $stC = $c['statutCandidature'] ?? 'en_attente';
                  $estAccC = ($stC === 'acceptee');
                  $stReussiteC = $c['statutReussite'] ?? null;
                  $rdvValC = '';
                  $rdvRawC = $c['dateRdv'] ?: ($c['dateRdvProposee'] ?? '');
                  if ($rdvRawC) {
                      $dtC = date_create($rdvRawC);
                      if ($dtC) $rdvValC = $dtC->format('Y-m-d\TH:i');
                  }
                  $lieuValC = $c['lieuRdv'] ?: ($c['lieuRdvPropose'] ?? '');
                  $estOuvertParDefaut = ($keepOpenCandId !== null && (int)$keepOpenCandId === (int)$c['idEtudiant']);
                ?>
                  <article class="offer cand-compact-card">
                    <div class="card-top">
                      <span class="pill <?= $estAccC ? 'ok-pill' : '' ?>"><?= $estAccC ? 'Accepté(e)' : 'En attente de décision' ?></span>
                      <?php if ($stReussiteC === 'reussie'): ?>
                        <span class="pill ok-pill">Réussite acceptée</span>
                      <?php elseif ($stReussiteC === 'echoue'): ?>
                        <span class="pill err-pill">Réussite refusée</span>
                      <?php endif; ?>
                      <?php if (!empty($c['dateRdv'])): $dtFTop = date_create($c['dateRdv']); ?>
                        <span class="meta">📅 <?= e($dtFTop ? $dtFTop->format('d/m H:i') : $c['dateRdv']) ?></span>
                      <?php endif; ?>
                    </div>

                    <div class="cand-summary-line">
                      <?= render_avatar_link($c['photoEtudiant'] ?? null, $nomCompletCand, 'etudiant', (int)$c['idEtudiant'], 'avatar-sm') ?>
                      <h3 class="cand-prenom"><?= e($prenomCand) ?></h3>
                    </div>

                    <div class="cand-quick-contact">
                      <div class="copy-row">
                        <span class="cand-contact-item"><strong>E-mail :</strong> <a class="link" href="mailto:<?= e($c['emailEtudiant']) ?>"><?= e($c['emailEtudiant']) ?></a></span>
                        <button type="button" class="btn ghost btn-copy" data-copy="<?= e($c['emailEtudiant']) ?>">Copier</button>
                      </div>
                      <?php if (!empty($c['telEtudiant'])): ?>
                        <div class="copy-row">
                          <span class="cand-contact-item"><strong>Tél :</strong> <a class="link" href="tel:<?= e($c['telEtudiant']) ?>"><?= e($c['telEtudiant']) ?></a></span>
                          <button type="button" class="btn ghost btn-copy" data-copy="<?= e($c['telEtudiant']) ?>">Copier</button>
                        </div>
                      <?php else: ?>
                        <p class="cand-contact-item"><strong>Tél :</strong> <span class="meta">Non renseigné</span></p>
                      <?php endif; ?>
                    </div>

                    <details class="cand-expand" <?= $estOuvertParDefaut ? 'open' : '' ?>>
                      <summary class="btn ghost cand-expand-btn">
                        <span class="when-closed">Agrandir la candidature</span>
                        <span class="when-open">Réduire la candidature</span>
                      </summary>

                      <div class="cand-details-body">
                        <p class="meta"><strong>Identité complète :</strong> <a class="link-subtle" href="<?= e(profil_public_url('etudiant', (int)$c['idEtudiant'])) ?>"><?= e($nomCompletCand) ?></a></p>
                        <div class="meta"><?= e($c['formationEtudiant']) ?> – <?= e($c['ecoleEtudiant']) ?></div>
                        <?php if (!empty($c['descriptionEtudiant'])): ?><p class="excerpt"><?= nl2br(e($c['descriptionEtudiant'])) ?></p><?php endif; ?>

                        <?php if (!empty($c['dateRdvProposee']) && empty($c['dateRdv'])): $dtP = date_create($c['dateRdvProposee']); ?>
                          <p class="msg">🕒 Créneau proposé par l’étudiant : <strong><?= e($dtP ? $dtP->format('d/m/Y à H:i') : $c['dateRdvProposee']) ?></strong><?= !empty($c['lieuRdvPropose']) ? ' — ' . e($c['lieuRdvPropose']) : '' ?></p>
                        <?php elseif (!empty($c['dateRdv'])): $dtF = date_create($c['dateRdv']); ?>
                          <p class="msg ok">📅 RDV fixé : <strong><?= e($dtF ? $dtF->format('d/m/Y à H:i') : $c['dateRdv']) ?></strong><?= !empty($c['lieuRdv']) ? ' — ' . e($c['lieuRdv']) : '' ?></p>
                        <?php endif; ?>

                        <?php if ($estAccC): ?>
                          <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="rdv-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                            <input type="hidden" name="action" value="convenir_rdv">
                            <input type="hidden" name="retour" value="offre">
                            <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                            <input type="hidden" name="idEtudiant" value="<?= (int)$c['idEtudiant'] ?>">
                            <label for="rdv_ent_<?= (int)$c['idEtudiant'] ?>">Date & heure du rendez-vous</label>
                            <input id="rdv_ent_<?= (int)$c['idEtudiant'] ?>" name="dateRdv" type="datetime-local" value="<?= e($rdvValC) ?>" required>
                            <label for="lieu_ent_<?= (int)$c['idEtudiant'] ?>">Lieu / lien visio</label>
                            <input id="lieu_ent_<?= (int)$c['idEtudiant'] ?>" name="lieuRdv" type="text" value="<?= e($lieuValC) ?>" placeholder="Ex. Locaux, visio...">
                            <button class="btn" type="submit"><?= !empty($c['dateRdv']) ? 'Mettre à jour le RDV' : 'Confirmer le RDV' ?></button>
                          </form>

                          <div class="rdv-box">
                            <strong>🎓 Après le rendu — Décision officielle de réussite :</strong>
                            <?php if ($stReussiteC === 'reussie'): ?>
                              <p class="msg ok">✓ Réussite officiellement acceptée.</p>
                            <?php elseif ($stReussiteC === 'echoue'): ?>
                              <p class="msg err">✗ Réussite officiellement refusée.</p>
                            <?php endif; ?>
                            <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="rdv-form">
                              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                              <input type="hidden" name="action" value="evaluer_reussite">
                              <input type="hidden" name="retour" value="offre">
                              <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                              <input type="hidden" name="idEtudiant" value="<?= (int)$c['idEtudiant'] ?>">
                              <label for="comm_reussite_<?= (int)$c['idEtudiant'] ?>">Commentaire après le rendu (optionnel)</label>
                              <input id="comm_reussite_<?= (int)$c['idEtudiant'] ?>" name="commentaireReussite" type="text" value="<?= e($c['commentaireReussite'] ?? '') ?>" placeholder="Retour sur le rendu ou la mission...">
                              <div class="row-actions">
                                <button class="btn" type="submit" name="issue" value="reussie">Accepter la réussite</button>
                                <button class="btn reject" type="submit" name="issue" value="echoue">Refuser la réussite</button>
                              </div>
                            </form>
                          </div>
                        <?php else: ?>
                          <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="rdv-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                            <input type="hidden" name="action" value="traiter_candidature">
                            <input type="hidden" name="retour" value="offre">
                            <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                            <input type="hidden" name="idEtudiant" value="<?= (int)$c['idEtudiant'] ?>">
                            <label for="rdv_init_<?= (int)$c['idEtudiant'] ?>">Proposer une date de RDV (si acceptation)</label>
                            <input id="rdv_init_<?= (int)$c['idEtudiant'] ?>" name="dateRdv" type="datetime-local">
                            <label for="lieu_init_<?= (int)$c['idEtudiant'] ?>">Lieu / visio (optionnel)</label>
                            <input id="lieu_init_<?= (int)$c['idEtudiant'] ?>" name="lieuRdv" type="text" placeholder="Ex. Visio, agence...">
                            <label for="note_<?= (int)$c['idEtudiant'] ?>">Message / motif (optionnel)</label>
                            <input id="note_<?= (int)$c['idEtudiant'] ?>" name="noteEntreprise" type="text" placeholder="Message pour l’étudiant...">
                            <div class="row-actions">
                              <button class="btn" type="submit" name="decision" value="accepter">Accepter</button>
                              <button class="btn reject" type="submit" name="decision" value="refuser" onclick="return confirm('Refuser cet étudiant et le retirer de la liste ?')">Refuser</button>
                            </div>
                          </form>
                        <?php endif; ?>

                        <div class="cand-footer-actions">
                          <div class="doc-actions">
                            <?php if (!empty($c['cvEtudiant'])): ?>
                              <a class="btn ghost" target="_blank" href="index.php?page=doc&doc=cv&idEtudiant=<?= (int)$c['idEtudiant'] ?>&idOffre=<?= (int)$offre['idOffre'] ?>">📄 CV</a>
                            <?php else: ?><span class="meta">CV non renseigné</span><?php endif; ?>
                            <?php if (!empty($c['lettreMotivationEtudiant'])): ?>
                              <a class="btn ghost" target="_blank" href="index.php?page=doc&doc=lm&idEtudiant=<?= (int)$c['idEtudiant'] ?>&idOffre=<?= (int)$offre['idOffre'] ?>">✉️ Lettre</a>
                            <?php endif; ?>
                          </div>

                          <?php if ($estAccC || in_array($stReussiteC, ['reussie', 'echoue'], true)): ?>
                            <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" class="cand-trash-form" onsubmit="return confirm('Déplacer cette candidature dans la corbeille ?')">
                              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                              <input type="hidden" name="action" value="corbeille_candidature">
                              <input type="hidden" name="mode" value="mettre_corbeille">
                              <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                              <input type="hidden" name="idEtudiant" value="<?= (int)$c['idEtudiant'] ?>">
                              <button class="btn ghost full-link cand-trash-btn" type="submit">🗑 Mettre à la corbeille</button>
                            </form>
                          <?php endif; ?>
                        </div>
                      </div>
                    </details>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($corbeilleEntreprise): ?>
              <details class="trash-section">
                <summary class="trash-summary">🗑 Corbeille des candidatures refusées / archivées (<?= count($corbeilleEntreprise) ?>)</summary>
                <?php foreach ($corbeilleEntreprise as $ce):
                  $labelCe = (($ce['statutCandidature'] ?? '') === 'refusee') ? 'Refusée' : (($ce['statutReussite'] ?? '') === 'reussie' ? 'Réussite acceptée' : (($ce['statutReussite'] ?? '') === 'echoue' ? 'Réussite refusée' : 'Acceptée'));
                ?>
                  <div class="refused-row">
                    <div>
                      <strong><?= e($ce['prenomEtudiant'] . ' ' . $ce['nomEtudiant']) ?></strong> — <span class="meta"><?= e($ce['emailEtudiant']) ?></span>
                      <span class="pill"><?= e($labelCe) ?></span>
                    </div>
                    <div class="refused-actions">
                      <?php if (($ce['statutCandidature'] ?? '') !== 'refusee'): ?>
                        <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>">
                          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                          <input type="hidden" name="action" value="corbeille_candidature">
                          <input type="hidden" name="mode" value="restaurer">
                          <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                          <input type="hidden" name="idEtudiant" value="<?= (int)$ce['idEtudiant'] ?>">
                          <button class="btn ghost" type="submit">Restaurer</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="index.php?page=offre&id=<?= (int)$offre['idOffre'] ?>" onsubmit="return confirm('Supprimer définitivement cette candidature ?')">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="action" value="corbeille_candidature">
                        <input type="hidden" name="mode" value="supprimer_definitif">
                        <input type="hidden" name="idOffre" value="<?= (int)$offre['idOffre'] ?>">
                        <input type="hidden" name="idEtudiant" value="<?= (int)$ce['idEtudiant'] ?>">
                        <button class="btn reject" type="submit">Supprimer</button>
                      </form>
                    </div>
                  </div>
                <?php endforeach; ?>
              </details>
            <?php endif; ?>
          </section>
        <?php endif; ?>
    <?php }
}
require dirname(__DIR__) . '/includes/footer.php';

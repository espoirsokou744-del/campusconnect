<?php
session_start();

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$page = $_GET['page'] ?? '';
$u = user();

if ($page === 'doc') {
    require __DIR__ . '/pages/doc.php';
    exit;
}

if ($page === 'deconnexion') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php?page=connexion');
    exit;
}

// Actions POST connectées
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u) {
    $action = $_POST['action'] ?? '';

    if ($action === 'creer_offre' && in_array($u['type'], ['entreprise', 'ecole'], true)) {
        $nom = trim($_POST['nomOffre'] ?? '');
        $description = trim($_POST['descriptionOffre'] ?? '');
        $type = $_POST['typeOffre'] ?? '';
        $remu = max(0, (int) ($_POST['remunerationOffre'] ?? 0));

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Réessayez.'];
        } elseif ($nom === '' || !in_array($type, ['Stage', 'Alternance', 'Emploi'], true)) {
            $_SESSION['flash'] = ['err', 'L’intitulé et le type de l’offre sont obligatoires.'];
        } else {
            $descVal = $description !== '' ? $description : null;
            if ($u['type'] === 'entreprise') {
                $pdo->prepare("INSERT INTO Offres (idEntreprise, idEcole, nomOffre, descriptionOffre, typeOffre, remunerationOffre, statutOffre) VALUES (?, NULL, ?, ?, ?, ?, 'en_attente')")
                    ->execute([$u['idProfil'], $nom, $descVal, $type, $remu]);
                $_SESSION['flash'] = ['ok', 'Offre envoyée à l’école pour validation.'];
            } else {
                $pdo->prepare("INSERT INTO Offres (idEntreprise, idEcole, nomOffre, descriptionOffre, typeOffre, remunerationOffre, statutOffre) VALUES (NULL, ?, ?, ?, ?, ?, 'validee')")
                    ->execute([$u['idProfil'], $nom, $descVal, $type, $remu]);
                $_SESSION['flash'] = ['ok', 'Offre publiée et visible aux étudiants.'];
            }
        }
        header('Location: index.php?page=accueil');
        exit;
    }

    if ($action === 'interet' && $u['type'] === 'etudiant') {
        $id = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } else {
            $act = $_POST['actionInteret'] ?? '';
            if (!$id || !in_array($act, ['ajouter', 'retirer'], true)) {
                $_SESSION['flash'] = ['err', 'Demande invalide.'];
            } else {
                $verif = $pdo->prepare("SELECT 1 FROM Offres WHERE idOffre = ? AND statutOffre = 'validee'");
                $verif->execute([$id]);
                if (!$verif->fetchColumn()) {
                    $_SESSION['flash'] = ['err', 'Cette offre n’est pas disponible.'];
                } elseif ($act === 'ajouter') {
                    $pdo->prepare('INSERT IGNORE INTO InteretsOffres (idEtudiant, idOffre) VALUES (?, ?)')->execute([$u['idProfil'], $id]);
                    $_SESSION['flash'] = ['ok', 'Votre intérêt a été communiqué à l’entreprise.'];
                } else {
                    $pdo->prepare('DELETE FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?')->execute([$u['idProfil'], $id]);
                    $_SESSION['flash'] = ['ok', 'Votre intérêt a été retiré.'];
                }
            }
        }
        header('Location: index.php?page=offre&id=' . (int)$id);
        exit;
    }

    if ($action === 'traiter_offre' && $u['type'] === 'ecole') {
        $id = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $decision = $_POST['decision'] ?? '';
        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$id || !in_array($decision, ['validee', 'refusee'], true)) {
            $_SESSION['flash'] = ['err', 'Demande invalide.'];
        } else {
            $st = $pdo->prepare("UPDATE Offres SET statutOffre = ? WHERE idOffre = ? AND idEntreprise IS NOT NULL AND statutOffre = 'en_attente'");
            $st->execute([$decision, $id]);
            $_SESSION['flash'] = $st->rowCount()
                ? ['ok', $decision === 'validee' ? 'Offre validée.' : 'Offre refusée.']
                : ['err', 'Cette offre a déjà été traitée ou n’existe plus.'];
        }
        $ret = ($_POST['retour'] ?? '') === 'offre' && $id ? 'index.php?page=offre&id=' . (int)$id : 'index.php?page=accueil';
        header('Location: ' . $ret);
        exit;
    }

    if ($action === 'traiter_candidature' && in_array($u['type'], ['entreprise', 'ecole'], true)) {
        $idEtudiant = filter_input(INPUT_POST, 'idEtudiant', FILTER_VALIDATE_INT);
        $idOffre = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $decision = $_POST['decision'] ?? '';
        $note = trim($_POST['noteEntreprise'] ?? '');
        $dateRdvRaw = trim($_POST['dateRdv'] ?? '');
        $lieuRdv = trim($_POST['lieuRdv'] ?? '');

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$idEtudiant || !$idOffre || !in_array($decision, ['accepter', 'refuser'], true)) {
            $_SESSION['flash'] = ['err', 'Décision de candidature invalide.'];
        } else {
            if ($u['type'] === 'entreprise') {
                $verifOffre = $pdo->prepare('SELECT o.idOffre, o.nomOffre, e.nomEntreprise AS nomOrganisme FROM Offres o JOIN Entreprises e ON e.idEntreprise = o.idEntreprise WHERE o.idOffre = ? AND o.idEntreprise = ?');
            } else {
                $verifOffre = $pdo->prepare('SELECT o.idOffre, o.nomOffre, ec.nomEcole AS nomOrganisme FROM Offres o JOIN Ecoles ec ON ec.idEcole = o.idEcole WHERE o.idOffre = ? AND o.idEcole = ?');
            }
            $verifOffre->execute([$idOffre, $u['idProfil']]);
            $offreRow = $verifOffre->fetch();

            if (!$offreRow) {
                $_SESSION['flash'] = ['err', 'Offre introuvable ou non autorisée.'];
            } else {
                $verifCand = $pdo->prepare('SELECT idEtudiant FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?');
                $verifCand->execute([$idEtudiant, $idOffre]);
                if (!$verifCand->fetchColumn()) {
                    $_SESSION['flash'] = ['err', 'Cet étudiant ne figure plus dans la liste des candidatures pour cette offre.'];
                } elseif ($decision === 'refuser') {
                    $pdo->prepare("UPDATE InteretsOffres
                                   SET statutCandidature = 'refusee',
                                       dateDecision = CURRENT_TIMESTAMP,
                                       noteEntreprise = ?,
                                       notifEtudiantLu = 0
                                   WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$note !== '' ? $note : null, $idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature refusée : l’étudiant a été averti et retiré de la liste.'];
                } else {
                    $dateRdvSql = null;
                    if ($dateRdvRaw !== '') {
                        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $dateRdvRaw) ?: date_create($dateRdvRaw);
                        if ($dt) {
                            $dateRdvSql = $dt->format('Y-m-d H:i:00');
                        }
                    }
                    $pdo->prepare("UPDATE InteretsOffres
                                   SET statutCandidature = 'acceptee',
                                       dateDecision = CURRENT_TIMESTAMP,
                                       dateRdv = ?,
                                       lieuRdv = ?,
                                       noteEntreprise = ?,
                                       rdvConfirme = ?,
                                       notifEtudiantLu = 0
                                   WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([
                            $dateRdvSql,
                            $lieuRdv !== '' ? $lieuRdv : null,
                            $note !== '' ? $note : null,
                            $dateRdvSql !== null ? 1 : 0,
                            $idEtudiant,
                            $idOffre,
                        ]);
                    $_SESSION['flash'] = ['ok', 'Étudiant accepté ! Il a été averti et invité à convenir d’une date de rendez-vous.'];
                }
            }
        }
        $ret = ($_POST['retour'] ?? '') === 'accueil' ? 'index.php?page=accueil' : 'index.php?page=offre&id=' . (int)$idOffre;
        header('Location: ' . $ret);
        exit;
    }

    if ($action === 'convenir_rdv' && in_array($u['type'], ['etudiant', 'entreprise', 'ecole'], true)) {
        $idEtudiant = $u['type'] === 'etudiant' ? (int)$u['idProfil'] : filter_input(INPUT_POST, 'idEtudiant', FILTER_VALIDATE_INT);
        $idOffre = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $dateRdvRaw = trim($_POST['dateRdv'] ?? '');
        $lieuRdv = trim($_POST['lieuRdv'] ?? '');
        $validerRdv = !empty($_POST['valider_rdv']) ? 1 : 0;

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$idEtudiant || !$idOffre || $dateRdvRaw === '') {
            $_SESSION['flash'] = ['err', 'Veuillez choisir une date et une heure de rendez-vous.'];
        } else {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $dateRdvRaw) ?: date_create($dateRdvRaw);
            if (!$dt) {
                $_SESSION['flash'] = ['err', 'La date de rendez-vous n’est pas valide.'];
            } else {
                $dateRdvSql = $dt->format('Y-m-d H:i:00');
                $stVerif = $pdo->prepare("SELECT i.statutCandidature, o.idEntreprise, o.idEcole
                                        FROM InteretsOffres i
                                        JOIN Offres o ON o.idOffre = i.idOffre
                                        WHERE i.idEtudiant = ? AND i.idOffre = ?");
                $stVerif->execute([$idEtudiant, $idOffre]);
                $candRow = $stVerif->fetch();

                $autorise = $candRow && $candRow['statutCandidature'] === 'acceptee'
                    && (
                        $u['type'] === 'etudiant'
                        || ($u['type'] === 'entreprise' && (int)$candRow['idEntreprise'] === (int)$u['idProfil'])
                        || ($u['type'] === 'ecole' && (int)$candRow['idEcole'] === (int)$u['idProfil'])
                    );

                if (!$autorise) {
                    $_SESSION['flash'] = ['err', 'Rendez-vous impossible : la candidature n’est pas acceptée.'];
                } else {
                    if ($u['type'] === 'etudiant') {
                        $pdo->prepare("UPDATE InteretsOffres
                                       SET dateRdvProposee = ?,
                                           lieuRdvPropose = ?,
                                           dateRdv = COALESCE(dateRdv, ?),
                                           lieuRdv = COALESCE(lieuRdv, ?),
                                           rdvConfirme = CASE WHEN dateRdv IS NOT NULL AND dateRdv = ? THEN 1 ELSE ? END,
                                           notifEtudiantLu = 1
                                       WHERE idEtudiant = ? AND idOffre = ?")
                            ->execute([
                                $dateRdvSql,
                                $lieuRdv !== '' ? $lieuRdv : null,
                                $dateRdvSql,
                                $lieuRdv !== '' ? $lieuRdv : null,
                                $dateRdvSql,
                                $validerRdv,
                                $idEtudiant,
                                $idOffre,
                            ]);
                        $_SESSION['flash'] = ['ok', 'Votre proposition de rendez-vous a bien été enregistrée.'];
                    } else {
                        $pdo->prepare("UPDATE InteretsOffres
                                       SET dateRdv = ?,
                                           lieuRdv = ?,
                                           rdvConfirme = 1,
                                           notifEtudiantLu = 0
                                       WHERE idEtudiant = ? AND idOffre = ?")
                            ->execute([
                                $dateRdvSql,
                                $lieuRdv !== '' ? $lieuRdv : null,
                                $idEtudiant,
                                $idOffre,
                            ]);
                        $_SESSION['flash'] = ['ok', 'Date de rendez-vous confirmée avec l’étudiant.'];
                    }
                }
            }
        }
        $ret = ($_POST['retour'] ?? '') === 'accueil' ? 'index.php?page=accueil' : 'index.php?page=offre&id=' . (int)$idOffre;
        header('Location: ' . $ret);
        exit;
    }

    if ($action === 'marquer_notifs_lues' && $u['type'] === 'etudiant') {
        if (csrf_ok()) {
            $pdo->prepare("UPDATE InteretsOffres SET notifEtudiantLu = 1 WHERE idEtudiant = ? AND statutCandidature IN ('acceptee','refusee')")
                ->execute([$u['idProfil']]);
            $_SESSION['flash'] = ['ok', 'Notifications marquées comme lues.'];
        }
        header('Location: index.php?page=accueil');
        exit;
    }

    if ($action === 'evaluer_reussite' && in_array($u['type'], ['entreprise', 'ecole'], true)) {
        $idEtudiant = filter_input(INPUT_POST, 'idEtudiant', FILTER_VALIDATE_INT);
        $idOffre = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $issue = $_POST['issue'] ?? '';
        $commentaire = trim($_POST['commentaireReussite'] ?? '');

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$idEtudiant || !$idOffre || !in_array($issue, ['reussie', 'echoue'], true)) {
            $_SESSION['flash'] = ['err', 'Décision de réussite invalide.'];
        } else {
            if ($u['type'] === 'entreprise') {
                $stVerif = $pdo->prepare("SELECT i.statutCandidature
                                        FROM InteretsOffres i
                                        JOIN Offres o ON o.idOffre = i.idOffre
                                        WHERE i.idEtudiant = ? AND i.idOffre = ? AND o.idEntreprise = ?");
            } else {
                $stVerif = $pdo->prepare("SELECT i.statutCandidature
                                        FROM InteretsOffres i
                                        JOIN Offres o ON o.idOffre = i.idOffre
                                        WHERE i.idEtudiant = ? AND i.idOffre = ? AND o.idEcole = ?");
            }
            $stVerif->execute([$idEtudiant, $idOffre, $u['idProfil']]);
            $statCand = $stVerif->fetchColumn();

            if (!$statCand || $statCand !== 'acceptee') {
                $_SESSION['flash'] = ['err', 'L’évaluation finale après rendu est réservée aux candidatures acceptées.'];
            } else {
                $pdo->prepare("UPDATE InteretsOffres
                               SET statutReussite = ?,
                                   dateReussite = CURRENT_TIMESTAMP,
                                   commentaireReussite = ?,
                                   notifEtudiantLu = 0,
                                   supprimeEtudiant = 0
                               WHERE idEtudiant = ? AND idOffre = ?")
                    ->execute([
                        $issue,
                        $commentaire !== '' ? $commentaire : null,
                        $idEtudiant,
                        $idOffre,
                    ]);
                $_SESSION['flash'] = [
                    'ok',
                    $issue === 'reussie'
                        ? 'Réussite de l’étudiant officiellement acceptée et communiquée.'
                        : 'Réussite de l’étudiant officiellement refusée et communiquée.'
                ];
            }
        }
        $ret = ($_POST['retour'] ?? '') === 'accueil' ? 'index.php?page=accueil' : 'index.php?page=offre&id=' . (int)$idOffre;
        header('Location: ' . $ret);
        exit;
    }

    if ($action === 'corbeille_candidature' && in_array($u['type'], ['etudiant', 'entreprise', 'ecole'], true)) {
        $idEtudiant = $u['type'] === 'etudiant' ? (int)$u['idProfil'] : filter_input(INPUT_POST, 'idEtudiant', FILTER_VALIDATE_INT);
        $idOffre = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $mode = $_POST['mode'] ?? 'mettre_corbeille';

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$idEtudiant || !$idOffre || !in_array($mode, ['mettre_corbeille', 'restaurer', 'supprimer_definitif'], true)) {
            $_SESSION['flash'] = ['err', 'Action de corbeille invalide.'];
        } else {
            if ($u['type'] === 'etudiant') {
                $stCand = $pdo->prepare("SELECT statutCandidature, statutReussite FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?");
                $stCand->execute([$idEtudiant, $idOffre]);
                $rowCand = $stCand->fetch();
                $eligible = $rowCand && (
                    in_array($rowCand['statutCandidature'] ?? '', ['acceptee', 'refusee'], true)
                    || in_array($rowCand['statutReussite'] ?? '', ['reussie', 'echoue'], true)
                );

                if (!$eligible) {
                    $_SESSION['flash'] = ['err', 'Seules les candidatures acceptées, refusées ou évaluées peuvent aller dans la corbeille.'];
                } elseif ($mode === 'mettre_corbeille') {
                    $pdo->prepare("UPDATE InteretsOffres SET supprimeEtudiant = 1, notifEtudiantLu = 1 WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature déplacée dans la corbeille.'];
                } elseif ($mode === 'restaurer') {
                    $pdo->prepare("UPDATE InteretsOffres SET supprimeEtudiant = 0 WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature restaurée depuis la corbeille.'];
                } else {
                    $pdo->prepare("DELETE FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature supprimée définitivement.'];
                }
                header('Location: index.php?page=accueil');
                exit;
            } else {
                if ($u['type'] === 'entreprise') {
                    $stCand = $pdo->prepare("SELECT i.statutCandidature, i.statutReussite
                                            FROM InteretsOffres i
                                            JOIN Offres o ON o.idOffre = i.idOffre
                                            WHERE i.idEtudiant = ? AND i.idOffre = ? AND o.idEntreprise = ?");
                } else {
                    $stCand = $pdo->prepare("SELECT i.statutCandidature, i.statutReussite
                                            FROM InteretsOffres i
                                            JOIN Offres o ON o.idOffre = i.idOffre
                                            WHERE i.idEtudiant = ? AND i.idOffre = ? AND o.idEcole = ?");
                }
                $stCand->execute([$idEtudiant, $idOffre, $u['idProfil']]);
                $rowCand = $stCand->fetch();
                $eligible = $rowCand && (
                    in_array($rowCand['statutCandidature'] ?? '', ['acceptee', 'refusee'], true)
                    || in_array($rowCand['statutReussite'] ?? '', ['reussie', 'echoue'], true)
                );

                if (!$eligible) {
                    $_SESSION['flash'] = ['err', 'Seules les candidatures acceptées, refusées ou évaluées peuvent aller dans la corbeille.'];
                } elseif ($mode === 'mettre_corbeille') {
                    $pdo->prepare("UPDATE InteretsOffres SET supprimeEntreprise = 1 WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature déplacée dans la corbeille.'];
                } elseif ($mode === 'restaurer') {
                    $pdo->prepare("UPDATE InteretsOffres SET supprimeEntreprise = 0 WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature restaurée depuis la corbeille.'];
                } else {
                    $pdo->prepare("DELETE FROM InteretsOffres WHERE idEtudiant = ? AND idOffre = ?")
                        ->execute([$idEtudiant, $idOffre]);
                    $_SESSION['flash'] = ['ok', 'Candidature supprimée définitivement.'];
                }
                header('Location: index.php?page=offre&id=' . (int)$idOffre);
                exit;
            }
        }
    }

    if ($action === 'modifier_offre' && in_array($u['type'], ['entreprise', 'ecole'], true)) {
        $idOffre = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        $nom = trim($_POST['nomOffre'] ?? '');
        $description = trim($_POST['descriptionOffre'] ?? '');
        $type = $_POST['typeOffre'] ?? '';
        $remu = max(0, (int)($_POST['remunerationOffre'] ?? 0));

        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$idOffre || $nom === '' || !in_array($type, ['Stage', 'Alternance', 'Emploi'], true)) {
            $_SESSION['flash'] = ['err', 'L’intitulé et le type de l’offre sont obligatoires.'];
        } else {
            $descVal = $description !== '' ? $description : null;
            $stCur = $pdo->prepare('SELECT idOffre, idEntreprise, statutOffre FROM Offres WHERE idOffre = ?');
            $stCur->execute([$idOffre]);
            $curOffre = $stCur->fetch();

            if (!$curOffre || ($u['type'] === 'entreprise' && (int)$curOffre['idEntreprise'] !== (int)$u['idProfil'])) {
                $_SESSION['flash'] = ['err', 'Offre introuvable ou non autorisée.'];
            } else {
                $repasserAttente = (($curOffre['statutOffre'] ?? '') === 'validee');
                $nextStatut = $repasserAttente ? 'en_attente' : ($curOffre['statutOffre'] ?? 'en_attente');
                $stEdit = $pdo->prepare('UPDATE Offres SET nomOffre = ?, descriptionOffre = ?, typeOffre = ?, remunerationOffre = ?, statutOffre = ? WHERE idOffre = ?');
                $stEdit->execute([$nom, $descVal, $type, $remu, $nextStatut, $idOffre]);
                if ($repasserAttente) {
                    $_SESSION['flash'] = ['ok', 'L’offre a été mise à jour et repasse en attente de validation.'];
                } elseif ($stEdit->rowCount()) {
                    $_SESSION['flash'] = ['ok', 'L’offre a bien été mise à jour.'];
                } else {
                    $_SESSION['flash'] = ['ok', 'Aucune modification détectée sur l’offre.'];
                }
            }
        }
        header('Location: index.php?page=offre&id=' . (int)$idOffre);
        exit;
    }

    if ($action === 'supprimer_offre' && in_array($u['type'], ['entreprise', 'ecole'], true)) {
        $id = filter_input(INPUT_POST, 'idOffre', FILTER_VALIDATE_INT);
        if (!csrf_ok()) {
            $_SESSION['flash'] = ['err', 'Session expirée. Rechargez la page.'];
        } elseif (!$id) {
            $_SESSION['flash'] = ['err', 'Demande invalide.'];
        } else {
            if ($u['type'] === 'ecole') {
                $st = $pdo->prepare('DELETE FROM Offres WHERE idOffre = ?');
                $st->execute([$id]);
            } else {
                $st = $pdo->prepare('DELETE FROM Offres WHERE idOffre = ? AND idEntreprise = ?');
                $st->execute([$id, $u['idProfil']]);
            }
            $_SESSION['flash'] = $st->rowCount()
                ? ['ok', 'Offre supprimée.']
                : ['err', 'Impossible de supprimer cette offre ou offre introuvable.'];
        }
        header('Location: index.php?page=accueil');
        exit;
    }
}

if (!$u) {
    require __DIR__ . '/pages/auth.php';
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($page === 'profil') {
    require __DIR__ . '/pages/profil.php';
} elseif ($page === 'profil_public') {
    require __DIR__ . '/pages/profil_public.php';
} elseif ($page === 'offre') {
    require __DIR__ . '/pages/offre.php';
} else {
    require __DIR__ . '/pages/accueil.php';
}

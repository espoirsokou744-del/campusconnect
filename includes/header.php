<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titrePage ?? 'CampusConnect') ?></title>
<script>
(function(){
  try {
    var saved = localStorage.getItem('cc_theme');
    if (saved === 'dark' || saved === 'light') {
      document.documentElement.setAttribute('data-theme', saved);
    } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      document.documentElement.setAttribute('data-theme', 'dark');
    } else {
      document.documentElement.setAttribute('data-theme', 'light');
    }
  } catch (e) {}
})();
</script>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<?php if (!empty($u)): ?>
<header class="top">
  <a href="index.php?page=accueil" class="logo">Campus<span>Connect</span></a>
  <div class="who">
    <?= render_avatar_link($u['photo'] ?? null, $u['nom'], $u['type'], (int)$u['idProfil'], 'avatar-sm') ?><span><?= e($u['nom']) ?></span><span class="badge"><?= e(TYPES[$u['type']]) ?></span>
    <button type="button" class="theme-toggle" id="themeToggle" aria-label="Activer le mode nuit ou mode jour" title="Basculer mode jour / mode nuit">
  <svg class="icon-sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="4"></circle>
    <path d="M12 2v2"></path><path d="M12 20v2"></path>
    <path d="m4.93 4.93 1.41 1.41"></path><path d="m17.66 17.66 1.41 1.41"></path>
    <path d="M2 12h2"></path><path d="M20 12h2"></path>
    <path d="m6.34 17.66-1.41 1.41"></path><path d="m19.07 4.93-1.41 1.41"></path>
  </svg>
  <svg class="icon-moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
  </svg>
</button>
    <a class="btn ghost" href="index.php?page=profil">Mon profil</a>
    <a class="btn ghost" href="index.php?page=deconnexion">Se déconnecter</a>
  </div>
</header>
<main>
<?php if (!empty($flash)): ?><p class="msg <?= e($flash[0]) ?>" role="alert"><?= e($flash[1]) ?></p><?php endif; ?>
<?php endif; ?>

<?php if (!empty($u)): ?>
</main>
<?php endif; ?>

<script>
(function(){
  var btn = document.getElementById('themeToggle');
  if (!btn) return;
  function currentTheme() {
    var attr = document.documentElement.getAttribute('data-theme');
    if (attr === 'dark' || attr === 'light') return attr;
    return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
  }
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    try { localStorage.setItem('cc_theme', theme); } catch (e) {}
    var nextLabel = theme === 'dark' ? 'Activer le mode jour' : 'Activer le mode nuit';
    btn.setAttribute('aria-label', nextLabel);
    btn.setAttribute('title', nextLabel);
  }
  applyTheme(currentTheme());
  btn.addEventListener('click', function(){
    applyTheme(currentTheme() === 'dark' ? 'light' : 'dark');
  });
})();
</script>

<script>
(function(){
  function fallbackCopy(text, done){
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (err) {}
    document.body.removeChild(ta);
    if (typeof done === 'function') done();
  }

  document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var text = btn.getAttribute('data-copy') || '';
    if (!text) return;
    var finish = function(){
      var original = btn.textContent;
      btn.textContent = 'Copié !';
      btn.classList.add('copied');
      setTimeout(function(){
        btn.textContent = original;
        btn.classList.remove('copied');
      }, 1500);
    };
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      navigator.clipboard.writeText(text).then(finish).catch(function(){
        fallbackCopy(text, finish);
      });
    } else {
      fallbackCopy(text, finish);
    }
  });

  var filterForm = document.getElementById('filterForm');
  var searchInput = document.getElementById('searchQueryInput');
  var typeSelect = document.getElementById('filterTypeSelect');
  var resetBtn = document.getElementById('resetFiltersBtn');

  function syncFilterControls(){
    var hasQ = !!(searchInput && searchInput.value.trim() !== '');
    var hasT = !!(typeSelect && typeSelect.value !== '');
    if (resetBtn) {
      var showReset = hasQ || hasT;
      resetBtn.hidden = !showReset;
      resetBtn.style.display = showReset ? 'inline-flex' : 'none';
    }
  }
  syncFilterControls();

  if (searchInput) {
    searchInput.addEventListener('input', function(){
      syncFilterControls();
    });
    searchInput.addEventListener('search', function(){
      syncFilterControls();
    });
    searchInput.addEventListener('keydown', function(e){
      if (e.key === 'Escape') {
        searchInput.value = '';
        syncFilterControls();
      }
    });
  }

  if (typeSelect && filterForm) {
    typeSelect.addEventListener('change', function(){
      syncFilterControls();
      saveFilterScroll();
      if (typeof filterForm.requestSubmit === 'function') {
        filterForm.requestSubmit();
      } else {
        filterForm.submit();
      }
    });
  }

  var scrollKey = 'cc_filter_scroll_y';
  if ('scrollRestoration' in history) {
    try { history.scrollRestoration = 'manual'; } catch (e) {}
  }

  function restoreExactScroll(){
    try {
      var savedY = sessionStorage.getItem(scrollKey);
      if (savedY === null) return;
      sessionStorage.removeItem(scrollKey);
      var targetY = parseInt(savedY, 10);
      if (isNaN(targetY) || targetY < 0) return;

      var applyY = function(){
        var docEl = document.documentElement;
        var body = document.body;
        var scrollH = Math.max(
          docEl ? docEl.scrollHeight : 0,
          body ? body.scrollHeight : 0
        );
        var maxY = Math.max(0, scrollH - window.innerHeight);
        var clampedY = Math.min(targetY, maxY);
        window.scrollTo({ top: clampedY, left: 0, behavior: 'instant' });
      };

      applyY();
      requestAnimationFrame(function(){
        applyY();
        setTimeout(applyY, 30);
      });
    } catch (e) {}
  }

  restoreExactScroll();

  function saveFilterScroll(){
    try {
      var curY = window.scrollY || window.pageYOffset || document.documentElement.scrollTop || 0;
      sessionStorage.setItem(scrollKey, String(curY));
    } catch (e) {}
  }

  if (filterForm) {
    filterForm.addEventListener('submit', function(){
      saveFilterScroll();
    });
  }
})();
</script>
</body>
</html>

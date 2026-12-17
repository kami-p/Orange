/**
 * theme.js — Dark mode toggle with localStorage persistence
 * Applies immediately before page paint via inline script in header,
 * and provides toggle button logic.
 */
(function () {
  var STORAGE_KEY = 'orange-tech-theme';
  var DARK = 'dark';
  var LIGHT = 'light';

  // ── Apply saved theme immediately (inline script runs before paint) ──
  function applyTheme(theme) {
    if (theme === DARK) {
      document.documentElement.setAttribute('data-theme', DARK);
    } else {
      document.documentElement.removeAttribute('data-theme');
    }
  }

  function getSavedTheme() {
    try {
      return localStorage.getItem(STORAGE_KEY) || LIGHT;
    } catch (e) {
      return LIGHT;
    }
  }

  function saveTheme(theme) {
    try {
      localStorage.setItem(STORAGE_KEY, theme);
    } catch (e) {}
  }

  function toggleTheme() {
    var current = document.documentElement.getAttribute('data-theme') === DARK ? DARK : LIGHT;
    var next = current === DARK ? LIGHT : DARK;
    applyTheme(next);
    saveTheme(next);
    updateToggleIcon(next);
  }

  function updateToggleIcon(theme) {
    var btn = document.getElementById('themeToggle');
    if (!btn) return;
    if (theme === DARK) {
      btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>';
      btn.setAttribute('title', 'Mode clair');
      btn.setAttribute('aria-label', 'Activer le mode clair');
    } else {
      btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
      btn.setAttribute('title', 'Mode sombre');
      btn.setAttribute('aria-label', 'Activer le mode sombre');
    }
  }

  // ── Init ──
  var saved = getSavedTheme();
  applyTheme(saved);

  // ── Wire toggle button (runs after DOM ready) ──
  function initToggle() {
    var btn = document.getElementById('themeToggle');
    if (!btn) return;
    updateToggleIcon(saved);
    btn.addEventListener('click', toggleTheme);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initToggle);
  } else {
    initToggle();
  }
})();

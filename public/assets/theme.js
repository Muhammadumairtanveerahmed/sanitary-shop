// Light / dark mode for Sanitary Shop.
// The theme is applied early by a small inline script in <head> (so the page
// never flashes the wrong theme); this file only wires the toggle buttons
// and remembers the user's choice in localStorage.
(function () {
  var KEY = 'sanitary-theme';
  function current() { return document.documentElement.getAttribute('data-bs-theme') || 'light'; }
  function apply(t) {
    document.documentElement.setAttribute('data-bs-theme', t);
    try { localStorage.setItem(KEY, t); } catch (e) {}
    updateLabels();
  }
  function updateLabels() {
    var dark = current() === 'dark';
    document.querySelectorAll('[data-theme-label]').forEach(function (el) { el.textContent = dark ? 'Light' : 'Dark'; });
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) { b.setAttribute('aria-pressed', dark ? 'true' : 'false'); });
  }
  window.toggleTheme = function () { apply(current() === 'dark' ? 'light' : 'dark'); };
  function bind() {
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) { b.addEventListener('click', window.toggleTheme); });
    updateLabels();
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', bind); } else { bind(); }
})();

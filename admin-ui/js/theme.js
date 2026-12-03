/* ==========================================================================
   theme.js — applies the saved website theme on EVERY admin page.
   Load it in <head> (before the page paints) together with css/theme.css:
       <link rel="stylesheet" href="../css/theme.css">
       <script src="../js/theme.js"></script>
   Source of truth: the server (site_settings: theme, theme_primary,
   theme_secondary, theme_font), read from the public GET /api/public/appearance.
   localStorage "psucms.theme" is only a cache so pages paint with the right
   colors immediately and still work if the API is briefly unreachable.
   ========================================================================== */
window.CMS = window.CMS || {};

CMS.theme = (function () {
  var THEMES = [
    { value: 'classic', label: 'PSU Classic' },
    { value: 'light', label: 'Modern Light' },
    { value: 'dark', label: 'Campus Dark' }
  ];
  var FONTS = {
    inter: { label: 'Inter', css: '"Inter",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif' },
    system: { label: 'System UI', css: 'system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif' },
    serif: { label: 'Georgia (serif)', css: 'Georgia,"Times New Roman",serif' }
  };
  var DEFAULTS = { theme: 'classic', primary: '#1E4FA3', secondary: '#F5B700', font: 'inter' };
  var KEY = 'psucms.theme';

  function isHex(v) { return /^#[0-9a-f]{6}$/i.test(String(v || '')); }

  /* Always returns a complete, valid settings object. */
  function normalize(rec) {
    rec = rec && typeof rec === 'object' ? rec : {};
    var themeOk = THEMES.some(function (t) { return t.value === rec.theme; });
    return {
      theme: themeOk ? rec.theme : DEFAULTS.theme,
      primary: isHex(rec.primary) ? String(rec.primary).toUpperCase() : DEFAULTS.primary,
      secondary: isHex(rec.secondary) ? String(rec.secondary).toUpperCase() : DEFAULTS.secondary,
      font: FONTS[rec.font] ? rec.font : DEFAULTS.font
    };
  }

  function apply(rec) {
    var t = normalize(rec);
    var root = document.documentElement;
    root.setAttribute('data-theme', t.theme);
    /* only a changed primary color needs the derived (darker / softer) shades */
    if (t.primary !== DEFAULTS.primary) root.setAttribute('data-custom-primary', ''); else root.removeAttribute('data-custom-primary');
    root.style.setProperty('--cms-primary', t.primary);
    root.style.setProperty('--cms-secondary', t.secondary);
    root.style.setProperty('--cms-font', FONTS[t.font].css);
    return t;
  }

  function saved() {
    try {
      var raw = window.localStorage.getItem(KEY);
      var list = raw ? JSON.parse(raw) : null;
      return Array.isArray(list) && list[0] ? list[0] : null;
    } catch (e) { return null; }
  }

  /* keep the cache in the same shape storage.js uses: an array with one record */
  function cache(rec) {
    try {
      var t = normalize(rec);
      window.localStorage.setItem(KEY, JSON.stringify([{ id: 'theme', theme: t.theme, primary: t.primary, secondary: t.secondary, font: t.font }]));
    } catch (e) { /* storage full or blocked: the server copy still wins on next load */ }
  }

  function apiBase() {
    if (window.CMS.config && CMS.config.apiBase) return CMS.config.apiBase;
    var proto = window.location.protocol === 'https:' ? 'https:' : 'http:';
    return proto + '//' + (window.location.hostname || '127.0.0.1') + ':8001/api';
  }

  /* Fetch the server's theme, apply it and refresh the cache. Never throws. */
  function refresh() {
    return fetch(apiBase() + '/public/appearance', { headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function (a) {
        var rec = { theme: a.theme, primary: a.theme_primary, secondary: a.theme_secondary, font: a.theme_font };
        var t = apply(rec);
        cache(t);
        return t;
      })
      .catch(function () { return null; });
  }

  var initial = saved();
  if (initial) apply(initial);
  refresh();

  return { THEMES: THEMES, FONTS: FONTS, DEFAULTS: DEFAULTS, isHex: isHex, normalize: normalize, apply: apply, saved: saved, cache: cache, refresh: refresh };
})();

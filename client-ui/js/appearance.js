/* ==========================================================================
   appearance.js — applies the admin's Theme Settings and Website Layout to
   EVERY public page. Load it in <head>, before the stylesheets finish, so the
   page paints with the right look:  <script src=".../client-ui/js/appearance.js"></script>
   Source of truth: GET /api/public/appearance (saved by the admin panel).
   The last response is cached in localStorage ("psu.appearance") so the next
   page paints correctly at once; the server copy is then re-applied.
   Sets on <html>: data-theme, data-header, data-menu, data-footer and the CSS
   variables --primary / --accent / --font. Fires "psu:appearance" when done.
   ========================================================================== */
(function () {
  'use strict';
  var KEY = 'psu.appearance';
  /* the admin panel's factory colors. Left unchanged they mean "use the PSU design colors". */
  var ADMIN_DEFAULT_PRIMARY = '#1E4FA3', ADMIN_DEFAULT_SECONDARY = '#F5B700';
  var FONTS = {
    inter: '"Inter","Atkinson Hyperlegible Next","Segoe UI",system-ui,-apple-system,Roboto,Arial,sans-serif',
    system: 'system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif',
    serif: 'Georgia,"Times New Roman",serif'
  };
  var DEFAULTS = {
    theme: 'classic', theme_primary: ADMIN_DEFAULT_PRIMARY, theme_secondary: ADMIN_DEFAULT_SECONDARY, theme_font: 'inter',
    header_layout: 'logo-center', footer_layout: 'three-columns', menu_layout: 'primary',
    homepage_section_order: ['banner', 'featured_news', 'announcements', 'events', 'about'], site: {}
  };

  function hex(v) { return /^#[0-9a-f]{6}$/i.test(String(v || '')); }
  function oneOf(v, list, d) { return list.indexOf(v) !== -1 ? v : d; }
  function mix(c, other, pct) { return 'color-mix(in srgb,' + c + ' ' + pct + '%,' + other + ')'; }

  function base() {
    var proto = location.protocol === 'https:' ? 'https:' : 'http:';
    return proto + '//' + (location.hostname || '127.0.0.1') + ':8001';
  }
  function read() { try { return JSON.parse(localStorage.getItem(KEY)) || null; } catch (e) { return null; } }
  function write(a) { try { localStorage.setItem(KEY, JSON.stringify(a)); } catch (e) { /* ignore */ } }

  function clean(a) {
    a = a && typeof a === 'object' ? a : {};
    var order = Array.isArray(a.homepage_section_order) ? a.homepage_section_order : [];
    var ok = order.length === 5 && DEFAULTS.homepage_section_order.every(function (k) { return order.indexOf(k) !== -1; });
    return {
      theme: oneOf(a.theme, ['classic', 'light', 'dark'], DEFAULTS.theme),
      theme_primary: hex(a.theme_primary) ? a.theme_primary.toUpperCase() : DEFAULTS.theme_primary,
      theme_secondary: hex(a.theme_secondary) ? a.theme_secondary.toUpperCase() : DEFAULTS.theme_secondary,
      theme_font: oneOf(a.theme_font, ['inter', 'system', 'serif'], DEFAULTS.theme_font),
      header_layout: oneOf(a.header_layout, ['logo-left', 'logo-center'], DEFAULTS.header_layout),
      footer_layout: oneOf(a.footer_layout, ['three-columns', 'two-columns', 'simple'], DEFAULTS.footer_layout),
      menu_layout: oneOf(a.menu_layout, ['primary', 'compact'], DEFAULTS.menu_layout),
      homepage_section_order: ok ? order : DEFAULTS.homepage_section_order.slice(),
      site: a.site && typeof a.site === 'object' ? a.site : {}
    };
  }

  function apply(raw) {
    var a = clean(raw), root = document.documentElement, s = root.style;
    root.setAttribute('data-theme', a.theme);
    root.setAttribute('data-header', a.header_layout);
    root.setAttribute('data-footer', a.footer_layout);
    root.setAttribute('data-menu', a.menu_layout);
    if (a.theme_primary !== ADMIN_DEFAULT_PRIMARY) {
      s.setProperty('--primary', a.theme_primary);
      s.setProperty('--primary-dark', mix(a.theme_primary, '#000', 62));
      s.setProperty('--primary-tint', mix(a.theme_primary, '#fff', 10));
      s.setProperty('--footer', mix(a.theme_primary, '#000', 88));
    } else {
      ['--primary', '--primary-dark', '--primary-tint', '--footer'].forEach(function (p) { s.removeProperty(p); });
    }
    if (a.theme_secondary !== ADMIN_DEFAULT_SECONDARY) s.setProperty('--accent', a.theme_secondary); else s.removeProperty('--accent');
    if (a.theme_font !== 'inter') s.setProperty('--font', FONTS[a.theme_font]); else s.removeProperty('--font');
    PSUAppearance.current = a;
    return a;
  }

  /* fill footer / brand with the site information saved in the admin panel */
  function applySite(a) {
    var site = a.site || {};
    function each(sel, fn) { [].forEach.call(document.querySelectorAll(sel), fn); }
    if (site.address) each('[data-site="address"]', function (el) { el.textContent = 'Main Campus: ' + site.address; });
    if (site.name) each('[data-site="name"]', function (el) { el.textContent = site.name; });
    if (/^https?:\/\//i.test(site.facebook || '')) each('[data-site="facebook"]', function (el) { el.href = site.facebook; el.target = '_blank'; el.rel = 'noopener'; });
    if (/^https?:\/\//i.test(site.twitter || '')) each('[data-site="twitter"]', function (el) { el.href = site.twitter; el.target = '_blank'; el.rel = 'noopener'; });
    if (site.logo && /^\/api\/public\/media\/\d+$/.test(site.logo)) each('.brand__seal, .footer-about__brand img', function (el) { el.src = base() + site.logo; });
  }

  var PSUAppearance = window.PSUAppearance = {
    current: null,
    apply: apply,
    ready: null,
    base: base
  };

  var cached = read();
  apply(cached || DEFAULTS);

  PSUAppearance.ready = fetch(base() + '/api/public/appearance', { headers: { Accept: 'application/json' } })
    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(function (data) { var a = apply(data); write(a); return a; })
    .catch(function () { return PSUAppearance.current; })
    .then(function (a) {
      function done() { applySite(a); document.dispatchEvent(new CustomEvent('psu:appearance', { detail: a })); }
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', done); else done();
      /* header/footer of static pages are injected later */
      document.addEventListener('psu:components-ready', function () { applySite(a); });
      return a;
    });
})();

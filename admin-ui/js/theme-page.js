/* ==========================================================================
   theme-page.js — Theme Settings page. theme.js (loaded in <head> of every
   admin page) applies the saved theme; this file lets the admin pick and save.
   Saving writes to the server (PUT /api/site-settings), so the PUBLIC website
   and every admin page use the same theme.
   Click a theme card, then "Apply Theme". "Preview Website" applies the
   selection to this admin tab only (refresh to undo).
   ========================================================================== */
(function () {
  var ui = CMS.ui, theme = CMS.theme, api = CMS.api;
  var cards = [].slice.call(document.querySelectorAll('[data-theme-value]'));
  var primary = document.getElementById('themePrimary');
  var secondary = document.getElementById('themeSecondary');
  var font = document.getElementById('themeFont');
  var form = document.getElementById('themeForm');
  var previewBtn = document.getElementById('themePreview');
  var submitBtn = form.querySelector('[type="submit"]');
  var selected = 'classic';
  var active = 'classic';   // the theme currently saved on the server

  function fontOptions() {
    return Object.keys(theme.FONTS).map(function (k) { return { value: k, label: theme.FONTS[k].label }; });
  }
  ui.setOptions(font, fontOptions(), 'inter');

  function paintCards() {
    cards.forEach(function (c) {
      var v = c.getAttribute('data-theme-value');
      c.setAttribute('aria-checked', v === selected ? 'true' : 'false');
      c.querySelector('.theme-active').hidden = v !== active;
    });
  }

  function show(rec) {
    var t = theme.normalize(rec);
    selected = active = t.theme;
    primary.value = t.primary;
    secondary.value = t.secondary;
    ui.setOptions(font, fontOptions(), t.font);
    ui.clearErrors(form);
    paintCards();
    return t;
  }

  function fromApi(data) {
    return { theme: data.theme, primary: data.theme_primary, secondary: data.theme_secondary, font: data.theme_font };
  }

  /* the settings currently shown in the form, or null when a color is invalid */
  function draft() {
    ui.clearErrors(form);
    var ok = true;
    [primary, secondary].forEach(function (input) {
      input.value = input.value.trim();
      if (input.value && input.value.charAt(0) !== '#') input.value = '#' + input.value;
      if (!theme.isHex(input.value)) { ui.setError(input, 'Use a 6-digit hex color, like #1E4FA3.'); ok = false; }
    });
    return ok ? { theme: selected, primary: primary.value.toUpperCase(), secondary: secondary.value.toUpperCase(), font: font.value } : null;
  }

  cards.forEach(function (c) {
    c.addEventListener('click', function () { selected = c.getAttribute('data-theme-value'); paintCards(); });
  });
  [primary, secondary].forEach(function (i) { i.addEventListener('input', function () { if (i.closest('.cms-field').classList.contains('has-error')) draft(); }); });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = draft();
    if (!d) { ui.toast('Please fix the highlighted colors.', 'error'); return; }
    submitBtn.disabled = true;
    api.put('/site-settings', { settings: { theme: d.theme, theme_primary: d.primary, theme_secondary: d.secondary, theme_font: d.font } })
      .then(function (res) {
        var data = res.data || {};
        var saved = theme.apply({ theme: data.theme || d.theme, primary: data.theme_primary || d.primary, secondary: data.theme_secondary || d.secondary, font: data.theme_font || d.font });
        theme.cache(saved);
        show(saved);
        ui.toast('Theme saved. It now applies to the whole website and admin panel.', 'success');
      })
      .catch(function (err) { ui.toast('Could not save the theme: ' + err.message, 'error'); })
      .then(function () { submitBtn.disabled = false; });
  });

  previewBtn.addEventListener('click', function () {
    var d = draft();
    if (!d) { ui.toast('Please fix the highlighted colors.', 'error'); return; }
    theme.apply(d);   // not cached and not saved: a refresh undoes it
    ui.toast('Previewing the selection. Click Apply Theme to save it; refreshing undoes the preview.', 'info');
  });

  /* start from what is cached, then load the real (server) values */
  show(theme.saved());
  submitBtn.disabled = true;
  api.get('/site-settings').then(function (res) {
    var d = res.data || {};
    var t = show({ theme: d.theme, primary: d.theme_primary, secondary: d.theme_secondary, font: d.theme_font });
    theme.apply(t); theme.cache(t);
  }).catch(function () {
    return fetch(CMS.config.apiBase + '/public/appearance').then(function (r) { return r.json(); }).then(function (a) { show(fromApi(a)); });
  }).catch(function (err) {
    ui.toast('Could not load the saved theme: ' + err.message, 'error');
  }).then(function () { submitBtn.disabled = false; });
})();

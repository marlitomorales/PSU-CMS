/* ==========================================================================
   home.js — public homepage. Builds everything with DOM nodes (no innerHTML),
   so saved content cannot inject markup.
   Data: PSU.data (news, announcements, events; see public-data.js), plus
   GET /api/homepage/public, /api/public/colleges, /api/public/stats.
   Section order and look come from the admin (js/appearance.js).
   ========================================================================== */
(function () {
  'use strict';
  var ui = PSU.ui, el = ui.el, cms = CMS.ui, cfg = CMS.config, data = PSU.data;
  var API = cfg.apiBase;
  var MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
  var DAYS = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
  var $ = function (id) { return document.getElementById(id); };
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var state = { campus: '', home: { settings: {}, banners: [], featured: [] }, colleges: [], stats: null };

  function getJson(path) {
    return fetch(API + path, { headers: { Accept: 'application/json' } }).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }
  function safeHref(u) {
    u = String(u || '').trim();
    return /^(https?:\/\/|mailto:|\/|#)/i.test(u) ? u : '';
  }
  function dateObj(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? new Date(+p[0], +p[1] - 1, +p[2]) : null; }
  function empty(box, text) { cms.clear(box); box.appendChild(el('p', { class: 'empty-note', text: text })); }
  function campusName() { return state.campus || cfg.allCampuses; }

  /* ------------------------------------------------------------ campus filter */
  /* the campus list arrives with PSU.ready, so this runs again once it is loaded */
  function fillCampus() {
    var select = $('homeCampus');
    ui.fillCampusSelect(select, state.wanted);
    state.campus = select.value;            // unknown names fall back to "All Campuses"
  }
  function initCampus() {
    var select = $('homeCampus');
    var fromUrl = new URLSearchParams(location.search).get('campus') || '';
    var stored = '';
    try { stored = localStorage.getItem('psu.campus') || ''; } catch (e) { /* ignore */ }
    state.wanted = fromUrl || stored;
    fillCampus();
    select.addEventListener('change', function () {
      state.campus = state.wanted = select.value;
      try { localStorage.setItem('psu.campus', state.campus); } catch (e) { /* ignore */ }
      ui.setParams({ campus: state.campus });
      renderCampusSections();
    });
  }

  /* ------------------------------------------------------------ hero */
  var heroTimer = null, heroIndex = 0;
  function slideNode(s, i) {
    var node = el('div', { class: 'hero__slide', role: 'group', 'aria-roledescription': 'slide', 'aria-label': (i + 1) + ' of ' + state.slides.length });
    if (s.image) {
      var bg = el('div', { class: 'hero__bg' });
      bg.style.backgroundImage = 'url("' + encodeURI(s.image).replace(/["()]/g, '') + '")';
      node.appendChild(bg);
    }
    node.appendChild(el('p', { class: 'hero__eyebrow', text: s.eyebrow }));
    node.appendChild(el('h1', { class: 'hero__title', text: s.title }));
    var sub = el('div', { class: 'hero__sub' });
    if (s.richSub) CMS.sanitize.render(sub, s.richSub); else sub.appendChild(el('p', { text: s.sub }));
    node.appendChild(sub);
    var actions = el('div', { class: 'hero__actions' });
    s.buttons.forEach(function (b) { actions.appendChild(el('a', { class: 'hero__btn hero__btn--' + b.kind, href: b.href, text: b.label })); });
    node.appendChild(actions);
    return node;
  }
  function showSlide(i) {
    var slides = [].slice.call($('heroSlides').children), dots = [].slice.call($('heroDots').children);
    heroIndex = (i + slides.length) % slides.length;
    slides.forEach(function (s, k) { s.classList.toggle('is-active', k === heroIndex); s.setAttribute('aria-hidden', k === heroIndex ? 'false' : 'true'); [].forEach.call(s.querySelectorAll('a'), function (a) { a.tabIndex = k === heroIndex ? 0 : -1; }); });
    dots.forEach(function (d, k) { d.setAttribute('aria-selected', k === heroIndex ? 'true' : 'false'); });
  }
  function startAuto() {
    stopAuto();
    if (reduce || state.slides.length < 2) return;
    heroTimer = setInterval(function () { showSlide(heroIndex + 1); }, 6500);
  }
  function stopAuto() { if (heroTimer) { clearInterval(heroTimer); heroTimer = null; } }

  function renderHero() {
    var s = state.home.settings || {};
    var colleges = { label: 'Explore Colleges', href: 'academics/colleges.html', kind: 'ghost' };
    var banners = (state.home.banners || []).filter(function (b) { return b.is_active !== false; });
    state.slides = banners.length ? banners.map(function (b) {
      var btns = [];
      if (b.button_label && safeHref(b.button_url)) btns.push({ label: b.button_label, href: safeHref(b.button_url), kind: 'solid' });
      else btns.push({ label: 'Latest News', href: 'news/news.php', kind: 'solid' });
      btns.push(colleges);
      return { eyebrow: 'Welcome to PSU', title: b.title, sub: b.subtitle || '', image: b.image_url || '', buttons: btns };
    }) : [{
      eyebrow: 'Welcome to PSU',
      title: s.welcome_heading || 'Region\u2019s Premier University of Choice',
      sub: s.homepage_description || s.university_introduction || 'Latest news, announcements, events, colleges, programs, and documents of Pangasinan State University in one place.',
      image: '',
      buttons: [{ label: s.cta_button_label || 'Latest News', href: 'news/news.php', kind: 'solid' }, colleges]
    }];
    var box = $('heroSlides'), dots = $('heroDots');
    cms.clear(box); cms.clear(dots);
    state.slides.forEach(function (sl, i) {
      box.appendChild(slideNode(sl, i));
      var d = el('button', { type: 'button', role: 'tab', 'aria-label': 'Go to slide ' + (i + 1), 'aria-selected': 'false' });
      d.addEventListener('click', function () { showSlide(i); startAuto(); });
      dots.appendChild(d);
    });
    var many = state.slides.length > 1;
    $('heroPrev').hidden = $('heroNext').hidden = dots.hidden = !many;
    showSlide(0);
    startAuto();
  }
  function initHero() {
    $('heroPrev').addEventListener('click', function () { showSlide(heroIndex - 1); startAuto(); });
    $('heroNext').addEventListener('click', function () { showSlide(heroIndex + 1); startAuto(); });
    var hero = $('hero');
    hero.addEventListener('mouseenter', stopAuto); hero.addEventListener('mouseleave', startAuto);
    hero.addEventListener('focusin', stopAuto); hero.addEventListener('focusout', startAuto);
    hero.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') { showSlide(heroIndex - 1); }
      if (e.key === 'ArrowRight') { showSlide(heroIndex + 1); }
    });
  }

  /* ------------------------------------------------------------ featured stories */
  function imgOrIcon(n, cls) {
    return n.image ? el('img', { class: cls, src: n.image, alt: '', loading: 'lazy' }) : el('span', { class: cls }, [ui.icon('image')]);
  }
  function renderFeatured() {
    var box = $('featGrid');
    var pool = data.news.list({ campus: state.campus });
    var picked = [];
    (state.home.featured || []).forEach(function (f) {
      if (f.content_type !== 'news') return;
      var n = data.news.get(f.content_id);
      if (n && pool.indexOf(n) !== -1 && picked.indexOf(n) === -1) picked.push(n);
    });
    pool.forEach(function (n) { if (picked.length < 4 && picked.indexOf(n) === -1) picked.push(n); });
    picked = picked.slice(0, 4);
    if (!picked.length) { empty(box, 'No news has been published for ' + campusName() + ' yet.'); return; }
    cms.clear(box);
    var m = picked[0];
    box.appendChild(el('article', { class: 'feat-main' }, [
      m.image ? el('img', { class: 'feat-main__img', src: m.image, alt: '' }) : null,
      el('div', { class: 'feat-main__body' }, [
        el('div', { class: 'pill-row' }, [m.category ? el('span', { class: 'tag', text: m.category }) : null, el('span', { text: cms.formatDate(m.publishedAt) })]),
        el('h3', {}, [el('a', { href: 'news/news-details.php?id=' + encodeURIComponent(m.id), text: m.title })]),
        el('p', { text: ui.excerpt(m.shortDescription || CMS.sanitize.text(m.content), 150) })
      ])
    ]));
    var side = el('div', { class: 'feat-side' });
    picked.slice(1).forEach(function (n) {
      side.appendChild(el('article', { class: 'feat-item' }, [
        imgOrIcon(n, 'feat-item__img'),
        el('div', {}, [
          el('span', { class: 'feat-item__tag', text: n.category || 'News' }),
          el('h3', {}, [el('a', { href: 'news/news-details.php?id=' + encodeURIComponent(n.id), text: n.title })]),
          el('small', { text: [cms.formatDate(n.publishedAt), n.author].filter(Boolean).join(' \u00B7 ') })
        ])
      ]));
    });
    box.appendChild(side);
  }

  /* ------------------------------------------------------------ events */
  function renderEvents() {
    var box = $('evList');
    var list = data.events.list({ campus: state.campus }).filter(function (e) {
      var st = data.events.status(e); return st === 'upcoming' || st === 'ongoing';
    }).slice(0, 3);
    if (!list.length) { empty(box, 'No upcoming events right now. Check back soon.'); return; }
    cms.clear(box);
    list.forEach(function (e) {
      var d = dateObj(e.startDate), st = data.events.status(e);
      var time = CMS.eventRules.timeText(e);
      box.appendChild(el('article', { class: 'ev' }, [
        el('div', { class: 'ev__date' }, d ? [el('small', { text: MONTHS[d.getMonth()] }), el('strong', { text: String(d.getDate()) }), el('small', { text: DAYS[d.getDay()] })] : []),
        el('div', { class: 'ev__body' }, [
          el('div', { class: 'ev__tags' }, [el('span', { class: 'tag tag--tint', text: data.events.categoryName(e) }), el('span', { class: 'tag' + (st === 'ongoing' ? '' : ' tag--gray'), text: data.events.statusLabel(st) })]),
          el('h3', {}, [el('a', { href: 'events/event-details.php?id=' + encodeURIComponent(e.id), text: e.title })]),
          el('div', { class: 'ev__meta' }, [
            time ? el('span', {}, [ui.icon('clock'), ' ' + time]) : null,
            e.venue ? el('span', {}, [ui.icon('geo-alt'), ' ' + e.venue]) : null
          ])
        ]),
        el('span', { class: 'ev__go', 'aria-hidden': 'true' }, [ui.icon('arrow-right')])
      ]));
    });
  }

  /* ------------------------------------------------------------ announcements */
  function renderAnnouncements() {
    var box = $('anList');
    var all = data.announcements.list({ campus: state.campus });
    all.sort(function (a, b) { return (b.priority === 'urgent') - (a.priority === 'urgent'); });
    var list = all.slice(0, 4);
    $('anFoot').querySelector('span').textContent = 'Showing announcements for ' + campusName();
    if (!list.length) { empty(box, 'No announcements for ' + campusName() + ' right now.'); return; }
    cms.clear(box);
    list.forEach(function (a) {
      var urgent = a.priority === 'urgent';
      var meta = a.expiresAt ? 'Valid until ' + cms.formatDate(a.expiresAt) : 'Published ' + cms.formatDate(a.publishedAt);
      box.appendChild(el('article', { class: 'ann-item' + (urgent ? ' ann-item--urgent' : '') }, [
        el('div', { class: 'ann-item__top' }, [
          el('span', { class: 'tag' + (urgent ? '' : ' tag--tint'), text: urgent ? 'Urgent' : 'Normal' }),
          el('span', { text: cms.formatDate(a.publishedAt) }),
          el('span', { text: a.campus })
        ]),
        el('h3', {}, [el('a', { href: 'announcements/announcement-details.php?id=' + encodeURIComponent(a.id), text: a.title })]),
        el('small', { text: meta + (a.attachment ? ' \u00B7 1 attachment' : '') })
      ]));
    });
  }
  function renderUrgent() {
    var u = data.announcements.list({ campus: state.campus }).filter(function (a) { return a.priority === 'urgent'; })[0];
    var strip = $('homeUrgent');
    if (!u) { strip.hidden = true; return; }
    $('urgentText').textContent = u.title + '. Read the full notice.';
    $('urgentLink').href = 'announcements/announcement-details.php?id=' + encodeURIComponent(u.id);
    strip.hidden = false;
  }
  function renderCampusSections() { renderUrgent(); renderFeatured(); renderEvents(); renderAnnouncements(); }

  /* ------------------------------------------------------------ stats + about */
  function renderStats() {
    var s = state.stats;
    [].forEach.call(document.querySelectorAll('[data-stat]'), function (node) {
      var target = s ? Number(s[node.getAttribute('data-stat')]) || 0 : 0;
      if (reduce || !('IntersectionObserver' in window)) { node.textContent = target.toLocaleString(); return; }
      var io = new IntersectionObserver(function (entries) {
        if (!entries[0].isIntersecting) return;
        io.disconnect();
        var t0 = performance.now();
        (function tick(t) {
          var p = Math.min(1, (t - t0) / 900);
          node.textContent = Math.round(target * p).toLocaleString();
          if (p < 1) requestAnimationFrame(tick);
        })(t0);
      });
      io.observe(node);
    });
    var about = (state.home.settings || {}).about_psu;
    if (about && about.trim()) { var box = $('aboutPsu'); CMS.sanitize.render(box, about); box.hidden = false; }
  }

  /* ------------------------------------------------------------ colleges */
  function renderColleges() {
    var box = $('colGrid');
    var list = state.colleges.slice(0, 6);
    if (!list.length) { empty(box, 'Colleges will appear here once they are added.'); return; }
    cms.clear(box);
    list.forEach(function (c) {
      var counts = [c.programCount + (c.programCount === 1 ? ' program' : ' programs'), c.departmentCount + (c.departmentCount === 1 ? ' department' : ' departments')].join(' \u00B7 ');
      box.appendChild(el('article', { class: 'col-card' }, [
        el('div', { class: 'col-card__logo' }, [c.image ? el('img', { src: c.image, alt: '', loading: 'lazy' }) : el('span', { text: c.code || c.name.charAt(0) })]),
        el('div', { class: 'col-card__body' }, [
          c.code ? el('span', { class: 'col-card__code', text: c.code }) : null,
          el('h3', {}, [el('a', { href: 'academics/colleges.html?q=' + encodeURIComponent(c.name), text: c.name })]),
          el('small', { text: counts }),
          el('span', { class: 'col-card__view' }, ['View college ', ui.icon('arrow-right')])
        ])
      ]));
    });
  }

  /* ------------------------------------------------------------ section order (Website Layout) */
  function applyOrder(order) {
    var wrap = $('homeSections'), split = $('homeSplit');
    var cols = { events: wrap.querySelector('[data-section="events"]'), announcements: wrap.querySelector('[data-section="announcements"]') };
    var items = [], placedSplit = false;
    order.forEach(function (key) {
      if (key === 'events' || key === 'announcements') {
        if (!placedSplit) { items.push(split); placedSplit = true; }
        split.querySelector('.home-split__grid').appendChild(cols[key]);   // keeps the relative order
      } else {
        items.push(wrap.querySelector('[data-section="' + key + '"]'));
      }
    });
    items.forEach(function (n, i) { n.style.order = i; wrap.appendChild(n); });
  }

  /* ------------------------------------------------------------ boot */
  initCampus();
  initHero();
  renderHero();   // default slide immediately; replaced when the API answers

  var extras = Promise.all([
    getJson('/homepage/public').then(function (r) { state.home = r.data || state.home; }).catch(function () { /* default hero */ }),
    getJson('/public/colleges').then(function (r) { state.colleges = r; }).catch(function () { /* empty state */ }),
    getJson('/public/stats').then(function (r) { state.stats = r; }).catch(function () { /* zeros */ })
  ]);

  Promise.all([PSU.ready, extras, window.PSUAppearance ? PSUAppearance.ready : null]).then(function () {
    fillCampus();
    renderHero();
    renderCampusSections();
    renderStats();
    renderColleges();
    var a = window.PSUAppearance && PSUAppearance.current;
    if (a) applyOrder(a.homepage_section_order);
  });
})();

<?php
/**
 * Public homepage. Content comes from the Laravel API (see js/home.js):
 *  - /api/homepage/public  hero banners, welcome text, featured stories (Homepage Management)
 *  - /api/public/{news,announcements,events,colleges,stats,appearance}
 * The order of the sections follows Website Layout in the admin panel.
 */
$pageTitle   = 'Home';
$activeNav   = 'home';
$pageStyles  = ['page.css', 'home.css'];
$pageScripts = array_merge(require __DIR__ . '/includes/data-scripts.php', ['client-ui/js/home.js']);
require_once __DIR__ . '/includes/page-open.php';
$u = static fn (string $p): string => psu_e(psu_url('client-ui/' . $p));
?>
<main id="main" class="home">

  <!-- Urgent announcement strip (hidden until an urgent announcement exists) -->
  <div class="home-urgent" id="homeUrgent" hidden>
    <div class="home-urgent__inner">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      <p><strong>URGENT</strong> <span id="urgentText"></span></p>
      <a class="home-urgent__more" id="urgentLink" href="#">Read more <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
  </div>

  <!-- Campus filter -->
  <div class="home-campus">
    <div class="home-campus__inner">
      <label for="homeCampus">Viewing campus:</label>
      <div class="home-campus__select">
        <select id="homeCampus"></select>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </div>
    </div>
  </div>

  <div id="homeSections">

    <!-- HERO + quick links  (section key: banner) -->
    <section class="home-section" data-section="banner" aria-label="Welcome">
      <div class="hero" id="hero" aria-roledescription="carousel">
        <div class="hero__slides" id="heroSlides"></div>
        <button type="button" class="hero__nav hero__nav--prev" id="heroPrev" aria-label="Previous slide"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
        <button type="button" class="hero__nav hero__nav--next" id="heroNext" aria-label="Next slide"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        <div class="hero__dots" id="heroDots" role="tablist" aria-label="Choose slide"></div>
        <a class="hero__contact" href="<?= $u('contact/contact.html') ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Contact Us</a>
      </div>
      <div class="quick">
        <a class="quick__card" href="<?= $u('news/news.php') ?>">
          <span class="quick__media quick__media--news"><span class="quick__icon"><i class="bi bi-newspaper" aria-hidden="true"></i></span></span>
          <span class="quick__body"><strong>News</strong><small>Latest stories and updates</small><span class="quick__open">Open <i class="bi bi-arrow-right-circle-fill" aria-hidden="true"></i></span></span>
        </a>
        <a class="quick__card" href="<?= $u('events/events.php') ?>">
          <span class="quick__media quick__media--events"><span class="quick__icon"><i class="bi bi-calendar-event" aria-hidden="true"></i></span></span>
          <span class="quick__body"><strong>Events</strong><small>Upcoming and past campus programs</small><span class="quick__open">Open <i class="bi bi-arrow-right-circle-fill" aria-hidden="true"></i></span></span>
        </a>
        <a class="quick__card" href="<?= $u('academics/colleges.html') ?>">
          <span class="quick__media quick__media--colleges"><span class="quick__icon"><i class="bi bi-mortarboard" aria-hidden="true"></i></span></span>
          <span class="quick__body"><strong>Colleges &amp; Programs</strong><small>Find the degree that fits you</small><span class="quick__open">Open <i class="bi bi-arrow-right-circle-fill" aria-hidden="true"></i></span></span>
        </a>
        <a class="quick__card" href="<?= psu_e(psu_url('index.php?type=documents')) ?>">
          <span class="quick__media quick__media--docs"><span class="quick__icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span></span>
          <span class="quick__body"><strong>Documents</strong><small>Forms, policies and memoranda</small><span class="quick__open">Open <i class="bi bi-arrow-right-circle-fill" aria-hidden="true"></i></span></span>
        </a>
      </div>
    </section>

    <!-- FEATURED STORIES  (section key: featured_news) -->
    <section class="home-section home-pad" data-section="featured_news" aria-labelledby="featTitle">
      <div class="home-wrap">
        <div class="sec-head">
          <div><p class="eyebrow">News</p><h2 id="featTitle" class="sec-title">Featured Stories</h2></div>
          <a class="sec-link" href="<?= $u('news/news.php') ?>">View all news <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="feat" id="featGrid"></div>
      </div>
    </section>

    <!-- PSU AT A GLANCE  (section key: about) -->
    <section class="home-section glance" data-section="about" aria-labelledby="glanceTitle">
      <div class="home-wrap">
        <p class="eyebrow eyebrow--light">PSU at a glance</p>
        <h2 id="glanceTitle" class="sec-title sec-title--light">One university, many campuses</h2>
        <div class="stats" id="stats">
          <div class="stat"><strong data-stat="colleges">0</strong><span>Colleges</span></div>
          <div class="stat"><strong data-stat="departments">0</strong><span>Departments</span></div>
          <div class="stat"><strong data-stat="programs">0</strong><span>Academic Programs</span></div>
          <div class="stat"><strong data-stat="faculty">0</strong><span>Faculty &amp; Staff</span></div>
        </div>
        <div class="glance__about" id="aboutPsu" hidden></div>
      </div>
    </section>

    <!-- EVENTS + ANNOUNCEMENTS  (section keys: events, announcements) -->
    <div class="home-section home-pad home-split" id="homeSplit" data-section="split">
      <div class="home-wrap home-split__grid">
        <section class="split-col" data-section="events" aria-labelledby="evTitle">
          <div class="sec-head">
            <div><p class="eyebrow">Events</p><h2 id="evTitle" class="sec-title">Upcoming Events</h2></div>
            <a class="sec-link" href="<?= $u('events/events.php') ?>">All events <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
          </div>
          <div class="ev-list" id="evList"></div>
        </section>
        <section class="split-col" data-section="announcements" aria-labelledby="anTitle">
          <div class="ann">
            <div class="ann__head">
              <h2 id="anTitle"><span class="ann__icon"><i class="bi bi-megaphone" aria-hidden="true"></i></span> Announcements</h2>
              <a href="<?= $u('announcements/announcements.php') ?>">All announcements <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="ann__list" id="anList"></div>
            <p class="ann__foot" id="anFoot"><i class="bi bi-geo-alt" aria-hidden="true"></i> <span></span></p>
          </div>
        </section>
      </div>
    </div>

  </div><!-- /homeSections -->

  <!-- COLLEGES (fixed position) -->
  <section class="home-pad colleges" aria-labelledby="colTitle">
    <div class="home-wrap">
      <div class="sec-head">
        <div><p class="eyebrow">Academics</p><h2 id="colTitle" class="sec-title">Explore our Colleges</h2></div>
        <a class="sec-link" href="<?= $u('academics/academic-programs.html') ?>">Browse all programs <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
      </div>
      <div class="col-grid" id="colGrid"></div>
    </div>
  </section>

  <!-- DOCUMENT LIBRARY (fixed position) -->
  <section class="doclib" aria-labelledby="docTitle">
    <div class="home-wrap doclib__inner">
      <div>
        <h2 id="docTitle">Document Library</h2>
        <p>Download official forms, policies, reports, and memoranda.</p>
      </div>
      <a class="doclib__btn" href="<?= psu_e(psu_url('index.php?type=documents')) ?>">Browse documents <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
  </section>
</main>
<?php require __DIR__ . '/includes/page-close.php';

<?php
declare(strict_types=1);

require_once __DIR__ . '/committee_data.php';

$committeeGroups = [];
$committeeLoadError = false;

try {
    $committeeGroups = loadCommitteeGroups(7);
} catch (mysqli_sql_exception $exception) {
    error_log('Homepage digital committee database error: ' . $exception->getMessage());
    $committeeLoadError = true;
}
$showCommitteeFilters = false;

$slideshowFiles = glob(
    __DIR__ . '/assets/slideshow/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}',
    GLOB_BRACE
);
if ($slideshowFiles === false) {
    $slideshowFiles = [];
}
sort($slideshowFiles, SORT_NATURAL | SORT_FLAG_CASE);
$slideshowImages = [];
foreach ($slideshowFiles as $slideshowFile) {
    if (is_file($slideshowFile)) {
        $slideshowImages[] = [
            'src' => 'assets/slideshow/' . rawurlencode(basename($slideshowFile)),
            'alt' => 'Evergreen Academy anniversary memory',
        ];
    }
}
if ($slideshowImages === []) {
    $slideshowImages[] = [
        'src' => 'assets/454529323_1024934049634067_873198350843132514_n.jpg',
        'alt' => 'Evergreen Academy campus and school crest',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>30 Years of Evergreen | Alumni Network</title>
  <link rel="stylesheet" href="style.css">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
  <script src="app.js" defer></script>
</head>
<body>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="./" aria-label="Evergreen Academy Alumni Network home">
        <span class="brand-mark" aria-hidden="true">
          <img src="assets/454529323_1024934049634067_873198350843132514_n.jpg" alt="">
        </span>
        <span>
          <strong>Evergreen Academy</strong>
          <small>Alumni Network</small>
        </span>
      </a>
      <nav class="header-links" aria-label="Main navigation">
        <a href="committee.php">Leadership &amp; committees</a>
        <a href="visitor.php">Visitor</a>
        <a href="register.php">Alumni registration</a>
        <a href="documentary.php">Documentary</a>
        <a href="live_events.php">Live events</a>
        <a href="memory_wall.php">Memory wall</a>
        <a href="https://www.facebook.com/evergreenacademysirsha/" target="_blank" rel="noopener noreferrer">Facebook <span aria-hidden="true">↗</span></a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="anniversary-hero" aria-labelledby="anniversary-title">
      <div class="hero-copy">
        <p class="eyebrow">EVERGREEN ACADEMY · SIRAHA</p>
        <p class="anniversary-label"><span aria-hidden="true">✦</span> THE PEARL ANNIVERSARY <span aria-hidden="true">✦</span></p>
        <h1 id="anniversary-title"><span class="anniversary-number">30</span><span class="anniversary-years">years</span><br>One Evergreen<br><em>family.</em></h1>
        <p class="intro-copy">Three decades of learning, friendship, and memories. Wherever life has taken you, you’ll always be part of our story.</p>
        <div class="hero-actions">
          <a class="hero-button" href="register.php">Join the alumni community <span aria-hidden="true">→</span></a>
          <span class="hero-caption">Reconnect. Remember. Celebrate.</span>
        </div>
      </div>
      <div class="hero-photo">
        <div class="pearl pearl-one" aria-hidden="true"></div>
        <div class="pearl pearl-two" aria-hidden="true"></div>
        <div class="anniversary-slideshow" id="anniversary-slideshow" aria-label="Evergreen Academy anniversary photos">
          <?php foreach ($slideshowImages as $index => $image): ?>
            <figure class="anniversary-slide" data-anniversary-slide aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>"<?= $index === 0 ? '' : ' hidden' ?>>
              <img src="<?= escapeCommitteeHtml($image['src']) ?>" alt="<?= escapeCommitteeHtml($image['alt']) ?>">
              <figcaption>Evergreen Academy · 30 years together</figcaption>
            </figure>
          <?php endforeach; ?>
          <?php if (count($slideshowImages) > 1): ?>
            <div class="slideshow-controls">
              <button type="button" class="slideshow-arrow" data-slide-previous aria-label="Show previous photo">‹</button>
              <div class="slideshow-dots" role="group" aria-label="Choose a slideshow photo">
                <?php foreach ($slideshowImages as $index => $image): ?>
                  <button type="button" data-slide-to="<?= $index ?>" aria-label="Show photo <?= $index + 1 ?>"<?= $index === 0 ? ' aria-current="true"' : '' ?>></button>
                <?php endforeach; ?>
              </div>
              <button type="button" class="slideshow-arrow" data-slide-next aria-label="Show next photo">›</button>
              <button type="button" class="slideshow-toggle" data-slide-toggle aria-label="Pause slideshow">Pause</button>
              <span class="slideshow-status" data-slide-status aria-live="polite">Photo 1 of <?= count($slideshowImages) ?></span>
            </div>
          <?php endif; ?>
        </div>
        <a class="photo-credit" href="https://www.facebook.com/evergreenacademysirsha/" target="_blank" rel="noopener noreferrer">A glimpse of Evergreen <span aria-hidden="true">↗</span></a>
        <div class="photo-anniversary" aria-hidden="true"><span>30</span><small>YEARS<br>TOGETHER</small></div>
      </div>
    </section>

    <section class="team-section" aria-labelledby="team-title">
      <div class="team-heading">
        <p class="eyebrow">30 YEARS OF COMMUNITY</p>
        <h2 id="team-title">Digital Head Committee</h2>
        <p>Meet the team leading Evergreen Academy’s digital operations.</p>
      </div>
      <?php if ($committeeLoadError): ?>
        <p class="committee-message" role="status">Committee information is temporarily unavailable.</p>
      <?php else: ?>
        <?php require __DIR__ . '/committee_groups.php'; ?>
        <p class="committee-directory-cta"><a href="committee.php">View all leadership &amp; committees <span aria-hidden="true">→</span></a></p>
      <?php endif; ?>
    </section>

    <section class="home-qr-wrap" aria-label="Alumni registration QR code">
      <aside class="card qr-card" aria-labelledby="qr-title">
        <div class="qr-topline"><span class="qr-dot"></span> SHARE WITH ALUMNI</div>
        <h2 id="qr-title">Scan to register</h2>
        <p>Scan this code to open the alumni registration page.</p>
        <div class="qr-frame">
          <div id="registration-qr" role="img" aria-label="QR code linking to the alumni registration page"></div>
        </div>
        <p id="qr-status" class="qr-status" aria-live="polite">Creating your registration QR code…</p>
        <p class="qr-url-label">Registration link</p>
        <a id="registration-url" class="registration-url" href="register.html">Open registration form</a>
        <p id="qr-local-note" class="local-note" hidden></p>
        <div class="privacy-note">
          <span aria-hidden="true">✦</span>
          <p>This QR code opens the registration page; it does not contain anyone’s personal information.</p>
        </div>
      </aside>
    </section>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <span>Alumni details are stored privately for organizer use.</span>
      <a class="admin-link" href="admin.php">Admin</a>
    </footer>
  </main>
</body>
</html>

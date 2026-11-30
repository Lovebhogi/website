<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/live_stream_helpers.php';

$streamLoadError = false;
$streamPlatform = 'youtube';
$streamUrl = '';
$streamIsLive = false;
$streamEmbedUrl = null;

try {
    $connection = alumniDatabase();
    $result = $connection->query(
        'SELECT platform, stream_url, is_live
         FROM live_stream_settings
         WHERE id = 1'
    );
    $settings = $result->fetch_assoc();
    if ($settings !== null) {
        $streamPlatform = (string) $settings['platform'];
        $streamUrl = (string) $settings['stream_url'];
        $streamIsLive = (bool) $settings['is_live'];
    }
    $connection->close();
    if ($streamIsLive) {
        $streamEmbedUrl = liveStreamEmbedUrl($streamPlatform, $streamUrl);
    }
} catch (mysqli_sql_exception $exception) {
    if (isset($connection) && $connection instanceof mysqli) {
        $connection->close();
    }
    error_log('Live events stream database error: ' . $exception->getMessage());
    $streamLoadError = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Anniversary Live Events | Evergreen Academy</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="./" aria-label="Evergreen Academy Alumni Network home">
        <span class="brand-mark" aria-hidden="true">
          <img src="assets/454529323_1024934049634067_873198350843132514_n.jpg" alt="">
        </span>
        <span><strong>Evergreen Academy</strong><small>Alumni Network</small></span>
      </a>
      <nav class="header-links" aria-label="Main navigation">
        <a href="./">Home</a>
        <a href="documentary.php">Documentary</a>
        <a href="memory_wall.php">Memory wall</a>
        <a href="visitor.php">Visitor</a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">EVERGREEN ACADEMY · SIRAHA</p>
      <h1>30-year anniversary <em>live events</em></h1>
      <p class="intro-copy">Find the program and live-event updates for the Pearl Anniversary celebration here.</p>
    </section>

    <section class="live-stream-card card" aria-labelledby="live-stream-title">
      <div class="live-stream-heading">
        <div>
          <p class="eyebrow">PEARL ANNIVERSARY BROADCAST</p>
          <h2 id="live-stream-title">Watch live</h2>
        </div>
        <?php if ($streamEmbedUrl !== null && !$streamLoadError): ?>
          <span class="live-stream-badge"><span aria-hidden="true"></span> LIVE NOW</span>
        <?php endif; ?>
      </div>
      <?php if ($streamLoadError): ?>
        <p class="live-stream-message" role="status">Live stream details are temporarily unavailable. Please try again later.</p>
      <?php elseif ($streamEmbedUrl !== null): ?>
        <div class="live-stream-frame">
          <iframe
            src="<?= htmlspecialchars($streamEmbedUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            title="Evergreen Academy 30-year anniversary live stream"
            loading="lazy"
            allow="autoplay; encrypted-media; picture-in-picture; web-share"
            referrerpolicy="strict-origin-when-cross-origin"
            allowfullscreen></iframe>
        </div>
      <?php else: ?>
        <p class="live-stream-message">The anniversary broadcast is not live yet. Check back here when the event begins.</p>
      <?php endif; ?>
    </section>

    <section class="event-schedule-card card" aria-labelledby="event-schedule-title">
      <p class="eyebrow">ANNIVERSARY DAY PROGRAM</p>
      <h2 id="event-schedule-title">Event schedule coming soon</h2>
      <p>The event times and venue will be shared here once they are confirmed.</p>
    </section>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <a class="admin-link" href="visitor.php">All visitor pages</a>
    </footer>
  </main>
</body>
</html>

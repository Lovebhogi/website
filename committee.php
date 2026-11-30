<?php
declare(strict_types=1);

require_once __DIR__ . '/committee_data.php';

$committeeLoadError = false;
try {
    $committeeGroups = loadCommitteeGroups();
} catch (mysqli_sql_exception $exception) {
    error_log('Committee directory database error: ' . $exception->getMessage());
    $committeeLoadError = true;
    $committeeGroups = [];
}
$showCommitteeFilters = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Leadership &amp; Committees | Evergreen Academy</title>
  <link rel="stylesheet" href="style.css">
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
        <a href="./">Home</a>
        <a href="visitor.php">Visitor</a>
        <a href="register.php">Alumni registration</a>
        <a href="https://www.facebook.com/evergreenacademysirsha/" target="_blank" rel="noopener noreferrer">Facebook <span aria-hidden="true">↗</span></a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="team-section committee-directory" aria-labelledby="team-title">
      <div class="team-heading">
        <p class="eyebrow">30 YEARS OF COMMUNITY</p>
        <h1 id="team-title">Our leadership &amp; committee</h1>
        <p>Meet the people supporting Evergreen Academy and its alumni community.</p>
      </div>
      <?php if ($committeeLoadError): ?>
        <p class="committee-message" role="status">Committee information is temporarily unavailable.</p>
      <?php else: ?>
        <?php require __DIR__ . '/committee_groups.php'; ?>
      <?php endif; ?>
    </section>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <a class="admin-link" href="admin.php">Admin</a>
    </footer>
  </main>
</body>
</html>

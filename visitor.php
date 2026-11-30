<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Visitor Pages | Evergreen Academy</title>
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
        <a href="register.php">Registration</a>
        <a href="committee.php">Leadership &amp; committees</a>
        <a href="documentary.php">Documentary</a>
        <a href="live_events.php">Live events</a>
        <a href="memory_wall.php">Memory wall</a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">WELCOME TO EVERGREEN ACADEMY</p>
      <h1>Visitor <em>pages</em></h1>
      <p class="intro-copy">Choose a page to learn about our community or complete a registration.</p>
    </section>

    <section class="visitor-page-grid" aria-label="Public website pages">
      <a class="card visitor-page-card" href="./">
        <span class="visitor-page-label">ANNIVERSARY</span>
        <strong>Home</strong>
        <span>Explore the Pearl Anniversary welcome and Digital Head Committee.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="register.php">
        <span class="visitor-page-label">REGISTRATION</span>
        <strong>Alumni registration</strong>
        <span>Reconnect with the Evergreen Academy alumni community.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="parent_register.php">
        <span class="visitor-page-label">REGISTRATION</span>
        <strong>Parent / guardian registration</strong>
        <span>Register your contact details and each student’s name and class.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="guest_register.php">
        <span class="visitor-page-label">REGISTRATION</span>
        <strong>Guest registration</strong>
        <span>Share your contact details with the school organizers.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="committee.php">
        <span class="visitor-page-label">COMMUNITY</span>
        <strong>Leadership &amp; committees</strong>
        <span>Browse all 13 sub-committees and search by member name.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="documentary.php">
        <span class="visitor-page-label">ANNIVERSARY</span>
        <strong>30-year documentary</strong>
        <span>Watch the anniversary documentary when it is released.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="live_events.php">
        <span class="visitor-page-label">ANNIVERSARY DAY</span>
        <strong>Live events</strong>
        <span>Find the celebration schedule and live-event updates.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
      <a class="card visitor-page-card" href="memory_wall.php">
        <span class="visitor-page-label">ALUMNI STORIES</span>
        <strong>Memory wall</strong>
        <span>Read and share memories with the Evergreen community.</span>
        <span class="visitor-page-arrow" aria-hidden="true">→</span>
      </a>
    </section>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <a class="admin-link" href="admin.php">Admin</a>
    </footer>
  </main>
</body>
</html>

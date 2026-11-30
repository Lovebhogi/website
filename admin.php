<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/live_stream_helpers.php';

$isHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$cookiePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
if ($cookiePath !== '') {
    $cookiePath .= '/';
} else {
    $cookiePath = '/';
}
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookiePath,
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

function escapeAdminHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$adminCsrfToken = $_SESSION['admin_csrf_token'] ?? '';
if (!is_string($adminCsrfToken) || $adminCsrfToken === '') {
    $adminCsrfToken = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $adminCsrfToken;
}

$passwordInfo = $alumniAdminPasswordHash === ''
    ? ['algo' => null]
    : password_get_info($alumniAdminPasswordHash);
$credentialsConfigured = $alumniAdminUsername !== ''
    && $alumniAdminPasswordHash !== ''
    && $passwordInfo['algo'] !== null;
unset($_SESSION['alumni_admin_authenticated']);
$authenticated = false;
$errors = [];
$recordTypeLabels = [
    'alumni' => 'Alumni',
    'parents' => 'Parent / guardian',
    'guests' => 'Guest',
];
$requestedType = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['record_type'] ?? 'alumni')
    : ($_GET['type'] ?? 'alumni');
$recordType = is_string($requestedType) && isset($recordTypeLabels[$requestedType])
    ? $requestedType
    : 'alumni';
$records = [];
$studentsByParent = [];
$liveStreamPlatform = 'youtube';
$liveStreamUrl = '';
$liveStreamIsLive = false;
$liveStreamNotice = '';
$recordCount = 0;
$pageSize = 50;
$requestedPage = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['page'] ?? '1')
    : ($_GET['page'] ?? '1');
$page = is_string($requestedPage) && ctype_digit($requestedPage)
    ? max(1, (int) $requestedPage)
    : 1;
$totalPages = 1;
$firstRecord = 0;
$lastRecord = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    if (!hash_equals($adminCsrfToken, $submittedToken)) {
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } else {
        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        if ($action === 'login' || $action === 'save_live_stream') {
            $usernameField = $action === 'login' ? 'username' : 'admin_username';
            $passwordField = $action === 'login' ? 'password' : 'admin_password';
            $username = isset($_POST[$usernameField]) && is_string($_POST[$usernameField])
                ? trim($_POST[$usernameField])
                : '';
            $password = isset($_POST[$passwordField]) && is_string($_POST[$passwordField])
                ? $_POST[$passwordField]
                : '';

            if (!$credentialsConfigured) {
                $errors[] = 'Admin login is not configured. Contact the site administrator.';
            } else {
                $usernameMatches = hash_equals($alumniAdminUsername, $username);
                $passwordMatches = password_verify($password, $alumniAdminPasswordHash);
                if ($usernameMatches && $passwordMatches) {
                    session_regenerate_id(true);
                    $adminCsrfToken = bin2hex(random_bytes(32));
                    $_SESSION['admin_csrf_token'] = $adminCsrfToken;
                    $authenticated = true;
                }
                if (!$authenticated) {
                    $errors[] = 'Incorrect username or password.';
                }
            }

            if ($authenticated && $action === 'save_live_stream') {
                $submittedPlatform = isset($_POST['stream_platform']) && is_string($_POST['stream_platform'])
                    ? $_POST['stream_platform']
                    : '';
                $liveStreamPlatform = in_array($submittedPlatform, ['youtube', 'facebook'], true)
                    ? $submittedPlatform
                    : 'youtube';
                $liveStreamUrl = isset($_POST['stream_url']) && is_string($_POST['stream_url'])
                    ? trim($_POST['stream_url'])
                    : '';
                $liveStreamIsLive = isset($_POST['is_live'])
                    && is_string($_POST['is_live'])
                    && $_POST['is_live'] === '1';

                if (!in_array($submittedPlatform, ['youtube', 'facebook'], true)) {
                    $errors[] = 'Choose YouTube Live or Facebook Live.';
                } elseif (strlen($liveStreamUrl) > 512) {
                    $errors[] = 'The stream URL must be 512 characters or fewer.';
                } elseif ($liveStreamUrl !== '' && liveStreamEmbedUrl($liveStreamPlatform, $liveStreamUrl) === null) {
                    $errors[] = 'Enter a public YouTube video/live URL or Facebook video/live URL that can be embedded.';
                } elseif ($liveStreamIsLive && $liveStreamUrl === '') {
                    $errors[] = 'Add a public stream URL before marking the event live.';
                } else {
                    $connection = null;
                    try {
                        $connection = alumniDatabase();
                        $statement = $connection->prepare(
                            'INSERT INTO live_stream_settings (id, platform, stream_url, is_live)
                             VALUES (1, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                                platform = VALUES(platform),
                                stream_url = VALUES(stream_url),
                                is_live = VALUES(is_live)'
                        );
                        $isLiveValue = $liveStreamIsLive ? 1 : 0;
                        $statement->bind_param('ssi', $liveStreamPlatform, $liveStreamUrl, $isLiveValue);
                        $statement->execute();
                        $statement->close();
                        $connection->close();
                        $liveStreamNotice = 'Live stream settings saved.';
                    } catch (mysqli_sql_exception $exception) {
                        if ($connection instanceof mysqli) {
                            $connection->close();
                        }
                        error_log('Live stream settings save error: ' . $exception->getMessage());
                        $errors[] = 'We could not save the live stream settings. Please try again.';
                    }
                }
            }
        }
    }
}

if ($authenticated) {
    header('Cache-Control: no-store, private');

    try {
        $connection = alumniDatabase();
        $streamResult = $connection->query(
            'SELECT platform, stream_url, is_live
             FROM live_stream_settings
             WHERE id = 1'
        );
        $streamSettings = $streamResult->fetch_assoc();
        if ($streamSettings !== null) {
            $liveStreamPlatform = (string) $streamSettings['platform'];
            $liveStreamUrl = (string) $streamSettings['stream_url'];
            $liveStreamIsLive = (bool) $streamSettings['is_live'];
        }

        if ($recordType === 'alumni') {
            $countResult = $connection->query('SELECT COUNT(*) AS record_count FROM alumni_registrations');
        } elseif ($recordType === 'parents') {
            $countResult = $connection->query('SELECT COUNT(*) AS record_count FROM parent_registrations');
        } else {
            $countResult = $connection->query('SELECT COUNT(*) AS record_count FROM guest_registrations');
        }
        $countRow = $countResult->fetch_assoc();
        $recordCount = (int) ($countRow['record_count'] ?? 0);
        $totalPages = max(1, (int) ceil($recordCount / $pageSize));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $pageSize;

        if ($recordType === 'alumni') {
            $recordsResult = $connection->query(
                'SELECT registration_code, full_name, address, graduation_batch, current_position,
                        phone, email, created_at
                 FROM alumni_registrations
                 ORDER BY created_at DESC, id DESC
                 LIMIT ' . $pageSize . ' OFFSET ' . $offset
            );
        } elseif ($recordType === 'parents') {
            $recordsResult = $connection->query(
                'SELECT id, registration_code, parent_name, address, phone, email, created_at
                 FROM parent_registrations
                 ORDER BY created_at DESC, id DESC
                 LIMIT ' . $pageSize . ' OFFSET ' . $offset
            );
        } else {
            $recordsResult = $connection->query(
                'SELECT registration_code, full_name, phone, address, email, visit_purpose, created_at
                 FROM guest_registrations
                 ORDER BY created_at DESC, id DESC
                 LIMIT ' . $pageSize . ' OFFSET ' . $offset
            );
        }
        while ($record = $recordsResult->fetch_assoc()) {
            $records[] = $record;
        }

        if ($recordType === 'parents' && $records !== []) {
            $parentIds = [];
            foreach ($records as $record) {
                $parentIds[] = (int) $record['id'];
            }
            $parentIdList = implode(',', $parentIds);
            $studentsResult = $connection->query(
                'SELECT parent_registration_id, student_name, student_class
                 FROM parent_students
                 WHERE parent_registration_id IN (' . $parentIdList . ')
                 ORDER BY parent_registration_id, id'
            );
            while ($student = $studentsResult->fetch_assoc()) {
                $parentId = (int) $student['parent_registration_id'];
                $studentsByParent[$parentId][] = $student;
            }
        }

        $connection->close();

        if ($recordCount > 0) {
            $firstRecord = $offset + 1;
            $lastRecord = min($offset + $pageSize, $recordCount);
        }
    } catch (mysqli_sql_exception $exception) {
        error_log('Registration admin database error: ' . $exception->getMessage());
        $errors[] = 'We could not load registrations right now. Please try again later.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Alumni Admin | Evergreen Academy</title>
  <link rel="stylesheet" href="style.css">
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
        <a href="./">Main site</a>
        <a href="live_events.php">Live events page</a>
        <a href="visitor.php">Visitor</a>
        <a href="admin_committee.php">Manage committees</a>
      </nav>
    </div>
  </header>

  <main class="page-shell admin-shell">
    <?php if ($authenticated): ?>
      <div class="admin-heading">
        <div>
          <p class="eyebrow">PRIVATE ADMIN AREA</p>
          <h1><?= escapeAdminHtml($recordTypeLabels[$recordType]) ?> registrations</h1>
          <p>Credentials are required for every page view, refresh, and page change.</p>
        </div>
      </div>
    <?php else: ?>
      <div class="admin-heading">
        <div>
          <p class="eyebrow">PRIVATE ADMIN AREA</p>
          <h1>Admin sign in</h1>
          <p>Sign in with the credentials configured by the site administrator.</p>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <ul>
          <?php foreach ($errors as $error): ?>
            <li><?= escapeAdminHtml($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <?php if ($liveStreamNotice !== ''): ?>
      <section class="notice notice-success" role="status"><?= escapeAdminHtml($liveStreamNotice) ?></section>
    <?php endif; ?>

    <?php if ($authenticated): ?>
      <section class="card admin-card admin-live-stream-card" aria-labelledby="live-stream-admin-title">
        <div class="admin-records-heading">
          <div>
            <h2 id="live-stream-admin-title">Anniversary live stream</h2>
            <p>Start the broadcast on YouTube or Facebook using its camera controls, then publish the public video link here.</p>
          </div>
          <span class="admin-range"><?= $liveStreamIsLive ? 'Marked live' : 'Offline' ?></span>
        </div>
        <p class="admin-config-note">Choose the USB or built-in camera in YouTube Live or Facebook Live. The site embeds that platform’s public stream; it does not access the camera directly. Use a public video/live link and HTTPS when the site is hosted.</p>
        <form class="live-stream-admin-form" method="post" action="admin.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeAdminHtml($adminCsrfToken) ?>">
          <input type="hidden" name="action" value="save_live_stream">
          <input type="hidden" name="page" value="<?= $page ?>">
          <input type="hidden" name="record_type" value="<?= escapeAdminHtml($recordType) ?>">
          <div class="field">
            <label for="stream-platform">Streaming platform</label>
            <select id="stream-platform" name="stream_platform" required>
              <option value="youtube"<?= $liveStreamPlatform === 'youtube' ? ' selected' : '' ?>>YouTube Live</option>
              <option value="facebook"<?= $liveStreamPlatform === 'facebook' ? ' selected' : '' ?>>Facebook Live</option>
            </select>
          </div>
          <div class="field">
            <label for="stream-url">Public video or live-stream URL</label>
            <input id="stream-url" name="stream_url" type="url" maxlength="512" value="<?= escapeAdminHtml($liveStreamUrl) ?>" placeholder="https://www.youtube.com/live/..." autocomplete="url">
          </div>
          <label class="live-stream-publish-toggle">
            <input type="checkbox" name="is_live" value="1"<?= $liveStreamIsLive ? ' checked' : '' ?>>
            <span>Show the stream as live on the public events page</span>
          </label>
          <div class="field">
            <label for="stream-admin-username">Confirm admin username to save</label>
            <input id="stream-admin-username" name="admin_username" type="text" maxlength="120" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="stream-admin-password">Confirm admin password to save</label>
            <input id="stream-admin-password" name="admin_password" type="password" autocomplete="current-password" required>
          </div>
          <button class="submit-button" type="submit">Save live stream settings <span aria-hidden="true">→</span></button>
        </form>
      </section>

      <nav class="admin-registration-tabs" aria-label="Registration records">
        <?php foreach ($recordTypeLabels as $type => $label): ?>
          <a href="admin.php?type=<?= urlencode($type) ?>"<?= $recordType === $type ? ' aria-current="page"' : '' ?>><?= escapeAdminHtml($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <section class="card admin-card" aria-labelledby="records-title">
        <div class="admin-records-heading">
          <div>
            <h2 id="records-title"><?= escapeAdminHtml($recordTypeLabels[$recordType]) ?></h2>
            <p><?= $recordCount ?> record<?= $recordCount === 1 ? '' : 's' ?> total</p>
          </div>
          <?php if ($recordCount > 0): ?>
            <span class="admin-range">Showing <?= $firstRecord ?>–<?= $lastRecord ?></span>
          <?php endif; ?>
        </div>

        <?php if ($records === [] && $errors === []): ?>
          <p class="admin-empty">No <?= strtolower(escapeAdminHtml($recordTypeLabels[$recordType])) ?> registrations have been submitted yet.</p>
        <?php elseif ($records !== []): ?>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th scope="col">Reference</th>
                  <th scope="col">Name</th>
                  <?php if ($recordType === 'alumni'): ?>
                    <th scope="col">Batch / year</th>
                    <th scope="col">Address</th>
                    <th scope="col">Post / profession</th>
                  <?php elseif ($recordType === 'parents'): ?>
                    <th scope="col">Student name &amp; class</th>
                    <th scope="col">Address</th>
                  <?php else: ?>
                    <th scope="col">Address</th>
                    <th scope="col">Visit purpose</th>
                  <?php endif; ?>
                  <th scope="col">Phone</th>
                  <th scope="col">Email</th>
                  <th scope="col">Registered</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($records as $record): ?>
                  <tr>
                    <td><?= escapeAdminHtml($record['registration_code']) ?></td>
                    <td><?= escapeAdminHtml($recordType === 'parents' ? $record['parent_name'] : $record['full_name']) ?></td>
                    <?php if ($recordType === 'alumni'): ?>
                      <td><?= escapeAdminHtml($record['graduation_batch']) ?></td>
                      <td><?= escapeAdminHtml($record['address']) ?></td>
                      <td><?= ($record['current_position'] ?? '') === '' ? '&mdash;' : escapeAdminHtml($record['current_position']) ?></td>
                    <?php elseif ($recordType === 'parents'): ?>
                      <td>
                        <?php $parentId = (int) $record['id']; ?>
                        <?php if (($studentsByParent[$parentId] ?? []) === []): ?>
                          &mdash;
                        <?php else: ?>
                          <ul class="admin-student-list">
                            <?php foreach ($studentsByParent[$parentId] as $student): ?>
                              <li><?= escapeAdminHtml($student['student_name']) ?> — <?= escapeAdminHtml($student['student_class']) ?></li>
                            <?php endforeach; ?>
                          </ul>
                        <?php endif; ?>
                      </td>
                      <td><?= escapeAdminHtml($record['address']) ?></td>
                    <?php else: ?>
                      <td><?= ($record['address'] ?? '') === '' ? '&mdash;' : escapeAdminHtml($record['address']) ?></td>
                      <td><?= ($record['visit_purpose'] ?? '') === '' ? '&mdash;' : escapeAdminHtml($record['visit_purpose']) ?></td>
                    <?php endif; ?>
                    <td><?= escapeAdminHtml($record['phone']) ?></td>
                    <td><?= ($record['email'] ?? '') === '' ? '&mdash;' : escapeAdminHtml($record['email']) ?></td>
                    <td><?= escapeAdminHtml($record['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <?php if ($totalPages > 1): ?>
            <nav class="admin-pagination" aria-label="Registration pages">
              <?php if ($page > 1): ?>
                <a href="?type=<?= urlencode($recordType) ?>&amp;page=<?= $page - 1 ?>">← Previous</a>
              <?php endif; ?>
              <span>Page <?= $page ?> of <?= $totalPages ?></span>
              <?php if ($page < $totalPages): ?>
                <a href="?type=<?= urlencode($recordType) ?>&amp;page=<?= $page + 1 ?>">Next →</a>
              <?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <section class="card admin-card admin-login-card" aria-labelledby="login-title">
        <h2 id="login-title">Administrator credentials</h2>
        <?php if (!$credentialsConfigured): ?>
          <p class="admin-config-note">Admin login is not configured. The site administrator must set the admin username and password hash on the server.</p>
        <?php endif; ?>
        <form class="admin-login-form" method="post" action="admin.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeAdminHtml($adminCsrfToken) ?>">
          <input type="hidden" name="action" value="login">
          <input type="hidden" name="page" value="<?= $page ?>">
          <input type="hidden" name="record_type" value="<?= escapeAdminHtml($recordType) ?>">
          <div class="field">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" maxlength="120" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="submit-button" type="submit"<?= $credentialsConfigured ? '' : ' disabled' ?>>Sign in</button>
        </form>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>

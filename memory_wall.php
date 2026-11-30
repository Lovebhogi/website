<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/registration_helpers.php';

$isHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$cookiePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$cookiePath = $cookiePath === '' ? '/' : $cookiePath . '/';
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

$csrfToken = registrationCsrfToken('memory_wall_csrf_token');
$errors = [];
$success = $_SESSION['memory_wall_notice'] ?? '';
unset($_SESSION['memory_wall_notice']);
$loginCode = '';
$connection = null;
$wallAccount = null;
$posts = [];

try {
    $connection = alumniDatabase();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
            ? $_POST['csrf_token']
            : '';
        if (!hash_equals($csrfToken, $submittedToken)) {
            $errors[] = 'Your form session expired. Reload the page and try again.';
        } else {
            $action = isset($_POST['action']) && is_string($_POST['action'])
                ? $_POST['action']
                : '';

            if ($action === 'login') {
                $loginCode = isset($_POST['registration_code']) && is_string($_POST['registration_code'])
                    ? strtoupper(trim($_POST['registration_code']))
                    : '';
                $password = isset($_POST['password']) && is_string($_POST['password'])
                    ? $_POST['password']
                    : '';
                $statement = $connection->prepare(
                    'SELECT id, password_hash
                     FROM community_accounts
                     WHERE registration_code = ?'
                );
                $statement->bind_param('s', $loginCode);
                $statement->execute();
                $account = $statement->get_result()->fetch_assoc();
                $statement->close();

                if ($account !== null && password_verify($password, $account['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['community_account_id'] = (int) $account['id'];
                    $_SESSION['memory_wall_csrf_token'] = bin2hex(random_bytes(32));
                    $connection->close();
                    header('Location: memory_wall.php', true, 303);
                    exit;
                }

                $errors[] = 'The reference code or password is incorrect.';
            } elseif ($action === 'logout') {
                unset($_SESSION['community_account_id']);
                $_SESSION['memory_wall_csrf_token'] = bin2hex(random_bytes(32));
                session_regenerate_id(true);
                $connection->close();
                header('Location: memory_wall.php', true, 303);
                exit;
            } elseif ($action === 'post') {
                $accountId = isset($_SESSION['community_account_id'])
                    ? (int) $_SESSION['community_account_id']
                    : 0;
                $content = isset($_POST['content']) && is_string($_POST['content'])
                    ? trim($_POST['content'])
                    : '';
                if ($accountId < 1) {
                    $errors[] = 'Sign in with your wall account before posting.';
                }
                if ($content === '' || registrationTextLength($content) > 2000) {
                    $errors[] = 'Enter a memory or opinion of up to 2,000 characters.';
                }
                if (($_POST['public_name_consent'] ?? '') !== 'accepted') {
                    $errors[] = 'Confirm that your registered name and post may be shown publicly.';
                }

                if ($errors === []) {
                    $statement = $connection->prepare(
                        'INSERT INTO memory_wall_posts (community_account_id, content)
                         VALUES (?, ?)'
                    );
                    $statement->bind_param('is', $accountId, $content);
                    $statement->execute();
                    $statement->close();
                    $_SESSION['memory_wall_notice'] = 'Your memory is now on the wall.';
                    $_SESSION['memory_wall_csrf_token'] = bin2hex(random_bytes(32));
                    $connection->close();
                    header('Location: memory_wall.php', true, 303);
                    exit;
                }
            } elseif ($action === 'delete') {
                $accountId = isset($_SESSION['community_account_id'])
                    ? (int) $_SESSION['community_account_id']
                    : 0;
                $postId = isset($_POST['post_id']) && is_string($_POST['post_id']) && ctype_digit($_POST['post_id'])
                    ? (int) $_POST['post_id']
                    : 0;
                if ($accountId < 1 || $postId < 1) {
                    $errors[] = 'Sign in to remove your own post.';
                } else {
                    $statement = $connection->prepare(
                        'DELETE FROM memory_wall_posts
                         WHERE id = ? AND community_account_id = ?'
                    );
                    $statement->bind_param('ii', $postId, $accountId);
                    $statement->execute();
                    $deleted = $statement->affected_rows === 1;
                    $statement->close();
                    if ($deleted) {
                        $_SESSION['memory_wall_notice'] = 'Your post was removed.';
                        $_SESSION['memory_wall_csrf_token'] = bin2hex(random_bytes(32));
                        $connection->close();
                        header('Location: memory_wall.php', true, 303);
                        exit;
                    }
                    $errors[] = 'That post could not be removed from your account.';
                }
            } else {
                $errors[] = 'This wall action is not available.';
            }
        }
    }

    $accountId = isset($_SESSION['community_account_id'])
        ? (int) $_SESSION['community_account_id']
        : 0;
    if ($accountId > 0) {
        $statement = $connection->prepare(
            "SELECT a.id, a.registration_code,
                    CASE a.registration_type
                        WHEN 'alumni' THEN alumni.full_name
                        WHEN 'parent' THEN parent.parent_name
                        ELSE guest.full_name
                    END AS registered_name
             FROM community_accounts AS a
             LEFT JOIN alumni_registrations AS alumni
                 ON a.registration_type = 'alumni' AND alumni.id = a.registration_id
             LEFT JOIN parent_registrations AS parent
                 ON a.registration_type = 'parent' AND parent.id = a.registration_id
             LEFT JOIN guest_registrations AS guest
                 ON a.registration_type = 'guest' AND guest.id = a.registration_id
             WHERE a.id = ?"
        );
        $statement->bind_param('i', $accountId);
        $statement->execute();
        $wallAccount = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($wallAccount === null) {
            unset($_SESSION['community_account_id']);
        }
    }

    $postsResult = $connection->query(
        "SELECT post.id, post.community_account_id, post.content, post.created_at,
                CASE account.registration_type
                    WHEN 'alumni' THEN alumni.full_name
                    WHEN 'parent' THEN parent.parent_name
                    ELSE guest.full_name
                END AS registered_name
         FROM memory_wall_posts AS post
         INNER JOIN community_accounts AS account ON account.id = post.community_account_id
         LEFT JOIN alumni_registrations AS alumni
             ON account.registration_type = 'alumni' AND alumni.id = account.registration_id
         LEFT JOIN parent_registrations AS parent
             ON account.registration_type = 'parent' AND parent.id = account.registration_id
         LEFT JOIN guest_registrations AS guest
             ON account.registration_type = 'guest' AND guest.id = account.registration_id
         ORDER BY post.created_at DESC, post.id DESC
         LIMIT 100"
    );
    while ($post = $postsResult->fetch_assoc()) {
        $posts[] = $post;
    }
    $connection->close();
} catch (mysqli_sql_exception $exception) {
    if ($connection instanceof mysqli) {
        $connection->close();
    }
    error_log('Memory wall database error: ' . $exception->getMessage());
    $errors[] = 'The memory wall is temporarily unavailable. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Evergreen Memory Wall</title>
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
        <a href="live_events.php">Live events</a>
        <a href="visitor.php">Visitor</a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">EVERGREEN ACADEMY · 30 YEARS</p>
      <h1>Our memory <em>wall</em></h1>
      <p class="intro-copy">Share an opinion, a thought, or a favorite memory with the Evergreen community.</p>
    </section>

    <?php if ($success !== ''): ?>
      <section class="notice notice-success" role="status"><?= escapeRegistrationHtml($success) ?></section>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <ul><?php foreach ($errors as $error): ?><li><?= escapeRegistrationHtml($error) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>

    <?php if ($wallAccount !== null): ?>
      <section class="card wall-compose-card" aria-labelledby="wall-compose-title">
        <div class="wall-account-heading">
          <div>
            <p class="eyebrow">SIGNED IN AS</p>
            <h2><?= escapeRegistrationHtml((string) $wallAccount['registered_name']) ?></h2>
          </div>
          <form method="post" action="memory_wall.php">
            <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
            <input type="hidden" name="action" value="logout">
            <button class="secondary-button" type="submit">Sign out</button>
          </form>
        </div>
        <h3 id="wall-compose-title">Share a memory</h3>
        <p class="wall-public-notice">Posts are published immediately with your registered name. Do not include private contact or student information.</p>
        <form method="post" action="memory_wall.php">
          <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
          <input type="hidden" name="action" value="post">
          <div class="field">
            <label for="wall-content">Your opinion, thought, or memory</label>
            <textarea id="wall-content" name="content" maxlength="2000" rows="5" required></textarea>
          </div>
          <label class="consent">
            <input type="checkbox" name="public_name_consent" value="accepted" required>
            <span>I agree that this post and my registered name will be visible to the public.</span>
          </label>
          <button class="submit-button" type="submit">Publish to the memory wall <span aria-hidden="true">→</span></button>
        </form>
      </section>
    <?php else: ?>
      <section class="card wall-login-card" aria-labelledby="wall-login-title">
        <div>
          <p class="eyebrow">FOR REGISTERED USERS</p>
          <h2 id="wall-login-title">Sign in to post</h2>
          <p>Use your registration reference code and wall password. Existing registrants can set a password once using their code and registered phone.</p>
        </div>
        <form method="post" action="memory_wall.php" class="wall-login-form" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
          <input type="hidden" name="action" value="login">
          <div class="field">
            <label for="wall-registration-code">Registration reference code</label>
            <input id="wall-registration-code" name="registration_code" type="text" maxlength="20" value="<?= escapeRegistrationHtml($loginCode) ?>" required>
          </div>
          <div class="field">
            <label for="wall-login-password">Wall password</label>
            <input id="wall-login-password" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="submit-button" type="submit">Sign in to the wall</button>
          <a class="wall-activation-link" href="wall_account.php">Set up a password for an existing registration</a>
        </form>
      </section>
    <?php endif; ?>

    <section class="wall-posts-section" aria-labelledby="wall-posts-title">
      <div class="wall-posts-heading">
        <div><p class="eyebrow">COMMUNITY STORIES</p><h2 id="wall-posts-title">Memories from Evergreen</h2></div>
        <span>Latest 100 posts</span>
      </div>
      <?php if ($posts === []): ?>
        <p class="committee-message">No memories have been posted yet. Be the first to share one.</p>
      <?php else: ?>
        <div class="wall-post-list">
          <?php foreach ($posts as $post): ?>
            <article class="card wall-post">
              <header>
                <div><h3><?= escapeRegistrationHtml((string) $post['registered_name']) ?></h3><time datetime="<?= escapeRegistrationHtml($post['created_at']) ?>"><?= escapeRegistrationHtml($post['created_at']) ?></time></div>
                <?php if ($wallAccount !== null && (int) $post['community_account_id'] === (int) $wallAccount['id']): ?>
                  <form method="post" action="memory_wall.php">
                    <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                    <button class="remove-student wall-delete-button" type="submit">Remove my post</button>
                  </form>
                <?php endif; ?>
              </header>
              <p><?= nl2br(escapeRegistrationHtml($post['content'])) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <a class="admin-link" href="visitor.php">All visitor pages</a>
    </footer>
  </main>
</body>
</html>

<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/registration_helpers.php';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function characterLength(string $value): int
{
    $length = preg_match_all('/./us', $value);
    return $length === false ? PHP_INT_MAX : $length;
}

if (!isset($_SESSION['alumni_csrf_token'])) {
    $_SESSION['alumni_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$values = [
    'full_name' => '',
    'address' => '',
    'graduation_batch' => '',
    'current_position' => '',
    'phone' => '',
    'email' => '',
];
$wallPassword = '';
$passwordConfirmation = '';
$passwordHash = null;
$successCode = $_SESSION['alumni_registration_code'] ?? '';
unset($_SESSION['alumni_registration_code']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $default) {
        $values[$field] = trim((string) ($_POST[$field] ?? $default));
    }
    $wallPassword = isset($_POST['wall_password']) && is_string($_POST['wall_password'])
        ? $_POST['wall_password']
        : '';
    $passwordConfirmation = isset($_POST['password_confirmation']) && is_string($_POST['password_confirmation'])
        ? $_POST['password_confirmation']
        : '';

    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['alumni_csrf_token'], $submittedToken)) {
        $errors[] = 'Your form session expired. Please reload the page and try again.';
    }

    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $errors[] = 'We could not accept this submission. Please try again.';
    }

    if ($values['full_name'] === '' || characterLength($values['full_name']) > 120) {
        $errors[] = 'Enter your name (up to 120 characters).';
    }
    if ($values['address'] === '' || characterLength($values['address']) > 255) {
        $errors[] = 'Enter your address (up to 255 characters).';
    }
    if ($values['graduation_batch'] === '' || characterLength($values['graduation_batch']) > 80) {
        $errors[] = 'Enter your graduation batch or year (up to 80 characters).';
    }
    if (characterLength($values['current_position']) > 160) {
        $errors[] = 'Current position or profession must be 160 characters or fewer.';
    }
    if ($values['phone'] === '' || characterLength($values['phone']) > 40) {
        $errors[] = 'Enter a phone number (up to 40 characters).';
    }
    if (characterLength($values['email']) > 254
        || ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false)) {
        $errors[] = 'Enter a valid email address (up to 254 characters), or leave it blank.';
    }
    if (($_POST['privacy_consent'] ?? '') !== 'accepted') {
        $errors[] = 'Please confirm the data-use notice before submitting.';
    }
    $passwordError = registrationPasswordError($wallPassword, $passwordConfirmation);
    if ($passwordError !== null) {
        $errors[] = $passwordError;
    }

    if ($errors === []) {
        try {
            $passwordHash = communityPasswordHash($wallPassword);
        } catch (RuntimeException $exception) {
            error_log('Alumni registration password hashing error: ' . $exception->getMessage());
            $errors[] = 'We could not set a secure wall password. Please try again later.';
        }
    }

    if ($errors === []) {
        $registrationCode = 'EA-' . strtoupper(bin2hex(random_bytes(8)));
        $email = $values['email'] === '' ? null : $values['email'];
        $position = $values['current_position'] === '' ? null : $values['current_position'];
        $connection = null;

        try {
            $connection = alumniDatabase();
            $connection->begin_transaction();
            $statement = $connection->prepare(
                'INSERT INTO alumni_registrations
                    (registration_code, full_name, address, graduation_batch, current_position, phone, email)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->bind_param(
                'sssssss',
                $registrationCode,
                $values['full_name'],
                $values['address'],
                $values['graduation_batch'],
                $position,
                $values['phone'],
                $email
            );
            $statement->execute();
            $alumniId = (int) $connection->insert_id;
            $statement->close();
            createCommunityAccount($connection, 'alumni', $alumniId, $registrationCode, $passwordHash);
            $connection->commit();
            $connection->close();

            $_SESSION['alumni_registration_code'] = $registrationCode;
            $_SESSION['alumni_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: register.php?registered=1', true, 303);
            exit;
        } catch (mysqli_sql_exception $exception) {
            if ($connection instanceof mysqli) {
                $connection->rollback();
                $connection->close();
            }
            error_log('Alumni registration database error: ' . $exception->getMessage());
            $errors[] = 'We could not save your registration. Please try again later or contact the organizers.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Alumni Registration | Evergreen Academy</title>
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
        <a href="./">Home</a>
        <a href="visitor.php">Visitor</a>
        <a href="committee.php">Leadership &amp; committees</a>
        <a href="documentary.php">Documentary</a>
        <a href="live_events.php">Live events</a>
        <a href="memory_wall.php">Memory wall</a>
        <a href="https://www.facebook.com/evergreenacademysirsha/" target="_blank" rel="noopener noreferrer">Facebook <span aria-hidden="true">↗</span></a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">EVERGREEN ACADEMY · SIRAHA</p>
      <h1>Join the <em>alumni community</em></h1>
      <p class="intro-copy">Reconnect with Evergreen Academy and help us bring former students together.</p>
    </section>

    <nav class="registration-type-tabs" aria-label="Registration type">
      <a href="register.php" aria-current="page">Alumni</a>
      <a href="parent_register.php">Parent / guardian</a>
      <a href="guest_register.php">Guest</a>
    </nav>

    <?php if ($successCode !== ''): ?>
      <section class="notice notice-success" role="status">
        <span class="notice-icon" aria-hidden="true">✓</span>
        <div>
          <strong>Registration saved. Thank you!</strong>
          <p>Your reference code is <b><?= escapeHtml($successCode) ?></b>. Keep it with your password to sign in to the memory wall.</p>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <strong>Please review your registration:</strong>
        <ul>
          <?php foreach ($errors as $error): ?>
            <li><?= escapeHtml($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <div class="registration-content">
      <section class="card form-card" id="register" aria-labelledby="form-title">
        <div class="section-heading">
          <div>
            <p class="eyebrow">ALUMNI DIRECTORY</p>
            <h2 id="form-title">Your details</h2>
          </div>
          <span class="secure-label"><span aria-hidden="true">●</span> Private registration</span>
        </div>

        <form method="post" action="register.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['alumni_csrf_token']) ?>">
          <div class="honeypot" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
          </div>

          <div class="form-grid">
            <div class="field field-wide">
              <label for="full_name">Full name <span>*</span></label>
              <input id="full_name" name="full_name" type="text" maxlength="120" autocomplete="name" value="<?= escapeHtml($values['full_name']) ?>" placeholder="Your name" required>
            </div>

            <div class="field field-wide">
              <label for="address">Address <span>*</span></label>
              <textarea id="address" name="address" maxlength="255" autocomplete="street-address" rows="2" placeholder="Town / city and district" required><?= escapeHtml($values['address']) ?></textarea>
            </div>

            <div class="field">
              <label for="graduation_batch">Graduation batch / year <span>*</span></label>
              <input id="graduation_batch" name="graduation_batch" type="text" maxlength="80" placeholder="For example, 2075 B.S." value="<?= escapeHtml($values['graduation_batch']) ?>" required>
            </div>

            <div class="field">
              <label for="current_position">Current post / profession</label>
              <input id="current_position" name="current_position" type="text" maxlength="160" autocomplete="organization-title" placeholder="Optional" value="<?= escapeHtml($values['current_position']) ?>">
            </div>

            <div class="field">
              <label for="phone">Phone number <span>*</span></label>
              <input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" placeholder="Your contact number" value="<?= escapeHtml($values['phone']) ?>" required>
            </div>

            <div class="field">
              <label for="email">Email address</label>
              <input id="email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="Optional" value="<?= escapeHtml($values['email']) ?>">
            </div>
            <div class="field">
              <label for="wall-password">Memory wall password <span>*</span></label>
              <input id="wall-password" name="wall_password" type="password" minlength="10" maxlength="128" autocomplete="new-password" required>
            </div>
            <div class="field">
              <label for="password-confirmation">Confirm password <span>*</span></label>
              <input id="password-confirmation" name="password_confirmation" type="password" minlength="10" maxlength="128" autocomplete="new-password" required>
            </div>
          </div>
          <p class="form-footnote">Use this password with your registration reference code to post on the memory wall.</p>

          <label class="consent">
            <input type="checkbox" name="privacy_consent" value="accepted" required>
            <span>I agree that the organizers may use these details to maintain the alumni directory and contact me about alumni activities.</span>
          </label>

          <button class="submit-button" type="submit">Submit registration <span aria-hidden="true">→</span></button>
          <p class="form-footnote"><span>*</span> Required fields. Your details are not shown publicly.</p>
        </form>
      </section>

    </div>

    <footer class="page-footer">
      <span>Evergreen Academy Alumni Network</span>
      <span>Alumni details are stored privately for organizer use.</span>
      <a class="admin-link" href="admin.php">Admin</a>
    </footer>
  </main>
</body>
</html>

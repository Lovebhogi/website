<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/registration_helpers.php';

$csrfToken = registrationCsrfToken('wall_activation_csrf_token');
$errors = [];
$registrationCode = '';
$phone = '';
$password = '';
$passwordConfirmation = '';
$success = $_SESSION['wall_activation_success'] ?? '';
unset($_SESSION['wall_activation_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $registrationCode = isset($_POST['registration_code']) && is_string($_POST['registration_code'])
        ? strtoupper(trim($_POST['registration_code']))
        : '';
    $phone = isset($_POST['phone']) && is_string($_POST['phone'])
        ? trim($_POST['phone'])
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
    $passwordConfirmation = isset($_POST['password_confirmation']) && is_string($_POST['password_confirmation'])
        ? $_POST['password_confirmation']
        : '';

    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';
    if (!hash_equals($csrfToken, $submittedToken)) {
        $errors[] = 'Your form session expired. Please reload the page and try again.';
    }
    if (isset($_POST['website']) && is_string($_POST['website']) && trim($_POST['website']) !== '') {
        $errors[] = 'We could not accept this submission. Please try again.';
    }
    if ($registrationCode === '' || strlen($registrationCode) > 20) {
        $errors[] = 'Enter the registration reference code.';
    }
    if ($phone === '' || strlen($phone) > 40) {
        $errors[] = 'Enter the phone number used during registration.';
    }
    $passwordError = registrationPasswordError($password, $passwordConfirmation);
    if ($passwordError !== null) {
        $errors[] = $passwordError;
    }

    $passwordHash = null;
    if ($errors === []) {
        try {
            $passwordHash = communityPasswordHash($password);
        } catch (RuntimeException $exception) {
            error_log('Memory wall password hashing error: ' . $exception->getMessage());
            $errors[] = 'We could not set a secure password. Please try again later.';
        }
    }

    if ($errors === []) {
        $connection = null;
        try {
            $connection = alumniDatabase();
            $registration = null;
            $registrationQueries = [
                'alumni' => 'SELECT id FROM alumni_registrations WHERE registration_code = ? AND phone = ?',
                'parent' => 'SELECT id FROM parent_registrations WHERE registration_code = ? AND phone = ?',
                'guest' => 'SELECT id FROM guest_registrations WHERE registration_code = ? AND phone = ?',
            ];
            foreach ($registrationQueries as $type => $query) {
                $lookup = $connection->prepare($query);
                $lookup->bind_param('ss', $registrationCode, $phone);
                $lookup->execute();
                $match = $lookup->get_result()->fetch_assoc();
                $lookup->close();
                if ($match !== null) {
                    $registration = [
                        'type' => $type,
                        'id' => (int) $match['id'],
                    ];
                    break;
                }
            }

            if ($registration === null) {
                $errors[] = 'The reference code and phone number do not match a registration.';
            } else {
                $existingAccount = $connection->prepare(
                    'SELECT id FROM community_accounts WHERE registration_code = ?'
                );
                $existingAccount->bind_param('s', $registrationCode);
                $existingAccount->execute();
                $accountExists = $existingAccount->get_result()->fetch_assoc() !== null;
                $existingAccount->close();

                if ($accountExists) {
                    $errors[] = 'This registration already has a wall password. Sign in on the memory wall.';
                } else {
                    createCommunityAccount(
                        $connection,
                        $registration['type'],
                        $registration['id'],
                        $registrationCode,
                        $passwordHash
                    );
                    $connection->close();
                    $_SESSION['wall_activation_success'] = 'Password created. You can now sign in to the memory wall.';
                    $_SESSION['wall_activation_csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: wall_account.php?activated=1', true, 303);
                    exit;
                }
            }
            $connection->close();
        } catch (mysqli_sql_exception $exception) {
            if ($connection instanceof mysqli) {
                $connection->close();
            }
            error_log('Memory wall account activation database error: ' . $exception->getMessage());
            $errors[] = 'We could not activate this account right now. Please try again later.';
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
  <title>Set Memory Wall Password | Evergreen Academy</title>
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
        <a href="memory_wall.php">Memory wall</a>
        <a href="visitor.php">Visitor</a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">REGISTERED COMMUNITY</p>
      <h1>Set your <em>wall password</em></h1>
      <p class="intro-copy">For a registration created before wall passwords were added, verify once with your reference code and registered phone number.</p>
    </section>

    <?php if ($success !== ''): ?>
      <section class="notice notice-success" role="status"><?= escapeRegistrationHtml($success) ?></section>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <strong>Please review your details:</strong>
        <ul><?php foreach ($errors as $error): ?><li><?= escapeRegistrationHtml($error) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>

    <div class="registration-content">
      <section class="card form-card" aria-labelledby="wall-activation-title">
        <div class="section-heading">
          <div><p class="eyebrow">ONE-TIME ACCOUNT SETUP</p><h2 id="wall-activation-title">Verify your registration</h2></div>
          <span class="secure-label"><span aria-hidden="true">●</span> Private verification</span>
        </div>
        <form method="post" action="wall_account.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
          <div class="honeypot" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
          </div>
          <div class="form-grid">
            <div class="field field-wide">
              <label for="registration-code">Registration reference code <span>*</span></label>
              <input id="registration-code" name="registration_code" type="text" maxlength="20" autocomplete="off" value="<?= escapeRegistrationHtml($registrationCode) ?>" required>
            </div>
            <div class="field field-wide">
              <label for="activation-phone">Phone number used during registration <span>*</span></label>
              <input id="activation-phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= escapeRegistrationHtml($phone) ?>" required>
            </div>
            <div class="field">
              <label for="new-wall-password">New password <span>*</span></label>
              <input id="new-wall-password" name="password" type="password" minlength="10" maxlength="128" autocomplete="new-password" required>
            </div>
            <div class="field">
              <label for="confirm-wall-password">Confirm password <span>*</span></label>
              <input id="confirm-wall-password" name="password_confirmation" type="password" minlength="10" maxlength="128" autocomplete="new-password" required>
            </div>
          </div>
          <button class="submit-button" type="submit">Set wall password <span aria-hidden="true">→</span></button>
          <p class="form-footnote">Passwords must be at least 10 characters. Your reference code is on your registration confirmation.</p>
        </form>
      </section>
    </div>
    <footer class="page-footer"><span>Evergreen Academy Alumni Network</span><a class="admin-link" href="memory_wall.php">Memory wall sign in</a></footer>
  </main>
</body>
</html>

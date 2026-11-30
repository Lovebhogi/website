<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/registration_helpers.php';

$csrfToken = registrationCsrfToken('guest_registration_csrf_token');
$errors = [];
$values = [
    'full_name' => '',
    'phone' => '',
    'address' => '',
    'email' => '',
    'visit_purpose' => '',
];
$wallPassword = '';
$passwordConfirmation = '';
$passwordHash = null;
$successCode = $_SESSION['guest_registration_code'] ?? '';
unset($_SESSION['guest_registration_code']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $default) {
        $submitted = $_POST[$field] ?? $default;
        $values[$field] = is_string($submitted) ? trim($submitted) : '';
    }
    $wallPassword = isset($_POST['wall_password']) && is_string($_POST['wall_password'])
        ? $_POST['wall_password']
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
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $errors[] = 'We could not accept this submission. Please try again.';
    }
    if ($values['full_name'] === '' || registrationTextLength($values['full_name']) > 120) {
        $errors[] = 'Enter your name (up to 120 characters).';
    }
    if ($values['phone'] === '' || registrationTextLength($values['phone']) > 40) {
        $errors[] = 'Enter a phone number (up to 40 characters).';
    }
    if (registrationTextLength($values['address']) > 255) {
        $errors[] = 'Address must be 255 characters or fewer.';
    }
    if (registrationTextLength($values['email']) > 254
        || ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false)) {
        $errors[] = 'Enter a valid email address (up to 254 characters), or leave it blank.';
    }
    if (registrationTextLength($values['visit_purpose']) > 255) {
        $errors[] = 'Visit purpose must be 255 characters or fewer.';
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
            error_log('Guest registration password hashing error: ' . $exception->getMessage());
            $errors[] = 'We could not set a secure wall password. Please try again later.';
        }
    }

    if ($errors === []) {
        $registrationCode = 'GS-' . strtoupper(bin2hex(random_bytes(8)));
        $address = $values['address'] === '' ? null : $values['address'];
        $email = $values['email'] === '' ? null : $values['email'];
        $visitPurpose = $values['visit_purpose'] === '' ? null : $values['visit_purpose'];
        $connection = null;

        try {
            $connection = alumniDatabase();
            $connection->begin_transaction();
            $statement = $connection->prepare(
                'INSERT INTO guest_registrations
                    (registration_code, full_name, phone, address, email, visit_purpose)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->bind_param(
                'ssssss',
                $registrationCode,
                $values['full_name'],
                $values['phone'],
                $address,
                $email,
                $visitPurpose
            );
            $statement->execute();
            $guestId = (int) $connection->insert_id;
            $statement->close();
            createCommunityAccount($connection, 'guest', $guestId, $registrationCode, $passwordHash);
            $connection->commit();
            $connection->close();

            $_SESSION['guest_registration_code'] = $registrationCode;
            $_SESSION['guest_registration_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: guest_register.php?registered=1', true, 303);
            exit;
        } catch (mysqli_sql_exception $exception) {
            if ($connection instanceof mysqli) {
                $connection->rollback();
                $connection->close();
            }
            error_log('Guest registration database error: ' . $exception->getMessage());
            $errors[] = 'We could not save the registration. Please try again later or contact the organizers.';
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
  <title>Guest Registration | Evergreen Academy</title>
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
        <a href="visitor.php">Visitor</a>
        <a href="committee.php">Leadership &amp; committees</a>
      </nav>
    </div>
  </header>

  <main class="page-shell">
    <section class="registration-intro">
      <p class="eyebrow">EVERGREEN ACADEMY · SIRAHA</p>
      <h1>Guest <em>registration</em></h1>
      <p class="intro-copy">Share your contact details so Evergreen Academy organizers can welcome and contact you.</p>
    </section>

    <nav class="registration-type-tabs" aria-label="Registration type">
      <a href="register.php">Alumni</a>
      <a href="parent_register.php">Parent / guardian</a>
      <a href="guest_register.php" aria-current="page">Guest</a>
    </nav>

    <?php if ($successCode !== ''): ?>
      <section class="notice notice-success" role="status">
        <div><strong>Guest registration saved. Thank you!</strong><p>Your reference code is <b><?= escapeRegistrationHtml($successCode) ?></b>. Keep it with your password to sign in to the memory wall.</p></div>
      </section>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <strong>Please review your registration:</strong>
        <ul><?php foreach ($errors as $error): ?><li><?= escapeRegistrationHtml($error) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>

    <div class="registration-content">
      <section class="card form-card" aria-labelledby="guest-form-title">
        <div class="section-heading">
          <div><p class="eyebrow">GUEST DETAILS</p><h2 id="guest-form-title">Your details</h2></div>
          <span class="secure-label"><span aria-hidden="true">●</span> Private registration</span>
        </div>

        <form method="post" action="guest_register.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
          <div class="honeypot" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
          </div>
          <div class="form-grid">
            <div class="field field-wide">
              <label for="guest-name">Full name <span>*</span></label>
              <input id="guest-name" name="full_name" type="text" maxlength="120" autocomplete="name" value="<?= escapeRegistrationHtml($values['full_name']) ?>" required>
            </div>
            <div class="field">
              <label for="guest-phone">Phone number <span>*</span></label>
              <input id="guest-phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= escapeRegistrationHtml($values['phone']) ?>" required>
            </div>
            <div class="field">
              <label for="guest-email">Email address</label>
              <input id="guest-email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= escapeRegistrationHtml($values['email']) ?>">
            </div>
            <div class="field field-wide">
              <label for="guest-address">Address</label>
              <textarea id="guest-address" name="address" maxlength="255" autocomplete="street-address" rows="2"><?= escapeRegistrationHtml($values['address']) ?></textarea>
            </div>
            <div class="field field-wide">
              <label for="visit-purpose">Purpose of visit</label>
              <input id="visit-purpose" name="visit_purpose" type="text" maxlength="255" value="<?= escapeRegistrationHtml($values['visit_purpose']) ?>" placeholder="Optional">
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
            <span>I agree that the organizers may use these details to contact me about school activities. My details will be kept private.</span>
          </label>
          <button class="submit-button" type="submit">Submit guest registration <span aria-hidden="true">→</span></button>
          <p class="form-footnote"><span>*</span> Required fields. Registration details are not shown publicly.</p>
        </form>
      </section>
    </div>

    <footer class="page-footer"><span>Evergreen Academy Alumni Network</span><a class="admin-link" href="admin.php">Admin</a></footer>
  </main>
</body>
</html>

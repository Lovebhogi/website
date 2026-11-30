<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/registration_helpers.php';

$csrfToken = registrationCsrfToken('parent_registration_csrf_token');
$errors = [];
$values = [
    'parent_name' => '',
    'address' => '',
    'phone' => '',
    'email' => '',
];
$wallPassword = '';
$passwordConfirmation = '';
$studentRows = [['name' => '', 'class' => '']];
$validStudents = [];
$passwordHash = null;
$successCode = $_SESSION['parent_registration_code'] ?? '';
unset($_SESSION['parent_registration_code']);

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

    if ($values['parent_name'] === '' || registrationTextLength($values['parent_name']) > 120) {
        $errors[] = 'Enter a parent or guardian name (up to 120 characters).';
    }
    if ($values['address'] === '' || registrationTextLength($values['address']) > 255) {
        $errors[] = 'Enter an address (up to 255 characters).';
    }
    if ($values['phone'] === '' || registrationTextLength($values['phone']) > 40) {
        $errors[] = 'Enter a phone number (up to 40 characters).';
    }
    if (registrationTextLength($values['email']) > 254
        || ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false)) {
        $errors[] = 'Enter a valid email address (up to 254 characters), or leave it blank.';
    }

    $submittedNames = $_POST['student_names'] ?? [];
    $submittedClasses = $_POST['student_classes'] ?? [];
    if (!is_array($submittedNames) || !is_array($submittedClasses)) {
        $submittedNames = [];
        $submittedClasses = [];
        $errors[] = 'Enter at least one student name and class.';
    } else {
        $submittedNames = array_values($submittedNames);
        $submittedClasses = array_values($submittedClasses);
    }
    if (count($submittedNames) > 10 || count($submittedClasses) > 10) {
        $errors[] = 'A parent registration can include up to 10 students.';
    }

    $rowCount = max(1, min(10, max(count($submittedNames), count($submittedClasses))));
    $studentRows = [];
    for ($index = 0; $index < $rowCount; $index++) {
        $rawName = $submittedNames[$index] ?? '';
        $rawClass = $submittedClasses[$index] ?? '';
        $studentName = is_string($rawName) ? trim($rawName) : '';
        $studentClass = is_string($rawClass) ? trim($rawClass) : '';
        $studentRows[] = ['name' => $studentName, 'class' => $studentClass];

        if ($studentName === '' && $studentClass === '') {
            continue;
        }
        if ($studentName === '' || registrationTextLength($studentName) > 120) {
            $errors[] = 'Enter each student name (up to 120 characters).';
            continue;
        }
        if ($studentClass === '' || registrationTextLength($studentClass) > 80) {
            $errors[] = 'Enter each student’s class or grade (up to 80 characters).';
            continue;
        }
        $validStudents[] = ['name' => $studentName, 'class' => $studentClass];
    }
    if ($validStudents === []) {
        $errors[] = 'Enter at least one student name and class.';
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
            error_log('Parent registration password hashing error: ' . $exception->getMessage());
            $errors[] = 'We could not set a secure wall password. Please try again later.';
        }
    }

    if ($errors === []) {
        $registrationCode = 'PR-' . strtoupper(bin2hex(random_bytes(8)));
        $email = $values['email'] === '' ? null : $values['email'];
        $connection = null;

        try {
            $connection = alumniDatabase();
            $connection->begin_transaction();
            $parentStatement = $connection->prepare(
                'INSERT INTO parent_registrations
                    (registration_code, parent_name, address, phone, email)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $parentStatement->bind_param(
                'sssss',
                $registrationCode,
                $values['parent_name'],
                $values['address'],
                $values['phone'],
                $email
            );
            $parentStatement->execute();
            $parentId = $connection->insert_id;
            $parentStatement->close();

            $studentStatement = $connection->prepare(
                'INSERT INTO parent_students (parent_registration_id, student_name, student_class)
                 VALUES (?, ?, ?)'
            );
            foreach ($validStudents as $student) {
                $studentName = $student['name'];
                $studentClass = $student['class'];
                $studentStatement->bind_param('iss', $parentId, $studentName, $studentClass);
                $studentStatement->execute();
            }
            $studentStatement->close();
            createCommunityAccount($connection, 'parent', (int) $parentId, $registrationCode, $passwordHash);
            $connection->commit();
            $connection->close();

            $_SESSION['parent_registration_code'] = $registrationCode;
            $_SESSION['parent_registration_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: parent_register.php?registered=1', true, 303);
            exit;
        } catch (mysqli_sql_exception $exception) {
            if ($connection instanceof mysqli) {
                $connection->rollback();
                $connection->close();
            }
            error_log('Parent registration database error: ' . $exception->getMessage());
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
  <title>Parent Registration | Evergreen Academy</title>
  <link rel="stylesheet" href="style.css">
  <script src="parent-registration.js" defer></script>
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
      <h1>Parent / <em>guardian registration</em></h1>
      <p class="intro-copy">Register your contact details and the name and class of each Evergreen Academy student in your care.</p>
    </section>

    <nav class="registration-type-tabs" aria-label="Registration type">
      <a href="register.php">Alumni</a>
      <a href="parent_register.php" aria-current="page">Parent / guardian</a>
      <a href="guest_register.php">Guest</a>
    </nav>

    <?php if ($successCode !== ''): ?>
      <section class="notice notice-success" role="status">
        <div>        <strong>Parent registration saved. Thank you!</strong><p>Your reference code is <b><?= escapeRegistrationHtml($successCode) ?></b>. Keep it with your password to sign in to the memory wall.</p></div>
      </section>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <strong>Please review your registration:</strong>
        <ul><?php foreach ($errors as $error): ?><li><?= escapeRegistrationHtml($error) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>

    <div class="registration-content">
      <section class="card form-card" aria-labelledby="parent-form-title">
        <div class="section-heading">
          <div><p class="eyebrow">PARENT &amp; STUDENT DETAILS</p><h2 id="parent-form-title">Your details</h2></div>
          <span class="secure-label"><span aria-hidden="true">●</span> Private registration</span>
        </div>

        <form method="post" action="parent_register.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeRegistrationHtml($csrfToken) ?>">
          <div class="honeypot" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
          </div>

          <div class="form-grid">
            <div class="field field-wide">
              <label for="parent-name">Parent / guardian name <span>*</span></label>
              <input id="parent-name" name="parent_name" type="text" maxlength="120" autocomplete="name" value="<?= escapeRegistrationHtml($values['parent_name']) ?>" required>
            </div>
            <div class="field field-wide">
              <label for="parent-address">Address <span>*</span></label>
              <textarea id="parent-address" name="address" maxlength="255" autocomplete="street-address" rows="2" required><?= escapeRegistrationHtml($values['address']) ?></textarea>
            </div>
            <div class="field">
              <label for="parent-phone">Phone number <span>*</span></label>
              <input id="parent-phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= escapeRegistrationHtml($values['phone']) ?>" required>
            </div>
            <div class="field">
              <label for="parent-email">Email address</label>
              <input id="parent-email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= escapeRegistrationHtml($values['email']) ?>">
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

          <div class="student-section-heading">
            <div><h3>Student details</h3><p>Add each student and their current class or grade.</p></div>
            <button class="secondary-button" id="add-student" type="button">Add another student</button>
          </div>
          <div class="student-rows" id="student-rows">
            <?php foreach ($studentRows as $index => $student): ?>
              <fieldset class="student-row" data-student-row>
                <legend>Student <?= $index + 1 ?></legend>
                <div class="student-row-grid">
                  <div class="field">
                    <label for="student-name-<?= $index ?>">Student name <span>*</span></label>
                    <input id="student-name-<?= $index ?>" name="student_names[]" type="text" maxlength="120" value="<?= escapeRegistrationHtml($student['name']) ?>" required>
                  </div>
                  <div class="field">
                    <label for="student-class-<?= $index ?>">Class / grade <span>*</span></label>
                    <input id="student-class-<?= $index ?>" name="student_classes[]" type="text" maxlength="80" placeholder="For example, Class 8" value="<?= escapeRegistrationHtml($student['class']) ?>" required>
                  </div>
                  <button class="remove-student" type="button" data-remove-student<?= count($studentRows) === 1 ? ' disabled' : '' ?>>Remove student</button>
                </div>
              </fieldset>
            <?php endforeach; ?>
          </div>
          <template id="student-row-template">
            <fieldset class="student-row" data-student-row>
              <legend></legend>
              <div class="student-row-grid">
                <div class="field">
                  <label data-student-label="name">Student name <span>*</span></label>
                  <input data-student-input="name" name="student_names[]" type="text" maxlength="120" required>
                </div>
                <div class="field">
                  <label data-student-label="class">Class / grade <span>*</span></label>
                  <input data-student-input="class" name="student_classes[]" type="text" maxlength="80" placeholder="For example, Class 8" required>
                </div>
                <button class="remove-student" type="button" data-remove-student>Remove student</button>
              </div>
            </fieldset>
          </template>
          <p class="student-limit-note">You can register up to 10 students.</p>

          <label class="consent">
            <input type="checkbox" name="privacy_consent" value="accepted" required>
            <span>I agree that the organizers may use these details to contact me about school activities. Student details will be kept private.</span>
          </label>
          <button class="submit-button" type="submit">Submit parent registration <span aria-hidden="true">→</span></button>
          <p class="form-footnote"><span>*</span> Required fields. Registration details are not shown publicly.</p>
        </form>
      </section>
    </div>

    <footer class="page-footer"><span>Evergreen Academy Alumni Network</span><a class="admin-link" href="admin.php">Admin</a></footer>
  </main>
</body>
</html>

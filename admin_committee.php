<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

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
header('X-Robots-Tag: noindex, nofollow');

function escapeCommitteeAdminHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function committeeAdminPostString(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function committeeAdminInitials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name));
    if ($words === false || $words === []) {
        return '?';
    }

    $initials = '';
    foreach ([$words[0], $words[count($words) - 1]] as $word) {
        if ($word !== '') {
            $initials .= strtoupper(substr($word, 0, 1));
        }
    }

    return $initials !== '' ? $initials : '?';
}

function committeeAdminStorePhoto(): ?string
{
    if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
        return null;
    }

    $file = $_FILES['photo'];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The photo upload did not complete. Please try again.');
    }

    $temporaryPath = $file['tmp_name'] ?? '';
    $fileSize = $file['size'] ?? 0;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('The uploaded photo could not be verified.');
    }
    if (!is_int($fileSize) || $fileSize < 1 || $fileSize > 3 * 1024 * 1024) {
        throw new RuntimeException('Choose an image smaller than 3 MB.');
    }
    if (!class_exists('finfo')) {
        throw new RuntimeException('Image validation is unavailable on this server.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($temporaryPath);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $imageInfo = getimagesize($temporaryPath);
    if (!is_string($mimeType)
        || !isset($extensions[$mimeType])
        || $imageInfo === false
        || ($imageInfo['mime'] ?? '') !== $mimeType) {
        throw new RuntimeException('Use a valid JPEG, PNG, or WebP image.');
    }

    $relativeDirectory = 'uploads/committee';
    $absoluteDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'committee';
    if (!is_dir($absoluteDirectory)
        && !mkdir($absoluteDirectory, 0750, true)
        && !is_dir($absoluteDirectory)) {
        throw new RuntimeException('The server could not prepare photo storage.');
    }

    $relativePath = $relativeDirectory . '/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    $absolutePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (!move_uploaded_file($temporaryPath, $absolutePath)) {
        throw new RuntimeException('The server could not save the uploaded photo.');
    }

    return $relativePath;
}

function committeeAdminRemovePhoto(?string $relativePath): void
{
    if ($relativePath === null
        || preg_match('~\Auploads/committee/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $relativePath) !== 1) {
        return;
    }

    $absolutePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_file($absolutePath) && !unlink($absolutePath)) {
        error_log('Could not remove committee photo: ' . $relativePath);
    }
}

function committeeAdminMemberInput(array &$errors): ?array
{
    $subCommitteeId = filter_var(
        committeeAdminPostString('sub_committee_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $fullName = trim(committeeAdminPostString('full_name'));
    $role = committeeAdminPostString('member_role');
    $isTba = committeeAdminPostString('is_tba') === '1';
    $nameLength = preg_match_all('/./us', $fullName);
    $valid = true;

    if ($subCommitteeId === false) {
        $errors[] = 'Choose a sub-committee.';
        $valid = false;
    }
    if ($fullName === '' || $nameLength === false || $nameLength > 120) {
        $errors[] = 'Enter a member name of up to 120 characters.';
        $valid = false;
    }
    if (!in_array($role, ['coordinator', 'member', 'student_member'], true)) {
        $errors[] = 'Choose a valid member role.';
        $valid = false;
    }
    if ($isTba && $role !== 'student_member') {
        $errors[] = 'Only student committee members can be marked TBA.';
        $valid = false;
    }

    if (!$valid) {
        return null;
    }

    return [
        'sub_committee_id' => (int) $subCommitteeId,
        'full_name' => $fullName,
        'member_role' => $role,
        'is_tba' => $isTba ? 1 : 0,
    ];
}

$adminCsrfToken = $_SESSION['admin_committee_csrf_token'] ?? '';
if (!is_string($adminCsrfToken) || $adminCsrfToken === '') {
    $adminCsrfToken = bin2hex(random_bytes(32));
    $_SESSION['admin_committee_csrf_token'] = $adminCsrfToken;
}

$passwordInfo = $alumniAdminPasswordHash === ''
    ? ['algo' => null]
    : password_get_info($alumniAdminPasswordHash);
$credentialsConfigured = $alumniAdminUsername !== ''
    && $alumniAdminPasswordHash !== ''
    && $passwordInfo['algo'] !== null;
$authenticated = false;
$errors = [];
$success = '';
$groups = [];
$connection = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = committeeAdminPostString('csrf_token');
    if (!hash_equals($adminCsrfToken, $submittedToken)) {
        $errors[] = 'Your form session expired. Reload the page and try again.';
    } elseif (!$credentialsConfigured) {
        $errors[] = 'Admin login is not configured. Contact the site administrator.';
    } else {
        $username = trim(committeeAdminPostString('username'));
        $password = committeeAdminPostString('password');
        if (!hash_equals($alumniAdminUsername, $username)
            || !password_verify($password, $alumniAdminPasswordHash)) {
            $errors[] = 'Incorrect username or password.';
        } else {
            session_regenerate_id(true);
            $adminCsrfToken = bin2hex(random_bytes(32));
            $_SESSION['admin_committee_csrf_token'] = $adminCsrfToken;
            $authenticated = true;
            $action = committeeAdminPostString('action');
            $newPhotoPath = null;
            $oldPhotoPath = null;

            try {
                $connection = alumniDatabase();
                if ($action === 'add' || $action === 'update') {
                    $member = committeeAdminMemberInput($errors);
                    $memberId = filter_var(
                        committeeAdminPostString('member_id'),
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    );
                    if ($action === 'update' && $memberId === false) {
                        $errors[] = 'The selected committee member is invalid.';
                    }

                    if ($member !== null && ($action === 'add' || $memberId !== false)) {
                        if ($action === 'update') {
                            $photoQuery = $connection->prepare(
                                'SELECT photo_path FROM committee_members WHERE id = ?'
                            );
                            $photoQuery->bind_param('i', $memberId);
                            $photoQuery->execute();
                            $photoQuery->bind_result($oldPhotoPath);
                            if (!$photoQuery->fetch()) {
                                $errors[] = 'The selected committee member no longer exists.';
                            }
                            $photoQuery->close();
                        }

                        if ($errors === []) {
                            $newPhotoPath = committeeAdminStorePhoto();
                            $removePhoto = committeeAdminPostString('remove_photo') === '1';

                            if ($action === 'add') {
                                $photoPath = $newPhotoPath;
                                $statement = $connection->prepare(
                                    'INSERT INTO committee_members
                                        (sub_committee_id, full_name, member_role, photo_path, is_tba)
                                     VALUES (?, ?, ?, ?, ?)'
                                );
                                $statement->bind_param(
                                    'isssi',
                                    $member['sub_committee_id'],
                                    $member['full_name'],
                                    $member['member_role'],
                                    $photoPath,
                                    $member['is_tba']
                                );
                                $statement->execute();
                                $statement->close();
                                $newPhotoPath = null;
                                $success = 'Committee member added.';
                            } else {
                                $photoPath = $newPhotoPath
                                    ?? ($removePhoto ? null : $oldPhotoPath);
                                $statement = $connection->prepare(
                                    'UPDATE committee_members
                                     SET sub_committee_id = ?, full_name = ?, member_role = ?,
                                         photo_path = ?, is_tba = ?
                                     WHERE id = ?'
                                );
                                $statement->bind_param(
                                    'isssii',
                                    $member['sub_committee_id'],
                                    $member['full_name'],
                                    $member['member_role'],
                                    $photoPath,
                                    $member['is_tba'],
                                    $memberId
                                );
                                $statement->execute();
                                $statement->close();
                                if ($newPhotoPath !== null || $removePhoto) {
                                    committeeAdminRemovePhoto($oldPhotoPath);
                                }
                                $newPhotoPath = null;
                                $success = 'Committee member updated.';
                            }
                        }
                    }
                } elseif ($action === 'delete') {
                    $memberId = filter_var(
                        committeeAdminPostString('member_id'),
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    );
                    if ($memberId === false) {
                        $errors[] = 'The selected committee member is invalid.';
                    } else {
                        $photoQuery = $connection->prepare(
                            'SELECT photo_path FROM committee_members WHERE id = ?'
                        );
                        $photoQuery->bind_param('i', $memberId);
                        $photoQuery->execute();
                        $photoQuery->bind_result($oldPhotoPath);
                        $memberExists = $photoQuery->fetch();
                        $photoQuery->close();

                        if (!$memberExists) {
                            $errors[] = 'The selected committee member no longer exists.';
                        } else {
                            $statement = $connection->prepare('DELETE FROM committee_members WHERE id = ?');
                            $statement->bind_param('i', $memberId);
                            $statement->execute();
                            $statement->close();
                            committeeAdminRemovePhoto($oldPhotoPath);
                            $success = 'Committee member deleted.';
                        }
                    }
                } elseif ($action !== 'login') {
                    $errors[] = 'Choose a valid committee action.';
                }
            } catch (mysqli_sql_exception $exception) {
                if (is_string($newPhotoPath)) {
                    committeeAdminRemovePhoto($newPhotoPath);
                }
                error_log('Committee admin database error: ' . $exception->getMessage());
                $errors[] = 'The committee change could not be saved. Please try again.';
            } catch (RuntimeException $exception) {
                if (is_string($newPhotoPath)) {
                    committeeAdminRemovePhoto($newPhotoPath);
                }
                $errors[] = $exception->getMessage();
            }
        }
    }
}

if ($authenticated) {
    try {
        if (!$connection instanceof mysqli) {
            $connection = alumniDatabase();
        }

        $groupResult = $connection->query(
            'SELECT id, committee_no, title_en, title_ne FROM sub_committees ORDER BY committee_no'
        );
        while ($group = $groupResult->fetch_assoc()) {
            $groupId = (int) $group['id'];
            $groups[$groupId] = [
                'id' => $groupId,
                'number' => (int) $group['committee_no'],
                'title_en' => $group['title_en'],
                'title_ne' => $group['title_ne'],
                'members' => [],
            ];
        }

        $memberResult = $connection->query(
            "SELECT id, sub_committee_id, full_name, member_role, photo_path, is_tba
             FROM committee_members
             ORDER BY sub_committee_id,
                      CASE member_role
                          WHEN 'coordinator' THEN 0
                          WHEN 'member' THEN 1
                          ELSE 2
                      END,
                      id"
        );
        while ($member = $memberResult->fetch_assoc()) {
            $groupId = (int) $member['sub_committee_id'];
            if (isset($groups[$groupId])) {
                $groups[$groupId]['members'][] = [
                    'id' => (int) $member['id'],
                    'full_name' => $member['full_name'],
                    'role' => $member['member_role'],
                    'photo_path' => $member['photo_path'],
                    'is_tba' => (bool) $member['is_tba'],
                ];
            }
        }
    } catch (mysqli_sql_exception $exception) {
        error_log('Committee admin read error: ' . $exception->getMessage());
        $errors[] = 'Committee data could not be loaded. Run the updated schema and try again.';
    } finally {
        if ($connection instanceof mysqli) {
            $connection->close();
        }
    }
}

$roleLabels = [
    'coordinator' => 'Coordinator · संयोजक',
    'member' => 'Committee Member · सदस्य',
    'student_member' => 'Student Committee Member · विद्यार्थी सदस्य',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123c35">
  <title>Manage Committees | Evergreen Academy</title>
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
        <a href="admin.php">Alumni records</a>
      </nav>
    </div>
  </header>

  <main class="page-shell committee-admin-shell">
    <div class="admin-heading">
      <div>
        <p class="eyebrow">PRIVATE ADMIN AREA</p>
        <h1><?= $authenticated ? 'Manage sub-committees' : 'Admin sign in' ?></h1>
        <p><?= $authenticated ? 'Credentials are required again for every page view and committee change.' : 'Enter the configured admin credentials to manage committee members.' ?></p>
      </div>
    </div>

    <?php if ($errors !== []): ?>
      <section class="notice notice-error" role="alert">
        <ul>
          <?php foreach ($errors as $error): ?>
            <li><?= escapeCommitteeAdminHtml($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
      <section class="notice notice-success" role="status"><?= escapeCommitteeAdminHtml($success) ?></section>
    <?php endif; ?>

    <?php if (!$authenticated): ?>
      <section class="card admin-card admin-login-card" aria-labelledby="login-title">
        <h2 id="login-title">Administrator credentials</h2>
        <?php if (!$credentialsConfigured): ?>
          <p class="admin-config-note">Admin login is not configured. The site administrator must set the admin username and password hash on the server.</p>
        <?php endif; ?>
        <form class="admin-login-form" method="post" action="admin_committee.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeCommitteeAdminHtml($adminCsrfToken) ?>">
          <input type="hidden" name="action" value="login">
          <div class="field">
            <label for="login-username">Username</label>
            <input id="login-username" name="username" type="text" maxlength="120" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="login-password">Password</label>
            <input id="login-password" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="submit-button" type="submit"<?= $credentialsConfigured ? '' : ' disabled' ?>>Sign in</button>
        </form>
      </section>
    <?php else: ?>
      <section class="card admin-card committee-admin-card" aria-labelledby="add-member-title">
        <h2 id="add-member-title">Add a committee member</h2>
        <?php if ($groups === []): ?>
          <p class="admin-config-note">No sub-committees are available. Run `schema.sql` against the alumni_registration database first.</p>
        <?php else: ?>
          <form class="committee-admin-form" method="post" action="admin_committee.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= escapeCommitteeAdminHtml($adminCsrfToken) ?>">
            <input type="hidden" name="action" value="add">
            <div class="committee-admin-form-grid">
              <div class="field">
                <label for="new-sub-committee">Sub-committee</label>
                <select id="new-sub-committee" name="sub_committee_id" required>
                  <?php foreach ($groups as $group): ?>
                    <option value="<?= $group['id'] ?>"><?= $group['number'] ?>. <?= escapeCommitteeAdminHtml($group['title_en']) ?> (<?= escapeCommitteeAdminHtml($group['title_ne']) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="new-full-name">Full name</label>
                <input id="new-full-name" name="full_name" type="text" maxlength="120" required>
              </div>
              <div class="field">
                <label for="new-member-role">Role</label>
                <select id="new-member-role" name="member_role" required>
                  <?php foreach ($roleLabels as $role => $label): ?>
                    <option value="<?= escapeCommitteeAdminHtml($role) ?>"><?= escapeCommitteeAdminHtml($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="new-member-photo">Photo (JPEG, PNG, or WebP; up to 3 MB)</label>
                <input id="new-member-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
              </div>
            </div>
            <label class="admin-checkbox">
              <input type="checkbox" name="is_tba" value="1">
              <span>Mark as a TBA student slot</span>
            </label>
            <div class="admin-reauth-fields">
              <p>Confirm your credentials for this change</p>
              <label>Username <input name="username" type="text" autocomplete="username" required></label>
              <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
            </div>
            <button class="submit-button" type="submit"<?= $groups === [] ? ' disabled' : '' ?>>Add member</button>
          </form>
        <?php endif; ?>
      </section>

      <div class="committee-admin-groups">
        <?php foreach ($groups as $group): ?>
          <section class="card committee-admin-group" aria-labelledby="admin-committee-title-<?= $group['id'] ?>">
            <div class="committee-admin-group-heading">
              <h2 id="admin-committee-title-<?= $group['id'] ?>"><?= $group['number'] ?>. <?= escapeCommitteeAdminHtml($group['title_en']) ?> <span>(<?= escapeCommitteeAdminHtml($group['title_ne']) ?>)</span></h2>
              <span><?= count($group['members']) ?> member<?= count($group['members']) === 1 ? '' : 's' ?></span>
            </div>

            <?php if ($group['members'] === []): ?>
              <p class="committee-message">No members are listed in this sub-committee.</p>
            <?php else: ?>
              <div class="committee-admin-member-list">
                <?php foreach ($group['members'] as $member): ?>
                  <?php
                    $photoPath = is_string($member['photo_path']) ? $member['photo_path'] : '';
                    $hasPhoto = preg_match('~\Auploads/committee/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $photoPath) === 1;
                  ?>
                  <article class="committee-admin-member">
                    <div class="committee-admin-member-summary">
                      <span class="team-initials<?= $hasPhoto ? ' has-photo' : '' ?>" aria-hidden="true">
                        <?php if ($hasPhoto): ?>
                          <img src="<?= escapeCommitteeAdminHtml($photoPath) ?>" alt="" loading="lazy">
                        <?php else: ?>
                          <?= escapeCommitteeAdminHtml(committeeAdminInitials($member['full_name'])) ?>
                        <?php endif; ?>
                      </span>
                      <div>
                        <h3><?= escapeCommitteeAdminHtml($member['full_name']) ?><?= $member['is_tba'] ? ' <span class="committee-tba">TBA</span>' : '' ?></h3>
                        <p><?= escapeCommitteeAdminHtml($roleLabels[$member['role']] ?? $member['role']) ?></p>
                      </div>
                    </div>

                    <details class="committee-admin-edit">
                      <summary>Edit member</summary>
                      <form class="committee-admin-form" method="post" action="admin_committee.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= escapeCommitteeAdminHtml($adminCsrfToken) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                        <div class="committee-admin-form-grid">
                          <div class="field">
                            <label for="group-<?= $member['id'] ?>">Sub-committee</label>
                            <select id="group-<?= $member['id'] ?>" name="sub_committee_id" required>
                              <?php foreach ($groups as $optionGroup): ?>
                                <option value="<?= $optionGroup['id'] ?>"<?= $optionGroup['id'] === $group['id'] ? ' selected' : '' ?>><?= $optionGroup['number'] ?>. <?= escapeCommitteeAdminHtml($optionGroup['title_en']) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="field">
                            <label for="name-<?= $member['id'] ?>">Full name</label>
                            <input id="name-<?= $member['id'] ?>" name="full_name" type="text" maxlength="120" value="<?= escapeCommitteeAdminHtml($member['full_name']) ?>" required>
                          </div>
                          <div class="field">
                            <label for="role-<?= $member['id'] ?>">Role</label>
                            <select id="role-<?= $member['id'] ?>" name="member_role" required>
                              <?php foreach ($roleLabels as $role => $label): ?>
                                <option value="<?= escapeCommitteeAdminHtml($role) ?>"<?= $role === $member['role'] ? ' selected' : '' ?>><?= escapeCommitteeAdminHtml($label) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="field">
                            <label for="photo-<?= $member['id'] ?>">Replace photo (JPEG, PNG, or WebP; up to 3 MB)</label>
                            <input id="photo-<?= $member['id'] ?>" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
                          </div>
                        </div>
                        <label class="admin-checkbox">
                          <input type="checkbox" name="is_tba" value="1"<?= $member['is_tba'] ? ' checked' : '' ?>>
                          <span>TBA student slot</span>
                        </label>
                        <?php if ($hasPhoto): ?>
                          <label class="admin-checkbox">
                            <input type="checkbox" name="remove_photo" value="1">
                            <span>Remove current photo</span>
                          </label>
                        <?php endif; ?>
                        <div class="admin-reauth-fields">
                          <p>Confirm your credentials for this change</p>
                          <label>Username <input name="username" type="text" autocomplete="username" required></label>
                          <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
                        </div>
                        <button class="admin-action-button" type="submit">Save changes</button>
                      </form>
                      <form class="committee-admin-delete-form" method="post" action="admin_committee.php" onsubmit="return confirm('Delete this committee member?');">
                        <input type="hidden" name="csrf_token" value="<?= escapeCommitteeAdminHtml($adminCsrfToken) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                        <div class="admin-reauth-fields">
                          <p>Confirm credentials to delete this member</p>
                          <label>Username <input name="username" type="text" autocomplete="username" required></label>
                          <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
                        </div>
                        <button class="admin-delete-button" type="submit">Delete member</button>
                      </form>
                    </details>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>

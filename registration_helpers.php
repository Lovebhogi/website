<?php
declare(strict_types=1);

function escapeRegistrationHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function registrationTextLength(string $value): int
{
    $length = preg_match_all('/./us', $value);
    return $length === false ? PHP_INT_MAX : $length;
}

function registrationCsrfToken(string $sessionKey): string
{
    if (!isset($_SESSION[$sessionKey]) || !is_string($_SESSION[$sessionKey]) || $_SESSION[$sessionKey] === '') {
        $_SESSION[$sessionKey] = bin2hex(random_bytes(32));
    }

    return $_SESSION[$sessionKey];
}

function registrationPasswordError(string $password, string $confirmation): ?string
{
    if (strlen($password) < 10) {
        return 'Choose a password with at least 10 characters.';
    }
    if (strlen($password) > 128) {
        return 'Password must be 128 characters or fewer.';
    }
    if (!hash_equals($password, $confirmation)) {
        return 'The password and confirmation do not match.';
    }

    return null;
}

function communityPasswordHash(string $password): string
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($hash)) {
        throw new RuntimeException('Password hashing failed.');
    }

    return $hash;
}

function createCommunityAccount(
    mysqli $connection,
    string $registrationType,
    int $registrationId,
    string $registrationCode,
    string $passwordHash
): void {
    $statement = $connection->prepare(
        'INSERT INTO community_accounts
            (registration_type, registration_id, registration_code, password_hash)
         VALUES (?, ?, ?, ?)'
    );
    $statement->bind_param('siss', $registrationType, $registrationId, $registrationCode, $passwordHash);
    $statement->execute();
    $statement->close();
}

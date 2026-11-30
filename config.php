<?php
declare(strict_types=1);

// Set these environment variables, or change the fallback values for local development.
// Use a dedicated database user with a strong password when deploying publicly.
$alumniDbHost = getenv('ALUMNI_DB_HOST') ?: '127.0.0.1';
$alumniDbName = getenv('ALUMNI_DB_NAME') ?: 'alumni_registration';
$alumniDbUser = getenv('ALUMNI_DB_USER') ?: 'root';
$alumniDbPassword = getenv('ALUMNI_DB_PASSWORD') ?: 'root';
$alumniDbPort = (int) (getenv('ALUMNI_DB_PORT') ?: 3306);
$alumniAdminUsername = getenv('ALUMNI_ADMIN_USERNAME') ?: 'admin';
$alumniAdminPasswordHash = getenv('ALUMNI_ADMIN_PASSWORD_HASH') ?: '';

function alumniDatabase(): mysqli
{
    global $alumniDbHost, $alumniDbName, $alumniDbUser, $alumniDbPassword, $alumniDbPort;

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = new mysqli(
        $alumniDbHost,
        $alumniDbUser,
        $alumniDbPassword,
        $alumniDbName,
        $alumniDbPort
    );
    $connection->set_charset('utf8mb4');

    return $connection;
}

<?php
declare(strict_types=1);

const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD_FILE = __DIR__ . '/admin.local.hash';

function adminPasswordHash(): ?string
{
    if (!is_file(ADMIN_PASSWORD_FILE)) {
        return null;
    }

    $file = fopen(ADMIN_PASSWORD_FILE, 'rb');
    if (!$file) {
        throw new RuntimeException('Cannot read the admin password file.');
    }
    try {
        if (!flock($file, LOCK_SH)) {
            throw new RuntimeException('Cannot lock the admin password file.');
        }
        $hash = trim(stream_get_contents($file));
        if (password_get_info($hash)['algo'] === null) {
            throw new RuntimeException('The admin password file does not contain a valid hash.');
        }
        return $hash;
    } finally {
        fclose($file);
    }
}

function isLocalAdminSetup(): bool
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:[0-9]+)?$/D', $host) === 1;
}

function setUpAdminPassword(string $password, string $confirmation): string
{
    if (!isLocalAdminSetup()) {
        throw new DomainException('Open RallyCourt on localhost to set an admin password.');
    }
    if (strlen($password) < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Use a password between 10 and 72 bytes.');
    }
    if ($password !== $confirmation) {
        throw new DomainException('The passwords do not match.');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    // Exclusive creation prevents a second setup from replacing the first password.
    $file = @fopen(ADMIN_PASSWORD_FILE, 'xb');
    if (!$file) {
        if (is_file(ADMIN_PASSWORD_FILE)) {
            throw new DomainException('The password is already set. Sign in below.');
        }
        throw new RuntimeException('Cannot create the password file. Check that PHP can write to the app folder.');
    }

    try {
        if (!flock($file, LOCK_EX) || fwrite($file, $hash . PHP_EOL) !== strlen($hash . PHP_EOL) || !fflush($file)) {
            throw new RuntimeException('Cannot save the admin password.');
        }
    } catch (Throwable $error) {
        fclose($file);
        unlink(ADMIN_PASSWORD_FILE);
        throw $error;
    }
    fclose($file);
    return $hash;
}

function adminSignedIn(?string $hash): bool
{
    return $hash !== null && isset($_SESSION['admin_hash'])
        && hash_equals(hash('sha256', $hash), $_SESSION['admin_hash']);
}

function startAdminSession(?string $hash): void
{
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if ($hash === null) {
        unset($_SESSION['admin_hash']);
        return;
    }
    $_SESSION['admin_hash'] = hash('sha256', $hash);
}

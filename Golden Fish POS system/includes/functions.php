<?php

declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path): string
{
    return APP_BASE_URL . '/' . ltrim($path, '/');
}

function project_url(string $path): string
{
    $segments = array_filter(explode('/', trim($path, '/')), 'strlen');

    return rtrim(APP_PROJECT_BASE_URL, '/') . '/' . implode('/', array_map('rawurlencode', $segments));
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_token_is_valid(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? null;

    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function is_integrity_constraint_violation(PDOException $exception): bool
{
    $sqlState = $exception->errorInfo[0] ?? null;

    return $sqlState === '23000' || (string) $exception->getCode() === '23000';
}

function dashboard_path(): string
{
    return project_url('index.php');
}

function require_role(PDO $pdo, string $requiredRole): array
{
    $user = require_authenticated_user($pdo);

    if ($user['role'] !== $requiredRole) {
        header('Location: ' . dashboard_path());
        exit;
    }

    return $user;
}

function require_authenticated_user(PDO $pdo): array
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        header('Location: ' . app_url('login.php'));
        exit;
    }

    $statement = $pdo->prepare(
        'SELECT id, username, full_name, role, must_change_password
         FROM users
         WHERE id = :id AND status = :status
         LIMIT 1'
    );
    $statement->execute([
        'id' => $userId,
        'status' => 'active',
    ]);
    $user = $statement->fetch();

    if ($user === false) {
        clear_session();
        header('Location: ' . app_url('login.php'));
        exit;
    }

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];

    // Accounts with a temporary password must choose their own before using the app.
    if ((int) $user['must_change_password'] === 1
        && !in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['change_password.php', 'logout.php'], true)
    ) {
        header('Location: ' . app_url('change_password.php'));
        exit;
    }

    return $user;
}

function clear_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookieParameters = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookieParameters['path'],
            'domain' => $cookieParameters['domain'],
            'secure' => $cookieParameters['secure'],
            'httponly' => $cookieParameters['httponly'],
            'samesite' => $cookieParameters['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

function normalize_malaysian_mobile(string $phoneNumber): ?string
{
    $phoneNumber = trim($phoneNumber);
    if ($phoneNumber === '') {
        return null;
    }

    if (!preg_match('/^\+?[0-9][0-9\s\-()]*$/', $phoneNumber)) {
        return null;
    }

    $digits = preg_replace('/[^0-9]/', '', $phoneNumber);
    if (!is_string($digits) || $digits === '') {
        return null;
    }

    if (str_starts_with($digits, '60')) {
        $normalized = $digits;
    } elseif (str_starts_with($digits, '01')) {
        $normalized = '60' . substr($digits, 1);
    } else {
        return null;
    }

    if (!preg_match('/^601[0-9][0-9]{7,9}$/', $normalized)) {
        return null;
    }

    return $normalized;
}

function member_display_id(int $memberId): string
{
    return 'MEM-' . str_pad((string) $memberId, 6, '0', STR_PAD_LEFT);
}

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

/**
 * Malaysian state codes allowed in positions 7-8 of a 12-digit IC number.
 */
function malaysian_ic_states(): array
{
    return [
        '01' => 'Johor', '02' => 'Kedah', '03' => 'Kelantan', '04' => 'Melaka',
        '05' => 'Negeri Sembilan', '06' => 'Pahang', '07' => 'Pulau Pinang', '08' => 'Perak',
        '09' => 'Perlis', '10' => 'Selangor', '11' => 'Terengganu', '12' => 'Sabah',
        '13' => 'Sarawak', '14' => 'W.P. Kuala Lumpur', '15' => 'W.P. Labuan', '16' => 'W.P. Putrajaya',
    ];
}

/**
 * Validates a 12-digit Malaysian IC number (YYMMDD-PB-####, no dashes).
 * Returns null when valid, otherwise a user-facing error message.
 */
function malaysian_ic_error(string $ic): ?string
{
    if (preg_match('/^\d{12}$/D', $ic) !== 1) {
        return 'IC number must be exactly 12 digits with no dashes.';
    }

    $yy = (int) substr($ic, 0, 2);
    $month = (int) substr($ic, 2, 2);
    $day = (int) substr($ic, 4, 2);
    $today = new DateTimeImmutable('today');

    // The IC only has a 2-digit year: accept it if either century gives a real, non-future date.
    $validDate = false;
    foreach ([2000 + $yy, 1900 + $yy] as $year) {
        if (checkdate($month, $day, $year)
            && new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day)) <= $today
        ) {
            $validDate = true;
            break;
        }
    }
    if (!$validDate) {
        return 'The first 6 digits must be a real birth date (YYMMDD) that is not in the future.';
    }

    if (!isset(malaysian_ic_states()[substr($ic, 6, 2)])) {
        return 'Digits 7-8 must be a Malaysian state code (01 to 16).';
    }

    return null;
}

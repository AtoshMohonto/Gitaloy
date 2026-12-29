<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/i18n.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('gitaloy');
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => isHttps(),
    ]);
    session_start();
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
lang(); // stores the language cookie before any output

const ROLE_ADMIN = 1;
const ROLE_DIV_MANAGER = 2;
const ROLE_DIST_MANAGER = 3;
const ROLE_ACCOUNTANT = 4;
const ROLE_TEACHER = 5;
const ROLE_STUDENT = 6;
const ROLE_ORG_HEAD = 7;
const ROLE_INSPECTOR = 8;

function isHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** Full address of the site, e.g. https://gitaloy.example.com */
function siteUrl(string $path = ''): string
{
    $host = preg_replace('/[^A-Za-z0-9.:\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return (isHttps() ? 'https' : 'http') . '://' . $host . appBaseUrl() . $path;
}

/** Address of a CSS/JS/image file; changes when the file changes, so browsers can cache it for long. */
function asset(string $path): string
{
    return appBaseUrl() . '/' . $path . '?v=' . (@filemtime(dirname(__DIR__) . '/' . $path) ?: 1);
}

function appBaseUrl(): string
{
    static $base = null;
    return $base ??= findAppBaseUrl();
}

function findAppBaseUrl(): string
{
    $docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');

    $path = str_replace('\\', '/', dirname($scriptName));
    while ($path !== '/' && $path !== '.' && $path !== '') {
        $checkPath = rtrim($docRoot, '/') . '/' . ltrim($path, '/') . '/config/database.php';
        if (file_exists($checkPath)) {
            return $path;
        }
        $parent = str_replace('\\', '/', dirname($path));
        if ($parent === $path) {
            break;
        }
        $path = $parent;
    }

    return '';
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

function validateCsrf(?string $token): bool
{
    return !empty($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

function requireAuth(): void
{
    if (empty($_SESSION['user_id'])) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        header('Location: ' . appBaseUrl() . '/modules/auth/login.php');
        exit;
    }

    // A disabled or changed account takes effect at once, not at the next sign-in.
    $user = currentUser();
    if (!$user || (int) $user['is_active'] !== 1) {
        $_SESSION = [];
        header('Location: ' . appBaseUrl() . '/modules/auth/login.php');
        exit;
    }
    $_SESSION['role_id'] = (int) $user['role_id'];
    $_SESSION['name'] = $user['name'];

    if ((int) $user['must_change_password'] === 1 && !str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/modules/account/')) {
        header('Location: ' . appBaseUrl() . '/modules/account/index.php?must_change=1');
        exit;
    }
}

function requireRole(int ...$roles): void
{
    requireAuth();
    if (!in_array((int) ($_SESSION['role_id'] ?? 0), $roles, true)) {
        header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
        exit;
    }
}

function isAdmin(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_ADMIN;
}

function isDivManager(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_DIV_MANAGER;
}

function isDistManager(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_DIST_MANAGER;
}

function isAccountant(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_ACCOUNTANT;
}

function isTeacher(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_TEACHER;
}

function isStudent(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_STUDENT;
}

function isOrgHead(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_ORG_HEAD;
}

function isInspector(): bool
{
    return (int) ($_SESSION['role_id'] ?? 0) === ROLE_INSPECTOR;
}

function isManager(): bool
{
    $role = (int) ($_SESSION['role_id'] ?? 0);
    return $role === ROLE_DIV_MANAGER || $role === ROLE_DIST_MANAGER;
}

function isStaff(): bool
{
    // Everyone except students, including roles the admin creates.
    $role = (int) ($_SESSION['role_id'] ?? 0);
    return $role > 0 && $role !== ROLE_STUDENT;
}

function roleName(int $roleId): string
{
    $name = match ($roleId) {
        ROLE_ADMIN => 'Admin',
        ROLE_DIV_MANAGER => 'Divisional Manager',
        ROLE_DIST_MANAGER => 'District Manager',
        ROLE_ACCOUNTANT => 'Accountant',
        ROLE_TEACHER => 'Teacher',
        ROLE_STUDENT => 'Student',
        ROLE_ORG_HEAD => 'Organization Head',
        ROLE_INSPECTOR => 'Field Inspector',
        default => '',
    };
    if ($name !== '') {
        return $name;
    }
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare('SELECT name FROM roles WHERE id = ?');
        $stmt->execute([$roleId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row['name'];
        }
    } catch (Throwable $e) {
        // roles table unavailable — fall through to Unknown
    }
    return 'Unknown';
}

function currentUser(): array
{
    static $user = null;
    if ($user === null && !empty($_SESSION['user_id'])) {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch() ?: [];
    }
    return $user ?: [];
}

function activeYearId(): int
{
    static $yearId = null;
    if ($yearId === null) {
        $pdo = getDbConnection();
        $stmt = $pdo->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1');
        $yearId = (int) ($stmt->fetchColumn() ?: 0);
    }
    return $yearId;
}

function logoutUser(): void
{
    logActivity('Logged out', 'auth');
    $_SESSION = [];
    session_destroy();
    header('Location: ' . appBaseUrl() . '/modules/auth/login.php');
    exit;
}

/**
 * Records an entry in the activity_log table. Defaults to the current session
 * user; pass explicit user info to log an action for an account that has no
 * session yet (e.g. a brand-new self-registration).
 */
function logActivity(string $description, ?string $module = null, ?int $userId = null, ?string $userName = null, ?int $roleId = null): void
{
    $userId = $userId ?? (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
    $roleId = $roleId ?? (isset($_SESSION['role_id']) ? (int) $_SESSION['role_id'] : null);

    if ($userName === null) {
        $userName = $_SESSION['name'] ?? null;
        if ($userName === null && $userId !== null) {
            $user = currentUser();
            $userName = $user['name'] ?? null;
        }
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO activity_log (user_id, user_name, role_id, module, description, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $userName, $roleId, $module, $description, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        // Activity logging must never break the request.
    }
}

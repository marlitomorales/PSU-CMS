<?php
declare(strict_types=1);

const SESSION_IDLE_SECONDS = 7200;

function securityHeaders(): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'none'; base-uri 'none'; frame-ancestors 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, private');
}

/** Host and method-override checks, then CORS. */
function guardRequest(): void
{
    $host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if (!in_array($host, ['127.0.0.1', 'localhost'], true)) {
        fail(400, 'Untrusted host.');
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($origin, config()['allowed_origins'], true)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, Accept, X-CSRF-TOKEN');
        header('Access-Control-Max-Age: 600');
        http_response_code(204);
        exit;
    }

    if (isset($_GET['_method']) || isset($_POST['_method']) || isset($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {
        fail(400, 'HTTP method override is not supported.');
    }
}

function localOnly(): void
{
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        fail(403, 'Forbidden.');
    }
}

function startSession(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_IDLE_SECONDS);
    session_save_path(__DIR__ . '/../storage/sessions');
    session_name('psu_cms_session');
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => config()['secure_cookie'],
    ]);
    session_start();

    if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/** For POST, PUT, PATCH and DELETE: size, content type and CSRF token. */
function checkMutation(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        return;
    }
    $limit = 8 * 1024 * 1024;
    $length = $_SERVER['CONTENT_LENGTH'] ?? '';
    if ($length !== '' && !ctype_digit($length)) {
        fail(400, 'The Content-Length header is invalid.');
    }
    if ((int) $length > $limit || strlen((string) file_get_contents('php://input')) > $limit) {
        fail(413, 'The request payload is too large.');
    }
    if (!str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        fail(415, 'Mutating requests must use application/json.');
    }
    if (array_key_exists('_method', input())) {
        fail(400, 'HTTP method override is not supported.');
    }
    if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        fail(419, 'Your session has expired. Refresh and sign in again.');
    }
}

/** Map the stored role (or role name) to admin, editor or author. */
function normalizeRole(?string $role, ?string $roleName): ?string
{
    $stored = trim((string) $role);
    $key = strtolower($stored !== '' ? $stored : (string) $roleName);
    return match ($key) {
        'super administrator', 'administrator' => 'admin',
        'admin' => $stored !== '' ? 'admin' : null,
        'editor' => 'editor',
        'author' => 'author',
        default => $stored !== '' ? $stored : null,
    };
}

function findUser(string $where, array $params): ?array
{
    $user = query(
        "SELECT u.user_id, u.full_name, u.email, u.password_hash, u.role, u.status, r.name AS role_name
         FROM users u LEFT JOIN roles r ON r.role_id = u.role_id WHERE $where LIMIT 1",
        $params
    )->fetch();
    if (!$user) {
        return null;
    }
    $user['role'] = normalizeRole($user['role'], $user['role_name']);
    return $user;
}

/** Changes whenever the password changes, which ends other sessions. */
function passwordStamp(string $hash): string
{
    return hash('sha256', $hash);
}

function signIn(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['stamp'] = passwordStamp($user['password_hash']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/** The signed-in user, or a 401. Disabled accounts are rejected too. */
function requireUser(): array
{
    $id = $_SESSION['user_id'] ?? null;
    $user = $id ? findUser("u.user_id = ? AND u.status = 'active'", [$id]) : null;
    if (!$user || !hash_equals(passwordStamp($user['password_hash']), $_SESSION['stamp'] ?? '')) {
        fail(401, 'Unauthenticated.');
    }
    return $user;
}

/** Use in later routes: requireRole($user, 'admin'); */
function requireRole(array $user, string ...$roles): void
{
    if (!in_array(strtolower((string) $user['role']), $roles, true)) {
        fail(403, 'You do not have permission for this action.');
    }
}

/** Failed-login counter stored in a small locked file. */
function throttle(string $key, string $action): int
{
    $file = fopen(__DIR__ . '/../storage/throttle/' . sha1($key), 'c+');
    flock($file, LOCK_EX);
    $data = json_decode((string) stream_get_contents($file), true);
    if (!is_array($data) || $data['expires'] < time()) {
        $data = ['count' => 0, 'expires' => time() + 900];
    }
    if ($action === 'hit') {
        $data['count']++;
    } elseif ($action === 'clear') {
        $data['count'] = 0;
    }
    ftruncate($file, 0);
    rewind($file);
    fwrite($file, json_encode($data));
    fclose($file);
    return $data['count'];
}

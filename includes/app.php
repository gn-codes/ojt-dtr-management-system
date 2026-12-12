<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

// Never show PHP errors to visitors (they can reveal file paths and SQL details). They are still
// written to the web server's error log (XAMPP: C:\xampp\apache\logs\error.log).
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Missing config/config.php. Copy config/config.example.php to config/config.php.');
}
$GLOBALS['cfg'] = require $configFile;

function cfg(string $key, $default = null) { return $GLOBALS['cfg'][$key] ?? $default; }

/* ---------- Database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4',
                cfg('db_user'), cfg('db_pass'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                 PDO::ATTR_EMULATE_PREPARES => false]
            );
            $pdo->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            exit('Database connection failed. Check config/config.php and that MariaDB is running.');
        }
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Session ---------- */
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('OJTDTRSESSID');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'samesite' => 'Lax', 'secure' => is_https(),
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'");

if (isset($_SESSION['uid'])) {
    $limit = (int)cfg('session_timeout_minutes', 30) * 60;
    if (time() - ($_SESSION['last_activity'] ?? 0) > $limit) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'You were signed out after a period of inactivity. Please sign in again.');
    } else {
        $_SESSION['last_activity'] = time();
    }
}

/* ---------- Output, flash, redirect ---------- */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function redirect(string $to): never { header('Location: ' . $to); exit; }

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);   // not 419: Apache turns non-standard codes into 500
        exit(error_page('Your session form expired', 'The form could not be verified. Go back, reload the page and try again.'));
    }
}
function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed.'); }
    csrf_check();
}

/* ---------- Auth ---------- */
function current_user(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (isset($_SESSION['uid'])) {
            $st = q('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['uid']]);
            $user = $st->fetch() ?: null;
            if (!$user) { $_SESSION = []; }
        }
    }
    return $user;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    if ($u['must_change_password'] && basename($_SERVER['SCRIPT_NAME']) !== 'password.php') {
        redirect('password.php');
    }
    return $u;
}
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) forbidden();
    return $u;
}
function forbidden(): never {
    http_response_code(403);
    exit(error_page('Access denied', 'You do not have permission to open this page or record.'));
}
function not_found(): never {
    http_response_code(404);
    exit(error_page('Not found', 'The record you asked for does not exist or is not available to you.'));
}
function error_page(string $title, string $msg): string {
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . '</title><link rel="stylesheet" href="assets/vendor/bootstrap/css/bootstrap.min.css">'
        . '<link rel="stylesheet" href="assets/css/app.css"></head><body class="auth-body"><main class="auth-card text-center">'
        . '<h1 class="h4">' . e($title) . '</h1><p class="text-secondary">' . e($msg) . '</p>'
        . '<a class="btn btn-primary" href="dashboard.php">Back to dashboard</a></main></body></html>';
}

/* ---------- Logging and notifications ---------- */
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function log_activity(?int $userId, string $action, string $details = ''): void {
    q('INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) VALUES (?,?,?,?,?)',
      [$userId, $action, mb_substr($details, 0, 500), client_ip(), now()]);
}
function notify(int $userId, string $type, string $message, string $link = ''): void {
    q('INSERT INTO notifications (user_id, type, message, link, is_read, created_at) VALUES (?,?,?,?,0,?)',
      [$userId, $type, mb_substr($message, 0, 255), $link, now()]);
}
function unread_count(int $userId): int {
    return (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId])->fetchColumn();
}

/* ---------- Dates and hours ---------- */
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

function valid_date(?string $d): bool {
    if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d && (int)$dt->format('Y') >= 2000;
}
function week_start(string $date): string {
    $dt = new DateTime($date);
    $dt->modify('-' . ((int)$dt->format('N') - 1) . ' days');
    return $dt->format('Y-m-d');
}
function add_days(string $date, int $n): string {
    return (new DateTime($date))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
}
function fmt_date(?string $d, string $fmt = 'M j, Y'): string { return $d ? (new DateTime($d))->format($fmt) : '—'; }
function fmt_datetime(?string $d): string { return $d ? (new DateTime($d))->format('M j, Y g:i A') : '—'; }
function fmt_time(?string $t): string { return $t ? date('g:i A', strtotime($t)) : '—'; }
function hrs(int|float $minutes): string { return number_format($minutes / 60, 2); }

function compute_net_minutes(string $in, string $out, int $break): int {
    [$ih, $im] = array_map('intval', explode(':', $in));
    [$oh, $om] = array_map('intval', explode(':', $out));
    return ($oh * 60 + $om) - ($ih * 60 + $im) - $break;
}

/* ---------- Access control for student records ---------- */
function get_student(int $id): ?array {
    $st = q('SELECT u.id, u.username, u.full_name, u.is_active, p.student_no, p.course, p.host_company,
                    p.supervisor_id, p.required_hours, s.full_name AS supervisor_name
             FROM users u
             JOIN student_profiles p ON p.user_id = u.id
             LEFT JOIN users s ON s.id = p.supervisor_id
             WHERE u.id = ? AND u.role = "student"', [$id]);
    return $st->fetch() ?: null;
}
/** Returns the student row if $viewer may see this student's records, otherwise stops with 403/404. */
function authorize_student(array $viewer, int $studentId): array {
    $stu = get_student($studentId);
    if (!$stu) not_found();
    switch ($viewer['role']) {
        case 'admin': return $stu;
        case 'student': if ((int)$viewer['id'] === $studentId) return $stu; break;
        case 'supervisor': if ((int)$stu['supervisor_id'] === (int)$viewer['id']) return $stu; break;
    }
    forbidden();
}

/* ---------- OJT progress ---------- */
function approved_minutes_total(int $studentId): int {
    return (int)q("SELECT COALESCE(SUM(net_minutes),0) FROM attendance
                   WHERE student_id = ? AND status = 'present' AND review_status = 'approved'", [$studentId])->fetchColumn();
}
function ojt_progress(int $studentId, ?string $requiredHours): array {
    $approved = approved_minutes_total($studentId);
    $p = ['required_min' => null, 'approved_min' => $approved, 'remaining_min' => null,
          'percent' => 0.0, 'complete' => false, 'completed_on' => null];
    if ($requiredHours !== null && (float)$requiredHours > 0) {
        $req = (int)round((float)$requiredHours * 60);
        $p['required_min'] = $req;
        $p['remaining_min'] = max(0, $req - $approved);
        $p['percent'] = min(100.0, round($approved / $req * 100, 1));
        if ($approved >= $req) {
            $p['complete'] = true;
            // Completion date = date of the approval that brought the total to the goal.
            $rows = q("SELECT net_minutes, reviewed_at FROM attendance
                       WHERE student_id = ? AND status = 'present' AND review_status = 'approved'
                       ORDER BY reviewed_at ASC, id ASC", [$studentId])->fetchAll();
            $sum = 0;
            foreach ($rows as $r) {
                $sum += (int)$r['net_minutes'];
                if ($sum >= $req) { $p['completed_on'] = substr((string)$r['reviewed_at'], 0, 10); break; }
            }
        }
    }
    return $p;
}

/* ---------- Pagination ---------- */
function page_num(): int { return max(1, (int)($_GET['page'] ?? 1)); }
function page_size(): int { return max(1, (int)cfg('page_size', 10)); }

function status_badge(string $reviewStatus): string {
    $map = ['draft' => ['secondary', 'Draft'], 'submitted' => ['warning', 'Pending review'],
            'approved' => ['success', 'Approved'], 'returned' => ['danger', 'Returned']];
    [$cls, $label] = $map[$reviewStatus] ?? ['secondary', $reviewStatus];
    return '<span class="badge badge-status text-bg-' . $cls . '">' . e($label) . '</span>';
}
function qs(array $params, array $merge = []): string {
    $all = array_filter(array_merge($params, $merge), fn($v) => $v !== '' && $v !== null);
    return $all ? '?' . http_build_query($all) : '';
}

/* ---------- Password policy ---------- */
function password_problems(string $pw): array {
    $p = [];
    if (strlen($pw) < 8) $p[] = 'The new password must be at least 8 characters long.';
    if (strlen($pw) > 72) $p[] = 'The new password must be 72 characters or fewer.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) $p[] = 'The new password must contain at least one letter and one number.';
    return $p;
}

/* ---------- First-run helper ---------- */
/** Number of accounts, or null if the database/tables are not ready (schema not imported). */
function user_count(): ?int {
    try { return (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn(); }
    catch (PDOException $e) { return null; }
}

<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');
require_once __DIR__ . '/polyfill.php';
$CONFIG = require __DIR__ . '/../config/config.php';

session_name('PTMEETINGHUB');
session_set_cookie_params([
    'path' => $CONFIG['base_url'] . '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

function cfg(string $key)
{
    return $GLOBALS['CONFIG'][$key];
}

/**
 * ระบบที่กำลังเปิดอยู่: room, vehicle หรือ portal
 * หน้าที่ใช้ร่วมกัน (ล็อกอิน แจ้งเตือน ข้อมูลของฉัน) ใช้ระบบล่าสุดที่ผู้ใช้เปิด
 */
function app_module(): string
{
    static $module = null;
    if ($module === null) {
        $page = substr($_SERVER['SCRIPT_NAME'] ?? '', strlen(cfg('base_url')) + 1);
        if ($page === 'portal.php') {
            return $module = 'portal';
        }
        if ($page === 'login.php' && in_array($_GET['app'] ?? '', ['room', 'vehicle'], true)) {
            if ($_GET['app'] !== ($_SESSION['module'] ?? 'room')) {
                unset($_SESSION['next']); // หน้าที่ค้างไว้เป็นของอีกระบบ
            }
            $_SESSION['module'] = $_GET['app'];
        } elseif (!in_array($page, ['login.php', 'logout.php', 'register.php', 'notifications.php', 'profile.php'], true)) {
            $_SESSION['module'] = preg_match('~^(admin/)?vehicle/~', $page) ? 'vehicle' : 'room';
        }
        $module = $_SESSION['module'] ?? 'room';
    }
    return $module;
}

/** ค่าตั้งของระบบที่เปิดอยู่ เช่น ชื่อ โลโก้ แบนเนอร์ */
function app(string $key)
{
    $defaults = ['home' => '', 'icon' => 'assets/icon.svg', 'color' => '#1b2a4e'];
    return cfg('modules')[app_module()][$key] ?? $defaults[$key] ?? cfg($key);
}

function pdo_connect(bool $withDatabase = true): PDO
{
    $dsn = 'mysql:host=' . cfg('db_host') . ';charset=utf8mb4' . ($withDatabase ? ';dbname=' . cfg('db_name') : '');
    $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00', sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = pdo_connect();
        } catch (PDOException $ex) {
            error_log('PT Meeting Hub: ' . $ex->getMessage());
            http_response_code(503);
            exit('เชื่อมต่อฐานข้อมูลไม่ได้ หากเพิ่งติดตั้งระบบ ให้เปิด install.php ก่อน');
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return cfg('base_url') . '/' . $path;
}

/** ส่งไปหน้าอื่นและจบการทำงาน */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/** แสดงข้อความผิดพลาดและจบการทำงาน */
function abort(int $code, string $message): void
{
    http_response_code($code);
    page_head('ไม่สามารถดำเนินการได้');
    echo '<div class="empty"><i class="bi bi-exclamation-circle"></i><p>' . e($message) . '</p><a class="btn btn-primary" href="' . e(url(app('home'))) . '">กลับหน้าแรก</a></div>';
    page_foot();
    exit;
}

function input(string $key, int $max = 500): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function query_param(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? $v : '';
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/* ---------- ความปลอดภัยและผู้ใช้ ---------- */

function csrf_field(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '-', input('csrf'))) {
        abort(403, 'หน้านี้หมดอายุ กรุณากลับไปโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array
{
    app_module();
    $user = current_user();
    if (!$user) {
        if (!is_post()) {
            $_SESSION['next'] = $_SERVER['REQUEST_URI'];
        }
        redirect('login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        abort(403, 'หน้านี้สำหรับผู้ดูแลระบบเท่านั้น');
    }
    return $user;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function password_error(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัวอักษร';
    }
    return strlen($password) > 72 ? 'รหัสผ่านยาวเกินไป' : null;
}

/** อ่านรหัสผ่านโดยไม่ตัดช่องว่างหรือความยาว */
function input_password(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function username_error(string $username): ?string
{
    return preg_match('/^[A-Za-z0-9._@+-]{3,100}$/', $username) ? null
        : 'ชื่อผู้ใช้ต้องเป็นอีเมล หรือตัวอักษรอังกฤษ ตัวเลข และ . _ - ความยาว 3–100 ตัว';
}

/* ---------- วันที่ภาษาไทย ---------- */

function parse_date(string $value): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value ? $d : null;
}

/** @param DateTimeInterface|string $date */
function thai_date($date, bool $withDay = false): string
{
    $months = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $d = is_string($date) ? new DateTimeImmutable($date) : $date;
    $text = $d->format('j ') . $months[(int) $d->format('n')] . ' ' . ((int) $d->format('Y') + 543);
    return $withDay ? 'วัน' . thai_day($d) . 'ที่ ' . $text : $text;
}

function thai_day(DateTimeInterface $d): string
{
    return ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'][(int) $d->format('w')];
}

function time_range(array $b): string
{
    return substr($b['start_at'], 11, 5) . '–' . substr($b['end_at'], 11, 5);
}

function time_slots(): array
{
    $slots = [];
    $end = strtotime('2000-01-01 ' . cfg('close_time'));
    for ($t = strtotime('2000-01-01 ' . cfg('open_time')); $t <= $end; $t += cfg('slot_minutes') * 60) {
        $slots[] = date('H:i', $t);
    }
    return $slots;
}

require __DIR__ . '/audit.php';
require __DIR__ . '/bookings.php';
require __DIR__ . '/vehicle.php';
require __DIR__ . '/layout.php';

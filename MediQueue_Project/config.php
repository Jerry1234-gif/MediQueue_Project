<?php
declare(strict_types=1);
session_start();

define('APP_NAME', 'MediQueue');
define('BASE_URL', '');
define('AUDIO_DIR', __DIR__ . '/uploads/audio/');

$DB_HOST = '127.0.0.1';
$DB_NAME = 'mediqueue';
$DB_USER = 'root';
$DB_PASS = ''; // Set your local MySQL password here.

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Import database/mediqueue.sql and check config.php.');
}

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!current_user()) { header('Location: index.php?page=login'); exit; }
}
function require_role(array $roles): void {
    require_login();
    if (!in_array(current_user()['role'], $roles, true)) {
        http_response_code(403); exit('Access denied: your account does not have permission for this action.');
    }
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = $_POST['csrf'] ?? '';
        if (!hash_equals(csrf_token(), $sent)) {
            http_response_code(419); exit('Your form session expired. Go back and try again.');
        }
    }
}
function flash(string $message, string $type='success'): void {
    $_SESSION['flash'] = ['message'=>$message,'type'=>$type];
}
function redirect(string $page): never {
    header('Location: index.php?page=' . urlencode($page)); exit;
}
function log_action(PDO $pdo, string $action, string $type='', ?int $id=null): void {
    $u=current_user();
    if (!$u) return;
    $q=$pdo->prepare('INSERT INTO audit_logs(actor_id, action, record_type, record_id, created_at) VALUES(?,?,?,?,NOW())');
    $q->execute([$u['id'],$action,$type,$id]);
}
function t(string $en, string $krio): string {
    // Krio labels are draft placeholders and must be reviewed by fluent local speakers before real use.
    return (($_SESSION['lang'] ?? 'en') === 'kr') ? $krio : $en;
}
verify_csrf();

<?php
require_once __DIR__ . '/../config/database.php';

function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $path): never { header('Location: ' . BASE_URL . '/' . ltrim($path, '/')); exit; }
function flash(string $key, ?string $message = null): ?string {
    if ($message !== null) { $_SESSION['_flash'][$key] = $message; return null; }
    $value = $_SESSION['_flash'][$key] ?? null; unset($_SESSION['_flash'][$key]); return $value;
}
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = (string)($_POST['_csrf'] ?? '');
        if (!hash_equals(csrf_token(), $sent)) { http_response_code(419); exit('Invalid form token. Refresh the page and try again.'); }
    }
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!current_user()) { flash('error', 'Please sign in first.'); redirect('login.php'); } }
function require_admin(): void { require_login(); if ((current_user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Admin access required.'); } }
function money($value): string { return '₱' . number_format((float)$value, 2); }
function valid_date(string $date): bool { $d = DateTime::createFromFormat('Y-m-d', $date); return $d && $d->format('Y-m-d') === $date; }
function url(string $path = ''): string {
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }

/** Number of unread messages sent TO this user by other people. */
function unread_message_count(int $userId): int {
    try {
        $s = db()->prepare(
            'SELECT COUNT(*)
             FROM messages m
             INNER JOIN conversations c ON c.id = m.conversation_id
             WHERE m.is_read = 0
               AND m.sender_id <> ?
               AND (c.buyer_id = ? OR c.seller_id = ?)'
        );
        $s->execute([$userId, $userId, $userId]);
        return (int) $s->fetchColumn();
    } catch (Throwable $e) {
        return 0; // messaging tables not created yet
    }
}

function format_datetime(?string $value): string {
    $t = $value ? strtotime($value) : false;
    return $t ? date('M j, Y · g:i A', $t) : '';
}

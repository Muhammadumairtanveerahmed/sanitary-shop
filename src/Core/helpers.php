<?php
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function uuid(): string {
    $d = random_bytes(16);
    $d[6] = chr(ord($d[6]) & 0x0f | 0x40);
    $d[8] = chr(ord($d[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}
function now_ts(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function money($v): string { return number_format((float)$v, 0); }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type]; }
function get_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) {
        http_response_code(419);
        die('CSRF token mismatch. Please go back and try again.');
    }
}
function post_str(string $k, string $def = ''): string { return trim((string)($_POST[$k] ?? $def)); }
function post_float(string $k, float $def = 0.0): float { return is_numeric($_POST[$k] ?? null) ? (float)$_POST[$k] : $def; }
function post_int(string $k, int $def = 0): int { return is_numeric($_POST[$k] ?? null) ? (int)$_POST[$k] : $def; }
function next_invoice(PDO $db, string $prefix): string {
    // Unique invoice: prefix + date + sequential number for that day.
    $date = date('Ymd');
    $like = $prefix . '-' . $date . '-%';
    $stmt = $db->prepare("SELECT invoice_no FROM sales WHERE invoice_no LIKE ? ORDER BY invoice_no DESC LIMIT 1");
    $stmt->execute([$like]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $n = 1;
    if ($row) { $parts = explode('-', $row['invoice_no']); $n = (int)end($parts) + 1; }
    return $prefix . '-' . $date . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

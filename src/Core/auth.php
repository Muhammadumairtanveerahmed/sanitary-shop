<?php
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!current_user()) { redirect('index.php?page=login'); }
}
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }
function login_user(PDO $db, string $username, string $password): ?string {
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$username]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        return 'Invalid username or password.';
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
           ->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $u['id'], 'username' => $u['username'], 'role' => $u['role'], 'must_change_password' => (int)$u['must_change_password']];
    $_SESSION['last_activity'] = time();
    return null;
}
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
function change_password(PDO $db, int $userId, string $new): ?string {
    if (strlen($new) < 8) { return 'Password must be at least 8 characters.'; }
    $db->prepare("UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?")
       ->execute([password_hash($new, PASSWORD_DEFAULT), now_ts(), $userId]);
    $_SESSION['user']['must_change_password'] = 0;
    return null;
}

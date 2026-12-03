<?php
// Settings: shop info is shown from config; user management (admin only) + password change.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_str('act') === 'add_user' && is_admin()) {
        $u = post_str('username'); $p = post_str('password');
        if ($u === '' || strlen($p) < 8) { flash('Username and a password of at least 8 characters are required.', 'error'); }
        else {
            try {
                $db->prepare("INSERT INTO users (uuid, username, password_hash, role, must_change_password) VALUES (?,?,?,?,1)")
                   ->execute([uuid(), $u, password_hash($p, PASSWORD_DEFAULT), post_str('role', 'staff')]);
                flash('User created. They must change the password on first login.');
            } catch (Throwable $e) { flash('Username already exists.', 'error'); }
        }
    } elseif (post_str('act') === 'toggle_user' && is_admin()) {
        $db->prepare("UPDATE users SET is_active = 1 - is_active WHERE id=?")->execute([post_int('id')]);
        flash('User status changed.');
    } elseif (post_str('act') === 'change_own') {
        $err = change_password($db, (int)$user['id'], post_str('password'));
        if ($err) { flash($err, 'error'); } else { flash('Password changed.'); }
    }
    redirect('index.php?page=settings');
}
$users = $db->query("SELECT id, username, role, is_active, must_change_password FROM users ORDER BY username")->fetchAll();
$pending = (int)$db->query("SELECT COUNT(*) FROM sync_logs WHERE status='pending'")->fetchColumn();
?>
<div class="row g-3">
<div class="col-md-6"><div class="card"><div class="card-header">Shop</div><div class="card-body">
<p><b><?= e($config['app_name']) ?></b> — Sanitary Shop Management System</p>
<p class="mb-1">Database driver: <b><?= e($dbDriver) ?></b> (MySQL is the cloud database; SQLite file in <code>storage/</code> is the offline fallback.)</p>
<p class="mb-1">Currency: <?= e($config['currency']) ?></p>
<p class="mb-0">Pending sync log entries: <b><?= e($pending) ?></b></p>
<p class="text-muted small mt-2">To use MySQL, create <code>data/config.local.php</code> returning your MySQL settings (see README.md), then import <code>database/schema.sql</code>.</p>
</div></div>
<div class="card mt-3"><div class="card-header">Change My Password</div><div class="card-body">
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="change_own">
<div class="input-group"><input name="password" type="password" class="form-control" placeholder="New password (min 8 characters)" required><button class="btn btn-primary">Change</button></div></form>
</div></div></div>
<div class="col-md-6"><div class="card"><div class="card-header">Users</div><div class="card-body">
<?php if (is_admin()): ?>
<form method="post" class="row g-2 mb-3"><?= csrf_field() ?><input type="hidden" name="act" value="add_user">
<div class="col-md-4"><input name="username" class="form-control" placeholder="Username" required></div>
<div class="col-md-4"><input name="password" type="password" class="form-control" placeholder="Password" required></div>
<div class="col-md-2"><select name="role" class="form-select"><option>staff</option><option>admin</option></select></div>
<div class="col-md-2"><button class="btn btn-success w-100">Add</button></div></form>
<?php else: ?><p class="text-muted">Only admins can add users.</p><?php endif; ?>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Username</th><th>Role</th><th>Active</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr><td><?= e($u['username']) ?></td><td><?= e($u['role']) ?></td><td><?= $u['is_active'] ? 'Yes' : 'No' ?></td>
<td><?php if (is_admin() && (int)$u['id'] !== (int)$user['id']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="act" value="toggle_user"><input type="hidden" name="id" value="<?= e($u['id']) ?>"><button class="btn btn-sm btn-outline-secondary"><?= $u['is_active'] ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
</div></div></div>
</div>

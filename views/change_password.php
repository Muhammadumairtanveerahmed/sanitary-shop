<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Change Password — Sanitary Shop</title>
<link rel="stylesheet" href="assets/bootstrap.min.css"></head>
<body class="bg-light"><div class="container" style="max-width:420px;margin-top:12vh">
<div class="card shadow"><div class="card-body p-4">
<h3>Change Password</h3><p class="text-muted">For security, change your initial password now.</p>
<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label">New password (min 8 characters)</label><input name="password" type="password" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Confirm new password</label><input name="password2" type="password" class="form-control" required></div>
<button class="btn btn-primary w-100">Change Password</button></form>
</div></div></div>
<script src="assets/bootstrap.bundle.min.js"></script></body></html>

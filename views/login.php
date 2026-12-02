<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — Sanitary Shop</title>
<link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/style.css"></head>
<body class="bg-light"><div class="container" style="max-width:420px;margin-top:12vh">
<div class="card shadow"><div class="card-body p-4">
<h3 class="mb-1">Sanitary Shop</h3><p class="text-muted">Management System — please log in</p>
<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" required autofocus></div>
<div class="mb-3"><label class="form-label">Password</label><input name="password" type="password" class="form-control" required></div>
<button class="btn btn-primary w-100">Login</button></form>
<p class="text-muted small mt-3">Default login: <b>admin</b> / <b>admin12345</b> — you will be forced to change it on first login.</p>
</div></div></div>
<script src="assets/bootstrap.bundle.min.js"></script></body></html>

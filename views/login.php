<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — Sanitary Shop</title>
<script>(function(){try{var t=localStorage.getItem('sanitary-theme');if(!t){t=(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light';}document.documentElement.setAttribute('data-bs-theme',t);}catch(e){document.documentElement.setAttribute('data-bs-theme','light');}})();</script>
<link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/style.css"></head>
<body><div class="container" style="max-width:420px;margin-top:12vh">
<div class="card shadow"><div class="card-body p-4">
<div class="d-flex justify-content-between align-items-start"><div><h3 class="mb-1">Sanitary Shop</h3><p class="text-muted">Management System — please log in</p></div><button type="button" class="btn btn-outline-secondary btn-sm" data-theme-toggle title="Light / dark mode" aria-pressed="false"><svg class="theme-icon-moon" width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6 .278a.768.768 0 0 1 .08.858 7.208 7.208 0 0 0-.878 3.46 7.2 7.2 0 0 0 4.92 6.71.76.76 0 0 1 .63.79.768.768 0 0 1-.79.79A8.97 8.97 0 0 1 5.48 3.8a8.95 8.95 0 0 1 1.36-2.76.768.768 0 0 1 .16-.77z"/></svg><svg class="theme-icon-sun" width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0zm0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13zm8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5zM3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8zm10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0zm-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0zm9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707zM4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707z"/></svg> <span data-theme-label>Dark</span></button></div>
<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" required autofocus></div>
<div class="mb-3"><label class="form-label">Password</label><input name="password" type="password" class="form-control" required></div>
<button class="btn btn-primary w-100">Login</button></form>
<p class="text-muted small mt-3">Default login: <b>admin</b> / <b>admin12345</b> — you will be forced to change it on first login.</p>
</div></div></div>
<script src="assets/bootstrap.bundle.min.js"></script>
<script src="assets/theme.js"></script>
<script>
  // Service Worker at the site ROOT (scope '/'). Registering here is safe:
  // install precaches static assets only, and the worker never caches a
  // login redirect, so no page HTML is cached before login.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(function (reg) { console.log('[SW] registered, scope:', reg.scope); })
      .catch(function (err) { console.log('[SW] registration failed:', err); });
  }
</script>
</body></html>

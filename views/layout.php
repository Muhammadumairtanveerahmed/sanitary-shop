<?php
// Layout: $title, $active, $db, $config are set by public/index.php
$flash = get_flash();
$user = current_user();
$nav = [
  'dashboard' => 'Dashboard', 'products' => 'Products', 'categories' => 'Categories',
  'pos' => 'POS / Sales', 'purchases' => 'Purchases', 'customers' => 'Customers',
  'suppliers' => 'Suppliers', 'expenses' => 'Expenses', 'reports' => 'Reports',
  'settings' => 'Settings',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0d6efd">
<script>(function(){try{var t=localStorage.getItem('sanitary-theme');if(!t){t=(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light';}document.documentElement.setAttribute('data-bs-theme',t);}catch(e){document.documentElement.setAttribute('data-bs-theme','light');}})();</script>
<title><?= e($title ?? 'Sanitary Shop') ?> — Sanitary Shop</title>
<link rel="manifest" href="assets/manifest.json">
<link rel="stylesheet" href="assets/bootstrap.min.css">
<link rel="stylesheet" href="assets/style.css">
</head>
<body data-csrf="<?= e(csrf_token()) ?>">
<div class="d-flex app-shell">
  <aside class="sidebar bg-dark text-white p-3">
    <h4 class="mb-1">Sanitary Shop</h4>
    <div class="text-white-50 small mb-3">Management System</div>
    <div class="mb-3"><span id="sync-badge" class="badge bg-secondary">Offline check…</span></div>
    <nav class="nav flex-column">
      <?php foreach ($nav as $k => $label): ?>
        <a class="nav-link text-white <?= ($active ?? '') === $k ? 'active fw-bold' : '' ?>" href="index.php?page=<?= e($k) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <a class="nav-link text-white-50" href="index.php?page=logout">Logout (<?= e($user['username'] ?? '') ?>)</a>
    </nav>
  </aside>
  <main class="flex-grow-1 p-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="mb-0"><?= e($title ?? '') ?></h2>
      <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-theme-toggle title="Light / dark mode" aria-pressed="false"><svg class="theme-icon-moon" width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6 .278a.768.768 0 0 1 .08.858 7.208 7.208 0 0 0-.878 3.46 7.2 7.2 0 0 0 4.92 6.71.76.76 0 0 1 .63.79.768.768 0 0 1-.79.79A8.97 8.97 0 0 1 5.48 3.8a8.95 8.95 0 0 1 1.36-2.76.768.768 0 0 1 .16-.77z"/></svg><svg class="theme-icon-sun" width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0zm0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13zm8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5zM3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8zm10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0zm-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0zm9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707zM4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707z"/></svg> <span data-theme-label>Dark</span></button>
        <span class="badge bg-light text-dark">Driver: <?= e($dbDriver ?? '') ?> · <?= e(date('d M Y')) ?></span>
      </div>
    </div>
    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type'] === 'error' ? 'danger' : $flash['type']) ?> alert-dismissible fade show">
        <?= e($flash['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>
    <div id="toast-wrap" class="position-fixed bottom-0 end-0 p-3" style="z-index: 1050"></div>
    <?php require $viewFile; ?>
  </main>
</div>
<script src="assets/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
<script src="assets/sync.js"></script>
<script src="assets/theme.js"></script>
<script>
  // Service Worker at the site ROOT (scope '/') so it controls every page,
  // not just /assets/*. Only works on HTTPS or localhost — on the plain
  // HTTP IP it simply does not register (see deploy/DEPLOY.md).
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(function (reg) { console.log('[SW] registered, scope:', reg.scope); })
      .catch(function (err) { console.log('[SW] registration failed:', err); });
  }
</script>
</body>
</html>

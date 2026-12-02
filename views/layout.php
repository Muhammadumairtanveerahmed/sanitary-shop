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
<title><?= e($title ?? 'Sanitary Shop') ?> — Sanitary Shop</title>
<link rel="manifest" href="assets/manifest.json">
<link rel="stylesheet" href="assets/bootstrap.min.css">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="d-flex">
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
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="mb-0"><?= e($title ?? '') ?></h2>
      <span class="badge bg-light text-dark">Driver: <?= e($dbDriver ?? '') ?> · <?= e(date('d M Y')) ?></span>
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
<script>
  if ('serviceWorker' in navigator) { navigator.serviceWorker.register('assets/sw.js').catch(function(){}); }
</script>
</body>
</html>

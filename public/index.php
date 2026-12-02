<?php
require __DIR__ . '/../src/bootstrap.php';

$page = $_GET['page'] ?? 'dashboard';
$allowed = ['dashboard','products','categories','pos','purchases','customers','suppliers','expenses','reports','settings','login','logout','change_password'];
if (!in_array($page, $allowed, true)) { $page = 'dashboard'; }

// Logout
if ($page === 'logout') { logout_user(); redirect('index.php?page=login'); }

// Login page (no auth required)
if ($page === 'login') {
    if (current_user()) { redirect('index.php?page=dashboard'); }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $error = login_user($db, post_str('username'), post_str('password'));
        if (!$error) { redirect('index.php?page=dashboard'); }
    }
    $title = 'Login';
    require __DIR__ . '/../views/login.php';
    exit;
}

require_login();
$user = current_user();
// Forced password change on first login
if (!empty($user['must_change_password']) && $page !== 'change_password') {
    redirect('index.php?page=change_password');
}
if ($page === 'change_password') {
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        if (post_str('password') !== post_str('password2')) { $error = 'Passwords do not match.'; }
        else { $error = change_password($db, (int)$user['id'], post_str('password')); }
        if (!$error) { flash('Password changed.'); redirect('index.php?page=dashboard'); }
    }
    $title = 'Change Password';
    require __DIR__ . '/../views/change_password.php';
    exit;
}

// CSV export must run before any HTML output (layout prints the page head first).
if ($page === 'reports' && ($_GET['export'] ?? '') === 'csv') {
    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? today();
    $s = $db->prepare("SELECT * FROM sales WHERE sale_date BETWEEN ? AND ? ORDER BY sale_date, id");
    $s->execute([$from, $to]);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="sales_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice', 'Date', 'Customer ID', 'Subtotal', 'Discount', 'Total', 'Payment']);
    foreach ($s->fetchAll() as $r) { fputcsv($out, [$r['invoice_no'], $r['sale_date'], $r['customer_id'], $r['subtotal'], $r['discount'], $r['total'], $r['payment_method']]); }
    fclose($out);
    exit;
}

$titles = [
  'dashboard' => 'Dashboard', 'products' => 'Products / Stock', 'categories' => 'Categories',
  'pos' => 'POS — Point of Sale', 'purchases' => 'Purchases', 'customers' => 'Customers',
  'suppliers' => 'Suppliers', 'expenses' => 'Expenses', 'reports' => 'Reports', 'settings' => 'Settings',
];
$title = $titles[$page] ?? 'Dashboard';
$active = $page;
$viewFile = __DIR__ . '/../views/' . $page . '.php';
if (!file_exists($viewFile)) { $viewFile = __DIR__ . '/../views/dashboard.php'; }
require __DIR__ . '/../views/layout.php';

<?php
$today = today();
$q = fn($sql, $p = []) => $db->prepare($sql);
$s = $db->prepare("SELECT COUNT(*) FROM products"); $s->execute(); $totalProducts = (int)$s->fetchColumn();
$s = $db->prepare("SELECT COALESCE(SUM(total),0) FROM sales WHERE sale_date=?"); $s->execute([$today]); $todaySales = (float)$s->fetchColumn();
$s = $db->prepare("SELECT COALESCE(SUM(total),0) FROM purchases"); $s->execute(); $totalPurchases = (float)$s->fetchColumn();
$s = $db->prepare("SELECT COALESCE(SUM(s.total - si.cost),0) FROM sales s LEFT JOIN (SELECT sale_id, SUM(qty*price) AS cost FROM sale_items GROUP BY sale_id) si ON si.sale_id=s.id WHERE s.sale_date=?");
try { $s->execute([$today]); $todayProfit = (float)$s->fetchColumn(); } catch (Throwable $e) { $todayProfit = 0; }
// Simpler, correct profit: sales total minus cost of goods sold (purchase price at sale time is not stored, so use current purchase_price)
$s = $db->prepare("SELECT si.qty, si.price, p.purchase_price FROM sale_items si JOIN sales s ON s.id=si.sale_id LEFT JOIN products p ON p.id=si.product_id WHERE s.sale_date=?");
$s->execute([$today]); $todayProfit = 0;
foreach ($s->fetchAll() as $r) { $todayProfit += ($r['price'] - (float)($r['purchase_price'] ?? 0)) * (int)$r['qty']; }
$s = $db->prepare("SELECT COUNT(*) FROM products WHERE quantity <= min_stock"); $s->execute(); $lowStock = (int)$s->fetchColumn();
$s = $db->prepare("SELECT COUNT(*) FROM customers"); $s->execute(); $totalCustomers = (int)$s->fetchColumn();
$pending = 0;
foreach (['products','sales','purchases','customers','suppliers','expenses','payments'] as $t) {
    try { $pending += (int)$db->query("SELECT COUNT(*) FROM $t WHERE sync_status='pending'")->fetchColumn(); } catch (Throwable $e) {}
}
$lowRows = $db->query("SELECT name, quantity, min_stock FROM products WHERE quantity <= min_stock ORDER BY quantity LIMIT 10")->fetchAll();
$recent = $db->query("SELECT invoice_no, sale_date, customer_id, total FROM sales ORDER BY id DESC LIMIT 8")->fetchAll();
$cards = [
  ['Total Products', $totalProducts, null], ["Today's Sales (Rs)", money($todaySales), null],
  ['Total Purchases (Rs)', money($totalPurchases), null], ["Today's Profit (Rs)", money($todayProfit), null],
  ['Low Stock Products', $lowStock, null], ['Total Customers', $totalCustomers, null],
  ['Pending Sync Records', $pending, 'dash-pending-sync'],
];
?>
<div class="row g-3">
<?php foreach ($cards as [$label, $val, $cardId]): ?>
  <div class="col-6 col-md-3"><div class="card"><div class="card-body"><div class="text-muted small"><?= e($label) ?></div><div class="fs-4 fw-bold"<?= $cardId ? ' id="' . e($cardId) . '"' : '' ?>><?= e($val) ?></div></div></div></div>
<?php endforeach; ?>
</div>
<div class="row g-3 mt-1">
  <div class="col-md-6"><div class="card"><div class="card-header">Low Stock Products</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th>Qty</th><th>Min</th></tr></thead><tbody>
    <?php foreach ($lowRows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['quantity']) ?></td><td><?= e($r['min_stock']) ?></td></tr><?php endforeach; ?>
    <?php if (!$lowRows): ?><tr><td colspan="3" class="text-muted">No low stock items.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
  <div class="col-md-6"><div class="card"><div class="card-header">Recent Sales</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Invoice</th><th>Date</th><th>Total</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?><tr><td><?= e($r['invoice_no']) ?></td><td><?= e($r['sale_date']) ?></td><td>Rs <?= money($r['total']) ?></td></tr><?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="3" class="text-muted">No sales yet. Open POS to record one.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
</div>

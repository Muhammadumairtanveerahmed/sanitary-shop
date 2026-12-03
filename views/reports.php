<?php
$type = $_GET['type'] ?? 'daily';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? today();
if ($type === 'daily') { $from = $_GET['from'] ?? today(); $to = $from; }
if ($type === 'weekly') { $to = $_GET['to'] ?? today(); $from = date('Y-m-d', strtotime($to . ' -6 days')); }
if ($type === 'monthly') { $from = $_GET['from'] ?? date('Y-m-01'); $to = date('Y-m-t', strtotime($from)); }
// Sales
$s = $db->prepare("SELECT COALESCE(SUM(total),0) AS t, COALESCE(SUM(discount),0) AS d, COUNT(*) AS n FROM sales WHERE sale_date BETWEEN ? AND ?");
$s->execute([$from, $to]); $salesSum = $s->fetch();
$s = $db->prepare("SELECT COALESCE(SUM(total),0) FROM purchases WHERE purchase_date BETWEEN ? AND ?");
$s->execute([$from, $to]); $purchSum = (float)$s->fetchColumn();
$s = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?");
$s->execute([$from, $to]); $expSum = (float)$s->fetchColumn();
// Profit: sales revenue minus cost of goods sold (current purchase_price) minus expenses
$s = $db->prepare("SELECT si.qty, si.price, p.purchase_price FROM sale_items si JOIN sales s ON s.id=si.sale_id LEFT JOIN products p ON p.id=si.product_id WHERE s.sale_date BETWEEN ? AND ?");
$s->execute([$from, $to]); $cogs = 0;
foreach ($s->fetchAll() as $r) { $cogs += (float)($r['purchase_price'] ?? 0) * (int)$r['qty']; }
$gross = (float)$salesSum['t'] - $cogs;
$net = $gross - $expSum;
$salesRows = $db->prepare("SELECT * FROM sales WHERE sale_date BETWEEN ? AND ? ORDER BY sale_date, id");
$salesRows->execute([$from, $to]); $salesRows = $salesRows->fetchAll();
// CSV export is handled in public/index.php before any HTML is sent.
$inv = $db->query("SELECT p.name, p.quantity, p.min_stock, p.sale_price, c.name AS cat FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.name")->fetchAll();
$custBal = $db->query("SELECT name, phone, balance FROM customers WHERE balance <> 0 ORDER BY balance DESC")->fetchAll();
$supBal = $db->query("SELECT name, phone, balance FROM suppliers WHERE balance <> 0 ORDER BY balance DESC")->fetchAll();
?>
<form class="row g-2 mb-3" method="get"><input type="hidden" name="page" value="reports">
<div class="col-md-3"><select name="type" class="form-select" onchange="this.form.submit()">
<?php foreach (['daily'=>'Daily Sales','weekly'=>'Weekly Sales','monthly'=>'Monthly Sales'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= $type===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
<div class="col-md-3"><input name="from" type="date" class="form-control" value="<?= e($from) ?>"></div>
<div class="col-md-3"><input name="to" type="date" class="form-control" value="<?= e($to) ?>"></div>
<div class="col-md-2"><button class="btn btn-primary">Show</button></div>
<div class="col-md-1"><a class="btn btn-outline-secondary" href="index.php?page=reports&type=<?= e($type) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv">CSV</a></div></form>
<div class="row g-3 mb-3">
<?php foreach ([['Sales (' . $salesSum['n'] . ' bills)', $salesSum['t']], ['Purchases', $purchSum], ['Expenses', $expSum], ['Gross Profit', $gross], ['Net Profit (after expenses)', $net]] as [$l,$v]): ?>
<div class="col-md-2"><div class="card"><div class="card-body"><div class="text-muted small"><?= e($l) ?></div><div class="fs-5 fw-bold">Rs <?= money($v) ?></div></div></div></div>
<?php endforeach; ?></div>
<h5>Sales (<?= e($from) ?> to <?= e($to) ?>)</h5>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Invoice</th><th>Date</th><th>Subtotal</th><th>Discount</th><th>Total</th><th>Payment</th></tr></thead><tbody>
<?php foreach ($salesRows as $r): ?><tr><td><?= e($r['invoice_no']) ?></td><td><?= e($r['sale_date']) ?></td><td>Rs <?= money($r['subtotal']) ?></td><td>Rs <?= money($r['discount']) ?></td><td>Rs <?= money($r['total']) ?></td><td><?= e($r['payment_method']) ?></td></tr><?php endforeach; ?>
<?php if (!$salesRows): ?><tr><td colspan="6" class="text-muted">No sales in this period.</td></tr><?php endif; ?></tbody></table></div>
<div class="row g-3">
<div class="col-md-4"><div class="card"><div class="card-header">Inventory Report</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th>Qty</th><th>Value</th></tr></thead><tbody>
<?php $invVal = 0; foreach ($inv as $r): $v = $r['quantity'] * $r['sale_price']; $invVal += $v; ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['quantity']) ?></td><td>Rs <?= money($v) ?></td></tr><?php endforeach; ?>
</tbody></table></div><div class="card-footer">Stock value: <b>Rs <?= money($invVal) ?></b></div></div></div>
<div class="col-md-4"><div class="card"><div class="card-header">Customer Balances</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Customer</th><th>Balance</th></tr></thead><tbody>
<?php foreach ($custBal as $r): ?><tr><td><?= e($r['name']) ?></td><td>Rs <?= money($r['balance']) ?></td></tr><?php endforeach; ?>
<?php if (!$custBal): ?><tr><td colspan="2" class="text-muted">No outstanding customer balances.</td></tr><?php endif; ?></tbody></table></div></div></div>
<div class="col-md-4"><div class="card"><div class="card-header">Supplier Balances</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Supplier</th><th>Balance</th></tr></thead><tbody>
<?php foreach ($supBal as $r): ?><tr><td><?= e($r['name']) ?></td><td>Rs <?= money($r['balance']) ?></td></tr><?php endforeach; ?>
<?php if (!$supBal): ?><tr><td colspan="2" class="text-muted">No outstanding supplier balances.</td></tr><?php endif; ?></tbody></table></div></div></div>
</div>

<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = post_str('act');
    if ($act === 'save') {
        $name = post_str('name');
        if ($name === '') { flash('Supplier name is required.', 'error'); }
        elseif (post_int('id')) {
            $db->prepare("UPDATE suppliers SET name=?, phone=?, address=?, updated_at=? WHERE id=?")->execute([$name, post_str('phone'), post_str('address'), now_ts(), post_int('id')]);
            flash('Supplier updated.');
        } else {
            $db->prepare("INSERT INTO suppliers (uuid, name, phone, address) VALUES (?,?,?,?)")->execute([uuid(), $name, post_str('phone'), post_str('address')]);
            flash('Supplier added.');
        }
    } elseif ($act === 'delete') {
        $db->prepare("DELETE FROM suppliers WHERE id=?")->execute([post_int('id')]); flash('Supplier deleted.');
    } elseif ($act === 'pay') {
        $amt = post_float('amount');
        if ($amt > 0) {
            $db->prepare("INSERT INTO payments (uuid, party_type, party_id, amount, payment_date, method, note) VALUES (?,?,?,?,?,?,?)")
               ->execute([uuid(), 'supplier', post_int('id'), $amt, today(), post_str('method', 'Cash'), post_str('note')]);
            $db->prepare("UPDATE suppliers SET balance = balance - ?, updated_at = ? WHERE id = ?")->execute([$amt, now_ts(), post_int('id')]);
            flash('Payment recorded.');
        }
    }
    redirect('index.php?page=suppliers');
}
$rows = $db->query("SELECT s.*, (SELECT COALESCE(SUM(total),0) FROM purchases WHERE supplier_id=s.id) AS bought FROM suppliers s ORDER BY s.name")->fetchAll();
$edit = null;
if (!empty($_GET['edit'])) { $s = $db->prepare("SELECT * FROM suppliers WHERE id=?"); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch(); }
$hist = null;
if (!empty($_GET['view'])) {
    $s = $db->prepare("SELECT invoice_no, purchase_date, total FROM purchases WHERE supplier_id=? ORDER BY id DESC LIMIT 20");
    $s->execute([(int)$_GET['view']]); $hist = $s->fetchAll();
    $p = $db->prepare("SELECT * FROM payments WHERE party_type='supplier' AND party_id=? ORDER BY id DESC LIMIT 20");
    $p->execute([(int)$_GET['view']]); $pays = $p->fetchAll();
}
?>
<div class="card mb-3"><div class="card-header"><?= $edit ? 'Edit Supplier' : 'Add Supplier' ?></div><div class="card-body">
<form method="post" class="row g-2" data-offline-entity="suppliers" data-offline-kind="save"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>"><input type="hidden" name="uuid" value="<?= e($edit['uuid'] ?? '') ?>">
<div class="col-md-3"><input name="name" class="form-control" placeholder="Name *" required value="<?= e($edit['name'] ?? '') ?>"></div>
<div class="col-md-3"><input name="phone" class="form-control" placeholder="Phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
<div class="col-md-4"><input name="address" class="form-control" placeholder="Address" value="<?= e($edit['address'] ?? '') ?>"></div>
<div class="col-md-2"><button class="btn btn-success w-100"><?= $edit ? 'Update' : 'Add Supplier' ?></button></div></form></div></div>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Name</th><th>Phone</th><th>Address</th><th>Total Bought</th><th>Balance</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['address']) ?></td><td>Rs <?= money($r['bought']) ?></td><td>Rs <?= money($r['balance']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="index.php?page=suppliers&view=<?= e($r['id']) ?>">History</a>
<a class="btn btn-sm btn-outline-primary" href="index.php?page=suppliers&edit=<?= e($r['id']) ?>">Edit</a>
<form method="post" class="d-inline" data-offline-entity="suppliers" data-offline-kind="delete" onsubmit="return confirm('Delete this supplier?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="uuid" value="<?= e($r['uuid']) ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if ($hist !== null): ?>
<div class="card"><div class="card-header">Purchase History &amp; Payments</div><div class="card-body">
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Invoice</th><th>Date</th><th>Total</th></tr></thead><tbody>
<?php foreach ($hist as $h): ?><tr><td><?= e($h['invoice_no']) ?></td><td><?= e($h['purchase_date']) ?></td><td>Rs <?= money($h['total']) ?></td></tr><?php endforeach; ?>
<?php if (!$hist): ?><tr><td colspan="3" class="text-muted">No purchases yet.</td></tr><?php endif; ?></tbody></table></div>
<h6>Record a Payment (reduces balance)</h6>
<form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="act" value="pay"><input type="hidden" name="id" value="<?= e((int)$_GET['view']) ?>">
<div class="col-md-3"><input name="amount" type="number" step="0.01" min="0" class="form-control" placeholder="Amount" required></div>
<div class="col-md-3"><select name="method" class="form-select"><option>Cash</option><option>Bank Transfer</option><option>JazzCash</option><option>Easypaisa</option></select></div>
<div class="col-md-4"><input name="note" class="form-control" placeholder="Note"></div>
<div class="col-md-2"><button class="btn btn-primary">Record Payment</button></div></form>
<h6 class="mt-3">Payment Records</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Note</th></tr></thead><tbody>
<?php foreach ($pays as $p): ?><tr><td><?= e($p['payment_date']) ?></td><td>Rs <?= money($p['amount']) ?></td><td><?= e($p['method']) ?></td><td><?= e($p['note']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<?php endif; ?>

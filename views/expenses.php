<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = post_str('act');
    if ($act === 'save') {
        $cat = post_str('category'); $amt = post_float('amount');
        if ($cat === '' || $amt <= 0) { flash('Category and an amount above 0 are required.', 'error'); }
        else {
            $db->prepare("INSERT INTO expenses (uuid, category, amount, expense_date, note) VALUES (?,?,?,?,?)")
               ->execute([uuid(), $cat, $amt, post_str('expense_date', today()), post_str('note')]);
            flash('Expense recorded.');
        }
    } elseif ($act === 'delete') {
        $db->prepare("DELETE FROM expenses WHERE id=?")->execute([post_int('id')]); flash('Expense deleted.');
    }
    redirect('index.php?page=expenses');
}
$from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? today();
$s = $db->prepare("SELECT * FROM expenses WHERE expense_date BETWEEN ? AND ? ORDER BY expense_date DESC, id DESC");
$s->execute([$from, $to]); $rows = $s->fetchAll();
$total = array_sum(array_column($rows, 'amount'));
$cats = ['Rent','Electricity','Transport','Staff Salary','Packing','Shop Supplies','Miscellaneous'];
?>
<div class="card mb-3"><div class="card-header">Record Expense</div><div class="card-body">
<form method="post" class="row g-2" data-offline-entity="expenses" data-offline-kind="save"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<div class="col-md-3"><select name="category" class="form-select"><?php foreach ($cats as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
<div class="col-md-2"><input name="amount" type="number" step="0.01" min="0" class="form-control" placeholder="Amount" required></div>
<div class="col-md-2"><input name="expense_date" type="date" class="form-control" value="<?= e(today()) ?>"></div>
<div class="col-md-3"><input name="note" class="form-control" placeholder="Note"></div>
<div class="col-md-2"><button class="btn btn-success w-100">Add Expense</button></div></form></div></div>
<form class="row g-2 mb-3" method="get"><input type="hidden" name="page" value="expenses">
<div class="col-md-3"><input name="from" type="date" class="form-control" value="<?= e($from) ?>"></div>
<div class="col-md-3"><input name="to" type="date" class="form-control" value="<?= e($to) ?>"></div>
<div class="col-md-2"><button class="btn btn-primary">Filter</button></div>
<div class="col-md-4 text-end"><b>Total: Rs <?= money($total) ?></b></div></form>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Date</th><th>Category</th><th>Amount</th><th>Note</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['expense_date']) ?></td><td><?= e($r['category']) ?></td><td>Rs <?= money($r['amount']) ?></td><td><?= e($r['note']) ?></td>
<td><form method="post" data-offline-entity="expenses" data-offline-kind="delete" onsubmit="return confirm('Delete this expense?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="uuid" value="<?= e($r['uuid']) ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="text-muted">No expenses in this period.</td></tr><?php endif; ?>
</tbody></table></div>

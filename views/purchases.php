<?php
// Purchases: record a purchase, increase stock in a transaction + stock_movements.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_str('act') === 'save') {
        $items = $_POST['items'] ?? [];
        $supplierId = post_int('supplier_id') ?: null;
        $inv = post_str('invoice_no');
        if ($inv === '') { $inv = 'PUR-' . date('Ymd-His'); }
        if (!$items) { flash('Add at least one product to the purchase.', 'error'); }
        else {
            $db->beginTransaction();
            try {
                $total = 0;
                foreach ($items as $it) { $total += (float)$it['price'] * (int)$it['qty']; }
                $db->prepare("INSERT INTO purchases (uuid, invoice_no, supplier_id, purchase_date, total, idempotency_key) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), $inv, $supplierId, post_str('purchase_date', today()), $total, uuid()]);
                $pid = (int)$db->lastInsertId();
                foreach ($items as $it) {
                    $prodId = (int)$it['product_id']; $qty = (int)$it['qty']; $price = (float)$it['price'];
                    $s = $db->prepare("SELECT name FROM products WHERE id=?"); $s->execute([$prodId]); $p = $s->fetch();
                    if (!$p) { throw new RuntimeException('Product not found.'); }
                    $db->prepare("INSERT INTO purchase_items (uuid, purchase_id, product_id, product_name, qty, price) VALUES (?,?,?,?,?,?)")
                       ->execute([uuid(), $pid, $prodId, $p['name'], $qty, $price]);
                    $db->prepare("UPDATE products SET quantity = quantity + ?, purchase_price = ?, updated_at = ? WHERE id = ?")->execute([$qty, $price, now_ts(), $prodId]);
                    record_stock_movement($db, $prodId, $qty, 'purchase', 'purchase', $pid);
                }
                $db->commit();
                flash("Purchase $inv saved. Stock increased.");
            } catch (Throwable $e) { $db->rollBack(); flash('Purchase failed: ' . $e->getMessage(), 'error'); }
        }
    }
    redirect('index.php?page=purchases');
}
$products = $db->query("SELECT id, uuid, name, purchase_price, quantity FROM products ORDER BY name")->fetchAll();
$suppliers = $db->query("SELECT id, name FROM suppliers ORDER BY name")->fetchAll();
$rows = $db->query("SELECT pu.*, s.name AS sup FROM purchases pu LEFT JOIN suppliers s ON s.id=pu.supplier_id ORDER BY pu.id DESC LIMIT 30")->fetchAll();
?>
<div class="card mb-3"><div class="card-header">New Purchase — stock increases automatically</div><div class="card-body">
<form method="post" id="purchase-form" data-offline-entity="purchases" data-offline-kind="purchase"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<div class="row g-2 mb-2">
  <div class="col-md-3"><label class="form-label">Supplier</label><select name="supplier_id" class="form-select"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">Invoice No</label><input name="invoice_no" class="form-control" placeholder="Leave blank for auto"></div>
  <div class="col-md-3"><label class="form-label">Date</label><input name="purchase_date" type="date" class="form-control" value="<?= e(today()) ?>"></div>
</div>
<div class="row g-2 mb-2">
  <div class="col-md-5"><label class="form-label">Product</label><select id="pu-product" class="form-select"><?php foreach ($products as $p): ?><option value="<?= e($p['id']) ?>" data-uuid="<?= e($p['uuid']) ?>" data-price="<?= e($p['purchase_price']) ?>"><?= e($p['name']) ?> (stock <?= e($p['quantity']) ?>)</option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label">Qty</label><input id="pu-qty" type="number" min="1" value="1" class="form-control"></div>
  <div class="col-md-2"><label class="form-label">Cost Price</label><input id="pu-price" type="number" step="0.01" min="0" class="form-control"></div>
  <div class="col-md-3 d-flex align-items-end"><button type="button" class="btn btn-outline-primary" id="pu-add">Add Item</button></div>
</div>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Product</th><th>Qty</th><th>Price</th><th>Amount</th><th></th></tr></thead><tbody id="pu-items"></tbody></table></div>
<button class="btn btn-success">Save Purchase</button>
</form></div></div>
<h5>Purchase History</h5>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Invoice</th><th>Date</th><th>Supplier</th><th>Total</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e($r['invoice_no']) ?></td><td><?= e($r['purchase_date']) ?></td><td><?= e($r['sup'] ?? '—') ?></td><td>Rs <?= money($r['total']) ?></td>
<td><a class="btn btn-sm btn-outline-secondary" href="index.php?page=purchases&view=<?= e($r['id']) ?>">Items</a></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if (!empty($_GET['view'])):
  $s = $db->prepare("SELECT * FROM purchase_items WHERE purchase_id=?"); $s->execute([(int)$_GET['view']]); $its = $s->fetchAll(); ?>
  <div class="card"><div class="card-header">Purchase Items</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th>Qty</th><th>Price</th></tr></thead><tbody>
  <?php foreach ($its as $it): ?><tr><td><?= e($it['product_name']) ?></td><td><?= e($it['qty']) ?></td><td>Rs <?= money($it['price']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
<script>
document.getElementById('pu-product').addEventListener('change', function(){ var o=this.options[this.selectedIndex]; document.getElementById('pu-price').value=o.dataset.price||0; });
document.getElementById('pu-product').dispatchEvent(new Event('change'));
document.getElementById('pu-add').addEventListener('click', function(){
  var sel=document.getElementById('pu-product'), name=sel.options[sel.selectedIndex].text.split(' (stock')[0];
  var qty=document.getElementById('pu-qty').value, price=document.getElementById('pu-price').value, idx=document.querySelectorAll('#pu-items tr').length;
  var tr=document.createElement('tr');
  tr.innerHTML='<td>'+name+'<input type="hidden" name="items['+idx+'][product_id]" value="'+sel.value+'"><input type="hidden" name="items['+idx+'][product_uuid]" value="'+(sel.options[sel.selectedIndex].dataset.uuid||'')+'"></td><td>'+qty+'<input type="hidden" name="items['+idx+'][qty]" value="'+qty+'"></td><td>'+price+'<input type="hidden" name="items['+idx+'][price]" value="'+price+'"></td><td>'+(qty*price)+'</td><td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest(\'tr\').remove()">Remove</button></td>';
  document.getElementById('pu-items').appendChild(tr);
});
</script>

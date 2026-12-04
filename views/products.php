<?php
// Products CRUD + search + pagination. POST actions handled here, CSRF-checked.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = post_str('act');
    if ($act === 'save') {
        $name = post_str('name'); $sku = post_str('sku');
        if ($name === '') { flash('Product name is required.', 'error'); }
        else {
            $id = post_int('id');
            // SKU must be unique: a duplicate would throw an uncaught
            // exception (HTTP 500) on INSERT/UPDATE. Check first and fail
            // visibly with a normal redirect instead. Empty SKU is stored
            // as NULL, and NULLs are never duplicates, so only check
            // non-empty SKUs. Portable on MySQL and SQLite.
            if ($sku !== '') {
                $chk = $db->prepare($id ? "SELECT COUNT(*) FROM products WHERE sku = ? AND id != ?" : "SELECT COUNT(*) FROM products WHERE sku = ?");
                $chk->execute($id ? [$sku, $id] : [$sku]);
                if ((int)$chk->fetchColumn() > 0) { flash("SKU '" . $sku . "' already exists. Please use a different SKU.", 'error'); redirect('index.php?page=products'); }
            }
            $data = [$name, $sku !== '' ? $sku : null, post_int('category_id') ?: null, post_float('purchase_price'), post_float('sale_price'), post_int('quantity'), post_str('unit', 'Piece'), post_int('min_stock', 5)];
            if ($id) {
                $db->prepare("UPDATE products SET name=?, sku=?, category_id=?, purchase_price=?, sale_price=?, quantity=?, unit=?, min_stock=?, updated_at=? WHERE id=?")
                   ->execute([...$data, now_ts(), $id]);
                flash('Product updated.');
            } else {
                $db->prepare("INSERT INTO products (uuid, name, sku, category_id, purchase_price, sale_price, quantity, unit, min_stock) VALUES (?,?,?,?,?,?,?,?,?)")
                   ->execute([uuid(), ...$data]);
                flash('Product added.');
            }
        }
    } elseif ($act === 'delete') {
        $db->prepare("DELETE FROM products WHERE id=?")->execute([post_int('id')]);
        flash('Product deleted.');
    }
    redirect('index.php?page=products');
}
$q = trim((string)($_GET['q'] ?? ''));
$pg = max(1, (int)($_GET['p'] ?? 1)); $per = 15; $off = ($pg - 1) * $per;
$where = ''; $params = [];
if ($q !== '') { $where = "WHERE p.name LIKE ? OR p.sku LIKE ?"; $params = ["%$q%", "%$q%"]; }
$stmt = $db->prepare("SELECT COUNT(*) FROM products p $where"); $stmt->execute($params); $total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
$stmt = $db->prepare("SELECT p.*, c.name AS cat FROM products p LEFT JOIN categories c ON c.id=p.category_id $where ORDER BY p.id DESC LIMIT $per OFFSET $off");
$stmt->execute($params); $rows = $stmt->fetchAll();
$cats = $db->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$edit = null;
if (!empty($_GET['edit'])) { $s = $db->prepare("SELECT * FROM products WHERE id=?"); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch(); }
?>
<form class="row g-2 mb-3" method="get"><input type="hidden" name="page" value="products">
  <div class="col-md-6"><input name="q" class="form-control" placeholder="Search by name or SKU / barcode…" value="<?= e($q) ?>"></div>
  <div class="col-md-2"><button class="btn btn-primary">Search</button></div>
  <div class="col-md-4 text-end"><span class="text-muted"><?= e($total) ?> products</span></div>
</form>
<div class="card mb-3"><div class="card-header"><?= $edit ? 'Edit Product' : 'Add Product' ?></div><div class="card-body">
<form method="post" class="row g-2" data-offline-entity="products" data-offline-kind="save"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>"><input type="hidden" name="uuid" value="<?= e($edit['uuid'] ?? '') ?>">
  <div class="col-md-3"><label class="form-label">Name *</label><input name="name" class="form-control" required value="<?= e($edit['name'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label">SKU / Barcode</label><input name="sku" class="form-control" value="<?= e($edit['sku'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label">Category</label><select name="category_id" class="form-select"><option value="">—</option>
    <?php foreach ($cats as $c): ?><option value="<?= e($c['id']) ?>" <?= ((int)($edit['category_id'] ?? 0) === (int)$c['id']) ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label">Purchase Price</label><input name="purchase_price" type="number" step="0.01" min="0" class="form-control" value="<?= e($edit['purchase_price'] ?? '0') ?>"></div>
  <div class="col-md-2"><label class="form-label">Sale Price</label><input name="sale_price" type="number" step="0.01" min="0" class="form-control" value="<?= e($edit['sale_price'] ?? '0') ?>"></div>
  <div class="col-md-2"><label class="form-label">Quantity</label><input name="quantity" type="number" min="0" class="form-control" value="<?= e($edit['quantity'] ?? '0') ?>"></div>
  <div class="col-md-2"><label class="form-label">Unit</label><select name="unit" class="form-select"><?php foreach (['Piece','Box','Meter','Kg','Litre','Set','Packet'] as $u): ?><option <?= ($edit['unit'] ?? 'Piece') === $u ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label">Min Stock Alert</label><input name="min_stock" type="number" min="0" class="form-control" value="<?= e($edit['min_stock'] ?? '5') ?>"></div>
  <div class="col-md-2 d-flex align-items-end"><button class="btn btn-success"><?= $edit ? 'Update' : 'Add Product' ?></button></div>
</form></div></div>
<div class="table-responsive"><table class="table table-striped table-hover"><thead><tr><th>Name</th><th>SKU</th><th>Category</th><th>Purchase</th><th>Sale</th><th>Qty</th><th>Unit</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $low = (int)$r['quantity'] <= (int)$r['min_stock']; ?>
<tr class="<?= $low ? 'table-danger' : '' ?>"><td><?= e($r['name']) ?><?= $low ? ' <span class="badge bg-danger">Low</span>' : '' ?></td>
<td><?= e($r['sku']) ?></td><td><?= e($r['cat']) ?></td><td>Rs <?= money($r['purchase_price']) ?></td><td>Rs <?= money($r['sale_price']) ?></td>
<td><?= e($r['quantity']) ?></td><td><?= e($r['unit']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="index.php?page=products&edit=<?= e($r['id']) ?>">Edit</a>
<form method="post" class="d-inline" data-offline-entity="products" data-offline-kind="delete" onsubmit="return confirm('Delete this product?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="uuid" value="<?= e($r['uuid']) ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-muted">No products found.</td></tr><?php endif; ?>
</tbody></table></div>
<nav><ul class="pagination"><?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $pg ? 'active' : '' ?>"><a class="page-link" href="index.php?page=products&q=<?= urlencode($q) ?>&p=<?= $i ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav>

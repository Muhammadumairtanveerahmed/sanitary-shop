<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = post_str('act');
    if ($act === 'save') {
        $name = post_str('name');
        if ($name === '') { flash('Category name is required.', 'error'); }
        elseif (post_int('id')) {
            $db->prepare("UPDATE categories SET name=?, updated_at=? WHERE id=?")->execute([$name, now_ts(), post_int('id')]);
            flash('Category updated.');
        } else {
            try {
                $db->prepare("INSERT INTO categories (uuid, name) VALUES (?,?)")->execute([uuid(), $name]);
                flash('Category added.');
            } catch (Throwable $e) { flash('Category already exists.', 'error'); }
        }
    } elseif ($act === 'delete') {
        $db->prepare("DELETE FROM categories WHERE id=?")->execute([post_int('id')]);
        flash('Category deleted. Products in it keep no category.');
    }
    redirect('index.php?page=categories');
}
$rows = $db->query("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS cnt FROM categories c ORDER BY c.name")->fetchAll();
$edit = null;
if (!empty($_GET['edit'])) { $s = $db->prepare("SELECT * FROM categories WHERE id=?"); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch(); }
?>
<div class="card mb-3"><div class="card-header"><?= $edit ? 'Edit Category' : 'Add Category' ?></div><div class="card-body">
<form method="post" class="row g-2" data-offline-entity="categories" data-offline-kind="save"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>"><input type="hidden" name="uuid" value="<?= e($edit['uuid'] ?? '') ?>">
<div class="col-md-6"><input name="name" class="form-control" placeholder="Category name, e.g. Pipes" required value="<?= e($edit['name'] ?? '') ?>"></div>
<div class="col-md-2"><button class="btn btn-success"><?= $edit ? 'Update' : 'Add Category' ?></button></div></form>
<p class="text-muted small mt-2 mb-0">Default categories: Pipes, Taps and Faucets, Wash Basins, Toilets and Commodes, Showers, Bathroom Accessories, Water Tanks, Fittings and Accessories. Add any custom category here.</p>
</div></div>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Name</th><th>Products</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['cnt']) ?></td>
<td><a class="btn btn-sm btn-outline-primary" href="index.php?page=categories&edit=<?= e($r['id']) ?>">Edit</a>
<form method="post" class="d-inline" data-offline-entity="categories" data-offline-kind="delete" onsubmit="return confirm('Delete this category?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="uuid" value="<?= e($r['uuid']) ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
<?php endforeach; ?></tbody></table></div>

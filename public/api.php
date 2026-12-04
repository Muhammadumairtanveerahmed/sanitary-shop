<?php
// REST API: JSON only. Session auth required. CSRF checked on POST.
// Actions: list, search_products, create_sale, sync_push, sync_pull, pending_count
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: application/json');
function api_out($data, int $code = 200): void { http_response_code($code); echo json_encode($data); exit; }
function api_err(string $msg, int $code = 400): void { api_out(['ok' => false, 'error' => $msg], $code); }
if (!current_user()) { api_err('Not logged in', 401); }
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?: [];
if (is_array($input)) { $_POST = array_merge($_POST, $input); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) { api_err('CSRF token mismatch', 419); }
}

try {
    if ($action === 'list') {
        $entity = $_GET['entity'] ?? '';
        $allowed = ['products','categories','customers','suppliers','sales','purchases','expenses'];
        if (!in_array($entity, $allowed, true)) { api_err('Bad entity'); }
        $rows = $db->query("SELECT * FROM $entity ORDER BY id DESC LIMIT 200")->fetchAll();
        api_out(['ok' => true, 'rows' => $rows]);
    }
    if ($action === 'search_products') {
        $q = '%' . ($_GET['q'] ?? '') . '%';
        $s = $db->prepare("SELECT id, uuid, name, sku, sale_price, quantity FROM products WHERE name LIKE ? OR sku LIKE ? ORDER BY name LIMIT 20");
        $s->execute([$q, $q]);
        api_out(['ok' => true, 'rows' => $s->fetchAll()]);
    }
    if ($action === 'pending_count') {
        $n = 0;
        foreach (['products','sales','purchases','customers','suppliers','expenses','payments'] as $t) {
            try { $n += (int)$db->query("SELECT COUNT(*) FROM $t WHERE sync_status='pending'")->fetchColumn(); } catch (Throwable $e) {}
        }
        api_out(['ok' => true, 'pending' => $n, 'online' => true]);
    }
    if ($action === 'create_sale') {
        // Body: {customer_id, discount, payment_method, items:[{product_id, qty, price}], idempotency_key, uuid}
        $items = $input['items'] ?? $_POST['items'] ?? [];
        if (!is_array($items) || !$items) { api_err('Cart is empty'); }
        $idem = (string)($input['idempotency_key'] ?? uuid());
        $existing = $db->prepare("SELECT id, invoice_no, total FROM sales WHERE idempotency_key = ?");
        $existing->execute([$idem]);
        if ($row = $existing->fetch()) { api_out(['ok' => true, 'duplicate' => true, 'sale_id' => $row['id'], 'invoice_no' => $row['invoice_no'], 'total' => $row['total']]); }
        $discount = (float)($input['discount'] ?? 0);
        $subtotal = 0;
        foreach ($items as $it) { $subtotal += (float)$it['price'] * (int)$it['qty']; }
        $total = max($subtotal - $discount, 0);
        $db->beginTransaction();
        try {
            $invoice = next_invoice($db, 'INV');
            $saleUuid = (string)($input['uuid'] ?? uuid());
            $db->prepare("INSERT INTO sales (uuid, invoice_no, customer_id, sale_date, subtotal, discount, total, payment_method, sync_status, idempotency_key) VALUES (?,?,?,?,?,?,?,?, 'synced', ?)")
               ->execute([$saleUuid, $invoice, (int)($input['customer_id'] ?? 0) ?: null, today(), $subtotal, $discount, $total, (string)($input['payment_method'] ?? 'Cash'), $idem]);
            $saleId = (int)$db->lastInsertId();
            foreach ($items as $it) {
                $pid = (int)($it['product_id'] ?? 0); $qty = (int)$it['qty']; $price = (float)$it['price'];
                // A product created offline has no numeric id yet on the
                // server — resolve by uuid first, then by id (same as
                // create_purchase).
                $prod = null;
                if (!empty($it['product_uuid'])) {
                    $p = $db->prepare("SELECT id, name, quantity FROM products WHERE uuid = ?");
                    $p->execute([(string)$it['product_uuid']]);
                    $prod = $p->fetch();
                }
                if (!$prod && $pid) {
                    $p = $db->prepare("SELECT id, name, quantity FROM products WHERE id = ?");
                    $p->execute([$pid]); $prod = $p->fetch();
                }
                if (!$prod) { throw new RuntimeException('Product not found: ' . ($it['product_uuid'] ?? $pid)); }
                $pid = (int)$prod['id'];
                if ((int)$prod['quantity'] < $qty) { throw new RuntimeException('Not enough stock for ' . $prod['name']); }
                $db->prepare("INSERT INTO sale_items (uuid, sale_id, product_id, product_name, qty, price) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), $saleId, $pid, $prod['name'], $qty, $price]);
                // Stock is changed as a delta, never blindly overwritten.
                $db->prepare("UPDATE products SET quantity = quantity - ?, updated_at = ? WHERE id = ?")->execute([$qty, now_ts(), $pid]);
                record_stock_movement($db, $pid, -$qty, 'sale', 'sale', $saleId);
            }
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        log_sync($db, 'sales', $saleUuid, 'push', 'synced', $idem);
        api_out(['ok' => true, 'sale_id' => $saleId, 'invoice_no' => $invoice, 'total' => $total]);
    }
    if ($action === 'create_purchase') {
        // Offline-queued purchase: Body: {uuid, idempotency_key, supplier_id,
        // invoice_no, purchase_date, items:[{product_id, product_uuid, qty, price}]}
        // Idempotent by key; stock is increased as a delta inside a transaction.
        $items = $input['items'] ?? [];
        if (!is_array($items) || !$items) { api_err('Purchase is empty'); }
        $idem = (string)($input['idempotency_key'] ?? uuid());
        $existing = $db->prepare("SELECT id, invoice_no, total FROM purchases WHERE idempotency_key = ?");
        $existing->execute([$idem]);
        if ($row = $existing->fetch()) { api_out(['ok' => true, 'duplicate' => true, 'purchase_id' => $row['id'], 'invoice_no' => $row['invoice_no'], 'total' => $row['total']]); }
        $supplierId = (int)($input['supplier_id'] ?? 0) ?: null;
        if ($supplierId) {
            $s = $db->prepare("SELECT id FROM suppliers WHERE id = ?");
            $s->execute([$supplierId]);
            if (!$s->fetch()) { $supplierId = null; } // supplier was created offline and not synced yet
        }
        $inv = (string)($input['invoice_no'] ?? '');
        if ($inv === '') { $inv = 'PUR-' . date('Ymd-His'); }
        $total = 0;
        foreach ($items as $it) { $total += (float)$it['price'] * (int)$it['qty']; }
        $db->beginTransaction();
        try {
            $purUuid = (string)($input['uuid'] ?? uuid());
            $db->prepare("INSERT INTO purchases (uuid, invoice_no, supplier_id, purchase_date, total, sync_status, idempotency_key) VALUES (?,?,?,?,?, 'synced', ?)")
               ->execute([$purUuid, $inv, $supplierId, (string)($input['purchase_date'] ?? today()), $total, $idem]);
            $pid = (int)$db->lastInsertId();
            foreach ($items as $it) {
                $qty = (int)$it['qty']; $price = (float)$it['price'];
                $prod = null;
                if (!empty($it['product_uuid'])) {
                    $p = $db->prepare("SELECT id, name FROM products WHERE uuid = ?");
                    $p->execute([(string)$it['product_uuid']]);
                    $prod = $p->fetch();
                }
                if (!$prod && !empty($it['product_id'])) {
                    $p = $db->prepare("SELECT id, name FROM products WHERE id = ?");
                    $p->execute([(int)$it['product_id']]);
                    $prod = $p->fetch();
                }
                if (!$prod) { throw new RuntimeException('Product not found for a purchase item.'); }
                $db->prepare("INSERT INTO purchase_items (uuid, purchase_id, product_id, product_name, qty, price) VALUES (?,?,?,?,?,?)")
                   ->execute([uuid(), $pid, (int)$prod['id'], $prod['name'], $qty, $price]);
                $db->prepare("UPDATE products SET quantity = quantity + ?, updated_at = ? WHERE id = ?")->execute([$qty, now_ts(), (int)$prod['id']]);
                record_stock_movement($db, (int)$prod['id'], $qty, 'purchase', 'purchase', $pid);
            }
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        log_sync($db, 'purchases', $purUuid, 'push', 'synced', $idem);
        api_out(['ok' => true, 'purchase_id' => $pid, 'invoice_no' => $inv, 'total' => $total]);
    }
    if ($action === 'sync_push') {
        // Body: {entity, records:[{uuid, ..., idempotency_key}]} — idempotent per key.
        // Records may carry _delete:true to delete by uuid (queued offline deletes).
        $entity = (string)($input['entity'] ?? '');
        $records = $input['records'] ?? [];
        $allowed = ['products','categories','customers','suppliers','expenses'];
        if (!in_array($entity, $allowed, true) || !is_array($records)) { api_err('Bad sync payload'); }
        $applied = 0; $skipped = 0; $conflicts = []; $failed = []; $renamed = [];
        foreach ($records as $r) {
            $idem = (string)($r['idempotency_key'] ?? $r['uuid'] ?? uuid());
            $chk = $db->prepare("SELECT id FROM sync_logs WHERE idempotency_key = ? AND status = 'synced'");
            $chk->execute([$idem]);
            if ($chk->fetch()) { $skipped++; continue; }
            try {
                if (!empty($r['_delete'])) {
                    $db->prepare("DELETE FROM $entity WHERE uuid=?")->execute([(string)($r['uuid'] ?? '')]);
                    log_sync($db, $entity, (string)($r['uuid'] ?? ''), 'delete', 'synced', $idem);
                    $applied++;
                    continue;
                }
                // Portable upsert by uuid (works on MySQL and SQLite): never
                // overwrite stock blindly — stock is only changed by sale/purchase deltas.
                $exists = $db->prepare("SELECT id, updated_at FROM $entity WHERE uuid = ?");
                $exists->execute([(string)($r['uuid'] ?? '')]);
                $row = $exists->fetch();
                // Conflict rule: the server's newer updated_at wins. If the
                // incoming record carries a parseable updated_at older than
                // the server's, skip the overwrite and report a conflict.
                // Records without a parseable updated_at apply as before.
                if ($row && !empty($r['updated_at'])) {
                    $incomingTs = strtotime((string)$r['updated_at']);
                    $serverTs = !empty($row['updated_at']) ? strtotime((string)$row['updated_at']) : false;
                    if ($incomingTs !== false && $serverTs !== false && $serverTs > $incomingTs) {
                        $conflicts[] = ['entity' => $entity, 'uuid' => (string)($r['uuid'] ?? '')];
                        $skipped++;
                        log_sync($db, $entity, (string)($r['uuid'] ?? ''), 'push', 'conflict', $idem);
                        continue;
                    }
                }
                if ($entity === 'products') {
                    // An offline product may point at a category that was itself
                    // created offline and not synced yet — keep the product, drop the link.
                    $catId = (int)($r['category_id'] ?? 0) ?: null;
                    if ($catId) {
                        $c = $db->prepare("SELECT id FROM categories WHERE id = ?");
                        $c->execute([$catId]);
                        if (!$c->fetch()) { $catId = null; }
                    }
                    if ($row) {
                        $db->prepare("UPDATE products SET name=?, sku=?, category_id=?, purchase_price=?, sale_price=?, unit=?, min_stock=?, updated_at=? WHERE uuid=?")
                           ->execute([$r['name'], $r['sku'] ?? null, $catId, $r['purchase_price'] ?? 0, $r['sale_price'] ?? 0, $r['unit'] ?? 'Piece', $r['min_stock'] ?? 5, now_ts(), $r['uuid']]);
                    } else {
                        // INSERT path only: a duplicate SKU (an offline
                        // product whose SKU already exists on the server)
                        // can never land as-is. Retry with a suffixed SKU
                        // (-2, -3, ...) so the product lands instead of
                        // being swallowed, and report the rename to the
                        // client. The UPDATE path above never renames.
                        $baseSku = $r['sku'] ?? null;
                        $inserted = false;
                        for ($attempt = 0; $attempt < 10 && !$inserted; $attempt++) {
                            $trySku = $attempt === 0 ? $baseSku : $baseSku . '-' . ($attempt + 1);
                            try {
                                $db->prepare("INSERT INTO products (uuid, name, sku, category_id, purchase_price, sale_price, quantity, unit, min_stock, sync_status) VALUES (?,?,?,?,?,?,?,?,?, 'synced')")
                                   ->execute([$r['uuid'], $r['name'], $trySku, $catId, $r['purchase_price'] ?? 0, $r['sale_price'] ?? 0, $r['quantity'] ?? 0, $r['unit'] ?? 'Piece', $r['min_stock'] ?? 5]);
                                $inserted = true;
                                if ($attempt > 0) {
                                    $renamed[] = ['uuid' => (string)($r['uuid'] ?? ''), 'old_sku' => (string)$baseSku, 'new_sku' => (string)$trySku];
                                }
                            } catch (Throwable $ie) {
                                $iem = $ie->getMessage();
                                // Only a duplicate-SKU error retries with a
                                // suffix (MySQL 1062 / SQLite 19, both
                                // SQLSTATE 23000 mentioning products.sku).
                                // Any other error falls through to the
                                // per-record failure handling below.
                                if (strpos($iem, '23000') === false || strpos($iem, 'products.sku') === false) { throw $ie; }
                                if ($attempt === 9) { throw $ie; }
                            }
                        }
                    }
                } elseif ($entity === 'categories') {
                    if ($row) {
                        $db->prepare("UPDATE categories SET name=?, updated_at=? WHERE uuid=?")
                           ->execute([$r['name'], now_ts(), $r['uuid']]);
                    } else {
                        $db->prepare("INSERT INTO categories (uuid, name) VALUES (?,?)")
                           ->execute([$r['uuid'], $r['name']]);
                    }
                } elseif ($entity === 'customers' || $entity === 'suppliers') {
                    if ($row) {
                        $db->prepare("UPDATE $entity SET name=?, phone=?, address=?, updated_at=? WHERE uuid=?")
                           ->execute([$r['name'], $r['phone'] ?? '', $r['address'] ?? '', now_ts(), $r['uuid']]);
                    } else {
                        $db->prepare("INSERT INTO $entity (uuid, name, phone, address, sync_status) VALUES (?,?,?,?, 'synced')")
                           ->execute([$r['uuid'], $r['name'], $r['phone'] ?? '', $r['address'] ?? '']);
                    }
                } elseif ($entity === 'expenses') {
                    if ($row) {
                        $db->prepare("UPDATE expenses SET category=?, amount=?, expense_date=?, note=?, updated_at=? WHERE uuid=?")
                           ->execute([$r['category'], $r['amount'] ?? 0, $r['expense_date'] ?? today(), $r['note'] ?? '', now_ts(), $r['uuid']]);
                    } else {
                        $db->prepare("INSERT INTO expenses (uuid, category, amount, expense_date, note, sync_status) VALUES (?,?,?,?,?, 'synced')")
                           ->execute([$r['uuid'], $r['category'], $r['amount'] ?? 0, $r['expense_date'] ?? today(), $r['note'] ?? '']);
                    }
                }
                log_sync($db, $entity, (string)($r['uuid'] ?? ''), 'push', 'synced', $idem);
                $applied++;
            } catch (Throwable $e) {
                log_sync($db, $entity, (string)($r['uuid'] ?? ''), 'push', 'failed', $idem, $e->getMessage());
                // Report the failure to the client instead of silently
                // dropping the record: the client must NOT mark this queue
                // item synced, or the data is lost without a trace.
                $failed[] = ['entity' => $entity, 'uuid' => (string)($r['uuid'] ?? ''), 'error' => $e->getMessage()];
            }
        }
        api_out(['ok' => true, 'applied' => $applied, 'skipped' => $skipped, 'conflicts' => $conflicts, 'failed' => $failed, 'renamed' => $renamed]);
    }
    if ($action === 'csrf_token') {
        // GET, session-authenticated: returns a fresh CSRF token so sync.js
        // can push after a long offline stretch (the page's token may be
        // stale if the session rotated). 401 when the session is gone.
        api_out(['ok' => true, 'csrf' => csrf_token()]);
    }
    if ($action === 'sync_pull') {
        $since = $_GET['since'] ?? '2000-01-01 00:00:00';
        $out = [];
        foreach (['products','categories','customers','suppliers','expenses'] as $t) {
            $s = $db->prepare("SELECT * FROM $t WHERE updated_at > ? ORDER BY updated_at LIMIT 200");
            $s->execute([$since]);
            $out[$t] = $s->fetchAll();
        }
        api_out(['ok' => true, 'server_time' => now_ts(), 'changes' => $out]);
    }
    api_err('Unknown action', 404);
} catch (Throwable $e) {
    api_err($e->getMessage(), 500);
}

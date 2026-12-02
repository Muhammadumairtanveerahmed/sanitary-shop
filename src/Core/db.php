<?php
function db_connect(array $cfg): PDO {
    $driver = $cfg['driver'];
    try {
        if ($driver === 'mysql') {
            $m = $cfg['mysql'];
            $dsn = "mysql:host={$m['host']};port={$m['port']};dbname={$m['name']};charset={$m['charset']}";
            $pdo = new PDO($dsn, $m['user'], $m['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            return $pdo;
        }
        throw new RuntimeException('sqlite fallback');
    } catch (Throwable $e) {
        // Fallback: local SQLite so the app works fully offline.
        $pdo = new PDO('sqlite:' . $cfg['sqlite_path'], null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }
}
function db_driver(PDO $db): string { return $db->getAttribute(PDO::ATTR_DRIVER_NAME); }

function db_init(PDO $db, array $cfg): void {
    $isMysql = db_driver($db) === 'mysql';
    $auto = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $uuidCol = "uuid CHAR(36) NOT NULL";
    $ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP";
    $sql = [];
    $sql[] = "CREATE TABLE IF NOT EXISTS users (id $auto, $uuidCol, username VARCHAR(100) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'admin', is_active TINYINT(1) NOT NULL DEFAULT 1, must_change_password TINYINT(1) NOT NULL DEFAULT 1, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS categories (id $auto, $uuidCol, name VARCHAR(150) NOT NULL UNIQUE, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS products (id $auto, $uuidCol, name VARCHAR(200) NOT NULL, sku VARCHAR(100) UNIQUE, category_id INTEGER, purchase_price DECIMAL(12,2) NOT NULL DEFAULT 0, sale_price DECIMAL(12,2) NOT NULL DEFAULT 0, quantity INTEGER NOT NULL DEFAULT 0, unit VARCHAR(30) NOT NULL DEFAULT 'Piece', min_stock INTEGER NOT NULL DEFAULT 5, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS customers (id $auto, $uuidCol, name VARCHAR(200) NOT NULL, phone VARCHAR(50), address TEXT, balance DECIMAL(12,2) NOT NULL DEFAULT 0, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS suppliers (id $auto, $uuidCol, name VARCHAR(200) NOT NULL, phone VARCHAR(50), address TEXT, balance DECIMAL(12,2) NOT NULL DEFAULT 0, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS sales (id $auto, $uuidCol, invoice_no VARCHAR(50) NOT NULL UNIQUE, customer_id INTEGER, sale_date DATE NOT NULL, subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, discount DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL DEFAULT 0, payment_method VARCHAR(30) NOT NULL DEFAULT 'Cash', sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', idempotency_key VARCHAR(100) UNIQUE, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS sale_items (id $auto, $uuidCol, sale_id INTEGER NOT NULL, product_id INTEGER NOT NULL, product_name VARCHAR(200) NOT NULL, qty INTEGER NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS purchases (id $auto, $uuidCol, invoice_no VARCHAR(50) NOT NULL UNIQUE, supplier_id INTEGER, purchase_date DATE NOT NULL, total DECIMAL(12,2) NOT NULL DEFAULT 0, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', idempotency_key VARCHAR(100) UNIQUE, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS purchase_items (id $auto, $uuidCol, purchase_id INTEGER NOT NULL, product_id INTEGER NOT NULL, product_name VARCHAR(200) NOT NULL, qty INTEGER NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS expenses (id $auto, $uuidCol, category VARCHAR(100) NOT NULL, amount DECIMAL(12,2) NOT NULL DEFAULT 0, expense_date DATE NOT NULL, note TEXT, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS payments (id $auto, $uuidCol, party_type VARCHAR(20) NOT NULL, party_id INTEGER NOT NULL, amount DECIMAL(12,2) NOT NULL DEFAULT 0, payment_date DATE NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', note TEXT, sync_status VARCHAR(20) NOT NULL DEFAULT 'synced', $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS stock_movements (id $auto, $uuidCol, product_id INTEGER NOT NULL, qty_change INTEGER NOT NULL, reason VARCHAR(50) NOT NULL, ref_type VARCHAR(30), ref_id INTEGER, movement_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, $ts)";
    $sql[] = "CREATE TABLE IF NOT EXISTS sync_logs (id $auto, $uuidCol, entity VARCHAR(50) NOT NULL, record_uuid CHAR(36), action VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', idempotency_key VARCHAR(100) UNIQUE, error TEXT, $ts)";
    foreach ($sql as $q) { $db->exec($q); }
    // Indexes (best effort; ignore duplicates on MySQL)
    foreach ([
        "CREATE INDEX idx_products_sku ON products(sku)",
        "CREATE INDEX idx_products_category ON products(category_id)",
        "CREATE INDEX idx_sales_date ON sales(sale_date)",
        "CREATE INDEX idx_purchases_date ON purchases(purchase_date)",
        "CREATE INDEX idx_expenses_date ON expenses(expense_date)",
        "CREATE INDEX idx_stock_product ON stock_movements(product_id)",
    ] as $q) { try { $db->exec($q); } catch (Throwable $e) { /* already exists */ } }
    // Seed admin
    $count = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        $db->prepare("INSERT INTO users (uuid, username, password_hash, role, must_change_password) VALUES (?,?,?,?,?)")
           ->execute([uuid(), $cfg['admin_username'], password_hash($cfg['admin_password'], PASSWORD_DEFAULT), 'admin', 1]);
    }
    // Seed categories
    $cats = ['Pipes','Taps and Faucets','Wash Basins','Toilets and Commodes','Showers','Bathroom Accessories','Water Tanks','Fittings and Accessories'];
    foreach ($cats as $c) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM categories WHERE name = ?");
        $stmt->execute([$c]);
        if ((int)$stmt->fetchColumn() === 0) {
            $db->prepare("INSERT INTO categories (uuid, name) VALUES (?,?)")->execute([uuid(), $c]);
        }
    }
    // Seed demo products only on first run
    if ((int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn() === 0) {
        $catId = function (string $name) use ($db): ?int {
            $s = $db->prepare("SELECT id FROM categories WHERE name = ?");
            $s->execute([$name]); $r = $s->fetch(); return $r ? (int)$r['id'] : null;
        };
        $demo = [
            ['Ceramic Basin', 'BSN-001', 'Wash Basins', 6200, 8500, 12, 'Piece', 3],
            ['Commode Set', 'COM-001', 'Toilets and Commodes', 14200, 18500, 8, 'Piece', 2],
            ['Kitchen Sink Steel', 'SNK-001', 'Wash Basins', 9400, 12500, 10, 'Piece', 3],
            ['PVC Pipe 4 inch (10 ft)', 'PIP-001', 'Pipes', 700, 950, 60, 'Piece', 10],
            ['Tap / Mixer', 'TAP-001', 'Taps and Faucets', 2300, 3200, 25, 'Piece', 5],
            ['Shower Set', 'SHW-001', 'Showers', 4900, 6800, 15, 'Piece', 3],
            ['Water Tank 500 L', 'TNK-001', 'Water Tanks', 9500, 12500, 6, 'Piece', 2],
            ['Angle Valve', 'FIT-001', 'Fittings and Accessories', 450, 650, 80, 'Piece', 10],
        ];
        $ins = $db->prepare("INSERT INTO products (uuid, name, sku, category_id, purchase_price, sale_price, quantity, unit, min_stock) VALUES (?,?,?,?,?,?,?,?,?)");
        foreach ($demo as $d) { $ins->execute([uuid(), $d[0], $d[1], $catId($d[2]), $d[3], $d[4], $d[5], $d[6], $d[7]]); }
        $db->prepare("INSERT INTO customers (uuid, name, phone, address) VALUES (?,?,?,?)")->execute([uuid(), 'Walk-in Customer', '', '']);
        $db->prepare("INSERT INTO suppliers (uuid, name, phone, address) VALUES (?,?,?,?)")->execute([uuid(), 'Al-Habib Traders', '0300-0000000', '']);
    }
}

function record_stock_movement(PDO $db, int $productId, int $qtyChange, string $reason, ?string $refType, ?int $refId): void {
    $db->prepare("INSERT INTO stock_movements (uuid, product_id, qty_change, reason, ref_type, ref_id) VALUES (?,?,?,?,?,?)")
       ->execute([uuid(), $productId, $qtyChange, $reason, $refType, $refId]);
}
function log_sync(PDO $db, string $entity, ?string $recordUuid, string $action, string $status, string $idem, ?string $error = null): void {
    try {
        if (db_driver($db) === 'mysql') {
            $db->prepare("INSERT INTO sync_logs (uuid, entity, record_uuid, action, status, idempotency_key, error) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status), error=VALUES(error)")
               ->execute([uuid(), $entity, $recordUuid, $action, $status, $idem, $error]);
        } else {
            $db->prepare("INSERT OR IGNORE INTO sync_logs (uuid, entity, record_uuid, action, status, idempotency_key, error) VALUES (?,?,?,?,?,?,?)")
               ->execute([uuid(), $entity, $recordUuid, $action, $status, $idem, $error]);
            $db->prepare("UPDATE sync_logs SET status=?, error=? WHERE idempotency_key=?")->execute([$status, $error, $idem]);
        }
    } catch (Throwable $e) { /* sync logging must never break a sale */ }
}

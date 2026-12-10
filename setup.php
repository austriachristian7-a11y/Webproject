<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (!filter_var(project_env('SETUP_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    exit('Not found');
}

try {
    $server = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    $statements = [
        "CREATE TABLE IF NOT EXISTS users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'Customer', totp_secret VARCHAR(64) DEFAULT NULL, totp_enabled TINYINT(1) NOT NULL DEFAULT 0, session_version INT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS products (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, sku VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(160) NOT NULL, category VARCHAR(80) NOT NULL, description TEXT NOT NULL, icon VARCHAR(20) NOT NULL DEFAULT '📦', image_path VARCHAR(255) DEFAULT NULL, price DECIMAL(10,2) NOT NULL, old_price DECIMAL(10,2) DEFAULT NULL, stock INT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS shop_categories (name VARCHAR(80) PRIMARY KEY, image_path VARCHAR(255) DEFAULT NULL) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS store_settings (id TINYINT UNSIGNED PRIMARY KEY, banner_path VARCHAR(255) DEFAULT NULL) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS store_banners (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, image_path VARCHAR(255) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS login_attempts (lookup_hash CHAR(64) PRIMARY KEY, failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, last_failed DATETIME NOT NULL, locked_until DATETIME DEFAULT NULL) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS activity_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id INT UNSIGNED DEFAULT NULL, actor_name VARCHAR(120) NOT NULL, actor_role VARCHAR(20) NOT NULL, action VARCHAR(80) NOT NULL, entity VARCHAR(80) NOT NULL, entity_id VARCHAR(80) DEFAULT NULL, details VARCHAR(255) NOT NULL DEFAULT '', ip_address VARCHAR(45) DEFAULT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_activity_created (created_at), INDEX idx_activity_actor (actor_id)) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS orders (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, total DECIMAL(10,2) NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'Processing', billing_name VARCHAR(120) NOT NULL DEFAULT '', billing_email VARCHAR(190) NOT NULL DEFAULT '', billing_address TEXT NOT NULL, payment_method VARCHAR(40) NOT NULL DEFAULT 'Not recorded', payment_status VARCHAR(32) NOT NULL DEFAULT 'Not recorded', paid_at DATETIME DEFAULT NULL, stock_released TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS addresses (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, full_name VARCHAR(120) NOT NULL, mobile_number VARCHAR(16) NOT NULL, street VARCHAR(180) NOT NULL, barangay VARCHAR(100) NOT NULL, city VARCHAR(100) NOT NULL, province VARCHAR(100) NOT NULL, postal_code VARCHAR(10) NOT NULL, landmark VARCHAR(255) NOT NULL DEFAULT '', label VARCHAR(20) NOT NULL DEFAULT 'Home', is_default TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_addresses_user (user_id), CONSTRAINT fk_address_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS email_change_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,old_email VARCHAR(190) NOT NULL,new_email VARCHAR(190) NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,confirmed_at DATETIME DEFAULT NULL,undo_token_hash CHAR(64) DEFAULT NULL UNIQUE,undo_expires_at DATETIME DEFAULT NULL,undone_at DATETIME DEFAULT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_email_change_user (user_id),CONSTRAINT fk_email_change_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS password_reset_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,used_at DATETIME DEFAULT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_password_reset_user (user_id),CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS order_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, product_name VARCHAR(160) NOT NULL, quantity INT UNSIGNED NOT NULL, unit_price DECIMAL(10,2) NOT NULL, CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE, CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id)) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS payment_settings (id TINYINT UNSIGNED PRIMARY KEY, bank_name VARCHAR(120) NOT NULL DEFAULT '', bank_account_name VARCHAR(120) NOT NULL DEFAULT '', bank_account_number VARCHAR(80) NOT NULL DEFAULT '', gcash_name VARCHAR(120) NOT NULL DEFAULT '', gcash_number VARCHAR(40) NOT NULL DEFAULT '', gcash_qr VARCHAR(255) DEFAULT NULL, maya_name VARCHAR(120) NOT NULL DEFAULT '', maya_number VARCHAR(40) NOT NULL DEFAULT '', maya_qr VARCHAR(255) DEFAULT NULL) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS payment_submissions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL UNIQUE, method VARCHAR(40) NOT NULL, reference_number VARCHAR(120) NOT NULL, amount_paid DECIMAL(10,2) NOT NULL, payment_date DATETIME NOT NULL, proof_path VARCHAR(255) NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', duplicate_reference TINYINT(1) NOT NULL DEFAULT 0, submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, verified_by INT UNSIGNED DEFAULT NULL, verified_at DATETIME DEFAULT NULL, rejection_reason VARCHAR(255) DEFAULT NULL, INDEX idx_payment_review (verified_at, submitted_at), INDEX idx_payment_reference (reference_number), CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS appointments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, service VARCHAR(80) NOT NULL, service_mode ENUM('Walk-in','Home Service') NOT NULL DEFAULT 'Home Service', visit_date DATE NOT NULL, visit_time TIME NOT NULL, address VARCHAR(255) NOT NULL, status ENUM('Pending','Confirmed','Cancelled','Completed') NOT NULL DEFAULT 'Pending', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_appointments_user FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB"
    ];
    foreach ($statements as $sql) $pdo->exec($sql);
    $pdo->exec('INSERT IGNORE INTO payment_settings(id) VALUES(1)');

    $userRoleColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
    if ($userRoleColumn && str_starts_with(strtolower((string) $userRoleColumn['Type']), 'enum(')) $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL DEFAULT 'Customer'");
    $userColumns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('totp_secret', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD totp_secret VARCHAR(64) DEFAULT NULL');
    if (!in_array('totp_enabled', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD totp_enabled TINYINT(1) NOT NULL DEFAULT 0');
    if (!in_array('session_version', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD session_version INT UNSIGNED NOT NULL DEFAULT 0');
    $pdo->exec("UPDATE users SET role='Owner' WHERE role='admin'");
    $pdo->exec("UPDATE users SET role='Customer' WHERE role='user'");

    $orderColumns = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    $orderMigrations = [
        'billing_name' => "ALTER TABLE orders ADD billing_name VARCHAR(120) NOT NULL DEFAULT '' AFTER status",
        'billing_email' => "ALTER TABLE orders ADD billing_email VARCHAR(190) NOT NULL DEFAULT '' AFTER billing_name",
        'billing_address' => "ALTER TABLE orders ADD billing_address VARCHAR(255) NOT NULL DEFAULT '' AFTER billing_email",
        'payment_method' => "ALTER TABLE orders ADD payment_method VARCHAR(40) NOT NULL DEFAULT 'Not recorded' AFTER billing_address",
        'payment_status' => "ALTER TABLE orders ADD payment_status VARCHAR(20) NOT NULL DEFAULT 'Not recorded' AFTER payment_method",
        'paid_at' => "ALTER TABLE orders ADD paid_at DATETIME DEFAULT NULL AFTER payment_status"
    ];
    foreach ($orderMigrations as $column => $sql) if (!in_array($column, $orderColumns, true)) $pdo->exec($sql);
    $billingAddressColumn=$pdo->query("SHOW COLUMNS FROM orders LIKE 'billing_address'")->fetch(PDO::FETCH_ASSOC);
    if($billingAddressColumn && stripos((string)$billingAddressColumn['Type'],'text')===false)$pdo->exec('ALTER TABLE orders MODIFY billing_address TEXT NOT NULL');
    $statusColumn=$pdo->query("SHOW COLUMNS FROM orders LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
    if($statusColumn && str_starts_with(strtolower((string)$statusColumn['Type']),'enum('))$pdo->exec("ALTER TABLE orders MODIFY status VARCHAR(32) NOT NULL DEFAULT 'Processing'");
    $paymentStatusColumn=$pdo->query("SHOW COLUMNS FROM orders LIKE 'payment_status'")->fetch(PDO::FETCH_ASSOC);
    if($paymentStatusColumn && preg_match('/^varchar\((\d+)\)/i',(string)$paymentStatusColumn['Type'],$match) && (int)$match[1]<32)$pdo->exec("ALTER TABLE orders MODIFY payment_status VARCHAR(32) NOT NULL DEFAULT 'Not recorded'");
    $pdo->exec("UPDATE orders o LEFT JOIN payment_submissions p ON p.order_id=o.id SET o.paid_at=COALESCE(p.verified_at,o.created_at) WHERE o.payment_status='Paid' AND o.paid_at IS NULL");

    $appointmentColumns = $pdo->query('SHOW COLUMNS FROM appointments')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('service_mode', $appointmentColumns, true)) $pdo->exec("ALTER TABLE appointments ADD service_mode ENUM('Walk-in','Home Service') NOT NULL DEFAULT 'Home Service' AFTER service");

    $columns = $pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('image_path', $columns, true)) $pdo->exec('ALTER TABLE products ADD image_path VARCHAR(255) DEFAULT NULL AFTER icon');
    if (!in_array('old_price', $columns, true)) $pdo->exec('ALTER TABLE products ADD old_price DECIMAL(10,2) DEFAULT NULL AFTER price');

    $bootstrapPassword = null;
    if (!(int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='Owner'")->fetchColumn()) {
        $bootstrapPassword = bin2hex(random_bytes(16));
        $userStmt = $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)');
        $userStmt->execute(['Store Owner','owner@northstar.local',password_hash($bootstrapPassword, PASSWORD_DEFAULT),'Owner']);
    }

    $products = [
        ['NS-101','Everyday Surface Cleaner','Cleaning','Plant-based, streak-free cleaner for daily use.','🧴',12.99,42],
    ];
    $productStmt = $pdo->prepare('INSERT IGNORE INTO products (sku,name,category,description,icon,price,stock) VALUES (?,?,?,?,?,?,?)');
    foreach ($products as $product) $productStmt->execute($product);

    $retiredSkus = ['NS-102','NS-103','NS-104','NS-105','NS-106'];
    $retireProducts = $pdo->prepare('UPDATE products SET active=0 WHERE sku=?');
    foreach ($retiredSkus as $sku) $retireProducts->execute([$sku]);

    $pdo->exec('INSERT IGNORE INTO shop_categories (name) SELECT DISTINCT category FROM products WHERE active=1');
    $pdo->exec('INSERT IGNORE INTO store_settings (id) VALUES (1)');

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Northstar setup</title><style>body{font:16px Arial;max-width:680px;margin:60px auto;line-height:1.6;color:#203044}code{background:#eef2f7;padding:3px 6px;border-radius:4px}</style><h1>Northstar database is ready</h1>';
    if ($bootstrapPassword !== null) echo '<p>A one-time Owner account was created. Save this password now; it will not be shown again.</p><p>Email: <code>owner@northstar.local</code><br>Password: <code>' . htmlspecialchars($bootstrapPassword, ENT_QUOTES, 'UTF-8') . '</code></p>';
    else echo '<p>Your existing Owner account was kept. No password was changed.</p>';
    echo '<p>Return to <a href="index.php">the app</a>. Remove or restrict <code>setup.php</code> after setup.</p>';
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Setup failed. Check that XAMPP MySQL is running and config.php matches your MySQL credentials. Details: ' . $error->getMessage();
}

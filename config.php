<?php
declare(strict_types=1);

// Load local development settings from .env. Hosting environment variables take precedence.
function load_project_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (str_starts_with($line, 'export ')) $line = substr($line, 7);
        if (!str_contains($line, '=')) continue;
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name === '' || getenv($name) !== false) continue;
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'"))))
            $value = substr($value, 1, -1);
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
    }
}

function project_env(string $name, string $default = ''): string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

load_project_env(__DIR__ . '/.env');

foreach ([
    'DB_HOST' => project_env('DB_HOST', '127.0.0.1'),
    'DB_PORT' => (int) project_env('DB_PORT', '3306'),
    'DB_NAME' => project_env('DB_NAME', 'northstar_store'),
    'DB_USER' => project_env('DB_USER', 'root'),
    'DB_PASS' => project_env('DB_PASS'),
    'MAIL_HOST' => project_env('MAIL_HOST', 'smtp.gmail.com'),
    'MAIL_PORT' => (int) project_env('MAIL_PORT', '587'),
    'MAIL_USERNAME' => project_env('MAIL_USERNAME'),
    'MAIL_PASSWORD' => project_env('MAIL_PASSWORD'),
    'MAIL_FROM_ADDRESS' => project_env('MAIL_FROM_ADDRESS'),
    'MAIL_FROM_NAME' => project_env('MAIL_FROM_NAME', 'Core Components'),
    'APP_BASE_URL' => project_env('APP_BASE_URL', 'http://localhost/ServiceStore'),
] as $name => $value) {
    if (!defined($name)) define($name, $value);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    // Add the optional sale reference price to existing databases on first use.
    $productColumns = $pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('old_price', $productColumns, true)) {
        $pdo->exec('ALTER TABLE products ADD old_price DECIMAL(10,2) DEFAULT NULL AFTER price');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS store_banners (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, image_path VARCHAR(255) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $legacyBanner = $pdo->query('SELECT banner_path FROM store_settings WHERE id=1')->fetchColumn();
    if ((int) $pdo->query('SELECT COUNT(*) FROM store_banners')->fetchColumn() === 0) {
        if (is_string($legacyBanner) && $legacyBanner !== '') {
            $stmt = $pdo->prepare('INSERT INTO store_banners(image_path) VALUES(?)');
            $stmt->execute([$legacyBanner]);
        }
    }
    if (is_string($legacyBanner) && $legacyBanner !== '')
        $pdo->exec('UPDATE store_settings SET banner_path=NULL WHERE id=1');
    $roleColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleColumn && str_starts_with(strtolower((string) $roleColumn['Type']), 'enum('))
        $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL DEFAULT 'Customer'");
    $userColumns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('totp_secret', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD totp_secret VARCHAR(64) DEFAULT NULL');
    if (!in_array('totp_enabled', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD totp_enabled TINYINT(1) NOT NULL DEFAULT 0');
    if (!in_array('session_version', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD session_version INT UNSIGNED NOT NULL DEFAULT 0');
    if (!in_array('permissions_customized', $userColumns, true)) $pdo->exec('ALTER TABLE users ADD permissions_customized TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_permissions (user_id INT UNSIGNED NOT NULL, permission VARCHAR(60) NOT NULL, PRIMARY KEY(user_id,permission), CONSTRAINT fk_user_permissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("UPDATE users SET role='Owner' WHERE role='admin'");
    $pdo->exec("UPDATE users SET role='Customer' WHERE role='user'");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (lookup_hash CHAR(64) PRIMARY KEY, failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, last_failed DATETIME NOT NULL, locked_until DATETIME DEFAULT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id INT UNSIGNED DEFAULT NULL, actor_name VARCHAR(120) NOT NULL, actor_role VARCHAR(20) NOT NULL, action VARCHAR(80) NOT NULL, entity VARCHAR(80) NOT NULL, entity_id VARCHAR(80) DEFAULT NULL, details VARCHAR(255) NOT NULL DEFAULT '', ip_address VARCHAR(45) DEFAULT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_activity_created (created_at), INDEX idx_activity_actor (actor_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_settings (id TINYINT UNSIGNED PRIMARY KEY, bank_name VARCHAR(120) NOT NULL DEFAULT '', bank_account_name VARCHAR(120) NOT NULL DEFAULT '', bank_account_number VARCHAR(80) NOT NULL DEFAULT '', gcash_name VARCHAR(120) NOT NULL DEFAULT '', gcash_number VARCHAR(40) NOT NULL DEFAULT '', gcash_qr VARCHAR(255) DEFAULT NULL, maya_name VARCHAR(120) NOT NULL DEFAULT '', maya_number VARCHAR(40) NOT NULL DEFAULT '', maya_qr VARCHAR(255) DEFAULT NULL) ENGINE=InnoDB");
    $pdo->exec('INSERT IGNORE INTO payment_settings(id) VALUES(1)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_submissions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL UNIQUE, method VARCHAR(40) NOT NULL, reference_number VARCHAR(120) NOT NULL, amount_paid DECIMAL(10,2) NOT NULL, payment_date DATETIME NOT NULL, proof_path VARCHAR(255) NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', duplicate_reference TINYINT(1) NOT NULL DEFAULT 0, submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, verified_by INT UNSIGNED DEFAULT NULL, verified_at DATETIME DEFAULT NULL, rejection_reason VARCHAR(255) DEFAULT NULL, INDEX idx_payment_review (verified_at, submitted_at), INDEX idx_payment_reference (reference_number), CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS addresses (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, full_name VARCHAR(120) NOT NULL, mobile_number VARCHAR(16) NOT NULL, street VARCHAR(180) NOT NULL, barangay VARCHAR(100) NOT NULL, city VARCHAR(100) NOT NULL, province VARCHAR(100) NOT NULL, postal_code VARCHAR(10) NOT NULL, landmark VARCHAR(255) NOT NULL DEFAULT '', label VARCHAR(20) NOT NULL DEFAULT 'Home', is_default TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_addresses_user (user_id), CONSTRAINT fk_address_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_change_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,old_email VARCHAR(190) NOT NULL,new_email VARCHAR(190) NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,confirmed_at DATETIME DEFAULT NULL,undo_token_hash CHAR(64) DEFAULT NULL UNIQUE,undo_expires_at DATETIME DEFAULT NULL,undone_at DATETIME DEFAULT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_email_change_user (user_id),CONSTRAINT fk_email_change_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,used_at DATETIME DEFAULT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_password_reset_user (user_id),CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $orderColumns = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('stock_released', $orderColumns, true)) $pdo->exec('ALTER TABLE orders ADD stock_released TINYINT(1) NOT NULL DEFAULT 0');
    $orderStatus = $pdo->query("SHOW COLUMNS FROM orders LIKE 'status'")->fetch();
    if ($orderStatus && str_starts_with(strtolower((string) $orderStatus['Type']), 'enum(')) $pdo->exec("ALTER TABLE orders MODIFY status VARCHAR(32) NOT NULL DEFAULT 'Processing'");
    $billingAddressColumn=$pdo->query("SHOW COLUMNS FROM orders LIKE 'billing_address'")->fetch();
    if($billingAddressColumn && stripos((string)$billingAddressColumn['Type'],'text')===false)$pdo->exec("ALTER TABLE orders MODIFY billing_address TEXT NOT NULL");
    $paymentStatusColumn=$pdo->query("SHOW COLUMNS FROM orders LIKE 'payment_status'")->fetch();
    if($paymentStatusColumn && preg_match('/^varchar\((\d+)\)/i',(string)$paymentStatusColumn['Type'],$match) && (int)$match[1]<32)$pdo->exec("ALTER TABLE orders MODIFY payment_status VARCHAR(32) NOT NULL DEFAULT 'Not recorded'");
    $orderColumns = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('paid_at', $orderColumns, true)) $pdo->exec('ALTER TABLE orders ADD paid_at DATETIME DEFAULT NULL AFTER payment_status');
    // Backfill existing paid orders with the payment review time where available.
    $pdo->exec("UPDATE orders o LEFT JOIN payment_submissions p ON p.order_id=o.id SET o.paid_at=COALESCE(p.verified_at,o.created_at) WHERE o.payment_status='Paid' AND o.paid_at IS NULL");
    return $pdo;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_data(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : $_POST;
}

function current_user(): ?array
{
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) return null;
    $user = $_SESSION['user'];
    if (($user['role'] ?? '') === 'admin') $user['role'] = 'Owner';
    if (($user['role'] ?? '') === 'user') $user['role'] = 'Customer';
    $_SESSION['user'] = $user;
    return $user;
}

function is_admin_role(string $role): bool
{
    return in_array($role, ['Owner','Manager','Staff','admin'], true);
}

function session_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']))
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function enforce_session_timeout(): void
{
    session_csrf_token();
    if (!isset($_SESSION['user'])) return;
    $now = time();
    $lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
    if ($now - $lastActivity > 1800) {
        $_SESSION = ['csrf_token' => bin2hex(random_bytes(32))];
        session_regenerate_id(true);
        return;
    }
    if ($now - (int) ($_SESSION['session_rotated_at'] ?? $now) > 900) {
        session_regenerate_id(true);
        $_SESSION['session_rotated_at'] = $now;
    }
    $_SESSION['last_activity'] = $now;
}

function set_authenticated_user(array $user): string
{
    session_regenerate_id(true);
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_since']);
    unset($user['password_hash'], $user['totp_secret'], $user['totp_enabled']);
    $_SESSION['user'] = $user;
    $_SESSION['last_activity'] = time();
    $_SESSION['session_rotated_at'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if ($provided === '' || $expected === '' || !hash_equals($expected, $provided))
        json_response(['error' => 'Your security token expired. Refresh the page and try again.'], 419);
}

function require_user(): array
{
    $user = refresh_session_user(db());
    if (!$user) json_response(['error' => 'Please sign in again. Your session may have expired.', 'csrf_token' => session_csrf_token()], 401);
    return $user;
}

function refresh_session_user(PDO $pdo): ?array
{
    $user = current_user();
    if (!$user) return null;
    $stmt = $pdo->prepare('SELECT name,email,role,session_version,permissions_customized FROM users WHERE id=?');
    $stmt->execute([(int) $user['id']]);
    $fresh = $stmt->fetch();
    if (!$fresh) {
        $_SESSION = ['csrf_token' => bin2hex(random_bytes(32))];
        session_regenerate_id(true);
        return null;
    }
    if ((int) ($user['session_version'] ?? 0) !== (int) $fresh['session_version']) {
        $_SESSION = ['csrf_token' => bin2hex(random_bytes(32))];
        session_regenerate_id(true);
        return null;
    }
    $_SESSION['user']['name'] = (string) $fresh['name'];
    $_SESSION['user']['email'] = (string) $fresh['email'];
    $_SESSION['user']['role'] = ($fresh['role'] === 'admin' ? 'Owner' : ($fresh['role'] === 'user' ? 'Customer' : (string) $fresh['role']));
    $_SESSION['user']['session_version'] = (int) $fresh['session_version'];
    $_SESSION['user']['permissions_customized'] = (int) $fresh['permissions_customized'];
    $_SESSION['user']['permissions'] = [];
    if ((int) $fresh['permissions_customized'] === 1) {
        $permissionQuery = $pdo->prepare('SELECT permission FROM user_permissions WHERE user_id=?');
        $permissionQuery->execute([(int) $user['id']]);
        $_SESSION['user']['permissions'] = $permissionQuery->fetchAll(PDO::FETCH_COLUMN);
    }
    return $_SESSION['user'];
}

function require_admin(): array
{
    $user = require_user();
    if (!in_array($user['role'] ?? '', ['Owner', 'Manager', 'Staff'], true)) json_response(['error' => 'Admin access required.'], 403);
    return $user;
}

function has_permission(array $user, string $permission): bool
{
    if (($user['role'] ?? '') === 'Staff' && (int) ($user['permissions_customized'] ?? 0) === 1)
        return in_array($permission, $user['permissions'] ?? [], true);
    $permissions = [
        'Owner' => ['*'],
        'Manager' => ['dashboard.view','orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage','activity.view','security.manage'],
        'Staff' => ['dashboard.view','orders.view','orders.manage','inventory.view','inventory.manage','appointments.view','appointments.manage','security.manage']
    ];
    $role = (string) ($user['role'] ?? '');
    return in_array('*', $permissions[$role] ?? [], true) || in_array($permission, $permissions[$role] ?? [], true);
}

function require_permission(string $permission): array
{
    $user = require_admin();
    if (!has_permission($user, $permission)) json_response(['error' => 'Your account does not have permission to do that.'], 403);
    return $user;
}

function audit_activity(PDO $pdo, string $action, string $entity, int|string|null $entityId = null, string $details = ''): void
{
    $actor = current_user();
    if (!$actor || !in_array($actor['role'] ?? '', ['Owner','Manager','Staff','Customer'], true)) return;
    audit_activity_for_user($pdo,$actor,$action,$entity,$entityId,$details);
}

function audit_activity_for_user(PDO $pdo, array $actor, string $action, string $entity, int|string|null $entityId = null, string $details = ''): void
{
    $stmt = $pdo->prepare('INSERT INTO activity_log(actor_id,actor_name,actor_role,action,entity,entity_id,details,ip_address) VALUES(?,?,?,?,?,?,?,?)');
    $stmt->execute([(int) $actor['id'], clean_text($actor['name'] ?? 'Customer',120), (string) $actor['role'], clean_text($action,80), clean_text($entity,80), $entityId === null ? null : (string) $entityId, clean_text($details,255), clean_text($_SERVER['REMOTE_ADDR'] ?? '',45) ?: null]);
}

function release_order_stock(PDO $pdo, int $orderId): void
{
    $pdo->beginTransaction();
    try {
        $lock=$pdo->prepare('SELECT stock_released FROM orders WHERE id=? FOR UPDATE');$lock->execute([$orderId]);$released=$lock->fetchColumn();
        if ($released===false || (int)$released===1) { $pdo->commit(); return; }
        $items=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$items->execute([$orderId]);$restore=$pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?');
        foreach($items->fetchAll() as $item)$restore->execute([(int)$item['quantity'],(int)$item['product_id']]);
        $pdo->prepare('UPDATE orders SET stock_released=1 WHERE id=?')->execute([$orderId]);$pdo->commit();
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

function expire_rejected_payment_orders(PDO $pdo): int
{
    $ids=$pdo->query("SELECT o.id FROM orders o JOIN payment_submissions p ON p.order_id=o.id WHERE o.status='Payment rejected' AND o.stock_released=0 AND p.verified_at < DATE_SUB(NOW(),INTERVAL 24 HOUR)")->fetchAll(PDO::FETCH_COLUMN);
    $expired=0;
    foreach($ids as $id){$stmt=$pdo->prepare("UPDATE orders SET status='Cancelled',payment_status='Expired' WHERE id=? AND status='Payment rejected'");$stmt->execute([(int)$id]);if(!$stmt->rowCount())continue;release_order_stock($pdo,(int)$id);$log=$pdo->prepare("INSERT INTO activity_log(actor_id,actor_name,actor_role,action,entity,entity_id,details,ip_address) VALUES(NULL,'System','System','Expired rejected payment order','Order',?,'No corrected proof submitted within 24 hours; reserved stock returned',NULL)");$log->execute([(string)$id]);$contact=$pdo->prepare('SELECT billing_name,billing_email FROM orders WHERE id=?');$contact->execute([(int)$id]);$recipient=$contact->fetch();try{if($recipient)send_customer_notice((string)$recipient['billing_email'],'Order #'.$id.' cancelled','Hi '.$recipient['billing_name']."\r\n\r\nOrder #{$id} was cancelled because corrected payment proof was not submitted within 24 hours. Reserved stock has been returned to inventory.");}catch(Throwable $mailError){error_log('Payment expiry email failed: '.$mailError->getMessage());}$expired++;}
    return $expired;
}

function login_lookup_hash(string $kind, string $value): string
{
    return hash('sha256', $kind . ':' . strtolower(trim($value)));
}

function login_is_limited(PDO $pdo, array $hashes): bool
{
    $stmt = $pdo->prepare('SELECT locked_until FROM login_attempts WHERE lookup_hash=?');
    foreach ($hashes as $hash) {
        $stmt->execute([$hash]);
        $lockedUntil = $stmt->fetchColumn();
        if (is_string($lockedUntil) && strtotime($lockedUntil) > time()) return true;
    }
    return false;
}

function record_login_failure(PDO $pdo, array $hashes): void
{
    $select = $pdo->prepare('SELECT failed_attempts,last_failed FROM login_attempts WHERE lookup_hash=?');
    $upsert = $pdo->prepare('INSERT INTO login_attempts(lookup_hash,failed_attempts,last_failed,locked_until) VALUES(?,?,NOW(),?) ON DUPLICATE KEY UPDATE failed_attempts=VALUES(failed_attempts),last_failed=NOW(),locked_until=VALUES(locked_until)');
    foreach ($hashes as $hash) {
        $select->execute([$hash]);
        $row = $select->fetch();
        $attempts = $row && strtotime((string) $row['last_failed']) >= time() - 900 ? (int) $row['failed_attempts'] + 1 : 1;
        $lockedUntil = $attempts >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
        $upsert->execute([$hash, $attempts, $lockedUntil]);
    }
}

function clear_login_failures(PDO $pdo, array $hashes): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE lookup_hash=?');
    foreach ($hashes as $hash) $stmt->execute([$hash]);
}

function base32_encode_secret(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) $encoded .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    return $encoded;
}

function base32_decode_secret(string $secret): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
        $value = strpos($alphabet, $char);
        if ($value === false) return '';
        $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
    }
    $data = '';
    foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $data .= chr(bindec($chunk));
    return $data;
}

function verify_totp(string $secret, string $code, ?int $now = null): bool
{
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $key = base32_decode_secret($secret);
    if ($key === '') return false;
    $counter = intdiv($now ?? time(), 30);
    for ($offset = -1; $offset <= 1; $offset++) {
        $counterBytes = pack('N2', intdiv($counter + $offset, 0x100000000), ($counter + $offset) % 0x100000000);
        $hash = hash_hmac('sha1', $counterBytes, $key, true);
        $position = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$position]) & 0x7f) << 24) | ((ord($hash[$position + 1]) & 0xff) << 16) | ((ord($hash[$position + 2]) & 0xff) << 8) | (ord($hash[$position + 3]) & 0xff);
        if (hash_equals(str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT), $code)) return true;
    }
    return false;
}

function clean_text(mixed $value, int $max = 255): string
{
    return mb_substr(trim((string)$value), 0, $max);
}

function send_customer_receipt_email(array $order, array $items, string $intro): void
{
    $recipient = (string)($order['billing_email'] ?? '');
    if (MAIL_USERNAME === '' || MAIL_PASSWORD === '' || MAIL_FROM_ADDRESS === '') throw new RuntimeException('Outgoing email is not configured.');
    if (!filter_var(MAIL_FROM_ADDRESS, FILTER_VALIDATE_EMAIL) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('A valid sender or recipient email address is required.');

    $socket = @stream_socket_client('tcp://' . MAIL_HOST . ':' . MAIL_PORT, $errorCode, $errorMessage, 15);
    if (!$socket) throw new RuntimeException('Could not connect to the email server.');
    stream_set_timeout($socket, 15);
    $readResponse = static function (array $expected) use ($socket): string {
        $response = '';
        do { $line = fgets($socket, 515); if ($line === false) throw new RuntimeException('The email server did not respond.'); $response .= $line; }
        while (isset($line[3]) && $line[3] === '-');
        if (!in_array((int)substr($line, 0, 3), $expected, true)) throw new RuntimeException('The email server rejected a request.');
        return $response;
    };
    $command = static function (string $command, array $expected) use ($socket, $readResponse): string {
        if (fwrite($socket, $command . "\r\n") === false) throw new RuntimeException('Could not send email.');
        return $readResponse($expected);
    };

    try {
        $readResponse([220]); $command('EHLO localhost', [250]); $command('STARTTLS', [220]);
        if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) throw new RuntimeException('Could not secure the email connection.');
        $command('EHLO localhost', [250]); $command('AUTH LOGIN', [334]); $command(base64_encode(trim(MAIL_USERNAME)), [334]);
        $command(base64_encode(preg_replace('/\s+/', '', MAIL_PASSWORD)), [235]);
        $command('MAIL FROM:<' . MAIL_FROM_ADDRESS . '>', [250]); $command('RCPT TO:<' . $recipient . '>', [250, 251]); $command('DATA', [354]);

        $receiptNumber = 'CC-' . str_pad((string)$order['id'], 8, '0', STR_PAD_LEFT);
        $escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $paid = (string)($order['payment_status'] ?? '') === 'Paid';
        $status = $paid ? 'PAID' : 'PENDING VERIFICATION';
        $total = '₱' . number_format((float)$order['total'], 2);
        $date = date('F j, Y g:i A', strtotime((string)$order['created_at']));
        $rows = ''; $textRows = [];
        foreach ($items as $item) {
            $name = (string)$item['product_name']; $quantity = (int)$item['quantity'];
            $unit = (float)$item['unit_price']; $amount = $unit * $quantity;
            $rows .= '<tr><td style="padding:12px 10px;border-bottom:1px solid #e3e7ed;color:#202d3d">' . $escape($name) . '</td><td align="center" style="padding:12px 8px;border-bottom:1px solid #e3e7ed;color:#202d3d">' . $quantity . '</td><td align="right" style="padding:12px 8px;border-bottom:1px solid #e3e7ed;color:#202d3d">₱' . number_format($unit, 2) . '</td><td align="right" style="padding:12px 10px;border-bottom:1px solid #e3e7ed;color:#202d3d">₱' . number_format($amount, 2) . '</td></tr>';
            $textRows[] = $name . ' × ' . $quantity . ' · ' . number_format($unit, 2) . ' each · ₱' . number_format($amount, 2);
        }
        $address = trim((string)($order['billing_address'] ?? '')) ?: 'Address not provided';
        $subject = ($paid ? 'Paid receipt ' : 'Order received ') . $receiptNumber . ' — Core Components';
        $statusColor = $paid ? '#119b55' : '#cb8411';
        $html = '<!doctype html><html><body style="margin:0;padding:24px 10px;background:#f2f4f7;font-family:Arial,Helvetica,sans-serif;color:#172236"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:760px;margin:auto;background:#fff;border:1px solid #dfe4eb;border-radius:14px"><tr><td style="padding:24px 26px 16px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td width="78" valign="middle"><img src="cid:core-components-logo" width="68" height="68" alt="Core Components" style="display:block;width:68px;height:68px;object-fit:contain"></td><td valign="middle"><strong style="display:block;color:#101936;font-size:23px;letter-spacing:-.5px">CORE COMPONENTS</strong><span style="display:block;margin-top:4px;color:#4f5968;font-size:16px">Sales Receipt</span></td><td align="right" valign="middle"><span style="color:#505b69;font-size:12px;text-transform:uppercase">Receipt</span><br><strong style="color:#101936;font-size:17px">' . $receiptNumber . '</strong><br><span style="color:#536071;font-size:12px">' . $escape($date) . '</span><br><span style="display:inline-block;margin-top:7px;padding:6px 11px;border-radius:20px;background:' . $statusColor . ';color:#fff;font-size:11px;font-weight:bold">' . $status . '</span></td></tr></table><div style="height:1px;margin:18px 0;background:#ccd2da"></div><p style="margin:0 0 14px;color:#273244">Hi ' . $escape($order['billing_name']) . ', ' . $escape($intro) . '</p><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td width="50%" valign="top" style="padding:14px;border-radius:10px;background:#f2f4f7"><strong style="font-size:16px">♙ &nbsp;Bill to</strong><p style="margin:10px 0 4px;font-weight:bold">' . $escape($order['billing_name']) . '</p><div style="font-size:13px;line-height:1.6;overflow-wrap:anywhere">' . $escape($recipient) . '<br>' . nl2br($escape($address)) . '</div></td><td width="14"></td><td width="50%" valign="top" style="padding:14px;border-radius:10px;background:#f2f4f7"><strong style="font-size:16px">▤ &nbsp;Payment</strong><p style="margin:10px 0 4px;font-weight:bold">' . $escape($order['payment_method'] ?: 'Not recorded') . '</p><div style="font-size:13px;line-height:1.7">Payment status: ' . $escape($order['payment_status'] ?: 'Not recorded') . '<br>Order status: ' . $escape($order['status'] ?: 'Not recorded') . '</div></td></tr></table><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:18px;border-collapse:collapse"><thead><tr style="background:#eff1f4;color:#4b5563;text-transform:uppercase;font-size:11px"><th align="left" style="padding:11px 10px">Items</th><th align="center" style="padding:11px 8px">Qty</th><th align="right" style="padding:11px 8px">Unit price</th><th align="right" style="padding:11px 10px">Amount</th></tr></thead><tbody>' . $rows . '</tbody></table><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:12px;border-top:1px solid #ccd2da"><tr><td align="right" style="padding:14px 8px;color:#101936;font-size:17px">Total</td><td align="right" style="padding:14px 8px;color:#101936;font-size:23px;font-weight:bold">' . $total . '</td></tr></table><p style="margin:8px 0 20px;color:#596678;font-size:12px;line-height:1.6">' . $escape($paid ? 'Payment confirmed by the store. Keep this email as your paid receipt.' : 'We received your payment details. We will verify them within 24 hours and email you when confirmed.') . '</p><div style="padding-top:14px;border-top:1px solid #e1e5ea;text-align:right"><strong style="font-size:12px">Thank you for shopping with us.</strong><br><span style="color:#697587;font-size:10px;letter-spacing:.5px">CORE COMPONENTS · STORE &amp; SERVICE</span></div></td></tr></table></body></html>';
        $plain = "CORE COMPONENTS — SALES RECEIPT\r\nReceipt: {$receiptNumber}\r\nDate: {$date}\r\nStatus: {$status}\r\n\r\nHi {$order['billing_name']}, {$intro}\r\n\r\nBill to: {$order['billing_name']}\r\n{$recipient}\r\n{$address}\r\n\r\nPayment: {$order['payment_method']}\r\nPayment status: {$order['payment_status']}\r\nOrder status: {$order['status']}\r\n\r\n" . implode("\r\n", $textRows) . "\r\n\r\nTotal: {$total}\r\n\r\n" . ($paid ? 'Payment confirmed by the store. Keep this email as your paid receipt.' : 'We received your payment details. We will verify them within 24 hours and email you when confirmed.') . "\r\n\r\nThank you for shopping with us.\r\nCORE COMPONENTS · STORE & SERVICE";

        $logoPath = __DIR__ . '/assets/images/core-components-logo.png';
        $logo = is_file($logoPath) ? file_get_contents($logoPath) : false;
        if (!is_string($logo)) throw new RuntimeException('The receipt logo could not be loaded.');
        $relatedBoundary = 'cc_related_' . bin2hex(random_bytes(12));
        $alternativeBoundary = 'cc_alt_' . bin2hex(random_bytes(12));
        $senderName = '=?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . '?=';
        $headers = ['From: ' . $senderName . ' <' . MAIL_FROM_ADDRESS . '>', 'To: <' . $recipient . '>', 'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=', 'MIME-Version: 1.0', 'Content-Type: multipart/related; boundary="' . $relatedBoundary . '"'];
        $message = '--' . $relatedBoundary . "\r\nContent-Type: multipart/alternative; boundary=\"{$alternativeBoundary}\"\r\n\r\n";
        $message .= '--' . $alternativeBoundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($plain));
        $message .= '--' . $alternativeBoundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
        $message .= '--' . $alternativeBoundary . "--\r\n";
        $message .= '--' . $relatedBoundary . "\r\nContent-Type: image/png; name=\"core-components-logo.png\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <core-components-logo>\r\nContent-Disposition: inline; filename=\"core-components-logo.png\"\r\n\r\n" . chunk_split(base64_encode($logo));
        $message .= '--' . $relatedBoundary . "--\r\n";
        $payload = preg_replace('/(?m)^\./', '..', $message);
        fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . $payload . ".\r\n");
        $readResponse([250]); $command('QUIT', [221]);
    } finally { fclose($socket); }
}

function send_paid_receipt_email(array $order, array $items): void
{
    send_customer_receipt_email($order, $items, 'the store has recorded your payment as paid. Keep this email as your receipt and payment confirmation.');
}

function send_customer_notice(string $email, string $subject, string $message): void
{
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || MAIL_USERNAME==='' || MAIL_PASSWORD==='' || MAIL_FROM_ADDRESS==='') throw new RuntimeException('Outgoing email is not configured.');
    $socket=@stream_socket_client('tcp://'.MAIL_HOST.':'.MAIL_PORT,$errno,$errstr,15);if(!$socket)throw new RuntimeException('Could not connect to the email server.');stream_set_timeout($socket,15);
    $read=static function(array $codes)use($socket):void{$line='';do{$line=fgets($socket,515);if($line===false)throw new RuntimeException('Email server did not respond.');}while(isset($line[3])&&$line[3]==='-');if(!in_array((int)substr($line,0,3),$codes,true))throw new RuntimeException('Email server rejected a request.');};
    $send=static function(string $command,array $codes)use($socket,$read):void{fwrite($socket,$command."\r\n");$read($codes);};
    try{$read([220]);$send('EHLO localhost',[250]);$send('STARTTLS',[220]);if(stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)!==true)throw new RuntimeException('Could not secure the email connection.');$send('EHLO localhost',[250]);$send('AUTH LOGIN',[334]);$send(base64_encode(trim(MAIL_USERNAME)),[334]);$send(base64_encode(preg_replace('/\s+/','',MAIL_PASSWORD)),[235]);$send('MAIL FROM:<'.MAIL_FROM_ADDRESS.'>',[250]);$send('RCPT TO:<'.$email.'>',[250,251]);$send('DATA',[354]);
        $headers=['From: '.MAIL_FROM_NAME.' <'.MAIL_FROM_ADDRESS.'>','To: <'.$email.'>','Subject: =?UTF-8?B?'.base64_encode($subject).'?=','MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: base64'];$body=implode("\r\n",$headers)."\r\n\r\n".chunk_split(base64_encode($message));fwrite($socket,preg_replace('/(?m)^\./','..',$body)."\r\n.\r\n");$read([250]);$send('QUIT',[221]);
    }finally{fclose($socket);}
}

function email_paid_order(PDO $pdo, int $orderId): void
{
    $stmt = $pdo->prepare('SELECT id,total,payment_method,payment_status,status,billing_name,billing_email,billing_address,created_at FROM orders WHERE id=?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order || $order['payment_status'] !== 'Paid') {
        throw new RuntimeException('Only paid orders can receive a payment receipt.');
    }

    $stmt = $pdo->prepare('SELECT product_name,quantity,unit_price FROM order_items WHERE order_id=? ORDER BY id');
    $stmt->execute([$orderId]);
    send_paid_receipt_email($order, $stmt->fetchAll());
}

function email_order_received(PDO $pdo, int $orderId): void
{
    $stmt = $pdo->prepare('SELECT id,total,payment_method,payment_status,status,billing_name,billing_email,billing_address,created_at FROM orders WHERE id=?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order || $order['status'] !== 'Pending verification') throw new RuntimeException('Only orders awaiting payment verification can receive this email.');
    $stmt = $pdo->prepare('SELECT product_name,quantity,unit_price FROM order_items WHERE order_id=? ORDER BY id');
    $stmt->execute([$orderId]);
    send_customer_receipt_email($order, $stmt->fetchAll(), 'we received your payment details. The store will verify your payment within 24 hours.');
}

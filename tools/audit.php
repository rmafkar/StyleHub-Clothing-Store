<?php
/**
 * StyleHub Step 33: READ-ONLY local environment/database audit.
 * Run from command line: php tools/step33-audit.php
 * Compatible with PHP 7.4+ (including XAMPP PHP 8.0).
 * Does not log in, submit orders, modify data or expose passwords.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command-line only.');
}

$root = dirname(__DIR__);
$checks = [];
$add = function (string $status, string $area, string $message) use (&$checks): void {
    $checks[] = ['status' => $status, 'area' => $area, 'message' => $message];
};

$essential = [
    'config/database.php',
    'auth/session.php', 'auth/login.php', 'auth/logout.php',
    'account.php', 'login.html', 'register.html',
    'products.html', 'product.html', 'cart.html', 'checkout.html',
    'contact.html', 'gallery.html', 'script.js',
    'api/checkout.php', 'api/products.php',
    'admin/_auth.php', 'admin/orders.php', 'admin/products.php',
    'admin/messages.php', 'admin/gallery.php',
];
$optional = [
    'api/contact.php', 'api/gallery.php', 'api/profile.php',
    'api/change-password.php', 'api/reset-password.php',
    'auth/status.php',
    'checkout-handler.js', 'register-handler.js', 'login-handler.js',
    'auth-ui.js', 'gallery-live.js', 'contact-handler.js',
    'profile-handler.js', 'password-handler.js',
];

foreach ($essential as $file) {
    $add(is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file)) ? 'PASS' : 'FAIL',
        'Files', $file . (is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file)) ? ' present' : ' MISSING'));
}
foreach ($optional as $file) {
    if (!is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
        $add('WARN', 'Files', 'Optional/integration file not found: ' . $file);
    }
}

$sourceFiles = [];
foreach (['*.html', '*.php', 'admin/*.php'] as $pattern) {
    $matches = glob($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pattern));
    if (is_array($matches)) {
        foreach ($matches as $match) {
            if (is_file($match)) $sourceFiles[] = $match;
        }
    }
}
$sourceFiles = array_values(array_unique($sourceFiles));
$step32Refs = [];
$badAssetRefs = [];
$oldAccountRefs = [];
foreach ($sourceFiles as $file) {
    $contents = @file_get_contents($file);
    if (!is_string($contents)) continue;
    $relFile = str_replace('\\', '/', substr($file, strlen($root) + 1));
    if (preg_match('~(?:stylehub-final-ui\.css|stylehub-final-ui\.js)~i', $contents)) {
        $step32Refs[] = $relFile;
    }
    if (preg_match('~href\s*=\s*[\'\"]account\.html(?:[?#\'\"])~i', $contents)) {
        $oldAccountRefs[] = $relFile;
    }
    // Check literal local CSS/JS references only. Dynamic or external assets need browser tests.
    if (preg_match_all('~(?:src|href)\s*=\s*[\'\"]([^\'\"]+\.(?:css|js)(?:\?[^\'\"]*)?)[\'\"]~i', $contents, $found)) {
        foreach ($found[1] as $asset) {
            if (preg_match('~^(?:https?:|//|data:)~i', $asset) || strpos($asset, '<?') !== false) continue;
            $localAsset = preg_replace('/[?#].*$/', '', $asset);
            if (!is_string($localAsset) || $localAsset === '') continue;
            if ($localAsset[0] === '/') {
                $localAsset = preg_replace('~^/StyleHub/~i', '', $localAsset);
                $resolved = $root . DIRECTORY_SEPARATOR . ltrim($localAsset, '/');
            } else {
                $resolved = dirname($file) . DIRECTORY_SEPARATOR . $localAsset;
            }
            if (!is_file($resolved)) $badAssetRefs[] = $relFile . ' -> ' . $asset;
        }
    }
}
$add(count($step32Refs) ? 'WARN' : 'PASS', 'UI',
    count($step32Refs) ? 'Step 32 UI references still found in: ' . implode(', ', $step32Refs)
                      : 'No Step 32 UI references found in scanned pages');
if (count($oldAccountRefs)) {
    $add('WARN', 'Links', 'Old account.html link(s) in: ' . implode(', ', $oldAccountRefs));
}
if (count($badAssetRefs)) {
    $add('WARN', 'Assets', count($badAssetRefs) . ' local CSS/JS link(s) missing. First 12: ' . implode(' | ', array_slice($badAssetRefs, 0, 12)));
} else {
    $add('PASS', 'Assets', 'All literal local CSS/JS references resolved in scanned pages');
}

if (is_file($root . '/account.php')) {
    $accountCode = (string) @file_get_contents($root . '/account.php');
    $add(strpos($accountCode, 'account-data.php') !== false ? 'PASS' : 'WARN',
         'Account', 'account.php ' . (strpos($accountCode, 'account-data.php') !== false ? 'references account-data.php' : 'does not directly reference account-data.php; inspect session protection'));
}
if (is_dir($root . '/admin')) {
    foreach (glob($root . '/admin/*.php') ?: [] as $adminFile) {
        $base = basename($adminFile);
        if (in_array($base, ['_auth.php', 'login.php', 'logout.php'], true)) continue;
        $code = (string) @file_get_contents($adminFile);
        $hasGuard = (strpos($code, 'sh_admin_require(') !== false);
        $add($hasGuard ? 'PASS' : 'WARN', 'Admin guard', $base . ($hasGuard ? ' references sh_admin_require()' : ' lacks direct sh_admin_require() reference; inspect authorization manually'));
    }
}

// The database probe only issues SELECT / SHOW queries.
$conf = $root . '/config/database.php';
if (is_file($conf)) {
    try {
        require_once $conf;
        if (!function_exists('stylehub_db')) throw new RuntimeException('stylehub_db() function not found.');
        $pdo = stylehub_db();
        if (!$pdo instanceof PDO) throw new RuntimeException('Database connection did not return PDO.');
        $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        $add('PASS', 'MySQL', 'Connection successful. Database: ' . $dbName);
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $tableLookup = array_fill_keys($tables, true);
        $needed = ['users','categories','products','product_images','product_variants','customer_addresses',
                   'orders','order_items','contact_messages','gallery_images','password_reset_tokens','admin_activity_logs'];
        foreach ($needed as $table) {
            $add(isset($tableLookup[$table]) ? 'PASS' : 'FAIL', 'MySQL',
                 isset($tableLookup[$table]) ? $table . ' table present' : $table . ' table MISSING');
        }
        if (isset($tableLookup['products'])) {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
            $active = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_active=1')->fetchColumn();
            $add('PASS', 'Products', $n . ' products, ' . $active . ' active');
            $products = $pdo->query('SELECT product_id, name, image_path FROM products WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($products as $product) {
                $path = (string)($product['image_path'] ?? '');
                if ($path === '') {
                    $add('WARN', 'Images', 'Active product #' . $product['product_id'] . ' has no image_path: ' . $product['name']);
                } elseif (!preg_match('~^images/[a-zA-Z0-9_./-]+\.(?:jpg|jpeg|png|webp)$~i', $path) || strpos($path, '..') !== false || strpos($path, '//') !== false) {
                    $add('WARN', 'Images', 'Product #' . $product['product_id'] . ' has unsupported image path (review in admin)');
                } elseif (!is_file($root . '/' . $path)) {
                    $add('WARN', 'Images', 'Missing image file for product #' . $product['product_id'] . ': ' . $path);
                }
            }
        }
        if (isset($tableLookup['product_variants']) && isset($tableLookup['products'])) {
            $noStock = (int)$pdo->query('SELECT COUNT(*) FROM products p WHERE p.is_active=1 AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.product_id AND v.is_active=1 AND v.stock_quantity>0)')->fetchColumn();
            $add($noStock ? 'WARN' : 'PASS', 'Stock', $noStock . ' active products without any in-stock active variant');
        }
        if (isset($tableLookup['orders']) && isset($tableLookup['order_items'])) {
            $count = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
            $add('PASS', 'Orders', $count . ' orders recorded');
            $invalid = (int)$pdo->query('SELECT COUNT(*) FROM orders o LEFT JOIN (SELECT order_id, SUM(line_total) amount FROM order_items GROUP BY order_id) i ON i.order_id=o.order_id WHERE i.order_id IS NULL OR ABS(o.subtotal - COALESCE(i.amount,0)) > 0.01 OR ABS(o.total_amount - (o.subtotal+o.shipping_fee)) > 0.01')->fetchColumn();
            $add($invalid ? 'FAIL' : 'PASS', 'Orders', $invalid . ' orders with missing items or inconsistent totals');
            $unpaidDelivered = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='delivered' AND payment_status='unpaid'")->fetchColumn();
            if ($unpaidDelivered) $add('WARN', 'Payment', $unpaidDelivered . ' delivered but unpaid orders: verify cash-on-delivery payment reconciliation');
        }
        if (isset($tableLookup['gallery_images'])) {
            $gallery = $pdo->query('SELECT gallery_id, image_path FROM gallery_images WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
            $add('PASS', 'Gallery', count($gallery) . ' active gallery images in database');
            foreach ($gallery as $g) {
                $path = (string)$g['image_path'];
                if (strpos($path, '..') !== false || strpos($path, '//') !== false || !preg_match('~^images/[A-Za-z0-9_./-]+\.(?:jpg|jpeg|png|webp)$~i', $path) || !is_file($root . '/' . $path)) {
                    $add('WARN', 'Gallery', 'Gallery image #' . $g['gallery_id'] . ' path invalid or file missing: ' . $path);
                }
            }
        }
        if (isset($tableLookup['contact_messages'])) {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn();
            $add('PASS', 'Contact', $n . ' messages in database');
        }
    } catch (Throwable $e) {
        $add('FAIL', 'MySQL', 'Could not audit database. Review XAMPP MySQL and config/database.php. Technical error class: ' . get_class($e));
        // Details deliberately omitted to avoid exposing credentials to copied logs.
    }
} else {
    $add('FAIL', 'MySQL', 'config/database.php missing; cannot test database');
}

$counts = ['PASS' => 0, 'WARN' => 0, 'FAIL' => 0];
foreach ($checks as $check) $counts[$check['status']]++;
if (in_array('--json', $argv, true)) {
    echo json_encode(['project' => $root, 'counts' => $counts, 'checks' => $checks,
                      'note' => 'Read-only static/DB checks only; browser functional tests remain manual.'],
                     JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
} else {
    echo 'STYLEHUB - STEP 33 FUNCTIONAL AUDIT (READ ONLY)', PHP_EOL;
    echo 'Project: ', $root, PHP_EOL;
    echo str_repeat('=', 68), PHP_EOL;
    foreach ($checks as $check) {
        echo sprintf('[%-4s] %-12s %s', $check['status'], $check['area'], $check['message']), PHP_EOL;
    }
    echo str_repeat('=', 68), PHP_EOL;
    echo sprintf('SUMMARY: %d PASS / %d WARN / %d FAIL', $counts['PASS'], $counts['WARN'], $counts['FAIL']), PHP_EOL;
    echo 'IMPORTANT: Does not replace real browser tests or verify payment.', PHP_EOL;
}
exit($counts['FAIL'] > 0 ? 1 : 0);

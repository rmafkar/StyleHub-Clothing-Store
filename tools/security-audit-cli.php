<?php
declare(strict_types=1);

/**
 * StyleHub Step 27 — LOCAL STATIC AUDIT. Run from command line only.
 * This heuristic checks common security omissions; it is NOT a penetration test.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$root = dirname(__DIR__);
$warnings = 0;
$passes = 0;

function result(string $type, string $message): void
{
    global $warnings, $passes;
    echo '[' . $type . '] ' . $message . PHP_EOL;
    if ($type === 'WARN') {
        $warnings++;
    } else {
        $passes++;
    }
}

echo "\nSTYLEHUB — Local Security Review (Step 27)\n";
echo "Project: " . $root . "\n\n";

foreach (['config', 'includes', 'tools', 'database'] as $directory) {
    $dir = $root . DIRECTORY_SEPARATOR . $directory;
    if (is_dir($dir)) {
        if (is_file($dir . DIRECTORY_SEPARATOR . '.htaccess')) {
            result('PASS', $directory . '/ has an Apache access rule.');
        } else {
            result('WARN', $directory . '/ has no .htaccess. Protect this directory.');
        }
    }
}
if (!is_file($root . '/.htaccess')) {
    result('WARN', 'No root .htaccess. Backup files may be served by Apache.');
} else {
    result('PASS', 'Root .htaccess exists (verify that Apache actually honors it).');
}

$adminDir = $root . '/admin';
if (!is_dir($adminDir)) {
    result('WARN', 'Missing admin/ directory.');
} else {
    $skip = ['_auth.php', 'login.php', 'logout.php'];
    $files = glob($adminDir . '/*.php') ?: [];
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $skip, true)) {
            continue;
        }
        $code = (string) file_get_contents($file);
        // Tokenizer prevents comments from being mistaken for a real call.
        $tokens = token_get_all($code);
        $called = false;
        $calls = ['sh_admin_require'];
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            $tok = $tokens[$i];
            if (!is_array($tok) || $tok[0] !== T_STRING || !in_array($tok[1], $calls, true)) {
                continue;
            }
            for ($j = $i + 1; $j < $n; $j++) {
                $next = $tokens[$j];
                if (is_array($next) && in_array($next[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if ($next === '(') {
                    $called = true;
                }
                break;
            }
        }
        if ($called) {
            result('PASS', 'admin/' . $name . ': admin guard call found (review placement manually).');
        } else {
            result('WARN', 'admin/' . $name . ': no sh_admin_require() call detected. Inspect and protect it.');
        }
        if (in_array($name, ['update-order.php', 'product-save.php', 'variant-save.php'], true)) {
            if (strpos($code, 'csrf_token') === false || strpos($code, 'REQUEST_METHOD') === false) {
                result('WARN', 'admin/' . $name . ': POST / CSRF checks not detected.');
            }
        }
    }
}

// Accidental public backups or source exports are risky.
$extensions = ['zip', 'sql', 'bak', 'old', 'log', 'env'];
$paths = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($paths as $entry) {
    if (!$entry->isFile()) {
        continue;
    }
    $relative = substr($entry->getPathname(), strlen($root) + 1);
    $extension = strtolower(pathinfo($entry->getFilename(), PATHINFO_EXTENSION));
    if (in_array($extension, $extensions, true)) {
        result('WARN', 'Sensitive-looking file under web root: ' . $relative . ' (move outside htdocs).');
    }
}

if (is_file($root . '/tools/create-admin-cli.php')) {
    result('WARN', 'Remove tools/create-admin-cli.php after creating the admin account.');
}

if (is_file($root . '/config/database.php')) {
    result('PASS', 'Database configuration file found. Check that credentials are not publicly accessible.');
} else {
    result('WARN', 'config/database.php is missing.');
}

echo "\nResult: {$passes} checks/information passed; {$warnings} warnings.\n";
echo "Static scan only. Test authorization and Apache access controls in the browser.\n\n";
exit($warnings === 0 ? 0 : 1);

<?php
/**
 * ============================================================
 * STYLEHUB CLOTHING STORE
 * DATABASE CONNECTION
 *
 * File: config/database.php
 * Database: stylehub_db
 * Technology: PHP PDO + MySQL / MariaDB
 * ============================================================
 */

declare(strict_types=1);

/**
 * Create or reuse a PDO database connection.
 *
 * Example:
 *
 * require_once __DIR__ . '/config/database.php';
 * $pdo = stylehub_db();
 *
 * This function returns the same connection
 * during the current PHP request.
 */

function stylehub_db(): PDO
{
    static $pdo = null;

    // Reuse an existing database connection.
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    /*
     * ========================================================
     * 01. DATABASE CONFIGURATION
     * ========================================================
     *
     * Default settings are for a LOCAL XAMPP installation.
     *
     * Default XAMPP configuration:
     * Host     : 127.0.0.1
     * Port     : 3306
     * Database : stylehub_db
     * Username : root
     * Password : empty
     *
     * You can override these values using environment
     * variables or an optional config.local.php file.
     *
     * Do NOT use the root account or an empty password
     * for a publicly deployed website.
     */

    $config = [
        'host' => getenv('STYLEHUB_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('STYLEHUB_DB_PORT') ?: '3306',
        'dbname' => getenv('STYLEHUB_DB_NAME') ?: 'stylehub_db',
        'username' => getenv('STYLEHUB_DB_USER') !== false
            ? getenv('STYLEHUB_DB_USER')
            : 'root',
        'password' => getenv('STYLEHUB_DB_PASSWORD') !== false
            ? getenv('STYLEHUB_DB_PASSWORD')
            : ''
    ];

    /*
     * Optional local configuration.
     *
     * File: config/config.local.php
     *
     * This file should NOT be committed to GitHub.
     */

    $localConfigPath = __DIR__ . '/config.local.php';

    if (is_file($localConfigPath)) {
        $localConfig = require $localConfigPath;

        if (!is_array($localConfig)) {
            throw new RuntimeException(
                'Invalid local database configuration.'
            );
        }

        $config = array_replace(
            $config,
            $localConfig
        );
    }

    /*
     * ========================================================
     * 02. VALIDATE CONNECTION SETTINGS
     * ========================================================
     */

    $host = (string) $config['host'];
    $port = (string) $config['port'];
    $database = (string) $config['dbname'];
    $username = (string) $config['username'];
    $password = (string) $config['password'];

    if (
        !ctype_digit($port) ||
        (int) $port < 1 ||
        (int) $port > 65535
    ) {
        throw new RuntimeException(
            'Invalid database port configuration.'
        );
    }

    /*
     * ========================================================
     * 03. CREATE PDO CONNECTION
     * ========================================================
     */

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    $options = [
        // Throw exceptions when SQL operations fail.
        PDO::ATTR_ERRMODE =>
            PDO::ERRMODE_EXCEPTION,

        // Return database results as associative arrays.
        PDO::ATTR_DEFAULT_FETCH_MODE =>
            PDO::FETCH_ASSOC,

        // Use native prepared statements where supported.
        PDO::ATTR_EMULATE_PREPARES =>
            false,

        // Avoid persistent connections in this application.
        PDO::ATTR_PERSISTENT =>
            false,

        // Database connection timeout (seconds).
        PDO::ATTR_TIMEOUT =>
            5
    ];

    /*
     * ========================================================
     * 04. CONNECT TO MYSQL
     * ========================================================
     */

    try {
        $pdo = new PDO(
            $dsn,
            $username,
            $password,
            $options
        );

        return $pdo;

    } catch (PDOException $exception) {

        /*
         * Log the technical error on the server.
         * Do not reveal credentials or database details
         * to website visitors.
         */

        error_log(
            '[StyleHub Database Error] ' .
            $exception->getMessage()
        );

        throw new RuntimeException(
            'Database connection unavailable. ' .
            'Please check the server configuration.'
        );
    }
}

/**
 * ============================================================
 * END OF STYLEHUB DATABASE CONNECTION
 * ============================================================
 */

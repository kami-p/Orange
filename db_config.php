<?php
date_default_timezone_set('Africa/Casablanca');
/**
 * db_config.php — Database connection bootstrap (Orange Tech)
 *
 * Automatically selects the correct credentials based on the server hostname:
 *   - Local XAMPP  → 127.0.0.1, database "orange_db", user "root" / no password
 *   - InfinityFree → remote host with project-specific credentials
 *
 * After this file is included, $pdo is available globally as a configured PDO
 * instance. Fatal errors during connection terminate with HTTP 500.
 */

// ── Environment detection ────────────────────────────────────────────────────
// Check both SERVER_NAME and HTTP_HOST to handle CLI, virtual-host, and proxy setups.
$serverName = $_SERVER['SERVER_NAME'] ?? '';
$httpHost   = $_SERVER['HTTP_HOST']   ?? '';

// True when running on InfinityFree's shared hosting (detected by known domain suffixes)
$isInfinityFree = (
    strpos($serverName, '.infinityfreeapp.com') !== false ||
    strpos($httpHost,   '.infinityfreeapp.com') !== false ||
    strpos($serverName, '.rf.gd')               !== false ||
    strpos($httpHost,   '.rf.gd')               !== false ||
    strpos($serverName, '.page.gd')             !== false ||
    strpos($httpHost,   '.page.gd')             !== false
);

if (!$isInfinityFree) {
    // ── Local XAMPP configuration ────────────────────────────────────────────
    define('DB_HOST', '127.0.0.1');   // Use IP instead of 'localhost' to force TCP (avoids socket issues)
    define('DB_PORT', 3306);
    define('DB_NAME', 'orange_db');
    define('DB_USER', 'root');
    define('DB_PASS', '');            // Default XAMPP root has no password
} else {
    // ── InfinityFree (production) configuration ──────────────────────────────
    define('DB_HOST', 'sql311.infinityfree.com');
    define('DB_PORT', 3306);
    define('DB_NAME', 'if0_42103753_orange_db');
    define('DB_USER', 'if0_41306537');
<<<<<<< HEAD
    require __DIR__ . '/db_secret.php';   // Defines DB_PASS, kept out of Git
=======
    define('DB_PASS', 'WQrzKNXZrjt');
>>>>>>> cf274db86b7732835ed46d3f51cda74e4b46f922
}

// ── PDO connection ───────────────────────────────────────────────────────────
// charset=utf8mb4 supports the full Unicode range (including emojis).
// ERRMODE_EXCEPTION turns DB errors into catchable exceptions.
// FETCH_ASSOC returns rows as associative arrays by default (no duplicate numeric keys).
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // Throw exceptions on DB errors
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // Always return associative arrays
        ]
    );
} catch (PDOException $e) {
    // Connection failure is fatal — return 500 and stop execution
    http_response_code(500);
    die('Database connection failed: ' . $e->getMessage());
}

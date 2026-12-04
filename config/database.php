<?php

$local = is_file(__DIR__.'/database.local.php') ? require __DIR__.'/database.local.php' : [];
define('DB_HOST', $local['host'] ?? 'localhost');
define('DB_NAME', $local['name'] ?? 'streepsoft');
define('DB_USER', $local['user'] ?? 'root');
define('DB_PASS', $local['password'] ?? '');
define('DB_CHARSET', 'utf8mb4');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

} catch(PDOException $e) {
    // Si la BD falla, mostrar error 503
    http_response_code(503);
    require_once __DIR__ . '/../app/views/errores/503.php';
    exit;
}


?>
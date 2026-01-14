<?php
define('BASE_PATH', __DIR__);
define('COMPONENTS_PATH', BASE_PATH . '/components/');
define('STYLES_PATH', '/styles/'); 

define('DB_HOST', 'mysql');
define('DB_NAME', getenv('MYSQL_DATABASE'));
define('DB_USER', getenv('MYSQL_USER'));
define('DB_PASS', getenv('MYSQL_PASSWORD'));

define('BASE_PATH', __DIR__);
define('COMPONENTS_PATH', BASE_PATH . '/components/');
define('STYLES_PATH', '/styles/');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>
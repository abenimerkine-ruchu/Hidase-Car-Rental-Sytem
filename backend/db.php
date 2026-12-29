<?php
// Database settings (you can override these in backend/local.php)
$localFile = __DIR__ . '/local.php';
if (file_exists($localFile)) {
    require_once $localFile;
}

date_default_timezone_set('Africa/Addis_Ababa');

// Change this only if you rename the folder inside htdocs
$BASE_URL = '/hidase-car-rental';

$host = '127.0.0.1';
$port = '3306';
$dbname = 'car_rental';
$user = 'root';
$pass = 'Ruchu@5112';

if (defined('DB_HOST')) {
    $host = DB_HOST;
}
if (defined('DB_PORT')) {
    $port = DB_PORT;
}
if (defined('DB_NAME')) {
    $dbname = DB_NAME;
}
if (defined('DB_USER')) {
    $user = DB_USER;
}
if (defined('DB_PASS')) {
    $pass = DB_PASS;
}

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $e) {
    $msg = $e->getMessage();
    $hint = 'Check MySQL in XAMPP and your settings in backend/local.php.';

    if (strpos($msg, 'Unknown database') !== false) {
        $hint = 'Database "' . $dbname . '" does not exist yet. Open phpMyAdmin and import database/schema.sql, then database/seed.sql.';
    } elseif (strpos($msg, 'Access denied') !== false) {
        $hint = 'Wrong MySQL username or password. Copy backend/local.php.example to backend/local.php and set DB_USER and DB_PASS.';
    } elseif (strpos($msg, 'refused') !== false || strpos($msg, 'No connection could be made') !== false || strpos($msg, '2002') !== false) {
        $hint = 'Cannot reach MySQL on ' . $host . ':' . $port . '. Make sure MySQL is started in XAMPP and check DB_PORT (3306 or 3307) in backend/local.php.';
    }

    http_response_code(500);
    echo '<h2>Database Connection Error</h2>';
    echo '<p>' . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><small>Details: ' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</small></p>';
    exit;
}

// Build a link relative to the project folder
function url($path = '')
{
    global $BASE_URL;
    return $BASE_URL . '/' . ltrim($path, '/');
}

// Redirect to another page inside the project
function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

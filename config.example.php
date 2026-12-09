<?php
declare(strict_types=1);

// Fallback for PHP older than 8.2 (like the Westphal server),
// where mysqli_execute_query() doesn't exist yet.
// On PHP 8.2+ the real function exists, so this block is skipped.
// AI: asked Claude for a fallback for mysqli_execute_query() on the Westphal
// server's older PHP, 2026 (Week 9). Claude wrote the function; I tested it on
// MAMP and the live server.
if (!function_exists('mysqli_execute_query')) {
    function mysqli_execute_query(mysqli $mysql, string $query, ?array $params = null): mysqli_result|bool
    {
        // Keep the latest statement alive so mysqli_affected_rows()
        // and mysqli_insert_id() still report its result.
        static $last_statement = null;

        $statement = mysqli_prepare($mysql, $query);
        $last_statement = $statement;

        if ($params !== null && $params !== []) {
            $types = '';
            foreach ($params as $value) {
                $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
            }
            mysqli_stmt_bind_param($statement, $types, ...array_values($params));
        }

        mysqli_stmt_execute($statement);

        // INSERT, UPDATE, and DELETE return no rows, so return true.
        if (mysqli_stmt_result_metadata($statement) === false) {
            return true;
        }

        return mysqli_stmt_get_result($statement);
    }
}

$db_host = '127.0.0.1:8889';   // MAMP users: '127.0.0.1:8889'
$db_user = 'your_db_user';     // MAMP default: root
$db_pass = 'your_db_password'; // MAMP default: root
$db_name = 'cookbook';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
    mysqli_set_charset($conn, 'utf8mb4');
} catch (mysqli_sql_exception $e) {
    exit('Database connection failed.');
}
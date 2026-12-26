
<?php
require_once __DIR__ . "/../config.php";

mysqli_report(MYSQLI_REPORT_OFF);

$conn = mysqli_connect(
    DB_HOST,
    DB_USER,
    DB_PASS,
    DB_NAME,
    DB_PORT
);

if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    http_response_code(503);
    exit("Database connection failed. Please try again later.");
}

mysqli_set_charset($conn, "utf8mb4");

mysqli_query($conn, "SET time_zone = '" . date("P") . "'");

function db_run($conn, $sql, $types = "", $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    return mysqli_stmt_execute($stmt) ? $stmt : false;
}

function db_fetch_one($stmt)
{
    return $stmt ? mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) : null;
}

function db_fetch_all($stmt)
{
    return $stmt ? mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) : [];
}

<?php
session_set_cookie_params(["httponly" => true, "samesite" => "Lax"]);
session_start();

const LOGIN_ATTEMPT_LIMIT = 5;
const LOGIN_ATTEMPT_WINDOW = 900;

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

function current_user()
{
    return $_SESSION["user"] ?? null;
}

function login_user($user)
{
    session_regenerate_id(true);
    $_SESSION["user"] = [
        "id" => (int) $user["id"],
        "username" => $user["username"],
        "role" => $user["role"],
    ];
}

function logout_user()
{
    $_SESSION = [];
    session_destroy();
}

function require_login()
{
    if (!current_user()) {
        header("Location: login.php");
        exit;
    }
}

function require_admin()
{
    require_login();
    if (current_user()["role"] !== "admin") {
        header("Location: index.php");
        exit;
    }
}

function update_login_attempts($record_failure = false, $clear = false)
{
    $remoteAddress = $_SERVER["REMOTE_ADDR"] ?? "unknown";
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR
        . "smart-currency-login-" . hash("sha256", $remoteAddress) . ".json";
    $file = @fopen($path, "c+");
    if ($file === false) {
        error_log("Login throttling storage could not be opened.");
        return null;
    }
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        error_log("Login throttling storage could not be locked.");
        return null;
    }

    rewind($file);
    $attempts = json_decode((string) stream_get_contents($file), true);
    if (!is_array($attempts)) {
        $attempts = [];
    }
    $cutoff = time() - LOGIN_ATTEMPT_WINDOW;
    $attempts = array_values(array_filter(
        $attempts,
        static fn($attempt) => is_int($attempt) && $attempt >= $cutoff && $attempt <= time()
    ));

    if ($clear) {
        $attempts = [];
    } elseif ($record_failure) {
        $attempts[] = time();
    }

    $encoded = json_encode($attempts);
    rewind($file);
    $written = $encoded !== false && ftruncate($file, 0) && fwrite($file, $encoded) !== false && fflush($file);
    flock($file, LOCK_UN);
    fclose($file);
    if (!$written) {
        error_log("Login throttling state could not be saved.");
        return null;
    }

    return count($attempts) < LOGIN_ATTEMPT_LIMIT;
}

function login_attempt_allowed()
{
    return update_login_attempts();
}

function record_login_failure()
{
    return update_login_attempts(true);
}

function clear_login_failures()
{
    return update_login_attempts(false, true);
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . htmlentities($_SESSION["csrf"]) . '">';
}

function csrf_check()
{
    if (!isset($_POST["csrf"]) || !hash_equals($_SESSION["csrf"], $_POST["csrf"])) {
        http_response_code(400);
        die("Invalid or expired form. Please go back, refresh the page and try again.");
    }
}

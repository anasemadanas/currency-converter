<?php

function find_user_by_username($conn, $username)
{
    return db_fetch_one(db_run($conn, "SELECT * FROM users WHERE username = ?", "s", [$username]));
}

function find_user_by_email($conn, $email)
{
    return db_fetch_one(db_run($conn, "SELECT * FROM users WHERE email = ?", "s", [$email]));
}

function list_users($conn)
{
    return db_fetch_all(db_run($conn, "SELECT id, username, email, role, created_at FROM users ORDER BY username"));
}

function create_user($conn, $username, $email, $password, $role)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)";
    return db_run($conn, $sql, "ssss", [$username, $email, $hash, $role]) !== false;
}

function create_pending_user($conn, $username, $email, $password, $token_hash)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "INSERT INTO users (username, email, password_hash, role, verification_token_hash, verification_expires)
            VALUES (?, ?, ?, 'user', ?, NOW() + INTERVAL 30 MINUTE)";
    if (!db_run($conn, $sql, "ssss", [$username, $email, $hash, $token_hash])) {
        return false;
    }

    return mysqli_insert_id($conn);
}

function find_user_by_verification_token($conn, $token_hash)
{
    $sql = "SELECT id FROM users WHERE verification_token_hash = ? AND verification_expires > NOW()";
    return db_fetch_one(db_run($conn, $sql, "s", [$token_hash]));
}

function renew_verification_token($conn, $user_id, $token_hash)
{
    $sql = "UPDATE users SET verification_token_hash = ?, verification_expires = NOW() + INTERVAL 30 MINUTE
            WHERE id = ? AND email_verified_at IS NULL";
    return db_run($conn, $sql, "si", [$token_hash, $user_id]) !== false;
}

function send_verification_email($email, $token)
{
    $base = parse_url(APP_BASE_URL);
    if (!filter_var(APP_BASE_URL, FILTER_VALIDATE_URL)
        || !is_array($base)
        || !in_array($base["scheme"] ?? "", ["http", "https"], true)
        || empty($base["host"])
        || !filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL)) {
        error_log("Registration email is not configured.");
        return false;
    }

    $url = rtrim(APP_BASE_URL, "/") . "/verify.php?token=" . rawurlencode($token);
    $headers = "From: Smart Currency Converter <" . MAIL_FROM . ">\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
    if (!mail($email, "Verify your Currency Converter account", "Open this link to verify your email address:\n\n" . $url, $headers)) {
        error_log("Verification email could not be sent.");
        return false;
    }

    return true;
}

function verify_user_email($conn, $user_id)
{
    $sql = "UPDATE users SET email_verified_at = NOW(), verification_token_hash = NULL, verification_expires = NULL
            WHERE id = ? AND verification_token_hash IS NOT NULL AND verification_expires > NOW()";
    $stmt = db_run($conn, $sql, "i", [$user_id]);
    return $stmt !== false && mysqli_stmt_affected_rows($stmt) === 1;
}

// Expiry is computed in MySQL so it is compared against the same clock.
function set_reset_token($conn, $user_id, $token_hash)
{
    $sql = "UPDATE users SET reset_token_hash = ?, reset_expires = NOW() + INTERVAL 30 MINUTE WHERE id = ?";
    return db_run($conn, $sql, "si", [$token_hash, $user_id]) !== false;
}

function find_user_by_reset_token($conn, $token_hash)
{
    $sql = "SELECT * FROM users WHERE reset_token_hash = ? AND reset_expires > NOW()";
    return db_fetch_one(db_run($conn, $sql, "s", [$token_hash]));
}

function update_password($conn, $user_id, $password)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires = NULL WHERE id = ?";
    return db_run($conn, $sql, "si", [$hash, $user_id]) !== false;
}

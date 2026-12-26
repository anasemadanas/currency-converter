<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";

if (current_user()) {
    header("Location: index.php");
    exit;
}

$username = "";
$error = "";

if (isset($_POST["username"], $_POST["password"])) {
    csrf_check();
    $username = trim($_POST["username"]);
    $allowed = login_attempt_allowed();
    if ($allowed === null) {
        $error = "Sign-in is temporarily unavailable. Please try again later.";
    } elseif (!$allowed) {
        $error = "Too many failed sign-in attempts. Please try again in 15 minutes.";
    } else {
        $found = find_user_by_username($conn, $username);
        if (!$found || !password_verify($_POST["password"], $found["password_hash"])) {
            record_login_failure();
            $error = "Invalid username or password.";
        } elseif (!empty($found["verification_token_hash"])) {
            $error = "Please verify your email before signing in.";
        } else {
            clear_login_failures();
            login_user($found);
            header("Location: dashboard.php");
            exit;
        }
    }
}

$page_title = "Login";
include "includes/header.php";
?>

<section class="hero">
    <h1>Welcome Back</h1>
    <p>Sign in to access your dashboard and account history.</p>
</section>

<section class="converter-card auth-card">
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlentities($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= htmlentities($username) ?>"
                   autocomplete="username" required autofocus>
        </div>
        <div class="input-group amount-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="convert-button">Log In</button>
    </form>

    <p class="form-links"><a href="forgot.php">Forgot your password?</a></p>
</section>

<?php include "includes/footer.php"; ?>

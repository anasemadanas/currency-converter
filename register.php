<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/users.php";

if (current_user()) {
    header("Location: dashboard.php");
    exit;
}

$username = "";
$email = "";
$error = "";
$sent = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $username = trim((string) ($_POST["username"] ?? ""));
    $email = trim((string) ($_POST["email"] ?? ""));
    $password = (string) ($_POST["password"] ?? "");
    $confirm = (string) ($_POST["confirm"] ?? "");

    if ($username === "" || strlen($username) > 50) {
        $error = "Choose a username of 1 to 50 characters.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
        $error = "Enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (find_user_by_username($conn, $username) || find_user_by_email($conn, $email)) {
        $error = "That username or email is already in use.";
    } else {
        $token = bin2hex(random_bytes(32));
        mysqli_begin_transaction($conn);
        $createdId = create_pending_user($conn, $username, $email, $password, hash("sha256", $token));
        if ($createdId && send_verification_email($email, $token)) {
            if (mysqli_commit($conn)) {
                $sent = true;
                $username = "";
                $email = "";
            } else {
                mysqli_rollback($conn);
                error_log("Registration transaction could not be committed.");
                $error = "Your account could not be created. Please try again.";
            }
        } else {
            mysqli_rollback($conn);
            error_log("Registration failed while creating a pending account.");
            $error = "Your account could not be created or the verification email could not be sent.";
        }
    }
}

$page_title = "Register";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Create your account</h1>
    <p>Use the converter without an account, or register to save your account history.</p>
</section>

<section class="converter-card auth-card">
    <?php if ($sent): ?>
        <div class="alert alert-success" role="status">Check your inbox for a verification link. The link expires in 30 minutes.</div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= htmlentities($error) ?></div>
    <?php endif; ?>

    <form method="post" action="register.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="username">Username</label>
            <input id="username" name="username" value="<?= htmlentities($username) ?>" maxlength="50" autocomplete="username" required>
        </div>
        <div class="input-group amount-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= htmlentities($email) ?>" maxlength="128" autocomplete="email" required>
        </div>
        <div class="input-group amount-group">
            <label for="password">Password (minimum 8 characters)</label>
            <input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
        </div>
        <div class="input-group amount-group">
            <label for="confirm">Confirm password</label>
            <input type="password" id="confirm" name="confirm" minlength="8" autocomplete="new-password" required>
        </div>
        <button type="submit" class="convert-button">Create account</button>
    </form>
    <p class="form-links"><a href="login.php">Already have an account? Login</a></p>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/users.php";

$token = $_POST["token"] ?? $_GET["token"] ?? "";
$token = is_string($token) ? $token : "";
$found = preg_match('/\A[a-f0-9]{64}\z/', $token)
    ? find_user_by_verification_token($conn, hash("sha256", $token))
    : null;
$verified = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    if ($found && verify_user_email($conn, (int) $found["id"])) {
        $verified = true;
    }
}

$page_title = "Verify Email";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Email verification</h1>
</section>

<section class="converter-card auth-card">
    <?php if ($verified): ?>
        <div class="alert alert-success" role="status">Your email is verified. You can now sign in.</div>
        <p class="form-links"><a href="login.php">Go to login</a></p>
    <?php elseif (!$found): ?>
        <div class="alert alert-error" role="alert">This verification link is invalid or expired.</div>
        <p class="form-links"><a href="resend_verification.php">Request a new link</a></p>
    <?php else: ?>
        <p>Confirm your email address to activate your account.</p>
        <form method="post" action="verify.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= htmlentities($token) ?>">
            <button type="submit" class="convert-button">Verify email</button>
        </form>
    <?php endif; ?>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

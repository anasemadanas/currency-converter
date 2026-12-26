<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/users.php";

$submitted = false;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $email = trim((string) ($_POST["email"] ?? ""));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $found = find_user_by_email($conn, $email);
        if ($found && !empty($found["verification_token_hash"])) {
            $token = bin2hex(random_bytes(32));
            mysqli_begin_transaction($conn);
            if (renew_verification_token($conn, (int) $found["id"], hash("sha256", $token))
                && send_verification_email($email, $token)
                && mysqli_commit($conn)) {
                $submitted = true;
            } else {
                mysqli_rollback($conn);
                error_log("Verification link resend did not complete.");
                $submitted = true;
            }
        } else {
            $submitted = true;
        }
    } else {
        $submitted = true;
    }
}

$page_title = "Resend Verification";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Resend verification link</h1>
    <p>Request a new link if your previous verification email expired.</p>
</section>

<section class="converter-card auth-card">
    <?php if ($submitted): ?>
        <div class="alert alert-success" role="status">If that account is awaiting verification, a new link has been sent.</div>
    <?php endif; ?>
    <form method="post" action="resend_verification.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" maxlength="128" autocomplete="email" required>
        </div>
        <button type="submit" class="convert-button">Send verification link</button>
    </form>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

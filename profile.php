<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";

require_login();
$user = current_user();
$profile = db_fetch_one(db_run(
    $conn,
    "SELECT username, email, role, created_at FROM users WHERE id = ?",
    "i",
    [$user["id"]]
));
$verificationColumn = db_fetch_one(db_run(
    $conn,
    "SELECT COUNT(*) AS total FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_verified_at'"
));
$emailVerified = null;
if ((int) ($verificationColumn["total"] ?? 0) > 0) {
    $verification = db_fetch_one(db_run(
        $conn,
        "SELECT email_verified_at, verification_token_hash FROM users WHERE id = ?",
        "i",
        [$user["id"]]
    ));
    $emailStatus = !empty($verification["email_verified_at"])
        ? "Verified"
        : (!empty($verification["verification_token_hash"]) ? "Pending verification" : "Existing account");
}

$page_title = "Profile";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Profile and account settings</h1>
    <p>Your account information. Password changes remain available through the reset flow.</p>
</section>

<section class="converter-card profile-card">
    <dl class="profile-details">
        <div><dt>Username</dt><dd><?= htmlentities($profile["username"] ?? "") ?></dd></div>
        <div><dt>Email</dt><dd><?= htmlentities($profile["email"] ?? "") ?></dd></div>
        <div><dt>Account type</dt><dd><?= htmlentities(ucfirst($profile["role"] ?? "user")) ?></dd></div>
        <div><dt>Member since</dt><dd><?= htmlentities(date("M j, Y", strtotime($profile["created_at"] ?? "now"))) ?></dd></div>
        <?php if (isset($emailStatus)): ?>
            <div><dt>Email status</dt><dd><?= htmlentities($emailStatus) ?></dd></div>
        <?php endif; ?>
    </dl>
    <p class="form-links"><a href="forgot.php">Reset your password</a></p>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

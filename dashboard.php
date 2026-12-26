<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/conversions.php";
require_once __DIR__ . "/includes/subscriptions.php";

require_login();
$user = current_user();
$profile = db_fetch_one(db_run($conn, "SELECT username, email, role, created_at FROM users WHERE id = ?", "i", [$user["id"]]));
$summary = db_fetch_one(db_run($conn, "SELECT COUNT(*) AS total FROM conversions WHERE user_id = ?", "i", [$user["id"]]));
$rows = recent_conversions_for_user($conn, $user["id"]);
$plan = get_current_subscription($conn, $user["id"]);
$show_user = false;

$page_title = "Dashboard";
include __DIR__ . "/includes/header.php";
?>

<section class="hero dashboard-hero">
    <span class="eyebrow">Your account</span>
    <h1>Welcome, <?= htmlentities($profile["username"] ?? $user["username"]) ?></h1>
    <p>Your conversion activity and account overview.</p>
</section>

<section class="dashboard-grid">
    <article class="dashboard-card">
        <span class="dashboard-label">Current plan</span>
        <?php if ($plan): ?>
            <strong class="dashboard-value"><?= htmlentities($plan["name"]) ?></strong>
            <?php if ($plan["ends_at"]): ?><p>Active through <?= htmlentities(date("M j, Y", strtotime($plan["ends_at"]))) ?></p><?php endif; ?>
        <?php else: ?>
            <strong class="dashboard-value">Plan unavailable</strong>
            <p>Subscription details are not configured in this database.</p>
        <?php endif; ?>
        <a href="subscription.php">View plan details</a>
    </article>
    <article class="dashboard-card">
        <span class="dashboard-label">Saved conversions</span>
        <strong class="dashboard-value"><?= number_format((int) ($summary["total"] ?? 0)) ?></strong>
        <a href="logs.php">Open conversion history</a>
    </article>
    <article class="dashboard-card">
        <span class="dashboard-label">Account</span>
        <strong class="dashboard-value"><?= htmlentities($profile["email"] ?? "") ?></strong>
        <p>Member since <?= htmlentities(date("M j, Y", strtotime($profile["created_at"] ?? "now"))) ?></p>
        <a href="profile.php">Profile and settings</a>
    </article>
</section>

<section class="dashboard-actions">
    <a class="convert-button" href="index.php">Convert currencies</a>
    <a class="history-button" href="logs.php">Full history</a>
    <a class="history-button" href="profile.php">Account profile</a>
</section>

<section class="history-card">
    <div class="history-header"><h2>Recent activity</h2><a class="history-button" href="logs.php">View all history <span>›</span></a></div>
    <?php include __DIR__ . "/includes/history_table.php"; ?>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

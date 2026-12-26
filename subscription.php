<?php
require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/subscriptions.php";

require_login();
$plan = get_current_subscription($conn, current_user()["id"]);
$plans = list_subscription_plans($conn);

$page_title = "Subscription Plan";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Subscription plan</h1>
    <p>Your plan and the features configured for this installation.</p>
</section>

<section class="converter-card">
    <?php if ($plan): ?>
        <div class="current-plan">
            <span class="dashboard-label">Your current plan</span>
            <strong class="dashboard-value"><?= htmlentities($plan["name"]) ?></strong>
            <?php if ($plan["ends_at"]): ?><p>Active through <?= htmlentities(date("M j, Y", strtotime($plan["ends_at"]))) ?></p><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">Subscription tables are not available in this database; no plan is shown.</div>
    <?php endif; ?>

    <?php if ($plans === null): ?>
        <p class="empty-state">Plan and entitlement definitions are not installed.</p>
    <?php else: ?>
        <div class="plan-grid">
            <?php foreach ($plans as $availablePlan): ?>
                <article class="dashboard-card">
                    <span class="dashboard-label"><?= htmlentities($availablePlan["name"]) ?></span>
                    <strong class="dashboard-value">
                        <?= htmlentities(number_format((float) $availablePlan["price"], 2) . " " . $availablePlan["price_currency"]) ?>
                    </strong>
                    <?php if ($availablePlan["price_is_tentative"]): ?><p>Price is indicative and subject to confirmation.</p><?php endif; ?>
                    <ul class="entitlement-list">
                        <?php foreach ($availablePlan["entitlements"] as $entitlement): ?>
                            <li>
                                <?= htmlentities(str_replace("_", " ", ucfirst($entitlement["feature_code"]))) ?>:
                                <?php if (!$entitlement["is_enabled"]): ?>
                                    Not included
                                <?php elseif ($entitlement["numeric_limit"] !== null): ?>
                                    <?= htmlentities((string) $entitlement["numeric_limit"]) ?> limit
                                <?php else: ?>
                                    Included
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="empty-state">Plan details are informational. No payment or plan change is performed here.</p>
    <?php endif; ?>
</section>

<?php include __DIR__ . "/includes/footer.php"; ?>

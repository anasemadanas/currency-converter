<?php

function has_user_plan_column($conn)
{
    $row = db_fetch_one(db_run(
        $conn,
        "SELECT COUNT(*) AS total FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'plan_code'"
    ));
    return (int) ($row["total"] ?? 0) > 0;
}

function get_current_subscription($conn, $user_id)
{
    $tables = db_fetch_one(db_run(
        $conn,
        "SELECT COUNT(*) AS total FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('subscription_plans', 'user_plan_assignments')"
    ));
    $hasPlanTables = (int) ($tables["total"] ?? 0) === 2;
    $planCode = null;
    $endsAt = null;

    if ($hasPlanTables) {
        $assignment = db_fetch_one(db_run(
            $conn,
            "SELECT plan_code, ends_at FROM user_plan_assignments
             WHERE user_id = ? AND starts_at <= NOW() AND (ends_at IS NULL OR ends_at > NOW())
             ORDER BY starts_at DESC, id DESC LIMIT 1",
            "i",
            [$user_id]
        ));
        if ($assignment) {
            $planCode = $assignment["plan_code"];
            $endsAt = $assignment["ends_at"];
        }
    }

    if ($planCode === null && has_user_plan_column($conn)) {
        $userPlan = db_fetch_one(db_run($conn, "SELECT plan_code FROM users WHERE id = ?", "i", [$user_id]));
        $planCode = $userPlan["plan_code"] ?? null;
    }

    if (!$hasPlanTables || !$planCode) {
        return null;
    }

    $plan = db_fetch_one(db_run(
        $conn,
        "SELECT plan_code, name FROM subscription_plans WHERE plan_code = ? AND is_active = 1",
        "s",
        [$planCode]
    ));
    if (!$plan) {
        return null;
    }

    return ["code" => $plan["plan_code"], "name" => $plan["name"], "ends_at" => $endsAt];
}

function list_subscription_plans($conn)
{
    $tables = db_fetch_one(db_run(
        $conn,
        "SELECT COUNT(*) AS total FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('subscription_plans', 'subscription_plan_entitlements')"
    ));
    if ((int) ($tables["total"] ?? 0) !== 2) {
        return null;
    }

    $plans = db_fetch_all(db_run(
        $conn,
        "SELECT plan_code, name, price, price_currency, price_is_tentative, requires_expiration
         FROM subscription_plans WHERE is_active = 1 ORDER BY price, name"
    ));
    foreach ($plans as &$plan) {
        $plan["entitlements"] = db_fetch_all(db_run(
            $conn,
            "SELECT feature_code, numeric_limit, is_enabled FROM subscription_plan_entitlements
             WHERE plan_code = ? ORDER BY feature_code",
            "s",
            [$plan["plan_code"]]
        ));
    }
    unset($plan);

    return $plans;
}

function conversion_history_limit($conn, $user_id)
{
    $plan = get_current_subscription($conn, $user_id);
    if (!$plan) {
        return null;
    }

    $entitlement = db_fetch_one(db_run(
        $conn,
        "SELECT numeric_limit, is_enabled FROM subscription_plan_entitlements
         WHERE plan_code = ? AND feature_code = 'conversion_history'",
        "s",
        [$plan["code"]]
    ));
    if (!$entitlement) {
        return null;
    }
    if (!$entitlement["is_enabled"]) {
        return 0;
    }

    return $entitlement["numeric_limit"] === null ? null : max(0, (int) $entitlement["numeric_limit"]);
}

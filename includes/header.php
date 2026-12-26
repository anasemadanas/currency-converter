<?php
$user = current_user();
$page = basename($_SERVER["SCRIPT_NAME"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlentities($page_title) ?> - Smart Currency Converter</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<header class="navbar">
    <div class="brand">
        <span class="brand-name">Smart Currency Converter</span>
    </div>

    <nav class="navigation" aria-label="Main navigation">
        <a href="index.php" class="nav-link<?= $page === "index.php" ? " active" : "" ?>">
            <span class="nav-icon" aria-hidden="true">⌂</span> Converter
        </a>
        <?php if ($user): ?>
            <a href="dashboard.php" class="nav-link<?= $page === "dashboard.php" ? " active" : "" ?>">Dashboard</a>
            <a href="logs.php" class="nav-link<?= $page === "logs.php" ? " active" : "" ?>">History</a>
            <a href="profile.php" class="nav-link<?= $page === "profile.php" ? " active" : "" ?>">Profile</a>
            <a href="subscription.php" class="nav-link<?= $page === "subscription.php" ? " active" : "" ?>">Plan</a>
            <?php if ($user["role"] === "admin"): ?>
                <a href="admin.php" class="nav-link<?= $page === "admin.php" ? " active" : "" ?>">Admin</a>
            <?php endif; ?>
            <span class="nav-divider"></span>
            <span class="user-menu"><span class="user-icon" aria-hidden="true">👤</span> <?= htmlentities($user["username"]) ?></span>
            <form method="post" action="logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="nav-link">Logout</button>
            </form>
        <?php else: ?>
            <a href="login.php" class="nav-link<?= $page === "login.php" ? " active" : "" ?>">Login</a>
            <a href="register.php" class="nav-link<?= $page === "register.php" ? " active" : "" ?>">Register</a>
        <?php endif; ?>
    </nav>
</header>

<main class="main-content">

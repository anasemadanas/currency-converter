<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/auth.php";

$user = current_user();
$isAdmin = $user && $user["role"] === "admin";
$ownerId = $user ? ($isAdmin ? null : $user["id"]) : null;
$currency = $_GET["currency"] ?? "";
$currency = is_string($currency) && isset(CURRENCIES[$currency]) ? $currency : "";
$sort = ($_GET["sort"] ?? "desc") === "asc" ? "asc" : "desc";
$perPage = 20;
$page = max(1, filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1);
$total = 0;
$rows = [];
$pages = 1;
$show_user = (bool) $isAdmin;

if ($user) {
    require_once __DIR__ . "/includes/db.php";
    require_once __DIR__ . "/includes/conversions.php";
    $total = count_conversions($conn, $ownerId, $currency);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $rows = search_conversions($conn, $ownerId, $currency, $sort, $perPage, ($page - 1) * $perPage);
}

$page_title = "Conversion History";
include __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <h1>Conversion history</h1>
    <p><?= $user ? ($isAdmin ? "Account conversions, newest first." : "Your saved account conversions.") : "Your guest history is private to this browser." ?></p>
</section>

<?php if ($user): ?>
    <section class="history-card">
        <form method="get" action="logs.php" class="history-filters">
            <label for="currencyFilter">Currency</label>
            <select id="currencyFilter" name="currency">
                <option value="">All currencies</option>
                <?php foreach (CURRENCIES as $code => [$name]): ?>
                    <option value="<?= htmlentities($code) ?>"<?= $currency === $code ? " selected" : "" ?>>
                        <?= htmlentities("$code - $name") ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="sortFilter">Sort by date</label>
            <select id="sortFilter" name="sort">
                <option value="desc"<?= $sort === "desc" ? " selected" : "" ?>>Newest first</option>
                <option value="asc"<?= $sort === "asc" ? " selected" : "" ?>>Oldest first</option>
            </select>
            <button type="submit" class="history-button">Apply filters</button>
        </form>
        <p class="history-summary"><?= number_format($total) ?> matching conversion<?= $total === 1 ? "" : "s" ?> · Page <?= $page ?> of <?= $pages ?></p>
        <?php include __DIR__ . "/includes/history_table.php"; ?>
        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="History pages">
                <?php if ($page > 1): ?>
                    <a class="history-button" href="?currency=<?= urlencode($currency) ?>&amp;sort=<?= urlencode($sort) ?>&amp;page=<?= $page - 1 ?>">Previous</a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a class="history-button" href="?currency=<?= urlencode($currency) ?>&amp;sort=<?= urlencode($sort) ?>&amp;page=<?= $page + 1 ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="history-card" id="guestHistory">
        <div class="history-filters">
            <label for="guestCurrencyFilter">Currency</label>
            <select id="guestCurrencyFilter">
                <option value="">All currencies</option>
                <?php foreach (CURRENCIES as $code => [$name]): ?>
                    <option value="<?= htmlentities($code) ?>"><?= htmlentities("$code - $name") ?></option>
                <?php endforeach; ?>
            </select>
            <label for="guestSortFilter">Sort by date</label>
            <select id="guestSortFilter">
                <option value="desc">Newest first</option>
                <option value="asc">Oldest first</option>
            </select>
        </div>
        <p class="history-summary" id="guestHistorySummary" aria-live="polite">Loading browser history…</p>
        <div class="table-container">
            <table>
                <thead>
                    <tr><th>From</th><th>To</th><th>Amount</th><th>Converted amount</th><th>Exchange rate</th><th>Date &amp; time</th></tr>
                </thead>
                <tbody id="guestHistoryRows"><tr><td colspan="6" class="empty-state">Loading browser history…</td></tr></tbody>
            </table>
        </div>
        <nav class="pagination" aria-label="History pages">
            <button type="button" class="history-button" id="guestPrev" disabled>Previous</button>
            <button type="button" class="history-button" id="guestNext" disabled>Next</button>
        </nav>
    </section>
    <script src="assets/script.js" defer></script>
<?php endif; ?>

<?php include __DIR__ . "/includes/footer.php"; ?>

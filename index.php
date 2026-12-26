<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/rates.php";

$user = current_user();
if ($user) {
    require_once __DIR__ . "/includes/db.php";
    require_once __DIR__ . "/includes/conversions.php";
    require_once __DIR__ . "/includes/subscriptions.php";
}

$amount = "100";
$from = "USD";
$to = "EUR";
$error = "";
$save_warning = "";
$result = null;
$rows = $user ? recent_conversions_for_user($conn, $user["id"]) : [];
$show_user = false;

const MAX_AMOUNT = 9999999999999.99;
const MAX_CONVERTED_AMOUNT = 9999999999999999.99;

if (isset($_POST["amount"], $_POST["from"], $_POST["to"])) {
    csrf_check();
    $amount = trim((string) $_POST["amount"]);
    $from = is_string($_POST["from"]) ? $_POST["from"] : "";
    $to = is_string($_POST["to"]) ? $_POST["to"] : "";
    $numericAmount = is_numeric($amount) ? (float) $amount : 0;
    $value = round($numericAmount, 2);

    if (!is_finite($numericAmount) || $numericAmount <= 0 || $value <= 0) {
        $error = "Please enter a valid amount greater than zero.";
    } elseif ($value > MAX_AMOUNT) {
        $error = "Please enter an amount up to " . number_format(MAX_AMOUNT, 2) . ".";
    } elseif (!isset(CURRENCIES[$from], CURRENCIES[$to])) {
        $error = "Please choose currencies from the list.";
    } else {
        $details = get_rate_details($from, $to);
        $storedRate = $details === null ? null : round($details["rate"], 6);
        $converted = $storedRate === null ? null : round($value * $storedRate, 2);
        if ($details === null) {
            $error = "Exchange rates are unavailable right now. Please try again in a moment.";
        } elseif (!is_finite($converted) || $converted > MAX_CONVERTED_AMOUNT) {
            $error = "The converted amount is outside the supported range.";
        } else {
            if ($user) {
                $historyLimit = conversion_history_limit($conn, $user["id"]);
                $historyCount = count_conversions($conn, $user["id"]);
                if ($historyLimit !== null && $historyCount >= $historyLimit) {
                    $save_warning = "The conversion was calculated, but your plan's saved-history limit has been reached.";
                } elseif (!add_conversion($conn, $user["id"], $from, $to, $value, $storedRate, $converted)) {
                    $save_warning = "The conversion was calculated, but it could not be saved to your account history.";
                }
            }
            $result = [
                "amount" => $value,
                "converted" => $converted,
                "rate" => $storedRate,
                "last_update" => $details["last_update"],
                "stale" => $details["stale"],
                "created_at" => date(DATE_ATOM),
            ];
            if ($user && !$save_warning) {
                $rows = recent_conversions_for_user($conn, $user["id"]);
            }
        }
    }
}

function currency_select($id, $name, $selected)
{
    $flag = CURRENCIES[$selected][1] ?? CURRENCIES[array_key_first(CURRENCIES)][1];
    echo '<div class="select-wrapper">';
    echo '<span class="currency-flag" id="' . $id . 'Flag" aria-hidden="true">' . htmlentities($flag) . '</span>';
    echo '<select id="' . $id . '" name="' . $name . '" data-flag-target="' . $id . 'Flag" aria-label="'
        . ($name === "from" ? "Source currency" : "Target currency") . '">';
    foreach (CURRENCIES as $code => [$label, $code_flag]) {
        $attr = $code === $selected ? " selected" : "";
        echo '<option value="' . htmlentities($code) . '" data-flag="' . htmlentities($code_flag) . '"' . $attr . '>'
            . htmlentities("$code - $label") . '</option>';
    }
    echo '</select></div>';
}

$page_title = "Currency Converter";
include __DIR__ . "/includes/header.php";
?>

<section class="hero converter-hero">
    <span class="eyebrow">Exchange with confidence</span>
    <h1>Convert currencies, simply.</h1>
    <p>Check live exchange rates across every supported currency. No account required.</p>
</section>

<section class="converter-card public-converter" aria-labelledby="converter-title">
    <div class="section-heading">
        <div>
            <h2 id="converter-title">Currency converter</h2>
            <p>Rates are provided by ExchangeRate-API and refreshed when the provider updates them.</p>
        </div>
    </div>
    <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= htmlentities($error) ?></div>
    <?php endif; ?>
    <?php if ($save_warning): ?>
        <div class="alert alert-warning" role="status"><?= htmlentities($save_warning) ?></div>
    <?php endif; ?>

    <form method="post" action="index.php" class="converter-inputs" id="converterForm">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="amount">Amount</label>
            <input type="number" id="amount" name="amount" value="<?= htmlentities($amount) ?>"
                   min="0.01" max="<?= MAX_AMOUNT ?>" step="0.01" inputmode="decimal" placeholder="Enter amount" required>
        </div>

        <div class="input-group currency-group">
            <label for="fromSearch">From</label>
            <input class="currency-search" id="fromSearch" type="search" placeholder="Search currencies"
                   aria-label="Search source currencies" autocomplete="off">
            <?php currency_select("fromCurrency", "from", $from); ?>
        </div>

        <button class="swap-button" id="swapButton" title="Swap currencies" aria-label="Swap currencies" type="button">⇄</button>

        <div class="input-group currency-group">
            <label for="toSearch">To</label>
            <input class="currency-search" id="toSearch" type="search" placeholder="Search currencies"
                   aria-label="Search target currencies" autocomplete="off">
            <?php currency_select("toCurrency", "to", $to); ?>
        </div>

        <button class="convert-button" id="convertButton" type="submit"><span aria-hidden="true">⇄</span> Convert</button>
    </form>

    <div class="live-rate" id="liveRate" aria-live="polite" role="status">Loading the latest exchange rate…</div>
    <div class="live-preview" id="livePreview" aria-live="polite" hidden></div>

    <?php if ($result): ?>
        <div class="result-box<?= $result["stale"] ? " result-stale" : "" ?>" id="conversionResult"
             data-scope="<?= $user ? "account-" . (int) $user["id"] : "guest" ?>"
             data-amount="<?= htmlentities((string) $result["amount"]) ?>"
             data-from="<?= htmlentities($from) ?>"
             data-to="<?= htmlentities($to) ?>"
             data-rate="<?= htmlentities((string) $result["rate"]) ?>"
             data-converted="<?= htmlentities((string) $result["converted"]) ?>"
             data-created-at="<?= htmlentities($result["created_at"]) ?>"
             data-stale="<?= $result["stale"] ? "true" : "false" ?>">
            <div class="result-label">Conversion result<?= $result["stale"] ? " — using a cached rate" : "" ?></div>
            <div class="result-main">
                <span><?= htmlentities(number_format($result["amount"], 2) . " " . $from) ?></span>
                <span class="equals">=</span>
                <span class="converted-result"><?= htmlentities(number_format($result["converted"], 2) . " " . $to) ?></span>
            </div>
            <div class="result-details">
                <span><?= htmlentities("Exchange rate: 1 $from = " . number_format($result["rate"], 6) . " $to") ?></span>
                <span>Rate updated <?= htmlentities(date("M j, Y g:i A T", $result["last_update"])) ?></span>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="history-card" id="recentHistory">
    <div class="history-header">
        <div>
            <h2>Recent conversions</h2>
            <p><?= $user ? "Saved to your account." : "Stored only in this browser." ?></p>
        </div>
        <a class="history-button" href="logs.php">View history <span>›</span></a>
    </div>
    <?php if ($user): ?>
        <?php include __DIR__ . "/includes/history_table.php"; ?>
    <?php else: ?>
        <div class="table-container">
            <table>
                <thead><tr><th>From</th><th>To</th><th>Amount</th><th>Converted amount</th><th>Rate</th><th>Date &amp; time</th></tr></thead>
                <tbody id="guestRecentRows"><tr><td colspan="6" class="empty-state">Your recent conversions will appear here in this browser.</td></tr></tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script src="assets/script.js" defer></script>

<?php include __DIR__ . "/includes/footer.php"; ?>

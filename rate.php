<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/rates.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

$from = $_GET["from"] ?? "";
$to = $_GET["to"] ?? "";
if (!is_string($from) || !is_string($to) || !isset(CURRENCIES[$from], CURRENCIES[$to])) {
    http_response_code(400);
    echo json_encode(["error" => "Choose currencies from the supported list."]);
    exit;
}

$details = get_rate_details($from, $to);
if ($details === null) {
    http_response_code(503);
    echo json_encode(["error" => "Exchange rates are temporarily unavailable. Please try again later."]);
    exit;
}

echo json_encode([
    "rate" => $details["rate"],
    "stale" => $details["stale"],
    "lastUpdated" => $details["last_update"],
    "nextUpdate" => $details["next_update"],
]);

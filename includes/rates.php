<?php

const RATE_API_URL = "https://open.er-api.com/v6/latest/USD";
const RATE_CACHE_MAX_AGE = 86400;
const RATE_CACHE_DEFAULT_TTL = 1800;

function valid_rate_payload($data)
{
    if (!is_array($data) || ($data["result"] ?? null) !== "success") {
        return false;
    }

    $rates = $data["rates"] ?? null;
    if (!is_array($rates) || ($data["base_code"] ?? null) !== "USD") {
        return false;
    }

    foreach (array_keys(CURRENCIES) as $currency) {
        $rate = $rates[$currency] ?? null;
        if (!is_numeric($rate) || !is_finite((float) $rate) || (float) $rate <= 0) {
            return false;
        }
    }

    return true;
}

function rate_cache_file()
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . "smart-currency-converter-rates.json";
}

function read_rate_cache($path)
{
    if (!is_file($path)) {
        return null;
    }

    $contents = @file_get_contents($path);
    if ($contents === false) {
        error_log("Exchange-rate cache could not be read.");
        return null;
    }

    $data = json_decode($contents, true);
    if (!is_array($data) || !valid_rate_payload($data["payload"] ?? null)) {
        return null;
    }

    foreach (["fetched_at", "last_update", "expires_at"] as $field) {
        if (!isset($data[$field]) || !is_numeric($data[$field]) || (int) $data[$field] <= 0) {
            return null;
        }
    }
    if ((int) $data["fetched_at"] > time() + 300) {
        return null;
    }
    $data["expires_at"] = min((int) $data["expires_at"], (int) $data["fetched_at"] + RATE_CACHE_MAX_AGE);

    return $data;
}

function fetch_live_rates()
{
    if (!function_exists("curl_init")) {
        error_log("Exchange-rate request failed: PHP cURL is unavailable.");
        return null;
    }

    $handle = curl_init(RATE_API_URL);
    if ($handle === false) {
        error_log("Exchange-rate request failed: cURL initialization failed.");
        return null;
    }

    if (!curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ["Accept: application/json"],
    ])) {
        curl_close($handle);
        error_log("Exchange-rate request failed: cURL options could not be configured.");
        return null;
    }

    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $curlError = curl_errno($handle);
    curl_close($handle);

    if ($body === false || $curlError !== 0 || $status < 200 || $status >= 300) {
        error_log("Exchange-rate request failed: HTTP " . $status . ", transport error " . $curlError . ".");
        return null;
    }

    $payload = json_decode($body, true);
    if (!valid_rate_payload($payload)) {
        error_log("Exchange-rate request failed: invalid provider response.");
        return null;
    }

    $now = time();
    $nextUpdate = filter_var($payload["time_next_update_unix"] ?? null, FILTER_VALIDATE_INT);
    $lastUpdate = filter_var($payload["time_last_update_unix"] ?? null, FILTER_VALIDATE_INT);
    if ($lastUpdate !== false && ($lastUpdate <= 0 || $lastUpdate > $now + 300 || $now - $lastUpdate > RATE_CACHE_MAX_AGE)) {
        error_log("Exchange-rate request failed: provider update timestamp is invalid or stale.");
        return null;
    }

    return [
        "payload" => $payload,
        "fetched_at" => $now,
        "last_update" => $lastUpdate !== false && $lastUpdate > 0 ? $lastUpdate : $now,
        "expires_at" => min(
            $nextUpdate !== false && $nextUpdate > $now ? $nextUpdate : $now + RATE_CACHE_DEFAULT_TTL,
            $now + RATE_CACHE_MAX_AGE
        ),
    ];
}

function write_rate_cache($path, $cache)
{
    $encoded = json_encode($cache);
    if ($encoded === false || @file_put_contents($path, $encoded, LOCK_EX) === false) {
        error_log("Exchange-rate cache could not be written.");
    }
}

function get_rates_data()
{
    $path = rate_cache_file();
    $lock = @fopen($path . ".lock", "c");
    if ($lock === false) {
        error_log("Exchange-rate cache lock could not be opened.");
        $cache = read_rate_cache($path);
        $live = fetch_live_rates();
        if ($live !== null) {
            return $live + ["stale" => false];
        }
        return $cache !== null && time() - $cache["fetched_at"] <= RATE_CACHE_MAX_AGE
            ? $cache + ["stale" => true]
            : null;
    }

    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        error_log("Exchange-rate cache lock could not be acquired.");
        $cache = read_rate_cache($path);
        if ($cache === null || time() - (int) $cache["fetched_at"] > RATE_CACHE_MAX_AGE) {
            return null;
        }
        return $cache + ["stale" => time() >= (int) $cache["expires_at"]];
    }

    $cache = read_rate_cache($path);
    $now = time();
    if ($cache !== null && $now < (int) $cache["expires_at"]) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return $cache + ["stale" => false];
    }

    $live = fetch_live_rates();
    if ($live !== null) {
        write_rate_cache($path, $live);
        flock($lock, LOCK_UN);
        fclose($lock);
        return $live + ["stale" => false];
    }

    flock($lock, LOCK_UN);
    fclose($lock);
    return $cache !== null && $now - (int) $cache["fetched_at"] <= RATE_CACHE_MAX_AGE
        ? $cache + ["stale" => true]
        : null;
}

function get_rate_details($from, $to)
{
    if (!isset(CURRENCIES[$from], CURRENCIES[$to])) {
        return null;
    }

    $data = get_rates_data();
    if ($data === null) {
        return null;
    }

    $rates = $data["payload"]["rates"];
    $fromRate = (float) ($rates[$from] ?? 0);
    $toRate = (float) ($rates[$to] ?? 0);
    if ($fromRate <= 0 || $toRate <= 0 || !is_finite($fromRate) || !is_finite($toRate)) {
        return null;
    }

    return [
        "rate" => $from === $to ? 1.0 : $toRate / $fromRate,
        "stale" => (bool) ($data["stale"] ?? false),
        "last_update" => (int) $data["last_update"],
        "next_update" => (int) $data["expires_at"],
    ];
}

function get_rate($from, $to)
{
    $details = get_rate_details($from, $to);
    return $details["rate"] ?? null;
}

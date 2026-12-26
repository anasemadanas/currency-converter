<?php

function add_conversion($conn, $user_id, $from, $to, $amount, $rate, $converted)
{
    $sql = "INSERT INTO conversions (user_id, from_currency, to_currency, amount, rate, converted_amount)
            VALUES (?, ?, ?, ?, ?, ?)";
    return db_run($conn, $sql, "issddd", [$user_id, $from, $to, $amount, $rate, $converted]) !== false;
}

function recent_conversions_for_user($conn, $user_id)
{
    $sql = "SELECT * FROM conversions WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 5";
    return db_fetch_all(db_run($conn, $sql, "i", [$user_id]));
}

// Pass null as $user_id to get everyone's conversions (admin view).
// shortcut: no pagination, add LIMIT/OFFSET once the table grows large.
function list_conversions($conn, $user_id)
{
    $sql = "SELECT c.*, u.username FROM conversions c JOIN users u ON u.id = c.user_id";
    $order = " ORDER BY c.created_at DESC, c.id DESC";
    if ($user_id === null) {
        return db_fetch_all(db_run($conn, $sql . $order));
    }
    return db_fetch_all(db_run($conn, $sql . " WHERE c.user_id = ?" . $order, "i", [$user_id]));
}

function count_conversions($conn, $user_id, $currency = "")
{
    $sql = "SELECT COUNT(*) AS total FROM conversions";
    $types = "";
    $params = [];
    $where = [];

    if ($user_id !== null) {
        $where[] = "user_id = ?";
        $types .= "i";
        $params[] = $user_id;
    }
    if ($currency !== "") {
        $where[] = "(from_currency = ? OR to_currency = ?)";
        $types .= "ss";
        $params[] = $currency;
        $params[] = $currency;
    }
    if ($where) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $row = db_fetch_one(db_run($conn, $sql, $types, $params));
    return (int) ($row["total"] ?? 0);
}

function search_conversions($conn, $user_id, $currency, $sort, $limit, $offset)
{
    $sql = "SELECT c.*, u.username FROM conversions c JOIN users u ON u.id = c.user_id";
    $types = "";
    $params = [];
    $where = [];

    if ($user_id !== null) {
        $where[] = "c.user_id = ?";
        $types .= "i";
        $params[] = $user_id;
    }
    if ($currency !== "") {
        $where[] = "(c.from_currency = ? OR c.to_currency = ?)";
        $types .= "ss";
        $params[] = $currency;
        $params[] = $currency;
    }
    if ($where) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $order = $sort === "asc" ? "ASC" : "DESC";
    $sql .= " ORDER BY c.created_at " . $order . ", c.id " . $order . " LIMIT ? OFFSET ?";
    $types .= "ii";
    $params[] = $limit;
    $params[] = $offset;

    return db_fetch_all(db_run($conn, $sql, $types, $params));
}

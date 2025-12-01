<?php
// admin_get_orders.php
require "config.php";

header("Content-Type: application/json");

// Fetch orders
$orders = [];
$sql = "SELECT * FROM orders ORDER BY created_at DESC";
$res = $conn->query($sql);

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $row["final_total"] = (float)$row["final_total"];
        $orders[$row["id"]] = $row;
        $orders[$row["id"]]["items"] = [];
    }
}

// Fetch items for all orders
if (!empty($orders)) {
    $ids = implode(",", array_map("intval", array_keys($orders)));
    $sqlItems = "SELECT * FROM order_items WHERE order_id IN ($ids)";
    $resItems = $conn->query($sqlItems);

    if ($resItems) {
        while ($item = $resItems->fetch_assoc()) {
            $oid = (int)$item["order_id"];
            if (isset($orders[$oid])) {
                $orders[$oid]["items"][] = $item;
            }
        }
    }
}

echo json_encode([
    "status" => "success",
    "orders" => array_values($orders),
]);

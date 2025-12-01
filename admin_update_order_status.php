<?php
// admin_update_order_status.php
require "config.php";

header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"]);
    exit;
}

$id = isset($_POST["id"]) ? (int)$_POST["id"] : 0;
$status = isset($_POST["order_status"]) ? trim($_POST["order_status"]) : "";

$allowed = ["pending", "processing", "delivered", "cancelled"];

if ($id <= 0 || $status === "" || !in_array($status, $allowed, true)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid id or status",
    ]);
    exit;
}

$sql = "UPDATE orders SET order_status = ? WHERE id = ?";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Prepare failed: " . $conn->error,
    ]);
    exit;
}

$stmt->bind_param("si", $status, $id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Update failed: " . $stmt->error,
    ]);
    $stmt->close();
    exit;
}

$stmt->close();

echo json_encode([
    "status" => "success",
    "message" => "Order status updated",
    "id"      => $id,
    "order_status" => $status,
]);

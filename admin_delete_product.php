<?php
// admin_delete_product.php
require "config.php";

header("Content-Type: application/json");

// Only POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"]);
    exit;
}

$id = isset($_POST["id"]) ? (int) $_POST["id"] : 0;

if ($id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid product id",
    ]);
    exit;
}

// folders
$uploadDir   = __DIR__ . "/product_images/"; // physical folder
$relativeDir = "product_images/";

// 1) Get main image from products
$mainImage = null;
$imagesToDelete = [];

// main image
$sqlMain = "SELECT image FROM products WHERE id = ?";
$stmtMain = $conn->prepare($sqlMain);
if ($stmtMain) {
    $stmtMain->bind_param("i", $id);
    $stmtMain->execute();
    $resMain = $stmtMain->get_result();
    if ($row = $resMain->fetch_assoc()) {
        if (!empty($row["image"])) {
            $mainImage = $row["image"];
            $imagesToDelete[] = $row["image"];
        }
    }
    $stmtMain->close();
}

// gallery images
$sqlImgs = "SELECT image_url FROM product_images WHERE product_id = ?";
$stmtImgs = $conn->prepare($sqlImgs);
if ($stmtImgs) {
    $stmtImgs->bind_param("i", $id);
    $stmtImgs->execute();
    $resImgs = $stmtImgs->get_result();
    while ($row = $resImgs->fetch_assoc()) {
        if (!empty($row["image_url"])) {
            $imagesToDelete[] = $row["image_url"];
        }
    }
    $stmtImgs->close();
}

// 2) Delete from product_images first
$sqlDelImgs = "DELETE FROM product_images WHERE product_id = ?";
$stmtDelImgs = $conn->prepare($sqlDelImgs);
if ($stmtDelImgs) {
    $stmtDelImgs->bind_param("i", $id);
    $stmtDelImgs->execute();
    $stmtDelImgs->close();
}

// 3) Delete from products
$sqlDelProd = "DELETE FROM products WHERE id = ?";
$stmtDelProd = $conn->prepare($sqlDelProd);

if (!$stmtDelProd) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Prepare delete failed: " . $conn->error,
    ]);
    exit;
}

$stmtDelProd->bind_param("i", $id);

if (!$stmtDelProd->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Delete product failed: " . $stmtDelProd->error,
    ]);
    $stmtDelProd->close();
    exit;
}

$stmtDelProd->close();

// 4) Remove image files from disk
foreach ($imagesToDelete as $relPath) {
    // $relPath is like "product_images/filename.jpg"
    $fullPath = __DIR__ . "/" . $relPath;

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

echo json_encode([
    "status" => "success",
    "message" => "Product deleted successfully",
    "product_id" => $id,
]);

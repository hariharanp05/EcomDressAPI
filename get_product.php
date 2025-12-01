<?php
require "config.php";

header("Content-Type: application/json");

$id = $_GET["id"] ?? null;
$id = (int)$id; // cast to integer

if ($id <= 0) {
    echo json_encode(["error" => "Invalid product id"]);
    exit;
}

// 👇 base URL of backend
$baseUrl = "http://localhost/ecomdressapi";

$sql = "
    SELECT 
        id,
        name,
        price,
        original_price,
        image,
        category,
        rating,
        reviews,
        sizes,
        colors,
        description,
        inStock,
        collection_id
    FROM products
    WHERE id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["error" => "Prepare failed"]);
    exit;
}

$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $product = $result->fetch_assoc();

    // Convert types
    $product["id"] = (string)$product["id"];
    $product["price"] = (float)$product["price"];
    $product["original_price"] = $product["original_price"] !== null ? (float)$product["original_price"] : null;
    $product["rating"] = isset($product["rating"]) ? (float)$product["rating"] : 0;
    $product["reviews"] = isset($product["reviews"]) ? (int)$product["reviews"] : 0;
    $product["inStock"] = (bool)$product["inStock"];
    $product["collection_id"] = $product["collection_id"] !== null ? (int)$product["collection_id"] : null;

    // Convert comma-separated to arrays
    $product["sizes"] = $product["sizes"] !== null && $product["sizes"] !== ""
        ? explode(",", $product["sizes"])
        : [];
    $product["colors"] = $product["colors"] !== null && $product["colors"] !== ""
        ? explode(",", $product["colors"])
        : [];

    // ⭐ MAIN IMAGE: backend full URL
    if (!empty($product["image"])) {
        if (strpos($product["image"], "http") !== 0) {
            if (strpos($product["image"], "product_images/") === 0) {
                $product["image"] = $baseUrl . "/" . $product["image"];
            } else {
                $product["image"] = $baseUrl . "/product_images/" . $product["image"];
            }
        }
    } else {
        $product["image"] = null;
    }

    // ⭐ MULTIPLE IMAGES from product_images table
    $images = [];
    $imgSql = "SELECT image_url FROM product_images WHERE product_id = ?";
    if ($imgStmt = $conn->prepare($imgSql)) {
        $imgStmt->bind_param("i", $id);
        $imgStmt->execute();
        $imgResult = $imgStmt->get_result();

        while ($imgRow = $imgResult->fetch_assoc()) {
            $imgPath = $imgRow["image_url"];

            if (strpos($imgPath, "http") !== 0) {
                if (strpos($imgPath, "product_images/") === 0) {
                    $images[] = $baseUrl . "/" . $imgPath;
                } else {
                    $images[] = $baseUrl . "/product_images/" . $imgPath;
                }
            } else {
                $images[] = $imgPath;
            }
        }
        $imgStmt->close();
    }
    $product["images"] = $images;

    echo json_encode($product);
} else {
    echo json_encode(null);
}

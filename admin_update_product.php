<?php
// admin_update_product.php
require "config.php";

header("Content-Type: application/json");

// Only POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"]);
    exit;
}

function get_post($key, $default = "") {
    return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}

$id = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
if ($id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid product id.",
    ]);
    exit;
}

// Fetch existing product
$sqlSelect = "SELECT * FROM products WHERE id = ? LIMIT 1";
$stmtSel = $conn->prepare($sqlSelect);
if (!$stmtSel) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Prepare failed: " . $conn->error,
    ]);
    exit;
}
$stmtSel->bind_param("i", $id);
$stmtSel->execute();
$resSel = $stmtSel->get_result();
if ($resSel->num_rows === 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Product not found.",
    ]);
    exit;
}
$existing = $resSel->fetch_assoc();
$stmtSel->close();

// Fields from POST
$name           = get_post("name", $existing["name"]);
$price          = get_post("price", $existing["price"]);
$original_price = get_post("original_price", $existing["original_price"]);
$category       = get_post("category", $existing["category"]);
$collection_id  = get_post("collection_id", $existing["collection_id"]);
$sizes          = get_post("sizes", $existing["sizes"]);
$colors         = get_post("colors", $existing["colors"]);
$description    = get_post("description", $existing["description"]);
$inStock        = get_post("inStock", (string)$existing["inStock"]);

// normalize
$price          = (string)$price;
$original_price = $original_price !== "" ? (string)$original_price : null;
$collection_id  = $collection_id !== "" ? (string)$collection_id : null;
$inStock        = $inStock === "1" ? "1" : "0";

// keep existing rating & reviews
$rating  = isset($existing["rating"]) ? (string)$existing["rating"] : "0";
$reviews = isset($existing["reviews"]) ? (string)$existing["reviews"] : "0";

// image folders
$uploadDir   = __DIR__ . "/product_images/";
$relativeDir = "product_images/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// ---- MAIN IMAGE ----
$mainImagePath = null;

if (isset($_FILES["main_image"]) && is_uploaded_file($_FILES["main_image"]["tmp_name"])) {
    $tmpName  = $_FILES["main_image"]["tmp_name"];
    $origName = $_FILES["main_image"]["name"];
    $ext      = pathinfo($origName, PATHINFO_EXTENSION);
    $safeName = preg_replace("/[^A-Za-z0-9_\-\.]/", "_", pathinfo($origName, PATHINFO_FILENAME));

    $newFileName = time() . "_main_" . $safeName . "." . $ext;
    $targetPath  = $uploadDir . $newFileName;
    $relative    = $relativeDir . $newFileName;

    if (move_uploaded_file($tmpName, $targetPath)) {
        // delete old main image file if exists
        if (!empty($existing["image"])) {
            $oldPath = __DIR__ . "/" . $existing["image"];
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
        $mainImagePath = $relative;
    }
}

// final image field for DB (keep old if no new upload)
$finalImage = $mainImagePath !== null ? $mainImagePath : $existing["image"];

// ---- GALLERY IMAGES ----
$newGalleryImages = [];

if (isset($_FILES["gallery_images"]) && isset($_FILES["gallery_images"]["tmp_name"])) {
    foreach ($_FILES["gallery_images"]["tmp_name"] as $index => $tmpName) {
        if (!is_uploaded_file($tmpName)) {
            continue;
        }

        $origName = $_FILES["gallery_images"]["name"][$index];
        $ext      = pathinfo($origName, PATHINFO_EXTENSION);
        $safeName = preg_replace("/[^A-Za-z0-9_\-\.]/", "_", pathinfo($origName, PATHINFO_FILENAME));
        $newFileName = time() . "_g_" . $index . "_" . $safeName . "." . $ext;

        $targetPath  = $uploadDir . $newFileName;
        $relative    = $relativeDir . $newFileName;

        if (move_uploaded_file($tmpName, $targetPath)) {
            $newGalleryImages[] = $relative;
        }
    }
}

// if new gallery images uploaded, delete old ones & replace
if (!empty($newGalleryImages)) {
    // fetch old gallery to delete files
    $oldImgs = [];
    $qOld = "SELECT image_url FROM product_images WHERE product_id = ?";
    $stOld = $conn->prepare($qOld);
    if ($stOld) {
        $stOld->bind_param("i", $id);
        $stOld->execute();
        $resOld = $stOld->get_result();
        while ($row = $resOld->fetch_assoc()) {
            $oldImgs[] = $row["image_url"];
        }
        $stOld->close();
    }

    // delete DB rows
    $qDel = "DELETE FROM product_images WHERE product_id = ?";
    $stDel = $conn->prepare($qDel);
    if ($stDel) {
        $stDel->bind_param("i", $id);
        $stDel->execute();
        $stDel->close();
    }

    // delete files
    foreach ($oldImgs as $relPath) {
        $fullPath = __DIR__ . "/" . $relPath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    // insert new gallery images
    $qIns = "INSERT INTO product_images (product_id, image_url) VALUES (?, ?)";
    $stIns = $conn->prepare($qIns);
    if ($stIns) {
        foreach ($newGalleryImages as $imgPath) {
            $stIns->bind_param("is", $id, $imgPath);
            $stIns->execute();
        }
        $stIns->close();
    }
}

// ---- UPDATE products ----
$sqlUpdate = "UPDATE products
              SET name = ?, price = ?, original_price = ?, image = ?, category = ?,
                  collection_id = ?, rating = ?, reviews = ?, sizes = ?, colors = ?,
                  description = ?, inStock = ?
              WHERE id = ?";

$stmtUp = $conn->prepare($sqlUpdate);

if (!$stmtUp) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Prepare update failed: " . $conn->error,
    ]);
    exit;
}

$stmtUp->bind_param(
    "ssssssssssssi",
    $name,
    $price,
    $original_price,
    $finalImage,
    $category,
    $collection_id,
    $rating,
    $reviews,
    $sizes,
    $colors,
    $description,
    $inStock,
    $id
);

if (!$stmtUp->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Update product failed: " . $stmtUp->error,
    ]);
    $stmtUp->close();
    exit;
}

$stmtUp->close();

echo json_encode([
    "status" => "success",
    "message" => "Product updated successfully",
    "product_id" => $id,
    "image" => $finalImage,
]);

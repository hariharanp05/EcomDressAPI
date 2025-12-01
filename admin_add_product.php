<?php
// admin_add_product.php
require "config.php";

header("Content-Type: application/json");

// Only POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"]);
    exit;
}

// Helper to get value safely
function get_post($key, $default = "") {
    return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}

// Basic fields
$name           = get_post("name");
$price          = get_post("price");
$original_price = get_post("original_price");
$category       = get_post("category");
$collection_id  = get_post("collection_id");
$sizes          = get_post("sizes");
$colors         = get_post("colors");
$description    = get_post("description");
$inStock        = get_post("inStock", "1");  // "1" or "0"

// Validate required
if ($name === "" || $price === "") {
    echo json_encode([
        "status" => "error",
        "message" => "Name and price are required."
    ]);
    exit;
}

// Convert some values
$price          = (string) $price;
$original_price = $original_price !== "" ? (string) $original_price : null;
$collection_id  = $collection_id !== "" ? (string) $collection_id : null;
$inStock        = $inStock === "1" ? "1" : "0";

// Ratings default
$rating  = "0";   // as string, MySQL will convert to DECIMAL
$reviews = "0";

// ---------- Handle image upload ----------
$uploadDir   = __DIR__ . "/product_images/";   // physical folder
$relativeDir = "product_images/";              // path saved in DB

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$mainImage = null;   // products.image
$allImages = [];     // for product_images table

// 1) MAIN IMAGE (single)
if (isset($_FILES["main_image"]) && is_uploaded_file($_FILES["main_image"]["tmp_name"])) {
    $origName = $_FILES["main_image"]["name"];
    $ext      = pathinfo($origName, PATHINFO_EXTENSION);
    $safeName = preg_replace("/[^A-Za-z0-9_\-\.]/", "_", pathinfo($origName, PATHINFO_FILENAME));

    $newFileName = time() . "_main_" . $safeName . "." . $ext;

    $targetPath   = $uploadDir . $newFileName;
    $relativePath = $relativeDir . $newFileName;

    if (move_uploaded_file($_FILES["main_image"]["tmp_name"], $targetPath)) {
        $mainImage   = $relativePath;
        $allImages[] = $relativePath; // also store main in product_images
    }
}

// 2) GALLERY IMAGES (multiple)
if (isset($_FILES["gallery_images"]) && isset($_FILES["gallery_images"]["tmp_name"])) {
    foreach ($_FILES["gallery_images"]["tmp_name"] as $index => $tmpName) {
        if (!is_uploaded_file($tmpName)) {
            continue;
        }

        $origName = $_FILES["gallery_images"]["name"][$index];
        $ext      = pathinfo($origName, PATHINFO_EXTENSION);
        $safeName = preg_replace("/[^A-Za-z0-9_\-\.]/", "_", pathinfo($origName, PATHINFO_FILENAME));

        $newFileName = time() . "_g" . $index . "_" . $safeName . "." . $ext;

        $targetPath   = $uploadDir   . $newFileName;
        $relativePath = $relativeDir . $newFileName;

        if (move_uploaded_file($tmpName, $targetPath)) {
            // If no main image was uploaded, use the first gallery image as main
            if ($mainImage === null) {
                $mainImage = $relativePath;
            }

            $allImages[] = $relativePath;
        }
    }
}
// if no image uploaded, $mainImage can stay null
// -------------------------------------------

// Insert into products
$sql = "INSERT INTO products 
        (name, price, original_price, image, category, collection_id, rating, reviews, sizes, colors, description, inStock)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Prepare failed: " . $conn->error
    ]);
    exit;
}

// We bind everything as string; MySQL will convert where needed
$stmt->bind_param(
    "ssssssssssss",
    $name,
    $price,
    $original_price,
    $mainImage,
    $category,
    $collection_id,
    $rating,
    $reviews,
    $sizes,
    $colors,
    $description,
    $inStock
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Insert product failed: " . $stmt->error
    ]);
    exit;
}

$productId = $conn->insert_id;
$stmt->close();

// Insert additional images into product_images
if ($productId && !empty($allImages)) {
    $imgSql = "INSERT INTO product_images (product_id, image_url) VALUES (?, ?)";
    $imgStmt = $conn->prepare($imgSql);

    if ($imgStmt) {
        foreach ($allImages as $imgPath) {
            $imgStmt->bind_param("is", $productId, $imgPath);
            $imgStmt->execute();
        }
        $imgStmt->close();
    }
}

echo json_encode([
    "status" => "success",
    "message" => "Product added successfully",
    "product_id" => $productId,
]);

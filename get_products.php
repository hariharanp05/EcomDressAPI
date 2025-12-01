<?php
require "config.php"; // include DB connection

header("Content-Type: application/json");

// 👇 base URL of your backend (must match NEXT_PUBLIC_API_BASE)
$baseUrl = "http://localhost/ecomdressapi";

// Optional collection filter: /get_products.php?collection=mens
$collectionSlug = isset($_GET["collection"]) ? trim($_GET["collection"]) : null;

$products = [];

try {
    if ($collectionSlug && $collectionSlug !== "all") {
        // 🔹 Filter by collection slug (mens, womens, accessories, etc.)
        $sql = "
            SELECT 
                p.id,
                p.name,
                p.price,
                p.original_price,
                p.image,
                p.category,
                p.rating,
                p.reviews,
                p.sizes,
                p.colors,
                p.description,
                p.inStock,
                p.collection_id
            FROM products p
            INNER JOIN collections c ON p.collection_id = c.id
            WHERE c.slug = ? AND c.is_active = 1
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("s", $collectionSlug);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        // 🔹 No collection filter → return all products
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
        ";

        $result = $conn->query($sql);
        if (!$result) {
            throw new Exception("Query failed: " . $conn->error);
        }
    }

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {

            // Preserve original numeric id for product_images lookup
            $productId = (int)$row["id"];

            // Type casting
            $row["id"] = (string)$row["id"];
            $row["price"] = (float)$row["price"];
            $row["original_price"] = $row["original_price"] !== null ? (float)$row["original_price"] : null;
            $row["rating"] = isset($row["rating"]) ? (float)$row["rating"] : 0;
            $row["reviews"] = isset($row["reviews"]) ? (int)$row["reviews"] : 0;
            $row["inStock"] = (bool)$row["inStock"];

            // collection_id may be NULL
            $row["collection_id"] = $row["collection_id"] !== null ? (int)$row["collection_id"] : null;

            // Convert comma-separated values to arrays
            $row["sizes"] = $row["sizes"] !== null && $row["sizes"] !== ""
                ? explode(",", $row["sizes"])
                : [];
            $row["colors"] = $row["colors"] !== null && $row["colors"] !== ""
                ? explode(",", $row["colors"])
                : [];

            // ⭐ MAIN IMAGE → full URL from backend /product_images folder
            if (!empty($row["image"])) {
                // If DB only has filename like "tshirt1.jpg"
                // OR "product_images/tshirt1.jpg"
                if (strpos($row["image"], "http") !== 0) {
                    if (strpos($row["image"], "product_images/") === 0) {
                        $row["image"] = $baseUrl . "/" . $row["image"];
                    } else {
                        $row["image"] = $baseUrl . "/product_images/" . $row["image"];
                    }
                }
            } else {
                $row["image"] = null;
            }

            // ⭐ MULTIPLE IMAGES from product_images table
            $images = [];
            $imgSql = "SELECT image_url FROM product_images WHERE product_id = ?";
            if ($imgStmt = $conn->prepare($imgSql)) {
                $imgStmt->bind_param("i", $productId);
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
            $row["images"] = $images;

            $products[] = $row;
        }
    }

    echo json_encode($products);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to load products"
    ]);
}

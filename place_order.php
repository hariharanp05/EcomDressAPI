<?php
require "config.php"; // DB connection + headers
require "send_email.php"; // our email helper

header("Content-Type: application/json");

// Only allow POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

// Read JSON
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid JSON"]);
    exit;
}

// Extract fields
$customer_name   = $data["customer_name"] ?? "";
$email           = $data["email"] ?? "";
$phone           = $data["phone"] ?? "";
$address         = $data["address"] ?? "";
$city            = $data["city"] ?? "";
$state           = $data["state"] ?? "";
$pincode         = $data["pincode"] ?? "";

$subtotal        = $data["subtotal"] ?? 0;
$shipping_cost   = $data["shipping_cost"] ?? 0;
$tax             = $data["tax"] ?? 0;
$final_total     = $data["final_total"] ?? 0;

$payment_method  = $data["payment_method"] ?? "COD"; 
$items           = $data["items"] ?? [];

// Validate required fields
if (
    empty($customer_name) || empty($email) || empty($phone) || empty($address) ||
    empty($city) || empty($state) || empty($pincode) ||
    !is_array($items) || count($items) === 0
) {
    http_response_code(400);
    echo json_encode(["error" => "Missing required order fields"]);
    exit;
}

$conn->begin_transaction();

try {

    // Insert into orders table
    $stmt = $conn->prepare("
        INSERT INTO orders
        (customer_name, email, phone, address, city, state, pincode,
         subtotal, shipping_cost, tax, final_total, payment_method)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "sssssssdddss",
        $customer_name,
        $email,
        $phone,
        $address,
        $city,
        $state,
        $pincode,
        $subtotal,
        $shipping_cost,
        $tax,
        $final_total,
        $payment_method
    );

    $stmt->execute();
    $order_id = $stmt->insert_id;
    $stmt->close();

    // Insert each order item
    $stmtItem = $conn->prepare("
        INSERT INTO order_items
        (order_id, product_id, product_name, size, color, quantity, price, subtotal)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($items as $item) {
        $product_id   = (int)($item["product_id"] ?? 0);
        $product_name = $item["product_name"] ?? "";
        $size         = $item["size"] ?? "";
        $color        = $item["color"] ?? "";  // string, not int
        $quantity     = (int)($item["quantity"] ?? 1);
        $price        = (float)($item["price"] ?? 0);
        $itemSubtotal = $price * $quantity;

        $stmtItem->bind_param(
            "iisssidd",
            $order_id,
            $product_id,
            $product_name,
            $size,
            $color,
            $quantity,
            $price,
            $itemSubtotal
        );

        $stmtItem->execute();
    }

    $stmtItem->close();

    // ✅ Commit DB transaction
    $conn->commit();

    // -------------------------------
    // EMAILS (Customer + Owner)
    // -------------------------------

    // Build items HTML list for email
    $itemsHtml = "";
    foreach ($items as $item) {
        $pName   = $item["product_name"] ?? "";
        $pSize   = $item["size"] ?? "";
        $pColor  = $item["color"] ?? "";
        $pQty    = (int)($item["quantity"] ?? 1);
        $pPrice  = (float)($item["price"] ?? 0);
        $lineTotal = $pPrice * $pQty;

        $itemsHtml .= "<li>"
            . htmlspecialchars($pName)
            . ($pSize ? " | Size: " . htmlspecialchars($pSize) : "")
            . ($pColor ? " | Color: " . htmlspecialchars($pColor) : "")
            . " | Qty: {$pQty}"
            . " | Price: ₹" . number_format($pPrice, 2)
            . " | Line Total: ₹" . number_format($lineTotal, 2)
            . "</li>";
    }

    // -------- Customer Email --------
    if (!empty($email)) {
        $subjectCustomer = "Your EA Clothing Order #{$order_id}";

        $bodyCustomer = "
            <h2>Thank you for your order, " . htmlspecialchars($customer_name) . "!</h2>
            <p>We have received your order and are currently processing it.</p>
            <p><strong>Order ID:</strong> {$order_id}</p>
            <p><strong>Order Summary:</strong></p>
            <ul>
                <li>Subtotal: ₹" . number_format($subtotal, 2) . "</li>
                <li>Shipping: ₹" . number_format($shipping_cost, 2) . "</li>
                <li>Tax: ₹" . number_format($tax, 2) . "</li>
                <li><strong>Total: ₹" . number_format($final_total, 2) . "</strong></li>
                <li>Payment Method: " . htmlspecialchars($payment_method) . "</li>
            </ul>
            <p><strong>Items:</strong></p>
            <ul>{$itemsHtml}</ul>
            <p><strong>Shipping Address:</strong><br>
                " . nl2br(htmlspecialchars("{$address}, {$city}, {$state} - {$pincode}")) . "
            </p>
            <p>We will contact you on <strong>" . htmlspecialchars($phone) . "</strong> if needed.</p>
            <p>Love,<br>EA Clothing</p>
        ";

        // Fire and forget; we don't want to fail order just because mail failed
        sendAppMail($email, $subjectCustomer, $bodyCustomer);
    }

    // -------- Owner Email --------
    $ownerEmail = "hariharanhgs6575@gmail.com"; // TODO: change to your real email

    $subjectOwner = "New Order #{$order_id} - EA Clothing";

    $bodyOwner = "
        <h2>New Order Received</h2>
        <p><strong>Order ID:</strong> {$order_id}</p>
        <p><strong>Name:</strong> " . htmlspecialchars($customer_name) . "</p>
        <p><strong>Email:</strong> " . htmlspecialchars($email) . "</p>
        <p><strong>Phone:</strong> " . htmlspecialchars($phone) . "</p>
        <p><strong>Address:</strong><br>
            " . nl2br(htmlspecialchars("{$address}, {$city}, {$state} - {$pincode}")) . "
        </p>
        <p><strong>Order Summary:</strong></p>
        <ul>
            <li>Subtotal: ₹" . number_format($subtotal, 2) . "</li>
            <li>Shipping: ₹" . number_format($shipping_cost, 2) . "</li>
            <li>Tax: ₹" . number_format($tax, 2) . "</li>
            <li><strong>Total: ₹" . number_format($final_total, 2) . "</strong></li>
            <li>Payment Method: " . htmlspecialchars($payment_method) . "</li>
        </ul>
        <p><strong>Items:</strong></p>
        <ul>{$itemsHtml}</ul>
    ";

    sendAppMail($ownerEmail, $subjectOwner, $bodyOwner);

    // API response back to frontend
    echo json_encode([
        "success"   => true,
        "order_id"  => $order_id,
        "message"   => "Order placed successfully"
    ]);

} catch (Exception $e) {

    $conn->rollback();
    http_response_code(500);

    echo json_encode([
        "error" => "Order failed",
        "details" => $e->getMessage()
    ]);
}

$conn->close();

<?php
// config.php

$host = "localhost";
$user = "root";        // XAMPP default
$pass = "";            // XAMPP default (empty)
$db   = "ecomdress";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(["error" => "DB connection failed"]));
}
// else{
//     echo "connected";
// }

$conn->set_charset("utf8mb4");

// CORS + JSON headers
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: http://localhost:3000"); // your Next app
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    exit;
}

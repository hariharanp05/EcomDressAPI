<?php
require "config.php";
header("Content-Type: application/json");

$sql = "SELECT id, name, slug FROM collections WHERE is_active = 1 ORDER BY sort_order ASC, name ASC";
$result = $conn->query($sql);

$collections = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $collections[] = [
            "id"   => (int)$row["id"],
            "name" => $row["name"],
            "slug" => $row["slug"],
        ];
    }
}

echo json_encode($collections);

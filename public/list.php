<?php
include 'config.php';

$type = $_GET['type'] ?? '';

if (!in_array($type, ['merchant', 'seller', 'agency'])) {
  echo json_encode(["status" => "error", "message" => "Invalid type"]);
  exit;
}

$sql = "SELECT * FROM listings WHERE type='$type'";
$result = $conn->query($sql);

$data = [];
while ($row = $result->fetch_assoc()) {
  $data[] = [
    "id" => $row["id"],
    "name" => $row["name"],
    "country" => $row["country"],
    "details" => $row["details"]
  ];
}

echo json_encode(["status" => "success", "data" => $data]);
?>

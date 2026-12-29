<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "swanstar_api";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "Database connection failed"
    ]));
}

header("Content-Type: application/json");
?>

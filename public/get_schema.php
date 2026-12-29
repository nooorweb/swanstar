<?php
require 'config.php';
$result = $conn->query("DESCRIBE room_participants");
while ($row = $result->fetch_assoc()) {
    print_r($row);
}

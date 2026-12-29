<?php
include 'public/config.php';
$res = $conn->query("SHOW COLUMNS FROM daily_signin_history");
while($row = $res->fetch_assoc()) {
    echo $row['Field'] . "\n";
}

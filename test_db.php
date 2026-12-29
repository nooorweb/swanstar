<?php
require 'public/config.php';
$res = $conn->query("SHOW COLUMNS FROM withdrawal_requests");
while ($row = $res->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Null'] . " - " . $row['Default'] . "\n";
}
echo "---- user_messages ----\n";
$res2 = $conn->query("SHOW COLUMNS FROM user_messages");
while ($row = $res2->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Null'] . " - " . $row['Default'] . "\n";
}
echo "---- admin_messages ----\n";
$res3 = $conn->query("SHOW COLUMNS FROM admin_messages");
while ($row = $res3->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Null'] . " - " . $row['Default'] . "\n";
}

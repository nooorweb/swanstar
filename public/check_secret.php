<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require 'config.php';
$res = $conn->query("SELECT * FROM app_settings WHERE setting_key LIKE '%secret%'");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo $row['setting_key'] . ": " . $row['setting_value'] . "\n";
    }
} else {
    echo "Query failed\n";
}
echo "Done checking secrets.\n";

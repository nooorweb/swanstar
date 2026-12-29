<?php
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['action'] = 'create';
$_POST['user_id'] = 786; // Assuming user 786 exists from earlier logs
$_POST['agency_name'] = 'Test Agency Creation';
$_POST['country'] = 'PK';
session_start();
$_SESSION['user_id'] = 1; // Assuming admin 1 exists
$_SESSION['role'] = 'admin'; // God Admin
ob_start();
require 'public/agency_manager.php';
$out = ob_get_clean();
echo "RESPONSE: " . $out . "\n";

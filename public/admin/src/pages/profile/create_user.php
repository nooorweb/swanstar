<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
  header('Location: ../../../login/');
  exit();
}

// Canonical sub-admin management UI lives on created.php
header('Location: ' . BASE_URL . 'pages/profile/created.php');
exit();
?>

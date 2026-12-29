<?php
// index.php
include __DIR__ . '/config.php';

if (isset($_SESSION['user_id'])) {
    header("Location: src/");
    exit();
} else {
    header("Location: login/");
    exit();
}

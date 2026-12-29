<?php
include 'public/config.php';
$conn->query("UPDATE app_settings SET setting_value = '1' WHERE setting_name = 'game_provider_sud_enabled'");
echo "Enabled\n";

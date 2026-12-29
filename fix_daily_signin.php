<?php
include 'public/config.php';
$conn->query("ALTER TABLE daily_signin_history ADD COLUMN reward_day INT NOT NULL DEFAULT 1 AFTER claim_date");
echo "Done\n";

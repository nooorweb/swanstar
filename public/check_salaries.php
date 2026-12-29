<?php
require __DIR__ . '/config.php';
$conn->query("SET NAMES utf8mb4");

function getCount($conn, $table) {
    $res = $conn->query("SELECT period_ym, COUNT(*) as c FROM $table WHERE dry_run=0 GROUP BY period_ym");
    if (!$res) return "0 rows (or table missing)";
    $out = [];
    while($row = $res->fetch_assoc()){
        $out[] = $row['period_ym'] . ': ' . $row['c'];
    }
    return empty($out) ? '0 rows' : implode(', ', $out);
}

echo "Agent Salaries: " . getCount($conn, 'agency_salary_payouts') . "\n";
echo "Host Salaries: " . getCount($conn, 'agency_host_salary_payouts') . "\n";
echo "Staff Commissions: " . getCount($conn, 'staff_commission_payouts') . "\n";

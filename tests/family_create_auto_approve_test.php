<?php
declare(strict_types=1);

$checks = 0;
function family_create_assert(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $checks++;
    echo "PASS: $label\n";
}

$create = (string) file_get_contents(__DIR__ . '/../public/create_family.php');
$helper = (string) file_get_contents(__DIR__ . '/../public/family_helper.php');
$mine = (string) file_get_contents(__DIR__ . '/../public/get_my_family.php');
$list = (string) file_get_contents(__DIR__ . '/../public/get_families.php');

family_create_assert(substr_count($create, "'approved', NOW()") === 2, 'create_family inserts approved families');
family_create_assert(!str_contains($create, "'pending', NULL, NULL, NULL, NULL, NULL"), 'create_family no longer inserts pending');
family_create_assert(str_contains($create, 'UPDATE users SET is_family = 1 WHERE id = ?'), 'create_family marks leader as family member');
family_create_assert(str_contains($create, 'Family created successfully.'), 'create_family success message is live');
family_create_assert(!str_contains($create, 'waiting for admin approval'), 'create_family success no longer waits for admin');
family_create_assert(str_contains($helper, 'function family_auto_approve_pending'), 'helper auto-approves pending families');
family_create_assert(str_contains($helper, "WHERE approval_status = 'pending'"), 'auto-approve targets pending rows only');
family_create_assert(str_contains($mine, 'family_ensure_schema($conn)'), 'get_my_family runs auto-approve via schema helper');
family_create_assert(str_contains($list, 'family_ensure_schema($conn)'), 'get_families runs auto-approve via schema helper');
family_create_assert(str_contains($list, "f.approval_status = 'approved'"), 'public list still shows approved families');

echo "Family create auto-approve checks: {$checks} passed\n";

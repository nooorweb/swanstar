<?php

require_once __DIR__ . '/../public/unique_id_history_helpers.php';

$cases = [
    'king' => true,
    'KING' => true,
    '123' => true,
    'king123' => true,
    'A1B2C3D4E5F6' => true,
    '' => false,
    'king 123' => false,
    'king-123' => false,
    'king_123' => false,
    'king@123' => false,
    'abcdefghijkl1' => false,
];

$failed = [];
foreach ($cases as $candidate => $expected) {
    $actual = unique_id_is_valid_change($candidate);
    if ($actual !== $expected) {
        $failed[] = sprintf(
            '%s: expected %s, got %s',
            var_export($candidate, true),
            $expected ? 'valid' : 'invalid',
            $actual ? 'valid' : 'invalid'
        );
    }
}

if ($failed !== []) {
    fwrite(STDERR, "Unique ID validation failures:\n- " . implode("\n- ", $failed) . "\n");
    exit(1);
}

echo 'Unique ID validation passed (' . count($cases) . " cases).\n";

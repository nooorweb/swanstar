<?php
declare(strict_types=1);

// Exercise the real gift effects function without a database or wallet changes.
$effectsEnabled = true;
$roomEffectsApply = true;
$cosmeticsFail = false;
$cosmeticCalls = [];

function room_effects_is_sukoon(): bool
{
    return $GLOBALS['roomEffectsApply'];
}

function room_effects_get_settings(mysqli $conn, int $roomId): array
{
    return ['gift_special_effects_enabled' => $GLOBALS['effectsEnabled']];
}

function backpack_build_live_look(mysqli $conn, int $userId): array
{
    $GLOBALS['cosmeticCalls'][] = $userId;
    if ($GLOBALS['cosmeticsFail']) {
        throw new Error('Simulated cosmetic enrichment failure');
    }
    return ['frame' => 'sender-' . $userId . '.svga'];
}

require_once __DIR__ . '/../public/room_effects_helpers.php';
require_once __DIR__ . '/../public/gift_broadcast_helper.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$conn = mysqli_init();
$payload = [
    'transaction_id' => 123,
    'room_id' => 55,
    'sender_id' => '101',
    'receiver_id' => 202,
    'gift_id' => 45,
    'gift_video' => 'https://example.com/gift.mp4',
    'gift_svg' => 'https://example.com/gift.svga',
    'gift_animation' => 'https://example.com/gift.svga',
    'animation_file' => 'https://example.com/gift.svga',
    'gift_file' => 'https://example.com/gift.svga',
    'gift_image' => 'https://example.com/gift.png',
];
$failures = 0;
$cases = [
    ['name' => 'Enabled room uses sender cosmetics and preserves media', 'room' => 55],
    ['name' => 'Disabled effects suppress media', 'room' => 55, 'enabled' => false],
    ['name' => 'Roomless gift preserves media', 'room' => 0, 'enabled' => false],
    ['name' => 'Brand bypass preserves media', 'room' => 55, 'enabled' => false, 'applies' => false],
    ['name' => 'Missing sender skips cosmetics', 'room' => 55, 'sender' => null],
    ['name' => 'Zero sender skips cosmetics', 'room' => 55, 'sender' => 0],
    ['name' => 'Cosmetic Error does not block gift event', 'room' => 55, 'throws' => true],
    ['name' => 'Cosmetic Error does not block roomless gift', 'room' => 0, 'throws' => true],
];

foreach ($cases as $case) {
    $effectsEnabled = $case['enabled'] ?? true;
    $roomEffectsApply = $case['applies'] ?? true;
    $cosmeticsFail = $case['throws'] ?? false;
    $cosmeticCalls = [];
    $input = $payload;
    if (array_key_exists('sender', $case)) {
        unset($input['sender_id']);
        if ($case['sender'] !== null) {
            $input['sender_id'] = $case['sender'];
        }
    }
    try {
        $result = room_effects_apply_gift_broadcast($conn, $case['room'], $input);
        $expectedEffects = !$roomEffectsApply || $case['room'] <= 0 || $effectsEnabled;
        $expectedCalls = (int) ($input['sender_id'] ?? 0) > 0 ? [101] : [];
        $valid = $result['show_gift_effects'] === $expectedEffects
            && $result['gift_special_effects_enabled'] === $expectedEffects
            && $cosmeticCalls === $expectedCalls
            && $result['transaction_id'] === $payload['transaction_id']
            && $result['receiver_id'] === $payload['receiver_id'];
        foreach (['gift_video', 'gift_svg', 'gift_animation', 'animation_file', 'gift_file', 'gift_image'] as $field) {
            $valid = $valid && ($expectedEffects
                ? ($result[$field] ?? null) === $payload[$field]
                : !array_key_exists($field, $result));
        }
        if ($expectedCalls !== [] && !$cosmeticsFail) {
            $valid = $valid && ($result['cosmetics']['frame'] ?? '') === 'sender-101.svga';
        } else {
            $valid = $valid && !array_key_exists('cosmetics', $result);
        }
        $frame = gift_broadcast_ws_envelope('gift:sent', $result);
        $valid = $valid && $frame !== null
            && $frame['event'] === 'gift:sent'
            && $frame['data']['transaction_id'] === $payload['transaction_id'];
        if (!$valid) {
            throw new RuntimeException('Unexpected gift payload or cosmetic lookup');
        }
        echo "PASS: {$case['name']}\n";
    } catch (Throwable $e) {
        $failures++;
        echo "FAIL: {$case['name']}: {$e->getMessage()}\n";
    }
}

restore_error_handler();
echo (count($cases) - $failures) . '/' . count($cases) . " gift broadcast checks passed\n";
exit($failures === 0 ? 0 : 1);

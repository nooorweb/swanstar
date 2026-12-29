<?php
declare(strict_types=1);

require_once __DIR__ . '/wavegames_common.php';

wavegames_apply_cors();

if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
    wavegames_wallet_error('POST required', 405);
}

try {
    $userId = wavegames_require_auth_user_id();
    $body = wavegames_read_json_body();

    // WaveGames docs: betAmount + type; extra fields (transactionId, gameName) must be accepted.
    // Also accept common aliases so type=2 still credits if they send winAmount.
    $betAmountRaw = wavegames_pick($body, [
        'betAmount', 'bet_amount', 'amount', 'winAmount', 'win_amount', 'creditAmount', 'credit_amount',
    ], null);
    $typeRaw = wavegames_pick($body, ['type'], null);
    $transactionId = trim((string) wavegames_pick($body, [
        'transactionId', 'transaction_id', 'txId', 'tx_id', 'orderId', 'order_id',
    ], ''));
    $gameName = trim((string) wavegames_pick($body, ['gameName', 'game_name', 'game'], ''));

    wavegames_log('submit_flow_request', [
        'user_id' => $userId,
        'betAmount' => $betAmountRaw,
        'type' => $typeRaw,
        'transactionId' => $transactionId !== '' ? $transactionId : null,
        'gameName' => $gameName !== '' ? $gameName : null,
        'body_keys' => array_keys($body),
    ]);

    if ($betAmountRaw === null || $betAmountRaw === '' || !is_numeric($betAmountRaw)) {
        wavegames_log('submit_flow_reject', ['user_id' => $userId, 'reason' => 'invalid_betAmount', 'raw' => $betAmountRaw]);
        wavegames_wallet_error('Invalid body', 422);
    }
    if ($typeRaw === null || $typeRaw === '' || !is_numeric($typeRaw)) {
        wavegames_log('submit_flow_reject', ['user_id' => $userId, 'reason' => 'invalid_type', 'raw' => $typeRaw]);
        wavegames_wallet_error('Invalid body', 422);
    }

    $betAmount = (float) $betAmountRaw;
    $type = (int) $typeRaw;

    $result = wavegames_apply_submit_flow(
        wavegames_db(),
        $userId,
        $betAmount,
        $type,
        $transactionId,
        $gameName
    );
    if (empty($result['ok'])) {
        $extra = [];
        if (isset($result['data']) && is_array($result['data'])) {
            $extra['data'] = $result['data'];
        }
        wavegames_log('submit_flow_reject', [
            'user_id' => $userId,
            'type' => $type,
            'betAmount' => $betAmount,
            'transactionId' => $transactionId !== '' ? $transactionId : null,
            'message' => (string) ($result['message'] ?? 'failed'),
            'code' => (int) ($result['code'] ?? 422),
        ]);
        wavegames_wallet_error(
            (string) ($result['message'] ?? 'failed'),
            (int) ($result['code'] ?? 422),
            $extra
        );
    }

    wavegames_json_response([
        'success' => true,
        'message' => 'success',
        'data' => $result['data'],
    ]);
} catch (Throwable $e) {
    wavegames_log('submit_flow_exception', ['error' => $e->getMessage()]);
    wavegames_wallet_error('Please try again later', 500);
}

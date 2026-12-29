<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();
hiveplay_require_post();

try {
    $t0 = microtime(true);
    $body = hiveplay_read_json_body();

    $verified = hiveplay_verify_inbound_request($body);
    if (empty($verified['ok'])) {
        hiveplay_callback_fail((int) ($verified['code'] ?? 1001), (string) ($verified['message'] ?? 'invalid signature'));
    }

    $result = hiveplay_apply_balance_change(hiveplay_db(), $body);
    if (empty($result['ok'])) {
        hiveplay_callback_fail(
            (int) ($result['code'] ?? 500),
            (string) ($result['message'] ?? 'settlement failed'),
            is_array($result['data'] ?? null) ? $result['data'] : []
        );
    }

    $balance = (int) ($result['currency_balance'] ?? 0);

    // Flush immediately — game UI must not wait on ledger / announce.
    $GLOBALS['__hiveplay_defer_exit'] = true;
    hiveplay_callback_ok(['currency_balance' => $balance]);
    hiveplay_finish_response_to_client();

    $ms = (int) round((microtime(true) - $t0) * 1000);
    if ($ms >= 80) {
        hiveplay_log('change_balance_slow', [
            'ms' => $ms,
            'user_id' => $result['user_id'] ?? null,
            'diff' => $result['currency_diff'] ?? null,
            'order_id' => $result['order_id'] ?? null,
        ]);
    }

    $conn = hiveplay_db();
    if (!empty($result['defer_ledger']) && is_array($result['ledger'] ?? null)) {
        try {
            hiveplay_persist_balance_ledger($conn, $result['ledger']);
        } catch (Throwable $e) {
            // ignore — claim row is source of truth for retries
        }
    }
    if (!empty($result['defer_side_effects'])) {
        try {
            hiveplay_run_balance_side_effects($conn, $result);
        } catch (Throwable $e) {
            // ignore
        }
    }
    exit;
} catch (Throwable $e) {
    hiveplay_log('change_balance_unhandled', ['error' => $e->getMessage()]);
    hiveplay_callback_fail(500, 'Please try again later');
}

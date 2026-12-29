<?php
declare(strict_types=1);

/**
 * A win is paid only from coins this round actually took.
 * 100 covers Luck 77 (top box is 77) and the same style of room game.
 * A credit with no recorded stake is refused.
 * A credit above the cap is cut down to the cap and still paid.
 */
function game_payout_max_multiple(): int
{
    return 100;
}

/** Used when a provider has no round id and must look at the latest bets. */
function game_payout_recent_stake_seconds(): int
{
    return 180;
}

/**
 * @return array{ok:bool,retry:bool,message:string,pay:int,clamped:bool}
 */
function game_payout_check(int $stake, int $alreadyPaid, int $credit, bool $refundOnly = false): array
{
    if ($credit <= 0) {
        return ['ok' => true, 'retry' => false, 'message' => '', 'pay' => $credit, 'clamped' => false];
    }
    $stake = max(0, $stake);
    $alreadyPaid = max(0, $alreadyPaid);
    $multiple = $refundOnly ? 1 : game_payout_max_multiple();
    $cap = $stake * $multiple;
    $room = $cap - $alreadyPaid;
    if ($room <= 0) {
        return ['ok' => false, 'retry' => false, 'message' => 'payout exceeds stake', 'pay' => 0, 'clamped' => false];
    }
    if ($credit > $room) {
        return ['ok' => true, 'retry' => false, 'message' => '', 'pay' => $room, 'clamped' => true];
    }
    return ['ok' => true, 'retry' => false, 'message' => '', 'pay' => $credit, 'clamped' => false];
}

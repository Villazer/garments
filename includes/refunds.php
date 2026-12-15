<?php
/**
 * Refund records (migration 010, interview Q26: the client writes a letter).
 * The cashier pays the refund; this only records it. Manager/admin only
 * (permission orders.override, checked by the page).
 */

if (!function_exists('rf_types')) {

function rf_types(): array
{
    return ['order_cancelled' => 'Cancelled order', 'toga_deposit' => 'Toga deposit', 'other' => 'Other'];
}

function rf_q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function rf_cents($v): int
{
    return (int) round(((float) $v) * 100);
}

function rf_paid_cents(int $order_id): int
{
    return rf_cents(rf_q('SELECT COALESCE(SUM(amount_paid), 0) FROM payments WHERE order_id = ?', [$order_id])->fetchColumn());
}

function rf_refunded_cents(int $order_id): int
{
    return rf_cents(rf_q('SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE order_id = ?', [$order_id])->fetchColumn());
}

function rf_list(int $order_id): array
{
    return rf_q(
        'SELECT r.*, u.full_name AS approved_by_name FROM refunds r LEFT JOIN users u ON u.user_id = r.approved_by
          WHERE r.order_id = ? ORDER BY r.refund_id',
        [$order_id]
    )->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array ['ok'=>bool,'message'=>string] */
function rf_record(int $order_id, array $in, int $user_id): array
{
    $paid = rf_paid_cents($order_id);
    if ($paid <= 0) {
        return ['ok' => false, 'message' => 'This order has no payment record, so there is nothing to refund.'];
    }
    $type = (string) ($in['refund_type'] ?? '');
    if (!isset(rf_types()[$type])) {
        return ['ok' => false, 'message' => 'Choose what the refund is for.'];
    }
    $raw = str_replace([',', '₱', ' '], '', (string) ($in['amount'] ?? ''));
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw) || (float) $raw <= 0) {
        return ['ok' => false, 'message' => 'Enter the refund amount, for example 350 or 350.00.'];
    }
    $amount = rf_cents($raw);
    $left = $paid - rf_refunded_cents($order_id);
    if ($amount > $left) {
        return ['ok' => false, 'message' => 'The refund is more than what is left to refund (₱' . number_format($left / 100, 2) . ').'];
    }
    $letter = trim((string) ($in['letter_received_on'] ?? ''));
    $d = DateTime::createFromFormat('!Y-m-d', $letter);
    if (!$d || $d->format('Y-m-d') !== $letter || $letter > date('Y-m-d')) {
        return ['ok' => false, 'message' => 'Enter the date of the client\'s refund letter (not in the future). A letter is required for a refund.'];
    }
    $reason = trim((string) ($in['reason'] ?? ''));
    $len = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);
    if ($len < 3 || $len > 255) {
        return ['ok' => false, 'message' => 'Give a reason of 3 to 255 characters.'];
    }
    $ref = trim((string) ($in['refund_ref_no'] ?? ''));
    if (strlen($ref) > 30) {
        return ['ok' => false, 'message' => 'The cashier reference number must be 30 characters or fewer.'];
    }

    rf_q(
        'INSERT INTO refunds (order_id, refund_type, amount, letter_received_on, refund_ref_no, reason, approved_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$order_id, $type, number_format($amount / 100, 2, '.', ''), $letter, $ref === '' ? null : $ref, $reason, $user_id]
    );
    rf_q(
        "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, new_values, ip_address)
         VALUES (?, 'refund_recorded', 'orders', ?, ?, ?)",
        [$user_id, (string) $order_id, json_encode(['type' => $type, 'amount' => number_format($amount / 100, 2, '.', ''), 'letter' => $letter]),
         isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
    );
    return ['ok' => true, 'message' => 'Refund of ₱' . number_format($amount / 100, 2) . ' recorded.'];
}

}

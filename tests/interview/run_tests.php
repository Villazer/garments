<?php
/** php tests/interview/run_tests.php  (scratch DB wmsu_garment_shop = schema + seed + migration 010; never real data) */
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=wmsu_garment_shop;charset=utf8mb4', 'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return $pdo;
}
function db_run($s, $p = []) { $st = db()->prepare($s); $st->execute($p); return $st; }
function db_all($s, $p = []) { return db_run($s, $p)->fetchAll(); }
function db_value($s, $p = []) { $v = db_run($s, $p)->fetchColumn(); return $v === false ? null : $v; }
function get_setting($k, $d = null) { $v = db_value('SELECT setting_value FROM settings WHERE setting_key = ?', [$k]); return $v === null ? $d : $v; }
function money($x) { return '₱' . number_format((float) $x, 2); }
function format_date($v) { return date('M j, Y', strtotime($v)); }
require __DIR__ . '/../../includes/toga_rules.php';
require __DIR__ . '/../../includes/refunds.php';

$pass = 0; $fail = 0;
function check(string $n, bool $ok, string $x = ''): void { global $pass, $fail; if ($ok) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n $x\n"; } }
function one($s, $p = []) { return db_value($s, $p); }

echo "Late fine\n";
check('on time = 0', tog_late_fine('2026-12-13', '2026-12-13')['amount'] === '0.00');
check('early = 0', tog_late_days('2026-12-13', '2026-12-10') === 0);
$f = tog_late_fine('2026-12-13', '2026-12-16');
check('3 days late = 300.00', $f['days'] === 3 && $f['amount'] === '300.00', json_encode($f));
check('time part ignored', tog_late_days('2026-12-13 12:00:00', '2026-12-14 08:00:00') === 1);
check('missing date = 0', tog_late_days(null, '2026-12-14') === 0);

echo "Settings and catalog\n";
check('claim period 10', (int) get_setting('claim_period_days') === 10);
check('four graduate toga items with deposit', (int) one("SELECT COUNT(*) FROM items WHERE item_type='rental' AND deposit_amount = 1000") === 4);
check('bachelor toga has no deposit', one("SELECT deposit_amount FROM items WHERE item_code='TOGA-BACH'") === null);
check('tailored item has 10 day lead time', (int) one("SELECT lead_time_days FROM items WHERE item_code='SHS-SLACKS'") === 10);
$ex = tog_item_extras([(int) one("SELECT item_id FROM items WHERE item_code='TOGA-MD'")]);
check('extras give deposit and level', count($ex) === 1 && reset($ex)['deposit'] === 1000.0 && reset($ex)['level'] === 'Graduate School');
check('rules summary mentions the fine', strpos(implode(' ', tog_rules_summary()), '₱100.00') !== false);

echo "Due date trigger and default deposit\n";
db_run('UPDATE academic_periods SET graduation_date = NULL');
$mv = (int) one("SELECT variant_id FROM item_variants WHERE sku='TOGA-MASTERS-M'");
$mk = function (int $cust, int $stu, string $ref) use ($mv) {
    db_run("INSERT INTO orders (order_no, order_ref, order_type, status, source, customer_id, student_id, academic_period_id)
            VALUES (?, ?, 'rental', 'requested', 'online', ?, ?, 1)", ['T-' . $ref, $ref, $cust, $stu]);
    $id = (int) db()->lastInsertId();
    db_run('CALL sp_add_order_item(?, ?, 1, 0)', [$id, $mv]);
    db_run('CALL sp_approve_order(?, 2)', [$id]);
    return $id;
};
$o1 = $mk(2, 2, 'T-DUE1');
$r = db_all('SELECT r.due_date, r.deposit_amount FROM rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id WHERE oi.order_id=?', [$o1])[0];
check('no graduation date: keeps end of period', $r['due_date'] === '2026-12-18', json_encode($r));
check('deposit copied from the item', $r['deposit_amount'] === '1000.00');
db_run("UPDATE orders SET status='cancelled' WHERE order_id=?", [$o1]);
db_run("UPDATE rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id SET r.status='cancelled' WHERE oi.order_id=?", [$o1]);
db_run("UPDATE item_variants SET quantity_reserved = quantity_reserved - 1 WHERE variant_id=?", [$mv]);
db_run('UPDATE order_items SET stock_held=0 WHERE order_id=?', [$o1]);

db_run("UPDATE academic_periods SET graduation_date = '2026-12-12' WHERE is_current = 1");
$o2 = $mk(3, 3, 'T-DUE2');
$r = db_all('SELECT r.due_date FROM rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id WHERE oi.order_id=?', [$o2])[0];
check('graduation 12 Dec -> due 13 Dec (day after)', $r['due_date'] === '2026-12-13', json_encode($r));
db_run("UPDATE rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id SET r.status='cancelled', r.due_date='2026-01-01' WHERE oi.order_id=?", [$o2]);
db_run("UPDATE rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id SET r.status='reserved' WHERE oi.order_id=?", [$o2]);
check('re-activated rental gets the graduation due date again', one('SELECT r.due_date FROM rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id WHERE oi.order_id=?', [$o2]) === '2026-12-13');
db_run("UPDATE academic_periods SET graduation_date = NULL");

echo "Refunds\n";
$paid_order = (int) one("SELECT order_id FROM orders WHERE order_ref='GS-5B7N1VC8'");   // paid 330.00
$ok = ['refund_type' => 'order_cancelled', 'amount' => '330', 'letter_received_on' => date('Y-m-d'), 'reason' => 'Customer withdrew', 'refund_ref_no' => 'RF-1'];
check('no payment = refused', !rf_record((int) one("SELECT order_id FROM orders WHERE order_ref='GS-7K4Q9M2X'"), $ok, 3)['ok']);
check('letter date required', !rf_record($paid_order, array_merge($ok, ['letter_received_on' => '']), 3)['ok']);
check('future letter date refused', !rf_record($paid_order, array_merge($ok, ['letter_received_on' => date('Y-m-d', strtotime('+2 days'))]), 3)['ok']);
check('more than paid refused', !rf_record($paid_order, array_merge($ok, ['amount' => '330.01']), 3)['ok']);
check('bad amount refused', !rf_record($paid_order, array_merge($ok, ['amount' => 'abc']), 3)['ok']);
check('bad type refused', !rf_record($paid_order, array_merge($ok, ['refund_type' => 'x']), 3)['ok']);
check('partial refund ok', rf_record($paid_order, array_merge($ok, ['amount' => '100']), 3)['ok'] && rf_refunded_cents($paid_order) === 10000);
check('cannot refund more than what is left', !rf_record($paid_order, array_merge($ok, ['amount' => '230.01']), 3)['ok']);
check('rest ok, then nothing left', rf_record($paid_order, array_merge($ok, ['amount' => '230.00', 'refund_ref_no' => '']), 3)['ok'] && rf_paid_cents($paid_order) - rf_refunded_cents($paid_order) === 0);
check('refund audited', (int) one("SELECT COUNT(*) FROM audit_logs WHERE action='refund_recorded' AND entity_id=?", [(string) $paid_order]) === 2);

echo "Invariants\n";
check('on hand equals movement sum', (int) one("SELECT COUNT(*) FROM (SELECT v.variant_id FROM item_variants v LEFT JOIN inventory_movements m ON m.variant_id=v.variant_id GROUP BY v.variant_id, v.quantity_on_hand HAVING v.quantity_on_hand <> COALESCE(SUM(m.on_hand_delta),0)) x") === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);

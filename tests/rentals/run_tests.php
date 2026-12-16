<?php
/**
 * php tests/rentals/run_tests.php   (scratch DB wmsu_s8_test; build it with tests/rentals/setup_db.sh)
 * Covers includes/toga_returns.php: returns, stock, late fine, damage rights, OR check, double return, invariants.
 */
require __DIR__ . '/stub.php';
require __DIR__ . '/../../includes/toga_returns.php';

$STAFF = 2; $MANAGER = 3;

if (($argv[1] ?? '') === '--child') {   // race worker: try to return rental $argv[2]
    $r = tret_return((int) $argv[2], $STAFF, ['condition' => 'good', 'late_fine' => '0', 'return_or_no' => $argv[3]]);
    echo $r['ok'] ? "WIN\n" : "LOSE\n";
    exit;
}

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : "  -> $extra") . "\n";
}
function variant(string $sku): array { return db_one('SELECT * FROM item_variants WHERE sku = ?', [$sku]); }
function rental(int $id): array { return db_one('SELECT * FROM rentals WHERE rental_id = ?', [$id]); }
function moves(int $vid): int { return (int) db_value('SELECT COUNT(*) FROM inventory_movements WHERE variant_id = ?', [$vid]); }
$seq = 0;
/** A released rental the way the claim step leaves it: order claimed, OR recorded, stock already out of on_hand. */
function make_released(string $sku, string $student_no, string $or, int $due_offset_days, float $deposit = 0.0, string $name = 'Test Student'): int {
    global $seq; $seq++;
    $v = variant($sku);
    db_run('INSERT INTO students (student_no, full_name) VALUES (?, ?)', [$student_no, $name . ' ' . $student_no]);
    $stu = (int) db()->lastInsertId();
    db_run("INSERT INTO orders (order_no, order_ref, order_type, status, source, customer_id, student_id, academic_period_id, total_amount, claimed_at)
            VALUES (?, ?, 'rental', 'claimed', 'online', 1, ?, 1, 350, NOW())", ["TS-$seq", "GS-TEST$seq", $stu]);
    $oid = (int) db()->lastInsertId();
    db_run('INSERT INTO order_items (order_id, variant_id, item_name, size_label, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, 1, 350, 350)',
        [$oid, $v['variant_id'], 'Bachelor Toga Set', $v['size_label']]);
    $oi = (int) db()->lastInsertId();
    db_run('INSERT INTO payments (order_id, or_no, amount_paid, deposit_amount, paid_at, verified_by) VALUES (?, ?, ?, ?, NOW(), 2)',
        [$oid, $or, 350 + $deposit, $deposit]);
    db_run("INSERT INTO rentals (order_item_id, student_id, academic_period_id, variant_id, status, released_at, deposit_amount)
            VALUES (?, ?, 1, ?, 'released', NOW(), ?)", [$oi, $stu, $v['variant_id'], $deposit > 0 ? $deposit : null]);
    $rid = (int) db()->lastInsertId();
    // the insert trigger sets the due date from the graduation dates (NULL while unknown); tests set their own
    $due = date('Y-m-d', strtotime(tret_today() . " $due_offset_days days"));
    db_run('UPDATE rentals SET due_date = ? WHERE rental_id = ?', [$due, $rid]);
    db_run('UPDATE item_variants SET quantity_on_hand = quantity_on_hand - 1 WHERE variant_id = ?', [$v['variant_id']]);
    db_run("INSERT INTO inventory_movements (variant_id, movement_type, on_hand_delta, reserved_delta, order_id, user_id, reason)
            VALUES (?, 'rented_out', -1, 0, ?, 2, 'Claimed at counter (test)')", [$v['variant_id'], $oid]);
    return $rid;
}
function ok_in(string $or, array $extra = []): array { return $extra + ['condition' => 'good', 'late_fine' => '0', 'return_or_no' => $or]; }

echo "late days and suggested fine\n";
check('not late on the due date', tret_days_late('2026-12-18', '2026-12-18') === 0);
check('3 days after the due date = 3', tret_days_late('2026-12-18', '2026-12-21') === 3);
check('early return = 0', tret_days_late('2026-12-18', '2026-12-10') === 0);
check('suggested fine = days x 100 (shop\'s tog_late_fine returns an array; its amount is used)', tret_suggest_fine('2026-12-18', '2026-12-21') === 300.0);
check('no due date = no fine', tret_suggest_fine(null, '2026-12-21') === 0.0);

echo "good return\n";
$tm = 'TOGA-BACH-M';
$r1 = make_released($tm, 'T-0001', 'OR-T0001', -3);
$b = variant($tm); $m0 = moves((int) $b['variant_id']);
$res = tret_return($r1, $STAFF, ok_in('OR-T0001', ['late_fine' => '300.00']));
$a = variant($tm); $row = rental($r1);
check('return ok', $res['ok'] === true, $res['message']);
check('stock +1 on hand, reserved unchanged', (int) $a['quantity_on_hand'] === (int) $b['quantity_on_hand'] + 1 && (int) $a['quantity_reserved'] === (int) $b['quantity_reserved']);
check("one 'returned' movement with +1", moves((int) $b['variant_id']) === $m0 + 1
    && db_value("SELECT COUNT(*) FROM inventory_movements WHERE variant_id=? AND movement_type='returned' AND on_hand_delta=1 AND user_id=2 AND order_id IS NOT NULL", [$b['variant_id']]) == 1);
check('rental row: returned, condition, OR no', $row['status'] === 'returned' && $row['condition_on_return'] === 'good' && $row['return_or_no'] === 'OR-T0001' && $row['returned_at'] !== null);
check('late days (3) and late fine saved', (int) $row['late_days'] === 3 && $row['late_fine_amount'] === '300.00');
check('penalty = late fine + damage (none)', $row['penalty_amount'] === '300.00' && $row['damage_amount'] === null && $row['damage_assessed_by'] === null);
check('no deposit on rental -> deposit_returned stays NULL', $row['deposit_returned'] === null);
check('audit row written', (int) db_value("SELECT COUNT(*) FROM audit_logs WHERE entity_type='rentals' AND entity_id=? AND action='rental_returned'", [(string) $r1]) === 1);

echo "late fine is editable and validated\n";
$r2 = make_released($tm, 'T-0002', 'OR-T0002', -4);
check('negative fine refused', !tret_return($r2, $STAFF, ok_in('OR-T0002', ['late_fine' => '-5']))['ok'] && rental($r2)['status'] === 'released');
check('text fine refused', isset(tret_return($r2, $STAFF, ok_in('OR-T0002', ['late_fine' => 'abc']))['errors']['late_fine']));
check('blank fine refused', isset(tret_return($r2, $STAFF, ok_in('OR-T0002', ['late_fine' => '']))['errors']['late_fine']));
$res = tret_return($r2, $STAFF, ok_in('OR-T0002', ['late_fine' => '200', 'condition' => 'needs_cleaning']));
check('staff edits the suggested 400 down to 200; needs_cleaning restocks', $res['ok'] && rental($r2)['late_fine_amount'] === '200.00' && rental($r2)['late_days'] == 4);
check('fine 0 on time is fine', tret_return(make_released($tm, 'T-0003', 'OR-T0003', 5), $STAFF, ok_in('OR-T0003'))['ok']);

echo "damaged and lost: no restock\n";
$rd = make_released($tm, 'T-0010', 'OR-T0010', 0);
$b = variant($tm); $m0 = moves((int) $b['variant_id']);
$res = tret_return($rd, $MANAGER, ok_in('OR-T0010', ['condition' => 'damaged', 'damage_amount' => '800']));
$a = variant($tm); $row = rental($rd);
check('manager return damaged with amount ok', $res['ok'], $res['message']);
check('damaged: on_hand unchanged', (int) $a['quantity_on_hand'] === (int) $b['quantity_on_hand']);
check("damaged: 'adjustment' movement, on_hand_delta 0, says not restocked", moves((int) $b['variant_id']) === $m0 + 1
    && db_value("SELECT COUNT(*) FROM inventory_movements WHERE variant_id=? AND movement_type='adjustment' AND on_hand_delta=0 AND reason LIKE '%not restocked%'", [$b['variant_id']]) == 1);
check('damage amount saved with assessor, penalty = fine + damage', $row['damage_amount'] === '800.00' && (int) $row['damage_assessed_by'] === $MANAGER && $row['penalty_amount'] === '800.00');

$rl = make_released($tm, 'T-0011', 'OR-T0011', 0);
$b = variant($tm);
$res = tret_return($rl, $STAFF, ok_in('OR-T0011', ['condition' => 'lost']));
check('lost: clerk can record it, no stock change', $res['ok'] && rental($rl)['condition_on_return'] === 'lost' && (int) variant($tm)['quantity_on_hand'] === (int) $b['quantity_on_hand']);
check('lost: amount left empty for the manager', rental($rl)['damage_amount'] === null);

echo "damage amount rights\n";
$rc = make_released($tm, 'T-0020', 'OR-T0020', 0);
$b = variant($tm); $m0 = moves((int) $b['variant_id']);
$res = tret_return($rc, $STAFF, ok_in('OR-T0020', ['condition' => 'damaged', 'damage_amount' => '500']));
check('clerk cannot save a damage amount', !$res['ok'] && isset($res['errors']['damage_amount']));
check('refused return changed nothing', rental($rc)['status'] === 'released' && moves((int) $b['variant_id']) === $m0 && (int) variant($tm)['quantity_on_hand'] === (int) $b['quantity_on_hand']);
check('damage amount with a good toga refused even for a manager', isset(tret_return($rc, $MANAGER, ok_in('OR-T0020', ['damage_amount' => '500']))['errors']['damage_amount']));
check('zero damage amount refused', isset(tret_return($rc, $MANAGER, ok_in('OR-T0020', ['condition' => 'damaged', 'damage_amount' => '0']))['errors']['damage_amount']));
check('clerk records damaged with no amount', tret_return($rc, $STAFF, ok_in('OR-T0020', ['condition' => 'damaged']))['ok']);
check('clerk cannot assess afterwards', !tret_assess_damage($rc, $STAFF, '500')['ok'] && rental($rc)['damage_amount'] === null);
$res = tret_assess_damage($rc, $MANAGER, '650.50');
check('manager assesses afterwards; penalty updated', $res['ok'] && rental($rc)['damage_amount'] === '650.50' && rental($rc)['penalty_amount'] === '650.50' && (int) rental($rc)['damage_assessed_by'] === $MANAGER, $res['message']);
check('cannot assess a toga that came back good', !tret_assess_damage($r1, $MANAGER, '100')['ok']);

echo "OR number\n";
$ro = make_released($tm, 'T-0030', 'OR-T0030', 0);
$other_or = 'OR-T0010';   // exists, but on a different order
$res = tret_return($ro, $STAFF, ok_in('OR-WRONG'));
check('wrong OR number refused', !$res['ok'] && isset($res['errors']['return_or_no']) && rental($ro)['status'] === 'released');
check('OR number of another order refused', isset(tret_return($ro, $STAFF, ok_in($other_or))['errors']['return_or_no']));
check('blank OR number refused', isset(tret_return($ro, $STAFF, ok_in(''))['errors']['return_or_no']));
check('seed rental needs its recorded OR', isset(tret_return(1, $STAFF, ok_in('OR-9999999'))['errors']['return_or_no']));

echo "deposit\n";
$rdp = make_released($tm, 'T-0040', 'OR-T0040', 0, 500.0);
check('deposit rental: yes/no is required', isset(tret_return($rdp, $STAFF, ok_in('OR-T0040'))['errors']['deposit_returned']));
check('deposit rental returns with deposit_returned = 1', tret_return($rdp, $STAFF, ok_in('OR-T0040', ['deposit_returned' => '1']))['ok'] && (int) rental($rdp)['deposit_returned'] === 1);
$rdp2 = make_released($tm, 'T-0041', 'OR-T0041', 0, 500.0);
tret_return($rdp2, $STAFF, ok_in('OR-T0041', ['deposit_returned' => '0']));
check('deposit_returned = 0 stored', rental($rdp2)['deposit_returned'] !== null && (int) rental($rdp2)['deposit_returned'] === 0);
$rnd = make_released($tm, 'T-0042', 'OR-T0042', 0);
tret_return($rnd, $STAFF, ok_in('OR-T0042', ['deposit_returned' => '1']));
check('no deposit: a posted yes is ignored (NULL)', rental($rnd)['deposit_returned'] === null);

echo "returning twice, wrong status, users\n";
$b = variant($tm); $m0 = moves((int) $b['variant_id']);
$res = tret_return($r1, $STAFF, ok_in('OR-T0001'));
check('second return refused', !$res['ok'] && stripos($res['message'], 'returned') !== false);
check('second return changed no stock and wrote no movement', (int) variant($tm)['quantity_on_hand'] === (int) $b['quantity_on_hand'] && moves((int) $b['variant_id']) === $m0);
db_run("UPDATE rentals SET status = 'reserved' WHERE rental_id = ?", [$ro]);
check('reserved (not yet released) rental refused', !tret_return($ro, $STAFF, ok_in('OR-T0030'))['ok']);
db_run("UPDATE rentals SET status = 'overdue' WHERE rental_id = ?", [$ro]);
check("status 'overdue' can be returned", tret_return($ro, $STAFF, ok_in('OR-T0030'))['ok']);
check('unknown rental refused', !tret_return(999999, $STAFF, ok_in('x'))['ok']);
check('unknown user refused', !tret_return(make_released($tm, 'T-0050', 'OR-T0050', 0), 999999, ok_in('OR-T0050'))['ok']);
db_run('UPDATE users SET is_active = 0 WHERE user_id = 2');
$rx = (int) db_value("SELECT MAX(rental_id) FROM rentals");
check('inactive user refused', !tret_return($rx, $STAFF, ok_in('OR-T0050'))['ok'] && rental($rx)['status'] === 'released');
db_run('UPDATE users SET is_active = 1 WHERE user_id = 2');

echo "list, count, filters\n";
$f = tret_read_filters(['tab' => 'bogus', 'q' => str_repeat('x', 200), 'page' => '-4']);
check('filters fall back safely', $f['tab'] === 'released' && strlen($f['q']) === 60 && $f['page'] === 1);
$rp = make_released($tm, 'T-0060', 'OR-T0060', -2, 0, 'Zed Findable');
$rf = make_released($tm, 'T-0061', 'OR-T0061', 6, 0, 'Future Due');
$counts = tret_counts();
check('overdue tab counts released-but-late rows', (int) $counts['overdue'] >= 1 && tret_count(['tab' => 'overdue', 'q' => 'Findable', 'overdue' => 0, 'page' => 1]) === 1);
check('released tab excludes the late one, includes the not-yet-due', tret_count(['tab' => 'released', 'q' => 'Findable', 'overdue' => 0, 'page' => 1]) === 0
    && tret_count(['tab' => 'released', 'q' => 'Future Due', 'overdue' => 0, 'page' => 1]) === 1);
check('"overdue only" box narrows the All tab', tret_count(['tab' => 'all', 'q' => 'Future Due', 'overdue' => 1, 'page' => 1]) === 0 && tret_count(['tab' => 'all', 'q' => 'Findable', 'overdue' => 1, 'page' => 1]) === 1);
check('search by student no.', tret_count(['tab' => 'all', 'q' => 'T-0060', 'overdue' => 0, 'page' => 1]) === 1);
check('search by order ref', tret_count(['tab' => 'all', 'q' => 'GS-TEST', 'overdue' => 0, 'page' => 1]) > 5);
check('search wildcard is literal', tret_count(['tab' => 'all', 'q' => '%', 'overdue' => 0, 'page' => 1]) === 0);
$rows = tret_list(['tab' => 'overdue', 'q' => 'Findable', 'overdue' => 0, 'page' => 1], 0, 20);
check('list row has days over and late flag', count($rows) === 1 && (int) $rows[0]['days_over'] === 2 && (int) $rows[0]['is_late'] === 1 && tret_status_info($rows[0])[0] === 'Overdue');
check('returned tab lists returned rentals', tret_count(['tab' => 'returned', 'q' => '', 'overdue' => 0, 'page' => 1]) >= 6);
$one = tret_fetch($rp);
check('tret_fetch has student, order, toga, due date, payments', $one['student_no'] === 'T-0060' && $one['order_ref'] !== '' && $one['item_name'] === 'Bachelor Toga Set'
    && $one['due_date'] !== null && count(tret_payments((int) $one['order_id'])) === 1 && tret_payments((int) $one['order_id'])[0]['or_no'] === 'OR-T0060');
check('tret_fetch unknown id is null', tret_fetch(424242) === null);

echo "race: two clerks return the same toga at once\n";
$rr = make_released($tm, 'T-0070', 'OR-T0070', 0);
$b = variant($tm);
$procs = [];
for ($i = 1; $i <= 4; $i++) {
    $procs[$i] = proc_open([PHP_BINARY, __FILE__, '--child', (string) $rr, 'OR-T0070'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
}
$wins = 0;
foreach ($procs as $i => $p) { $o = stream_get_contents($pipes[$i][1]); proc_close($p); if (strpos($o, 'WIN') !== false) { $wins++; } }
check("exactly one of 4 simultaneous returns wins ($wins)", $wins === 1);
check('stock went up by exactly 1', (int) variant($tm)['quantity_on_hand'] === (int) $b['quantity_on_hand'] + 1);

echo "invariants\n";
check('no variant has reserved > on_hand', (int) db_value('SELECT COUNT(*) FROM item_variants WHERE quantity_reserved > quantity_on_hand') === 0);
$bad = (int) db_value("SELECT COUNT(*) FROM (SELECT v.variant_id FROM item_variants v LEFT JOIN inventory_movements m ON m.variant_id = v.variant_id
    GROUP BY v.variant_id, v.quantity_on_hand HAVING v.quantity_on_hand <> COALESCE(SUM(m.on_hand_delta), 0)) x");
check('on_hand equals the sum of its movements for every size', $bad === 0, "mismatches=$bad");

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);

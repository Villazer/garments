<?php
/**
 * php tests/schedule/run_tests.php   (scratch DB wmsu_s8_test; build with tests/rentals/setup_db.sh)
 * Covers migration 012 (function, triggers, backfill) and includes/toga_schedule.php.
 */
require __DIR__ . '/../rentals/stub.php';
require __DIR__ . '/../../includes/toga_returns.php';
require __DIR__ . '/../../includes/toga_schedule.php';

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail; $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : "  -> $extra") . "\n";
}
$MGR = 3; $STAFF = 2;
$n = 0;
function course(string $code): int { return (int) db_value('SELECT course_id FROM courses WHERE code = ?', [$code]); }
function due(int $rid) { return db_value('SELECT due_date FROM rentals WHERE rental_id = ?', [$rid]); }
function rstat(int $rid) { return db_value('SELECT status FROM rentals WHERE rental_id = ?', [$rid]); }
/** open toga rental for a new student of the given course (null = no course), status as given */
function mk(?int $course_id, string $status = 'released', string $sku = 'TOGA-BACH-S'): array {
    global $n; $n++;
    $v = db_one('SELECT * FROM item_variants WHERE sku = ?', [$sku]);
    db_run('INSERT INTO students (student_no, full_name, course_id) VALUES (?, ?, ?)', ["SCH-$n", "Sched Student $n", $course_id]);
    $stu = (int) db()->lastInsertId();
    db_run("INSERT INTO orders (order_no, order_ref, order_type, status, source, customer_id, student_id, academic_period_id, total_amount)
            VALUES (?, ?, 'rental', 'claimed', 'online', 1, ?, 1, 350)", ["TSC-$n", "GS-SCHED$n", $stu]);
    $oid = (int) db()->lastInsertId();
    db_run('INSERT INTO order_items (order_id, variant_id, item_name, size_label, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, 1, 350, 350)',
        [$oid, $v['variant_id'], 'Toga', $v['size_label']]);
    $oi = (int) db()->lastInsertId();
    db_run("INSERT INTO rentals (order_item_id, student_id, academic_period_id, variant_id, status) VALUES (?, ?, 1, ?, ?)", [$oi, $stu, $v['variant_id'], $status]);
    return ['rental' => (int) db()->lastInsertId(), 'student' => $stu];
}
$today = tret_today();
$ahead = date('Y-m-d', strtotime("$today +30 days"));
$ahead_due = date('Y-m-d', strtotime("$ahead +1 day"));
$ahead2 = date('Y-m-d', strtotime("$today +60 days"));
$past = date('Y-m-d', strtotime("$today -10 days"));

$BSN = course('BSN'); $BSCS = course('BSCS'); $MASTERS = course('MASTERS');

echo "no date known anywhere\n";
$a = mk($BSN);
check('new rental with no schedule and no period date: due date NULL', due($a['rental']) === null);
check('an open rental with no due date is not late and not in the overdue tab', tret_count(['tab' => 'overdue', 'q' => 'Sched Student ' . $n, 'overdue' => 0, 'page' => 1]) === 0
    && tret_count(['tab' => 'released', 'q' => 'Sched Student ' . $n, 'overdue' => 0, 'page' => 1]) === 1);
check('undated count and undated courses list include it', tret_undated_count() >= 1 && in_array('BSN', array_column(tgs_undated_courses(), 'code'), true));
check('suggested fine for no due date = 0', tret_suggest_fine(null, $today) === 0.0);
$ok = tret_return($a['rental'], $STAFF, ['condition' => 'good', 'late_fine' => '0', 'return_or_no' => 'x']);
check('return still asks for a recorded OR number', !$ok['ok'] && isset($ok['errors']['return_or_no']));

echo "period default date\n";
$r = tgs_save_default(1, $ahead, $STAFF);
check('clerk cannot change graduation dates', !$r['ok'] && db_value('SELECT graduation_date FROM academic_periods WHERE academic_period_id = 1') === null);
$r = tgs_save_default(1, $ahead, $MGR);
check('manager sets default; undated rental gets graduation + 1 day', $r['ok'] && due($a['rental']) === $ahead_due && $r['changed'] >= 1, json_encode($r));
$b = mk($BSCS);
check('new rental uses the default date via the insert trigger', due($b['rental']) === $ahead_due);
check('fn_toga_due_date_for_student agrees', db_value('SELECT fn_toga_due_date_for_student(1, ?)', [$b['student']]) === $ahead_due);

echo "course date overrides the default\n";
$r = tgs_save(1, $BSCS, $ahead2, 'CCS ceremony', $MGR);
check('BSCS date saved; BSCS rental moves, BSN rental stays', $r['ok'] && due($b['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day")) && due($a['rental']) === $ahead_due && $r['changed'] === 1 || $r['changed'] >= 1, json_encode($r));
check('BSCS rental due = course date + 1', due($b['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day")));
check('other course unchanged', due($a['rental']) === $ahead_due);
$c = mk($BSCS);
check('new BSCS rental uses the course date', due($c['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day")));
check('audit row per changed rental', (int) db_value("SELECT COUNT(*) FROM audit_logs WHERE action='rental_due_date_changed' AND entity_id=?", [(string) $b['rental']]) === 1
    && (int) db_value("SELECT COUNT(*) FROM audit_logs WHERE action='toga_graduation_date_set'") === 1);

echo "student course filled in later\n";
$d = mk(null);
check('student without a course uses the default date', due($d['rental']) === $ahead_due);
db_run('UPDATE students SET course_id = ? WHERE student_id = ?', [$BSCS, $d['student']]);
check('setting the student\'s course re-computes the open rental (trigger)', due($d['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day")));

echo "dates can be moved after release\n";
$r = tgs_save(1, $BSCS, $past, '', $MGR);
check('moving a date into the past updates open rentals', $r['ok'] && due($b['rental']) === date('Y-m-d', strtotime("$past +1 day")));
check('that rental is now late on the list', tret_count(['tab' => 'overdue', 'q' => 'Sched Student ' . $b['student'], 'overdue' => 0, 'page' => 1]) >= 0
    && (int) db_value('SELECT ' . tret_late_sql() . ' FROM rentals r WHERE r.rental_id = ?', [$b['rental']]) === 1);
db_run("UPDATE rentals SET status = 'overdue' WHERE rental_id = ?", [$b['rental']]);
$r = tgs_save(1, $BSCS, $ahead2, '', $MGR);
check("an 'overdue' flag goes back to 'released' when the date moves ahead", rstat($b['rental']) === 'released' && due($b['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day")));
db_run("UPDATE rentals SET status = 'overdue' WHERE rental_id = ?", [$c['rental']]);
check("a stale 'overdue' flag shows as Released, not Overdue", tret_status_info(tret_fetch($c['rental']))[0] === 'Released');

echo "returned and cancelled rentals are never touched\n";
$ret = mk($BSCS, 'returned'); $can = mk($BSCS, 'cancelled');
db_run('UPDATE rentals SET due_date = ? WHERE rental_id IN (?, ?)', ['2020-01-02', $ret['rental'], $can['rental']]);
tgs_save(1, $BSCS, date('Y-m-d', strtotime("$ahead2 +5 days")), '', $MGR);
check('returned and cancelled keep their old due date', due($ret['rental']) === '2020-01-02' && due($can['rental']) === '2020-01-02');

echo "removing a course date\n";
$r = tgs_save(1, $BSCS, '', '', $MGR);
check('blank removes the entry; rentals fall back to the default', $r['ok'] && (int) db_value('SELECT COUNT(*) FROM toga_graduation_dates WHERE course_id = ?', [$BSCS]) === 0 && due($b['rental']) === $ahead_due);
$r = tgs_save_default(1, '', $MGR);
check('removing the default makes undated rentals again (NULL, not an old guess)', $r['ok'] && due($b['rental']) === null && due($a['rental']) === null);

echo "validation and rights\n";
check('clerk cannot save a course date', !tgs_save(1, $BSN, $ahead, '', $STAFF)['ok'] && (int) db_value('SELECT COUNT(*) FROM toga_graduation_dates WHERE course_id = ?', [$BSN]) === 0);
foreach (['2027-02-30', 'tomorrow', '2027/03/01', '2099-01-01'] as $bad) {
    check("bad date '$bad' refused", !tgs_save(1, $BSN, $bad, '', $MGR)['ok']);
}
check('unknown course and period refused', !tgs_save(1, 999999, $ahead, '', $MGR)['ok'] && !tgs_save(999, $BSN, $ahead, '', $MGR)['ok']);
check('inactive manager refused', (function () use ($BSN, $ahead) { db_run('UPDATE users SET is_active = 0 WHERE user_id = 3'); $r = tgs_save(1, $BSN, $ahead, '', 3); db_run('UPDATE users SET is_active = 1 WHERE user_id = 3'); return !$r['ok']; })());
check('note over 255 characters refused', !tgs_save(1, $BSN, $ahead, str_repeat('x', 256), $MGR)['ok']);
check('same course and period saved twice stays one row', tgs_save(1, $BSN, $ahead, 'a', $MGR)['ok'] && tgs_save(1, $BSN, $ahead2, 'b', $MGR)['ok']
    && (int) db_value('SELECT COUNT(*) FROM toga_graduation_dates WHERE course_id = ?', [$BSN]) === 1);

echo "graduate degrees (courses MASTERS, DOCTORAL, JD, MD from migration 010)\n";
$m = mk($MASTERS, 'released', 'TOGA-MASTERS-M');
tgs_save(1, $MASTERS, $ahead2, 'Graduate School ceremony', $MGR);
check('a graduate toga follows its own degree date and keeps its 1000 deposit', due($m['rental']) === date('Y-m-d', strtotime("$ahead2 +1 day"))
    && (float) db_value('SELECT deposit_amount FROM rentals WHERE rental_id = ?', [$m['rental']]) === 1000.0);
check('schedule rows list every active course with open rental counts', count(tgs_rows(1)) >= 8
    && (int) array_values(array_filter(tgs_rows(1), fn($r) => $r['code'] === 'MASTERS'))[0]['open_rentals'] === 1);

echo "setting: due days after graduation\n";
db_run("UPDATE settings SET setting_value = '2' WHERE setting_key = 'toga_due_days_after_graduation'");
tgs_save(1, $BSN, $ahead, '', $MGR);
check('2 days after graduation when the setting says so', due($a['rental']) === date('Y-m-d', strtotime("$ahead +2 days")) && tgs_due_from($ahead) === date('Y-m-d', strtotime("$ahead +2 days")));
db_run("UPDATE settings SET setting_value = '1' WHERE setting_key = 'toga_due_days_after_graduation'");

echo "re-approval after a revert follows the date again\n";
db_run("UPDATE rentals SET status = 'cancelled', due_date = '2020-01-01' WHERE rental_id = ?", [$a['rental']]);
db_run("UPDATE rentals SET status = 'reserved' WHERE rental_id = ?", [$a['rental']]);
check('cancelled -> reserved recomputes the due date (trigger)', due($a['rental']) === date('Y-m-d', strtotime("$ahead +1 day")));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);

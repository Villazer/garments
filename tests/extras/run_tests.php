<?php
/**
 * php tests/extras/run_tests.php   (scratch DB wmsu_s8_test; build with tests/rentals/setup_db.sh)
 * Covers measurements, the manager sign-off check, and the view-only switch helpers.
 * Also renders admin/_order_extras.php once with stand-in helpers to catch runtime errors.
 */
require __DIR__ . '/../rentals/stub.php';
require __DIR__ . '/../../includes/measurements.php';
require __DIR__ . '/../../includes/shop_switches.php';
require __DIR__ . '/../../includes/toga_returns.php';

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail; $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : "  -> $extra") . "\n";
}
function setf(string $k, string $v): void { db_run('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$v, $k]); }
function mcount(int $oi): int { return (int) db_value('SELECT COUNT(*) FROM measurements WHERE order_item_id = ?', [$oi]); }

echo "measurements\n";
$o9 = (int) db_value("SELECT order_id FROM orders WHERE order_no = 'OS-2026-0009'");
$lines = meas_lines($o9);
check('seed made-to-order line found with lead time 10', count($lines) === 1 && $lines[0]['lead_days'] === 10);
$oi = (int) $lines[0]['order_item_id'];
check('seed measurements (waist, hip, length) detected as pants/skirt', $lines[0]['kind'] === 'bottom' && array_keys($lines[0]['measures']) === ['waist', 'hip', 'length'] && $lines[0]['unit'] === 'in');
check('bottom fields = waist, hip, length, inseam', meas_field_names('bottom', []) === ['waist', 'hip', 'length', 'inseam']);
check('top fields = chest, shoulder, sleeve, length', meas_field_names('top', []) === ['chest', 'shoulder', 'sleeve', 'length']);
check('other saved measure is never hidden', in_array('hip', meas_field_names('top', ['hip' => 1]), true));
check('item name decides the kind when nothing is saved', meas_detect_kind(['item_name' => 'Senior High Slacks', 'measures' => []]) === 'bottom'
    && meas_detect_kind(['item_name' => 'Polo', 'measures' => []]) === 'top');

$r = meas_save($o9, $oi, 2, 'bottom', 'in', ['waist' => '31', 'hip' => '37', 'length' => '40', 'inseam' => '29.5']);
check('save adds inseam, updates waist (upsert, still 4 rows)', $r['ok'] && mcount($oi) === 4
    && db_value("SELECT measure_value FROM measurements WHERE order_item_id=? AND measure_name='waist'", [$oi]) === '31.00'
    && db_value("SELECT measure_value FROM measurements WHERE order_item_id=? AND measure_name='inseam'", [$oi]) === '29.50', $r['message']);
check('measured_by saved', (int) db_value("SELECT measured_by FROM measurements WHERE order_item_id=? AND measure_name='inseam'", [$oi]) === 2);
$r = meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '78', 'hip' => '94', 'length' => '101', 'inseam' => '75']);
check('unit change applies to the whole line', $r['ok'] && (int) db_value("SELECT COUNT(*) FROM measurements WHERE order_item_id=? AND unit='cm'", [$oi]) === 4);
$r = meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '78', 'hip' => '', 'length' => '101', 'inseam' => '']);
check('blank value removes that measurement', $r['ok'] && mcount($oi) === 2);
$n = mcount($oi);
check('negative, zero, text, 4-digit values refused; nothing changed',
    !meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '-3'])['ok'] && !meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '0'])['ok']
    && !meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => 'abc'])['ok'] && !meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '1000'])['ok'] && mcount($oi) === $n);
check('all blank refused', !meas_save($o9, $oi, 2, 'bottom', 'cm', ['waist' => '', 'length' => ''])['ok'] && mcount($oi) === $n);
check('bad kind and bad unit refused', !meas_save($o9, $oi, 2, 'hat', 'cm', ['waist' => '1'])['ok'] && !meas_save($o9, $oi, 2, 'bottom', 'ft', ['waist' => '1'])['ok']);
check('comma decimal accepted', meas_parse_value('30,5') === '30.50' && meas_parse_value('30.555') === null);
$o4 = (int) db_value("SELECT order_id FROM orders WHERE order_no = 'OS-2026-0004'");
$poloLine = (int) db_value('SELECT order_item_id FROM order_items WHERE order_id = ?', [$o4]);
check('ready-made line refused', !meas_save($o4, $poloLine, 2, 'top', 'in', ['chest' => '30'])['ok']);
check('line from a different order refused', !meas_save($o4, $oi, 2, 'bottom', 'in', ['waist' => '30'])['ok']);
db_run("UPDATE orders SET status = 'claimed' WHERE order_id = ?", [$o9]);
check('claimed order refused', !meas_save($o9, $oi, 2, 'bottom', 'in', ['waist' => '30'])['ok']);
db_run("UPDATE orders SET status = 'approved' WHERE order_id = ?", [$o9]);
check('audit row written', (int) db_value("SELECT COUNT(*) FROM audit_logs WHERE action='order_measurements_saved' AND entity_id=?", [(string) $o9]) >= 3);

echo "manager sign-off\n";
setf('require_manager_signoff', '0');
check('off by default: no problem without an OIC', manager_signoff_problem(null) === null);
setf('require_manager_signoff', '1');
check('on: claim blocked without OIC', manager_signoff_problem(null) !== null && stripos(manager_signoff_problem(null), 'sign-off') !== false);
check('on: claim allowed with an OIC set', manager_signoff_problem(3) === null);
setf('require_manager_signoff', '0');

echo "view-only switch\n";
check('open by default', online_requests_open() === true);
foreach (['0' => false, 'false' => false, 'off' => false, '1' => true, 'true' => true] as $raw => $want) {
    setf('online_requests_open', $raw);
    check("value '$raw' => " . ($want ? 'open' : 'closed'), online_requests_open() === $want);
}
db_run("DELETE FROM settings WHERE setting_key = 'online_requests_open'");
check('missing setting = open (safe default)', online_requests_open() === true);
db_run("INSERT INTO settings (setting_key, setting_value, value_type, description) VALUES ('online_requests_open','1','bool','x')");
check('closed text mentions visiting the shop', stripos(online_closed_text(), 'visit the shop') !== false);

echo "render smoke test of admin/_order_extras.php\n";
function asset($p) { return '/assets/' . $p; }
function url($p, $q = []) { return '/' . $p . ($q ? '?' . http_build_query($q) : ''); }
function csrf_field() { return '<input type="hidden" name="csrf_token" value="x">'; }
function format_date($v, $f = 'M j, Y') { return $v ? date($f, strtotime($v)) : '—'; }
$_SESSION = [];
$order = db_one('SELECT * FROM orders WHERE order_id = ?', [$o9]); $id = $o9; $in_bin = false; $can_note = true; $user = ['user_id' => 2, 'role' => 'staff'];
$rentals = db_all('SELECT r.* FROM rentals r JOIN order_items oi ON oi.order_item_id=r.order_item_id WHERE oi.order_id = ?', [(int) db_value("SELECT order_id FROM orders WHERE order_no='OS-2026-0007'")]);
ob_start(); include __DIR__ . '/../../admin/_order_extras.php'; $html = ob_get_clean();
check('measurement form rendered with fields and lead time', strpos($html, 'name="m[waist]"') !== false && strpos($html, 'name="m[inseam]"') !== false && strpos($html, '10 days') !== false);
$id = (int) db_value("SELECT order_id FROM orders WHERE order_no='OS-2026-0007'"); $order = db_one('SELECT * FROM orders WHERE order_id=?', [$id]);
ob_start(); include __DIR__ . '/../../admin/_order_extras.php'; $html = ob_get_clean();
check('rental order shows the print-form link', strpos($html, 'rental_form.php') !== false && strpos($html, 'measurements') === false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);

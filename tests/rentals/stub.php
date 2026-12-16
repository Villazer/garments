<?php
/**
 * Minimal stand-ins for the Session 1/2 helpers so the rental libraries run from the command line.
 * SCRATCH database wmsu_s8_test only (MySQL user t/t on 127.0.0.1). Never point this at real data.
 */
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=127.0.0.1;dbname=wmsu_s8_test;charset=utf8mb4', 't', 't', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false]);
    }
    return $pdo;
}
function db_run($s, $p = []) { $st = db()->prepare($s); $st->execute($p); return $st; }
function db_all($s, $p = []) { return db_run($s, $p)->fetchAll(); }
function db_one($s, $p = []) { $r = db_run($s, $p)->fetch(); return $r === false ? null : $r; }
function db_value($s, $p = []) { $v = db_run($s, $p)->fetchColumn(); return $v === false ? null : $v; }
function db_transaction(callable $cb) {
    $pdo = db();
    if ($pdo->inTransaction()) { return $cb($pdo); }
    $pdo->beginTransaction();
    try { $r = $cb($pdo); $pdo->commit(); return $r; }
    catch (Throwable $ex) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $ex; }
}
function get_setting($k, $d = null) { $v = db_value('SELECT setting_value FROM settings WHERE setting_key = ?', [$k]); return $v === null ? $d : $v; }
function config($k = null, $d = null) { return $d; }
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function can(string $p, ?string $role = null): bool {
    $all = ['staff', 'manager', 'admin']; $mgr = ['manager', 'admin'];
    $map = ['rentals.view' => $all, 'rentals.process' => $all, 'orders.view' => $all, 'orders.process' => $all, 'orders.override' => $mgr];
    return in_array($role, $map[$p] ?? [], true);
}
/** Stand-in for includes/toga_rules.php: late fine = days x 100. The real helper may differ. */
function tog_late_fine($due, $returned) {
    $d = new DateTimeImmutable(substr((string) $due, 0, 10)); $r = new DateTimeImmutable(substr((string) $returned, 0, 10));
    return $r > $d ? $d->diff($r)->days * 100 : 0;
}

<?php
/**
 * Toga Rentals staff area: library (prefix tret_).
 * Read helpers (list, count, one rental) and tret_return(), the return transaction.
 *
 * Built on migration 010 (rentals.late_days, late_fine_amount, damage_amount, damage_assessed_by, return_or_no) and
 * includes/toga_rules.php: tog_late_fine(due, returned) returns ['days','per_day','amount'] and the 'amount' is used.
 * If it is missing or fails, days late x toga_late_fine_per_day is used instead.
 * A rental whose due date is still NULL (graduation date not announced) is never late: 0 days, suggested fine 0.
 *
 * Stock rule kept from sp_return_rental: a good or needs-cleaning toga goes back into stock (+1 on hand,
 * 'returned' movement); a damaged or lost toga does NOT (it was already taken out of on_hand when it was
 * rented out, so it simply stays out: 'adjustment' movement with on_hand_delta 0).
 * Lost-toga price: not answered by the shop; the manager decides it like a damage price. [PLACEHOLDER]
 */

if (defined('TRET_LIB_LOADED')) {
    return;
}
define('TRET_LIB_LOADED', true);

if (!function_exists('tog_late_fine') && is_file(__DIR__ . '/toga_rules.php')) {
    require_once __DIR__ . '/toga_rules.php';
}

/** Field errors from a return form (message is generic; errors are per field). */
class TretValidationException extends DomainException
{
    public array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Please fix the highlighted fields.');
        $this->errors = $errors;
    }
}

/* ------------------------------------------------------------ small helpers */

function tret_conditions(): array
{
    return ['good' => 'Good', 'needs_cleaning' => 'Needs cleaning', 'damaged' => 'Damaged', 'lost' => 'Lost'];
}

/** "12.5" or "₱1,250" -> cents, or null when not a valid non-negative amount. */
function tret_parse_money($v): ?int
{
    $s = str_replace([',', '₱', ' '], '', (string) $v);
    if ($s === '' || !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $s)) {
        return null;
    }
    return (int) round(((float) $s) * 100);
}

function tret_fmt_cents(int $c): string
{
    return number_format($c / 100, 2, '.', '');
}

function tret_today(): string
{
    return (string) db_value('SELECT CURDATE()');
}

/** Whole days after the due date. Not late (on or before the due date, or no due date) = 0. */
function tret_days_late(?string $due, string $on): int
{
    if ($due === null || $due === '') {
        return 0;
    }
    $d = new DateTimeImmutable(substr($due, 0, 10));
    $o = new DateTimeImmutable(substr($on, 0, 10));
    return $o > $d ? (int) $d->diff($o)->days : 0;
}

function tret_late_fine_per_day(): float
{
    return (float) get_setting('toga_late_fine_per_day', 100);
}

/** Suggested late fine in pesos. Uses tog_late_fine() when it works, else days x per-day rate. */
function tret_suggest_fine(?string $due, string $on): float
{
    $fallback = round(tret_days_late($due, $on) * tret_late_fine_per_day(), 2);
    if ($due === null || $due === '' || !function_exists('tog_late_fine')) {
        return $fallback;
    }
    $attempts = [
        [$due, $on],
        [new DateTimeImmutable(substr($due, 0, 10)), new DateTimeImmutable(substr($on, 0, 10))],
    ];
    foreach ($attempts as $args) {
        try {
            $v = tog_late_fine(...$args);
            if (is_array($v)) {
                $v = $v['amount'] ?? $v['fine'] ?? reset($v);   // toga_rules.php returns ['days','per_day','amount']
            }
            if (is_numeric($v) && (float) $v >= 0) {
                return round((float) $v, 2);
            }
        } catch (Throwable $ex) {
            // try the next argument style, then the fallback
        }
    }
    return $fallback;
}

/* --------------------------------------------------------------- list side */

function tret_tabs(): array
{
    return ['reserved' => 'Reserved', 'released' => 'Released', 'overdue' => 'Overdue', 'returned' => 'Returned', 'all' => 'All'];
}

/**
 * SQL for "past due and still out": a due date that is before today. A rental with no due date yet (graduation date
 * not announced) is never late, and an 'overdue' flag whose date was later moved ahead no longer counts.
 */
function tret_late_sql(): string
{
    return "(r.status IN ('released','overdue') AND r.due_date IS NOT NULL AND r.due_date < CURDATE())";
}

/** Open rentals (reserved or out) whose due date is not known yet. */
function tret_undated_count(): int
{
    return (int) db_value("SELECT COUNT(*) FROM rentals WHERE status IN ('reserved','released','overdue') AND due_date IS NULL");
}

function tret_read_filters(array $get): array
{
    $tab = is_string($get['tab'] ?? null) ? $get['tab'] : 'released';
    if (!isset(tret_tabs()[$tab])) {
        $tab = 'released';
    }
    $q = is_string($get['q'] ?? null) ? trim($get['q']) : '';
    $q = function_exists('mb_substr') ? mb_substr($q, 0, 60) : substr($q, 0, 60);
    return [
        'tab'     => $tab,
        'q'       => $q,
        'overdue' => !empty($get['overdue']) ? 1 : 0,
        'page'    => max(1, (int) ($get['page'] ?? 1)),
    ];
}

/** Query-string parts for links (defaults and page left out). */
function tret_filter_query(array $f): array
{
    $q = [];
    if ($f['tab'] !== 'released') {
        $q['tab'] = $f['tab'];
    }
    if ($f['q'] !== '') {
        $q['q'] = $f['q'];
    }
    if ($f['overdue']) {
        $q['overdue'] = 1;
    }
    return $q;
}

function tret_from_sql(): string
{
    return 'FROM rentals r
            JOIN students s ON s.student_id = r.student_id
            JOIN order_items oi ON oi.order_item_id = r.order_item_id
            JOIN orders o ON o.order_id = oi.order_id';
}

/** [where_sql, params] */
function tret_where(array $f): array
{
    $w = ['1 = 1'];
    $p = [];
    switch ($f['tab']) {
        case 'reserved':
            $w[] = "r.status = 'reserved'";
            break;
        case 'released':
            $w[] = "r.status IN ('released','overdue') AND (r.due_date IS NULL OR r.due_date >= CURDATE())";
            break;
        case 'overdue':
            $w[] = tret_late_sql();
            break;
        case 'returned':
            $w[] = "r.status = 'returned'";
            break;
    }
    if ($f['overdue'] && $f['tab'] !== 'overdue') {
        $w[] = tret_late_sql();
    }
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '\\%_') . '%';
        $w[] = '(s.full_name LIKE ? OR s.student_no LIKE ? OR o.order_ref LIKE ? OR o.order_no LIKE ?)';
        array_push($p, $like, $like, $like, $like);
    }
    return [implode(' AND ', $w), $p];
}

function tret_count(array $f): int
{
    [$where, $p] = tret_where($f);
    return (int) db_value('SELECT COUNT(*) ' . tret_from_sql() . " WHERE $where", $p);
}

function tret_list(array $f, int $offset, int $per_page): array
{
    [$where, $p] = tret_where($f);
    $offset = max(0, $offset);
    $per_page = max(1, $per_page);
    $order = $f['tab'] === 'returned' ? 'r.returned_at DESC, r.rental_id DESC' : 'r.due_date IS NULL, r.due_date, r.rental_id';
    return db_all(
        'SELECT r.*, s.student_no, s.full_name AS student_name,
                o.order_id, o.order_no, o.order_ref, oi.item_name, oi.size_label,
                ' . tret_late_sql() . ' AS is_late,
                GREATEST(0, DATEDIFF(CURDATE(), r.due_date)) AS days_over '
        . tret_from_sql() . " WHERE $where ORDER BY $order LIMIT $per_page OFFSET $offset",
        $p
    );
}

/** Counts for the tabs. */
function tret_counts(): array
{
    $late = tret_late_sql();
    $row = db_one(
        "SELECT COUNT(*) AS all_n,
                SUM(r.status = 'reserved') AS reserved_n,
                SUM(r.status IN ('released','overdue') AND (r.due_date IS NULL OR r.due_date >= CURDATE())) AS released_n,
                SUM($late) AS overdue_n,
                SUM(r.status = 'returned') AS returned_n
           FROM rentals r"
    ) ?: [];
    return [
        'all'      => (int) ($row['all_n'] ?? 0),
        'reserved' => (int) ($row['reserved_n'] ?? 0),
        'released' => (int) ($row['released_n'] ?? 0),
        'overdue'  => (int) ($row['overdue_n'] ?? 0),
        'returned' => (int) ($row['returned_n'] ?? 0),
    ];
}

/** [label, badge class] for a row from tret_list()/tret_fetch(). Released-but-late shows as Overdue. */
function tret_status_info(array $r): array
{
    $status = (string) $r['status'];
    if (!empty($r['is_late'])) {
        return ['Overdue', 'badge--out'];
    }
    $map = [
        'reserved'  => ['Reserved', 'badge--approved'],
        'released'  => ['Released', 'badge--paid'],
        'overdue'   => ['Released', 'badge--paid'],   // flagged earlier, but the due date was moved ahead
        'returned'  => ['Returned', 'badge--claimed'],
        'cancelled' => ['Cancelled', 'badge--cancelled'],
    ];
    return $map[$status] ?? [ucfirst($status), 'badge--neutral'];
}

/** One rental with student, order, toga line, due date, deposit. Null when not found. */
function tret_fetch(int $id): ?array
{
    $row = db_one(
        'SELECT r.*, s.student_no, s.full_name AS student_name, s.year_level,
                co.code AS course_code, el.name AS level_name,
                oi.order_id, oi.item_name, oi.size_label, oi.unit_price,
                o.order_no, o.order_ref, o.status AS order_status,
                cu.full_name AS customer_name, cu.contact_no,
                ap.school_year, ap.semester, i.item_code, i.tracks_stock,
                ' . tret_late_sql() . ' AS is_late,
                GREATEST(0, DATEDIFF(CURDATE(), r.due_date)) AS days_over,
                ua.full_name AS damage_assessed_by_name
           FROM rentals r
           JOIN students s ON s.student_id = r.student_id
           JOIN order_items oi ON oi.order_item_id = r.order_item_id
           JOIN orders o ON o.order_id = oi.order_id
           JOIN customers cu ON cu.customer_id = o.customer_id
           JOIN item_variants v ON v.variant_id = r.variant_id
           JOIN items i ON i.item_id = v.item_id
           LEFT JOIN courses co ON co.course_id = s.course_id
           LEFT JOIN education_levels el ON el.education_level_id = s.education_level_id
           LEFT JOIN academic_periods ap ON ap.academic_period_id = r.academic_period_id
           LEFT JOIN users ua ON ua.user_id = r.damage_assessed_by
          WHERE r.rental_id = ?',
        [$id]
    );
    return $row ?: null;
}

/** Payments (OR numbers) recorded on the rental's order. */
function tret_payments(int $order_id): array
{
    return db_all('SELECT or_no, amount_paid, deposit_amount, paid_at FROM payments WHERE order_id = ? ORDER BY paid_at, payment_id', [$order_id]);
}

function tret_can_return(array $r): bool
{
    return in_array($r['status'], ['released', 'overdue'], true);
}

/* ------------------------------------------------------------- the return */

/**
 * Validate a return form. $r = the locked rental row (needs order_id, due_date, deposit_amount).
 * Returns [clean, errors]. Pure except for one payments lookup (the OR number check).
 */
function tret_validate_return(array $r, array $in, string $role, string $today): array
{
    $err = [];
    $c = [];

    $cond = is_string($in['condition'] ?? null) ? $in['condition'] : '';
    if (!isset(tret_conditions()[$cond])) {
        $err['condition'] = 'Choose the condition of the toga.';
    }
    $c['condition'] = $cond;

    // late fine: 0 or more, suggested by the system, editable by staff
    $c['late_days'] = tret_days_late($r['due_date'] ?? null, $today);
    $fine = tret_parse_money($in['late_fine'] ?? '');
    if ($fine === null) {
        $err['late_fine'] = 'Enter the late fine as an amount of 0 or more (for example 0 or 300.00).';
    }
    $c['late_fine'] = $fine ?? 0;

    // damage amount: only for damaged or lost, only manager or admin
    $raw_damage = trim((string) ($in['damage_amount'] ?? ''));
    $c['damage'] = null;
    if ($raw_damage !== '') {
        if (!in_array($cond, ['damaged', 'lost'], true)) {
            $err['damage_amount'] = 'A damage amount can only be entered when the toga is damaged or lost.';
        } elseif (!can('orders.override', $role)) {
            $err['damage_amount'] = 'Only a manager or administrator can set the damage or lost amount.';
        } else {
            $dmg = tret_parse_money($raw_damage);
            if ($dmg === null || $dmg <= 0) {
                $err['damage_amount'] = 'Enter the damage amount as a number greater than 0.';
            } else {
                $c['damage'] = $dmg;
            }
        }
    }

    // OR number: required, must already be recorded on this rental's order
    $or = trim((string) ($in['return_or_no'] ?? ''));
    if ($or === '') {
        $err['return_or_no'] = 'Enter the OR number of the original payment (from the client\'s official receipt).';
    } elseif (!db_value('SELECT 1 FROM payments WHERE order_id = ? AND or_no = ? LIMIT 1', [(int) $r['order_id'], $or])) {
        $err['return_or_no'] = 'That OR number is not recorded on this rental\'s order. Check the receipt the client brought.';
    }
    $c['or_no'] = $or;

    // deposit returned: only when the rental has a deposit
    $has_deposit = $r['deposit_amount'] !== null && (float) $r['deposit_amount'] > 0;
    $c['deposit_returned'] = null;
    if ($has_deposit) {
        $dr = (string) ($in['deposit_returned'] ?? '');
        if ($dr !== '0' && $dr !== '1') {
            $err['deposit_returned'] = 'Choose whether the deposit was returned.';
        } else {
            $c['deposit_returned'] = (int) $dr;
        }
    }
    return [$c, $err];
}

/**
 * Return a toga. One transaction: lock rental, validate, update rentals, stock + movement, audit.
 * Does NOT call sp_return_rental (it cannot save the late fine / damage / OR columns).
 * @return array ['ok'=>true,'message'] or ['ok'=>false,'message','errors'=>[field=>message]]
 */
function tret_return(int $rental_id, int $user_id, array $input): array
{
    $actor = db_one('SELECT user_id, role, is_active FROM users WHERE user_id = ?', [$user_id]);
    if (!$actor || !(int) $actor['is_active'] || !can('rentals.process', $actor['role'])) {
        return ['ok' => false, 'message' => 'Your account is not allowed to process toga returns.', 'errors' => []];
    }

    for ($tries = 1; ; $tries++) {
        try {
            return db_transaction(function () use ($rental_id, $user_id, $actor, $input) {
                $r = db_one(
                    'SELECT r.*, oi.order_id FROM rentals r JOIN order_items oi ON oi.order_item_id = r.order_item_id
                      WHERE r.rental_id = ? FOR UPDATE',
                    [$rental_id]
                );
                if (!$r) {
                    throw new DomainException('Rental not found.');
                }
                if (!tret_can_return($r)) {
                    throw new DomainException('Only a released or overdue rental can be returned (this one is ' . $r['status'] . ').');
                }
                $today = tret_today();
                [$c, $errors] = tret_validate_return($r, $input, (string) $actor['role'], $today);
                if ($errors) {
                    throw new TretValidationException($errors);
                }

                $penalty = $c['late_fine'] + (int) ($c['damage'] ?? 0);
                $ok_back = in_array($c['condition'], ['good', 'needs_cleaning'], true);
                $upd = db_run(
                    "UPDATE rentals
                        SET status = 'returned', returned_at = NOW(), condition_on_return = ?, deposit_returned = ?,
                            late_days = ?, late_fine_amount = ?, damage_amount = ?, damage_assessed_by = ?,
                            return_or_no = ?, penalty_amount = ?
                      WHERE rental_id = ? AND status IN ('released','overdue')",
                    [
                        $c['condition'], $c['deposit_returned'], $c['late_days'], tret_fmt_cents($c['late_fine']),
                        $c['damage'] === null ? null : tret_fmt_cents($c['damage']),
                        $c['damage'] === null ? null : $user_id,
                        $c['or_no'], tret_fmt_cents($penalty), $rental_id,
                    ]
                );
                if ($upd->rowCount() !== 1) {
                    throw new DomainException('The rental was changed by someone else. Reload the page and try again.');
                }

                $tracks = (int) db_value(
                    'SELECT i.tracks_stock FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE v.variant_id = ?',
                    [(int) $r['variant_id']]
                );
                if ($tracks === 1) {
                    // lock the variant row before touching stock
                    db_one('SELECT variant_id FROM item_variants WHERE variant_id = ? FOR UPDATE', [(int) $r['variant_id']]);
                    if ($ok_back) {
                        db_run('UPDATE item_variants SET quantity_on_hand = quantity_on_hand + 1 WHERE variant_id = ?', [(int) $r['variant_id']]);
                        db_run(
                            "INSERT INTO inventory_movements (variant_id, movement_type, on_hand_delta, reserved_delta, order_id, user_id, reason)
                             VALUES (?, 'returned', 1, 0, ?, ?, ?)",
                            [(int) $r['variant_id'], (int) $r['order_id'], $user_id, 'Toga returned (' . $c['condition'] . ')']
                        );
                    } else {
                        db_run(
                            "INSERT INTO inventory_movements (variant_id, movement_type, on_hand_delta, reserved_delta, order_id, user_id, reason)
                             VALUES (?, 'adjustment', 0, 0, ?, ?, ?)",
                            [(int) $r['variant_id'], (int) $r['order_id'], $user_id, 'Toga returned ' . $c['condition'] . '; not restocked (removed from stock)']
                        );
                    }
                }

                tret_audit($user_id, 'rental_returned', $rental_id,
                    ['status' => $r['status']],
                    [
                        'status' => 'returned', 'condition' => $c['condition'], 'late_days' => $c['late_days'],
                        'late_fine' => tret_fmt_cents($c['late_fine']),
                        'damage' => $c['damage'] === null ? null : tret_fmt_cents($c['damage']),
                        'return_or_no' => $c['or_no'], 'deposit_returned' => $c['deposit_returned'],
                        'restocked' => $ok_back && $tracks === 1,
                    ]);
                return ['ok' => true, 'message' => 'Toga return recorded' . ($ok_back ? ' and the toga is back in stock.' : '; the toga was not put back in stock.')];
            });
        } catch (TretValidationException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => $e->errors];
        } catch (DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => []];
        } catch (PDOException $e) {
            $deadlock = ($e->errorInfo[0] ?? '') === '40001' || (int) ($e->errorInfo[1] ?? 0) === 1213;
            if ($deadlock && $tries < 3) {
                usleep(100000 * $tries);
                continue;
            }
            error_log('tret_return DB error: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'The return could not be saved because of a database error. Nothing was changed.', 'errors' => []];
        }
    }
}

/**
 * Manager/admin sets the damage or lost amount after a clerk already recorded the return
 * (the clerk checks the condition; the manager decides the price). Updates penalty_amount too.
 */
function tret_assess_damage(int $rental_id, int $user_id, $amount_raw): array
{
    $actor = db_one('SELECT user_id, role, is_active FROM users WHERE user_id = ?', [$user_id]);
    if (!$actor || !(int) $actor['is_active'] || !can('orders.override', $actor['role'])) {
        return ['ok' => false, 'message' => 'Only a manager or administrator can set the damage or lost amount.'];
    }
    $cents = tret_parse_money($amount_raw);
    if ($cents === null || $cents <= 0) {
        return ['ok' => false, 'message' => 'Enter the damage amount as a number greater than 0.'];
    }
    try {
        return db_transaction(function () use ($rental_id, $user_id, $cents) {
            $r = db_one('SELECT * FROM rentals WHERE rental_id = ? FOR UPDATE', [$rental_id]);
            if (!$r || $r['status'] !== 'returned' || !in_array($r['condition_on_return'], ['damaged', 'lost'], true)) {
                throw new DomainException('A damage amount can only be set on a returned toga that is damaged or lost.');
            }
            $fine = (int) round(((float) ($r['late_fine_amount'] ?? 0)) * 100);
            db_run(
                'UPDATE rentals SET damage_amount = ?, damage_assessed_by = ?, penalty_amount = ? WHERE rental_id = ?',
                [tret_fmt_cents($cents), $user_id, tret_fmt_cents($fine + $cents), $rental_id]
            );
            tret_audit($user_id, 'rental_damage_assessed', $rental_id,
                ['damage_amount' => $r['damage_amount']], ['damage_amount' => tret_fmt_cents($cents)]);
            return ['ok' => true, 'message' => 'Damage amount saved.'];
        });
    } catch (DomainException $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

function tret_audit(?int $user_id, string $action, int $rental_id, ?array $old, ?array $new): void
{
    db_run(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $user_id, $action, 'rentals', (string) $rental_id,
            $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
            $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
        ]
    );
}

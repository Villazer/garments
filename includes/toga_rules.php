<?php
/**
 * Toga rules from the shop interview (migration 010).
 * Depends on Session 1 helpers (db_*, get_setting, money, format_date, e).
 *
 *  - due date: the day after graduation (academic_periods.graduation_date)
 *  - late fine: toga_late_fine_per_day (shop: PHP 100 per day)
 *  - deposit: items.deposit_amount, refundable, graduate school togas only
 *  - damage or loss: the amount is decided by the manager (entered by hand)
 */

if (!function_exists('tog_late_fine_per_day')) {

function tog_late_fine_per_day(): float
{
    return max(0.0, (float) get_setting('toga_late_fine_per_day', 100));
}

/** Whole days after the due date, 0 when on time or early. Dates are 'Y-m-d' (a time part is ignored). */
function tog_late_days(?string $due_date, ?string $returned_date): int
{
    if (!$due_date || !$returned_date) {
        return 0;
    }
    $due = DateTimeImmutable::createFromFormat('!Y-m-d', substr($due_date, 0, 10));
    $ret = DateTimeImmutable::createFromFormat('!Y-m-d', substr($returned_date, 0, 10));
    if (!$due || !$ret || $ret <= $due) {
        return 0;
    }
    return (int) $due->diff($ret)->days;
}

/**
 * Suggested late fine for the return screen: ['days' => n, 'per_day' => x, 'amount' => '300.00'].
 * Staff can still change the amount; the manager decides damage or loss separately.
 */
function tog_late_fine(?string $due_date, ?string $returned_date): array
{
    $days = tog_late_days($due_date, $returned_date);
    $per = tog_late_fine_per_day();
    return ['days' => $days, 'per_day' => $per, 'amount' => number_format($days * $per, 2, '.', '')];
}

/** item_id => ['deposit' => float|null, 'level' => string|null] for the toga request page. */
function tog_item_extras(array $item_ids): array
{
    $out = [];
    $ids = array_values(array_unique(array_map('intval', $item_ids)));
    if (!$ids) {
        return $out;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    try {
        $rows = db_all(
            "SELECT i.item_id, i.deposit_amount, el.name AS level_name
               FROM items i LEFT JOIN education_levels el ON el.education_level_id = i.education_level_id
              WHERE i.item_id IN ($marks)",
            $ids
        );
    } catch (Throwable $ex) {
        return $out;   // migration 010 not applied yet
    }
    foreach ($rows as $r) {
        $out[(int) $r['item_id']] = [
            'deposit' => $r['deposit_amount'] !== null ? (float) $r['deposit_amount'] : null,
            'level'   => $r['level_name'],
        ];
    }
    return $out;
}

/** Graduation date of the current academic period, or null when not set. */
function tog_current_graduation_date(): ?string
{
    try {
        $v = db_value('SELECT graduation_date FROM academic_periods WHERE is_current = 1 ORDER BY academic_period_id DESC LIMIT 1');
    } catch (Throwable $ex) {
        return null;
    }
    return $v ? (string) $v : null;
}

/** The rules as short sentences for public pages (already plain text; wrap in e()). */
function tog_rules_summary(): array
{
    $grad = tog_current_graduation_date();
    $days = max(0, (int) get_setting('toga_due_days_after_graduation', 1));
    $when = $days === 1 ? 'the day after graduation' : $days . ' days after graduation';
    $due  = $grad ? ' (' . format_date(date('Y-m-d', strtotime($grad . " +{$days} day"))) . ')' : '';
    return [
        'Rental fee depends on the degree: undergraduate, master\'s, doctoral, Juris Doctor or Medicine.',
        'Graduate school togas have a refundable deposit. It is returned when you give the toga back.',
        'Return the toga on ' . $when . $due . '.',
        'Late return: ' . money(tog_late_fine_per_day()) . ' fine per day.',
        'When you return it, bring your official receipt and the toga rental form. The admin clerk checks the toga.',
        'Damage or loss is charged to you. The manager decides the amount.',
    ];
}

function tog_applicant_options(): array
{
    return ['student' => 'A graduating WMSU student', 'alumnus' => 'A WMSU alumnus / alumna'];
}

/** Keep who is applying in the order remarks (no schema change needed). */
function tog_note_applicant(int $order_id, string $applicant): void
{
    if ($applicant !== 'alumnus') {
        return;
    }
    db_run(
        "UPDATE orders SET remarks = LEFT(CONCAT_WS(' | ', NULLIF(remarks, ''), 'Applicant: WMSU alumnus'), 500) WHERE order_id = ?",
        [$order_id]
    );
}

}

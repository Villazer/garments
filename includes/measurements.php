<?php
/**
 * Tailoring measurements for made-to-order order lines (prefix meas_).
 * Table `measurements` (one row per measure per order_item) already exists; nothing is renamed.
 * Defaults: pants/skirt = waist, hip, length, inseam; tops = chest, shoulder, sleeve, length.
 * Unit inches or cm (applied to the whole line). Blank value = not measured (the row is removed).
 * Lead time comes from items.lead_time_days (10 days per the shop); 10 is used if the column is missing.
 */

const MEAS_DEFAULT_LEAD_DAYS = 10;   // shop interview: "10 days or more"
const MEAS_MAX_VALUE = 999.99;

function meas_kinds(): array
{
    return [
        'bottom' => ['label' => 'Pants / skirt', 'names' => ['waist', 'hip', 'length', 'inseam']],
        'top'    => ['label' => 'Top',           'names' => ['chest', 'shoulder', 'sleeve', 'length']],
    ];
}

/** Statuses in which measurements may still be taken or corrected. */
function meas_editable_statuses(): array
{
    return ['requested', 'approved', 'slip_issued', 'paid', 'unclaimed'];
}

function meas_has_lead_column(): bool
{
    static $has = null;
    if ($has === null) {
        $has = (int) db_value(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND COLUMN_NAME = 'lead_time_days'"
        ) > 0;
    }
    return $has;
}

/** Made-to-order lines of an order, each with its saved measurements and lead time. */
function meas_lines(int $order_id): array
{
    $lead = meas_has_lead_column() ? 'i.lead_time_days' : 'NULL';
    $lines = db_all(
        "SELECT oi.order_item_id, oi.item_name, oi.size_label, oi.quantity, i.item_code, $lead AS lead_time_days
           FROM order_items oi
           JOIN item_variants v ON v.variant_id = oi.variant_id
           JOIN items i ON i.item_id = v.item_id
          WHERE oi.order_id = ? AND i.item_type = 'made_to_order'
          ORDER BY oi.order_item_id",
        [$order_id]
    );
    foreach ($lines as &$l) {
        $l['lead_days'] = $l['lead_time_days'] !== null ? (int) $l['lead_time_days'] : MEAS_DEFAULT_LEAD_DAYS;
        $l['measures'] = meas_saved((int) $l['order_item_id']);
        $l['kind'] = meas_detect_kind($l);
        $l['unit'] = $l['measures'] ? (string) reset($l['measures'])['unit'] : 'in';
    }
    return $lines;
}

/** name => row, in saved order. */
function meas_saved(int $order_item_id): array
{
    $out = [];
    foreach (db_all('SELECT * FROM measurements WHERE order_item_id = ? ORDER BY measurement_id', [$order_item_id]) as $m) {
        $out[$m['measure_name']] = $m;
    }
    return $out;
}

/** Guess pants/skirt vs top from what is saved, else from the item name. */
function meas_detect_kind(array $line): string
{
    $saved = array_keys($line['measures'] ?? []);
    if (array_intersect($saved, ['waist', 'hip', 'inseam'])) {
        return 'bottom';
    }
    if (array_intersect($saved, ['chest', 'shoulder', 'sleeve'])) {
        return 'top';
    }
    return preg_match('/slack|pant|skirt|short|trouser|jumper/i', $line['item_name'] . ' ' . ($line['item_code'] ?? '')) ? 'bottom' : 'top';
}

/** Field names shown for a line: the kind's defaults plus any other measure already saved (never hide data). */
function meas_field_names(string $kind, array $saved): array
{
    $names = meas_kinds()[$kind]['names'] ?? meas_kinds()['top']['names'];
    foreach (array_keys($saved) as $n) {
        if (!in_array($n, $names, true)) {
            $names[] = $n;
        }
    }
    return $names;
}

/** "36" or "36.5" -> "36.50" string, or null when not a number from 0.01 to 999.99. */
function meas_parse_value($raw): ?string
{
    $s = str_replace(',', '.', trim((string) $raw));
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $s)) {
        return null;
    }
    $f = (float) $s;
    return ($f > 0 && $f <= MEAS_MAX_VALUE) ? number_format($f, 2, '.', '') : null;
}

/**
 * Save the measurements of one made-to-order line.
 * $values = [measure_name => text]. Returns ['ok'=>bool,'message'=>string].
 */
function meas_save(int $order_id, int $order_item_id, int $user_id, string $kind, string $unit, array $values): array
{
    if (!isset(meas_kinds()[$kind])) {
        return ['ok' => false, 'message' => 'Choose pants/skirt or top.'];
    }
    if (!in_array($unit, ['in', 'cm'], true)) {
        return ['ok' => false, 'message' => 'Choose inches or centimetres.'];
    }
    try {
        return db_transaction(function () use ($order_id, $order_item_id, $user_id, $kind, $unit, $values) {
            $o = db_one('SELECT order_id, status, deleted_at FROM orders WHERE order_id = ? FOR UPDATE', [$order_id]);
            if (!$o || $o['deleted_at'] !== null) {
                throw new DomainException('Order not found.');
            }
            if (!in_array($o['status'], meas_editable_statuses(), true)) {
                throw new DomainException('Measurements cannot be changed on an order that is ' . $o['status'] . '.');
            }
            $ok = db_value(
                "SELECT COUNT(*) FROM order_items oi JOIN item_variants v ON v.variant_id = oi.variant_id
                   JOIN items i ON i.item_id = v.item_id
                  WHERE oi.order_item_id = ? AND oi.order_id = ? AND i.item_type = 'made_to_order'",
                [$order_item_id, $order_id]
            );
            if ((int) $ok !== 1) {
                throw new DomainException('Measurements apply to made-to-order items only.');
            }
            $saved = meas_saved($order_item_id);
            $allowed = meas_field_names($kind, $saved);
            $errors = [];
            $clean = [];
            foreach ($allowed as $name) {
                $raw = trim((string) ($values[$name] ?? ''));
                if ($raw === '') {
                    $clean[$name] = null;
                    continue;
                }
                $v = meas_parse_value($raw);
                if ($v === null) {
                    $errors[] = ucfirst($name) . ': enter a number between 0.01 and 999.99.';
                } else {
                    $clean[$name] = $v;
                }
            }
            if ($errors) {
                throw new DomainException(implode(' ', $errors));
            }
            if (!array_filter($clean, fn($v) => $v !== null)) {
                throw new DomainException('Enter at least one measurement.');
            }
            foreach ($clean as $name => $v) {
                if ($v === null) {
                    db_run('DELETE FROM measurements WHERE order_item_id = ? AND measure_name = ?', [$order_item_id, $name]);
                    continue;
                }
                db_run(
                    'INSERT INTO measurements (order_item_id, measure_name, measure_value, unit, measured_by, measured_at)
                     VALUES (?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE measure_value = VALUES(measure_value), unit = VALUES(unit),
                                             measured_by = VALUES(measured_by), measured_at = NOW()',
                    [$order_item_id, $name, $v, $unit, $user_id]
                );
            }
            db_run('UPDATE measurements SET unit = ? WHERE order_item_id = ?', [$unit, $order_item_id]);
            db_run(
                "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, new_values, ip_address)
                 VALUES (?, 'order_measurements_saved', 'orders', ?, ?, ?)",
                [$user_id, (string) $order_id,
                 json_encode(['order_item_id' => $order_item_id, 'unit' => $unit, 'values' => array_filter($clean)]),
                 isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
            );
            return ['ok' => true, 'message' => 'Measurements saved.'];
        });
    } catch (DomainException $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

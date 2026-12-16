<?php
/**
 * Graduation dates per course (department) and the toga due dates that follow them (prefix tgs_).
 * Table toga_graduation_dates (migration 012). Lookup for a student's toga: the (period, course) date, else
 * academic_periods.graduation_date, else none (due date stays NULL = "to be confirmed").
 * The database triggers set the due date for NEW rentals; tgs_apply() re-computes the OPEN rentals when a date is
 * entered or changed. Only manager/admin (orders.override) may change dates; everyone with rentals.view may look.
 */

if (defined('TGS_LIB_LOADED')) {
    return;
}
define('TGS_LIB_LOADED', true);

/** The academic period to work on: the requested id, else the current one. */
function tgs_period(?int $id = null): ?array
{
    $row = $id
        ? db_one('SELECT * FROM academic_periods WHERE academic_period_id = ?', [$id])
        : db_one('SELECT * FROM academic_periods WHERE is_current = 1 ORDER BY academic_period_id DESC LIMIT 1');
    return $row ?: null;
}

function tgs_periods(): array
{
    return db_all('SELECT academic_period_id, school_year, semester, is_current FROM academic_periods ORDER BY start_date DESC');
}

function tgs_days_after(): int
{
    return max(0, (int) get_setting('toga_due_days_after_graduation', 1));
}

/** Due date (Y-m-d) for a graduation date (Y-m-d). */
function tgs_due_from(string $grad): string
{
    return (new DateTimeImmutable($grad))->modify('+' . tgs_days_after() . ' day')->format('Y-m-d');
}

/** One row per active course for the period, plus the number of open rentals of its students. */
function tgs_rows(int $period_id): array
{
    return db_all(
        "SELECT c.course_id, c.code, c.name, c.college, g.graduation_date, g.note, g.updated_at, u.full_name AS updated_by_name,
                (SELECT COUNT(*) FROM rentals r JOIN students s ON s.student_id = r.student_id
                  WHERE r.academic_period_id = ? AND s.course_id = c.course_id AND r.status IN ('reserved','released','overdue')) AS open_rentals,
                (SELECT COUNT(*) FROM rentals r JOIN students s ON s.student_id = r.student_id
                  WHERE r.academic_period_id = ? AND s.course_id = c.course_id AND r.status IN ('reserved','released','overdue')
                    AND r.due_date IS NULL) AS undated_rentals
           FROM courses c
           LEFT JOIN toga_graduation_dates g ON g.course_id = c.course_id AND g.academic_period_id = ?
           LEFT JOIN users u ON u.user_id = g.updated_by
          WHERE c.is_active = 1 OR g.toga_grad_id IS NOT NULL
          ORDER BY c.college, c.code",
        [$period_id, $period_id, $period_id]
    );
}

/** Open rentals of students with no course on file (they can only use the period default). */
function tgs_no_course_open(int $period_id): array
{
    $row = db_one(
        "SELECT COUNT(*) AS n, SUM(r.due_date IS NULL) AS undated
           FROM rentals r JOIN students s ON s.student_id = r.student_id
          WHERE r.academic_period_id = ? AND s.course_id IS NULL AND r.status IN ('reserved','released','overdue')",
        [$period_id]
    );
    return ['open' => (int) ($row['n'] ?? 0), 'undated' => (int) ($row['undated'] ?? 0)];
}

/** Courses that have open rentals with no due date yet (for the "set the date" warning). */
function tgs_undated_courses(): array
{
    return db_all(
        "SELECT COALESCE(c.code, 'No course') AS code, COALESCE(c.name, 'Course not on file') AS name, COUNT(*) AS n
           FROM rentals r JOIN students s ON s.student_id = r.student_id LEFT JOIN courses c ON c.course_id = s.course_id
          WHERE r.status IN ('reserved','released','overdue') AND r.due_date IS NULL
          GROUP BY c.course_id, c.code, c.name ORDER BY n DESC"
    );
}

/** Valid Y-m-d within three years of today, or null. */
function tgs_parse_date($raw): ?string
{
    $s = trim((string) $raw);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) {
        return null;
    }
    $today = new DateTimeImmutable(db_value('SELECT CURDATE()'));
    $days = (int) $today->diff($d)->days;
    return $days <= 1095 ? $s : null;
}

function tgs_actor(int $user_id): ?array
{
    $a = db_one('SELECT user_id, role, is_active FROM users WHERE user_id = ?', [$user_id]);
    return ($a && (int) $a['is_active'] === 1 && can('orders.override', $a['role'])) ? $a : null;
}

/**
 * Re-compute the due date of every open rental in the period (of one course, or of all when $course_id is null),
 * with one audit row per rental that changed. Call inside a transaction (tgs_save does). Returns the number changed.
 * An 'overdue' flag that no longer fits (no date, or the date is still ahead) goes back to 'released'.
 */
function tgs_apply(int $period_id, ?int $course_id, int $user_id): int
{
    $sql = "SELECT r.rental_id FROM rentals r JOIN students s ON s.student_id = r.student_id
             WHERE r.academic_period_id = ? AND r.status IN ('reserved','released','overdue')";
    $p = [$period_id];
    if ($course_id !== null) {
        $sql .= ' AND s.course_id = ?';
        $p[] = $course_id;
    }
    $changed = 0;
    $today = (string) db_value('SELECT CURDATE()');
    foreach (db_all($sql . ' ORDER BY r.rental_id', $p) as $row) {
        $r = db_one('SELECT rental_id, student_id, academic_period_id, due_date, status FROM rentals WHERE rental_id = ? FOR UPDATE', [(int) $row['rental_id']]);
        if (!$r || !in_array($r['status'], ['reserved', 'released', 'overdue'], true)) {
            continue;
        }
        $new = db_value('SELECT fn_toga_due_date_for_student(?, ?)', [(int) $r['academic_period_id'], (int) $r['student_id']]);
        $new = $new === null ? null : (string) $new;
        $old = $r['due_date'] === null ? null : (string) $r['due_date'];
        $status = $r['status'];
        if ($status === 'overdue' && ($new === null || $new >= $today)) {
            $status = 'released';
        }
        if ($new === $old && $status === $r['status']) {
            continue;
        }
        db_run('UPDATE rentals SET due_date = ?, status = ? WHERE rental_id = ?', [$new, $status, (int) $r['rental_id']]);
        if ($new !== $old) {
            db_run(
                "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
                 VALUES (?, 'rental_due_date_changed', 'rentals', ?, ?, ?, ?)",
                [$user_id, (string) $r['rental_id'], json_encode(['due_date' => $old]), json_encode(['due_date' => $new, 'status' => $status]),
                 isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
            );
            $changed++;
        }
    }
    return $changed;
}

/**
 * Set (or clear, when $date is blank) the graduation date of one course for a period, then update the due dates
 * of that course's open rentals. Manager/admin only. Returns ['ok','message','changed'].
 */
function tgs_save(int $period_id, int $course_id, $date, string $note, int $user_id): array
{
    if (!tgs_actor($user_id)) {
        return ['ok' => false, 'message' => 'Only a manager or administrator can change graduation dates.', 'changed' => 0];
    }
    $raw = trim((string) $date);
    $d = null;
    if ($raw !== '') {
        $d = tgs_parse_date($raw);
        if ($d === null) {
            return ['ok' => false, 'message' => 'Enter the graduation date as a real date (year-month-day), not more than three years ahead.', 'changed' => 0];
        }
    }
    $note = trim($note);
    if (strlen($note) > 255) {
        return ['ok' => false, 'message' => 'The note can be at most 255 characters.', 'changed' => 0];
    }
    try {
        return db_transaction(function () use ($period_id, $course_id, $d, $note, $user_id) {
            if (!tgs_period($period_id)) {
                throw new DomainException('Academic period not found.');
            }
            $course = db_one('SELECT course_id, code FROM courses WHERE course_id = ?', [$course_id]);
            if (!$course) {
                throw new DomainException('Course not found.');
            }
            $old = db_value('SELECT graduation_date FROM toga_graduation_dates WHERE academic_period_id = ? AND course_id = ? FOR UPDATE', [$period_id, $course_id]);
            if ($d === null) {
                db_run('DELETE FROM toga_graduation_dates WHERE academic_period_id = ? AND course_id = ?', [$period_id, $course_id]);
            } else {
                db_run(
                    'INSERT INTO toga_graduation_dates (academic_period_id, course_id, graduation_date, note, updated_by) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE graduation_date = VALUES(graduation_date), note = VALUES(note), updated_by = VALUES(updated_by)',
                    [$period_id, $course_id, $d, $note === '' ? null : $note, $user_id]
                );
            }
            db_run(
                "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
                 VALUES (?, 'toga_graduation_date_set', 'toga_graduation_dates', ?, ?, ?, ?)",
                [$user_id, $period_id . '-' . $course_id, json_encode(['date' => $old]), json_encode(['date' => $d, 'course' => $course['code']]),
                 isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
            );
            $changed = tgs_apply($period_id, $course_id, $user_id);
            $msg = ($d === null ? 'Graduation date removed for ' . $course['code'] . '.' : 'Graduation date saved for ' . $course['code'] . '.')
                . ($changed > 0 ? ' ' . $changed . ' open toga rental' . ($changed === 1 ? '' : 's') . ' got a new due date.' : '');
            return ['ok' => true, 'message' => $msg, 'changed' => $changed];
        });
    } catch (DomainException $e) {
        return ['ok' => false, 'message' => $e->getMessage(), 'changed' => 0];
    }
}

/** The period-wide default date (academic_periods.graduation_date), used by courses without their own date. */
function tgs_save_default(int $period_id, $date, int $user_id): array
{
    if (!tgs_actor($user_id)) {
        return ['ok' => false, 'message' => 'Only a manager or administrator can change graduation dates.', 'changed' => 0];
    }
    $raw = trim((string) $date);
    $d = $raw === '' ? null : tgs_parse_date($raw);
    if ($raw !== '' && $d === null) {
        return ['ok' => false, 'message' => 'Enter the graduation date as a real date (year-month-day), not more than three years ahead.', 'changed' => 0];
    }
    try {
        return db_transaction(function () use ($period_id, $d, $user_id) {
            $old = db_value('SELECT graduation_date FROM academic_periods WHERE academic_period_id = ? FOR UPDATE', [$period_id]);
            if ($old === null && !db_value('SELECT 1 FROM academic_periods WHERE academic_period_id = ?', [$period_id])) {
                throw new DomainException('Academic period not found.');
            }
            db_run('UPDATE academic_periods SET graduation_date = ? WHERE academic_period_id = ?', [$d, $period_id]);
            db_run(
                "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
                 VALUES (?, 'toga_default_graduation_date_set', 'academic_periods', ?, ?, ?, ?)",
                [$user_id, (string) $period_id, json_encode(['date' => $old]), json_encode(['date' => $d]),
                 isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
            );
            $changed = tgs_apply($period_id, null, $user_id);
            return ['ok' => true, 'message' => 'Default graduation date saved.' . ($changed > 0 ? ' ' . $changed . ' open toga rental' . ($changed === 1 ? '' : 's') . ' got a new due date.' : ''), 'changed' => $changed];
        });
    } catch (DomainException $e) {
        return ['ok' => false, 'message' => $e->getMessage(), 'changed' => 0];
    }
}

<?php
/**
 * Graduation dates per course (department). Everyone with rentals.view can look; manager and admin can change.
 * Saving a date updates the due date of that course's open toga rentals and writes an audit row for each.
 */
require __DIR__ . '/_init.php';
$user = require_can('rentals.view');
require_once AUTH_ROOT . '/includes/toga_returns.php';
require_once AUTH_ROOT . '/includes/toga_schedule.php';

$can_edit = can('orders.override', $user['role']);
$period = tgs_period((int) ($_GET['period'] ?? $_POST['period_id'] ?? 0) ?: null);
if (!$period) {
    staff_not_found();
}
$pid = (int) $period['academic_period_id'];

if (is_post()) {
    require_can('orders.override');
    csrf_require();
    $do = clean_str($_POST['do'] ?? '');
    if ($do === 'default') {
        $res = tgs_save_default($pid, $_POST['graduation_date'] ?? '', (int) $user['user_id']);
    } else {
        $res = tgs_save($pid, (int) ($_POST['course_id'] ?? 0), $_POST['graduation_date'] ?? '', (string) ($_POST['note'] ?? ''), (int) $user['user_id']);
    }
    flash_set($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('admin/toga_schedule.php', ['period' => $pid]);
}

$rows = tgs_rows($pid);
$no_course = tgs_no_course_open($pid);
$days = tgs_days_after();
$default = $period['graduation_date'] ?? null;

$page_title = 'Toga graduation dates';
$nav_active = 'rentals';
require AUTH_ROOT . '/includes/staff_header.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/rentals_area.css')) ?>">

<p><a href="<?= e(url('admin/rentals.php')) ?>">&larr; Toga rentals</a></p>

<section class="s6-card">
  <p>Each department (course) holds its graduation on its own day. A toga is due
    <strong><?= $days === 1 ? 'the day after' : (int) $days . ' days after' ?></strong> the graduation date of the student's course.
    Until a date is set, the toga has <strong>no due date</strong> ("to be confirmed") and no late fine is counted.
    If a course has no date of its own, the default date below is used.</p>
  <form method="get" action="<?= e(url('admin/toga_schedule.php')) ?>" class="s6-filters" style="grid-template-columns:minmax(200px,320px) auto">
    <label>Academic period
      <select name="period" onchange="this.form.submit()">
        <?php foreach (tgs_periods() as $pp): ?>
          <option value="<?= (int) $pp['academic_period_id'] ?>" <?= (int) $pp['academic_period_id'] === $pid ? 'selected' : '' ?>><?= e($pp['school_year'] . ', ' . $pp['semester']) ?><?= $pp['is_current'] ? ' (current)' : '' ?></option>
        <?php endforeach; ?>
      </select></label>
    <noscript><button class="btn" type="submit">Show</button></noscript>
  </form>
</section>

<section class="s6-card">
  <h2>Default date for the whole period</h2>
  <?php if ($can_edit): ?>
    <form method="post" action="<?= e(url('admin/toga_schedule.php', ['period' => $pid])) ?>" class="rn-form">
      <?= csrf_field() ?><input type="hidden" name="do" value="default"><input type="hidden" name="period_id" value="<?= $pid ?>">
      <label>Graduation date <small>Used by courses that have no date of their own. Leave empty for none.</small>
        <input type="date" name="graduation_date" value="<?= e((string) $default) ?>"></label>
      <div><button type="submit" class="btn btn-primary" data-confirm="Save the default date? Open togas of courses without their own date get a new due date.">Save default</button></div>
    </form>
  <?php else: ?>
    <p><?= $default ? e(format_date($default, 'F j, Y')) : '<span class="s6-muted">Not set</span>' ?></p>
  <?php endif; ?>
</section>

<section class="s6-card">
  <h2>Graduation date by course</h2>
  <?php if (!$can_edit): ?><p class="s6-muted">Only a manager or administrator can change these dates.</p><?php endif; ?>
  <div class="s6-table-wrap">
    <table class="s6-table">
      <thead><tr><th>Course</th><th>Graduation date</th><th>Toga due</th><th class="s6-num">Open togas</th><th>Note</th><?php if ($can_edit): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($rows as $c):
          $grad = $c['graduation_date'] ?: $default;
          $own = $c['graduation_date'] !== null;
          $fid = 'f' . (int) $c['course_id']; ?>
        <tr>
          <td data-label="Course"><strong><?= e($c['code']) ?></strong><br><small class="s6-muted"><?= e($c['name']) ?><?= $c['college'] ? ' · ' . e($c['college']) : '' ?></small></td>
          <td data-label="Graduation date"><?php if ($can_edit): ?>
              <input form="<?= $fid ?>" type="date" name="graduation_date" value="<?= e((string) $c['graduation_date']) ?>" aria-label="Graduation date for <?= e($c['code']) ?>">
            <?php else: echo $own ? e(format_date($c['graduation_date'], 'M j, Y')) : '<span class="s6-muted">—</span>'; endif; ?>
            <?php if (!$own && $default): ?><br><small class="s6-muted">default: <?= e(format_date($default, 'M j, Y')) ?></small><?php endif; ?></td>
          <td data-label="Toga due"><?= $grad ? e(format_date(tgs_due_from((string) $grad), 'M j, Y')) : '<span class="s6-flag s6-flag-soon">To be confirmed</span>' ?></td>
          <td data-label="Open togas" class="s6-num"><?= (int) $c['open_rentals'] ?><?= (int) $c['undated_rentals'] > 0 ? '<br><small class="s6-flag s6-flag-soon">' . (int) $c['undated_rentals'] . ' without a due date</small>' : '' ?></td>
          <td data-label="Note"><?php if ($can_edit): ?><input form="<?= $fid ?>" type="text" name="note" maxlength="255" value="<?= e((string) $c['note']) ?>" aria-label="Note for <?= e($c['code']) ?>" style="width:100%">
            <?php else: echo e((string) $c['note']); endif; ?></td>
          <?php if ($can_edit): ?>
          <td><form id="<?= $fid ?>" method="post" action="<?= e(url('admin/toga_schedule.php', ['period' => $pid])) ?>">
              <?= csrf_field() ?><input type="hidden" name="period_id" value="<?= $pid ?>"><input type="hidden" name="course_id" value="<?= (int) $c['course_id'] ?>">
              <button class="btn btn-small btn-primary" type="submit"
                <?= (int) $c['open_rentals'] > 0 ? 'data-confirm="This changes the due date of ' . (int) $c['open_rentals'] . ' open toga(s). Continue?"' : '' ?>>Save</button>
            </form></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if ($no_course['open'] > 0): ?>
        <tr><td data-label="Course"><strong>No course on file</strong></td><td colspan="2" class="s6-muted">These students use the default date only.</td>
          <td class="s6-num" data-label="Open togas"><?= (int) $no_course['open'] ?></td><td colspan="<?= $can_edit ? 2 : 1 ?>"></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="s6-muted">To remove a course date, empty the box and save. When a date changes, every open toga of that course gets the new due date
    and each change is kept in the activity log. Togas already returned are not touched.</p>
</section>

<?php require AUTH_ROOT . '/includes/staff_footer.php'; ?>

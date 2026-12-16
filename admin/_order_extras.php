<?php
/**
 * Extra sections for admin/order_view.php: toga rental form/return links and tailoring measurements.
 * Included from order_view.php. Needs: $order, $id, $user, $rentals, $in_bin, $can_note
 * (and includes/measurements.php, includes/toga_returns.php loaded).
 */
$ex_rentals = array_values(array_filter($rentals, static fn($r) => $r['status'] !== 'cancelled'));
$ex_lines = meas_lines((int) $id);
$ex_editable = $can_note && !$in_bin && in_array($order['status'], meas_editable_statuses(), true);
$ex_old = $_SESSION['meas_old'] ?? null;     // values kept after a failed save
unset($_SESSION['meas_old']);
?>
<link rel="stylesheet" href="<?= e(asset('css/rentals_area.css')) ?>">

<?php if ($ex_rentals): ?>
<section class="s6-card">
  <h2>Toga rental</h2>
  <?php foreach ($ex_rentals as $rr): ?>
    <p class="s6-actions-row">
      <span>Rental <?= e($rr['status']) ?>, due <?= e(format_date($rr['due_date'])) ?>.</span>
      <a class="btn btn-small" href="<?= e(url('admin/rental_form.php', ['id' => (int) $rr['rental_id']])) ?>">Toga rental form (print)</a>
      <a class="btn btn-small" href="<?= e(url('admin/rental_return.php', ['id' => (int) $rr['rental_id']])) ?>"><?= in_array($rr['status'], ['released', 'overdue'], true) ? 'Return screen' : 'Rental details' ?></a>
    </p>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($ex_lines): ?>
<section class="s6-card">
  <h2>Tailoring measurements</h2>
  <?php if (!$ex_editable): ?><p class="s6-muted">Measurements can only be changed while the order is open and not in the recycle bin.</p><?php endif; ?>
  <?php foreach ($ex_lines as $ln):
      $oi = (int) $ln['order_item_id'];
      $old = $ex_old && (int) ($ex_old['order_item_id'] ?? 0) === $oi ? $ex_old : null;
      $kind = $old['kind'] ?? $ln['kind'];
      $unit = $old['unit'] ?? $ln['unit'];
      $names = meas_field_names($kind, $ln['measures']); ?>
    <div class="s6-action" style="padding:.75rem">
      <p><strong><?= e($ln['item_name']) ?></strong> (<?= e($ln['size_label']) ?>) × <?= (int) $ln['quantity'] ?>
        <br><small class="s6-muted">Made to order. Lead time: <?= (int) $ln['lead_days'] ?> days or more from the date the order is placed and measured.</small></p>
      <form method="post" action="<?= e(url('admin/order_view.php')) ?>" class="rn-form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <input type="hidden" name="do" value="measure">
        <input type="hidden" name="order_item_id" value="<?= $oi ?>">
        <label>Garment type
          <select name="kind" <?= $ex_editable ? '' : 'disabled' ?>>
            <?php foreach (meas_kinds() as $k => $def): ?><option value="<?= e($k) ?>" <?= $kind === $k ? 'selected' : '' ?>><?= e($def['label']) ?></option><?php endforeach; ?>
          </select></label>
        <p class="rn-subtle">After changing the garment type, save once; the fields update.</p>
        <label>Unit
          <select name="unit" <?= $ex_editable ? '' : 'disabled' ?>>
            <option value="in" <?= $unit === 'in' ? 'selected' : '' ?>>Inches</option>
            <option value="cm" <?= $unit === 'cm' ? 'selected' : '' ?>>Centimetres</option>
          </select></label>
        <?php foreach ($names as $n):
            $val = $old['values'][$n] ?? (isset($ln['measures'][$n]) ? rtrim(rtrim((string) $ln['measures'][$n]['measure_value'], '0'), '.') : ''); ?>
          <label><?= e(ucfirst($n)) ?> (<?= e($unit) ?>)
            <input type="text" inputmode="decimal" name="m[<?= e($n) ?>]" maxlength="6" value="<?= e($val) ?>" <?= $ex_editable ? '' : 'disabled' ?>></label>
        <?php endforeach; ?>
        <?php if ($ex_editable): ?><div><button type="submit" class="btn btn-primary">Save measurements</button> <small class="s6-muted">Leave a box empty if it was not measured.</small></div><?php endif; ?>
      </form>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

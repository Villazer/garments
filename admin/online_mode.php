<?php
/**
 * Online requests switch (view-only mode). Admin only.
 * Writes settings.online_requests_open. Use this page until the same checkbox is added to admin/settings.php
 * (see docs/MANUAL_EDITS.md); both write the same setting.
 */
require __DIR__ . '/_init.php';
$user = require_can('settings.manage');
require_once AUTH_ROOT . '/includes/shop_switches.php';

if (is_post()) {
    csrf_require();
    $open = !empty($_POST['online_requests_open']) ? 1 : 0;
    $old = online_requests_open() ? 1 : 0;
    db_run(
        "INSERT INTO settings (setting_key, setting_value, value_type, description, updated_by)
         VALUES ('online_requests_open', ?, 'bool', 'Online requests open (1) or view-only mode (0).', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)",
        [(string) $open, (int) $user['user_id']]
    );
    settings_all(true);   // refresh the per-request cache
    auth_log('setting_changed', (int) $user['user_id'], 'settings', 'online_requests_open', ['value' => $old], ['value' => $open]);
    flash_set('success', $open ? 'Online requests are open.' : 'View-only mode is on. The public site now asks customers to visit the shop.');
    redirect('admin/online_mode.php');
}

$open = online_requests_open();
$page_title = 'Online requests switch';
$nav_active = 'settings';
require AUTH_ROOT . '/includes/staff_header.php';
?>
    <section class="sp-card sp-form-card">
      <p>Status: <strong><?= $open ? 'Open: customers can reserve, request togas and join the waitlist.' : 'View-only: the public site shows a "please visit the shop" notice instead of those forms.' ?></strong></p>
      <form method="post" action="<?= e(url('admin/online_mode.php')) ?>">
        <?= csrf_field() ?>
        <div class="sp-field">
          <label><input type="checkbox" name="online_requests_open" value="1" <?= $open ? 'checked' : '' ?>> Accept online requests (reservations, toga requests, waitlist)</label>
          <p class="sp-help">Customers can always see the catalog, stock and prices, track an existing order and view the restock schedule. Staff and walk-in orders are not affected.</p>
        </div>
        <div class="sp-form-actions">
          <button type="submit" class="sp-btn sp-btn-primary">Save</button>
          <a class="sp-btn sp-btn-secondary" href="<?= e(url('admin/index.php')) ?>">Cancel</a>
        </div>
      </form>
    </section>
<?php require AUTH_ROOT . '/includes/staff_footer.php';

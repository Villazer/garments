<?php
// Automatic version: quantities save and totals change as soon as they are edited.
require __DIR__ . '/includes/catalog_bootstrap.php';
require_once __DIR__ . '/includes/reserve_lib.php';
res_session_start();
$self = basename($_SERVER['SCRIPT_NAME']);   // still works if this file is renamed

if (is_post()) {
    csrf_require();
    if (isset($_POST['remove'])) {
        res_remove((int)$_POST['remove']);
        flash_set('info', 'Item removed from your list.');
    } elseif (($_POST['action'] ?? '') === 'empty') {
        res_empty();
        flash_set('info', 'Your reservation list is now empty.');
    } elseif (($_POST['action'] ?? '') === 'update') {
        $errors = res_update_quantities((array)($_POST['qty'] ?? []));
        if (!empty($_POST['ajax'])) {                 // background save from the script below
            $now = res_evaluate_current();
            $out = [];
            foreach ($now['lines'] as $vid => $l) {
                $out[$vid] = ['qty' => $l['qty'], 'total' => money($l['line_cents'] / 100), 'error' => $l['error']];
            }
            header('Content-Type: application/json');
            echo json_encode(['lines' => (object)$out, 'ok' => $now['ok'], 'total' => money($now['total_cents'] / 100),
                              'count' => res_count(), 'message' => implode(' ', $errors)]);
            exit;
        }
        if ($errors) { flash_set('error', implode(' ', $errors)); }
        else { flash_set('success', 'Quantities updated.'); }
    }
    redirect($self);
}

$failed = $_SESSION['res_problems'] ?? [];      // set by checkout.php when a submit failed
unset($_SESSION['res_problems']);

$ev    = res_evaluate_current();
$lines = $ev['lines'];

$page_title = 'My reservation list'; $nav_active = 'catalog';
require CATALOG_HEADER;
echo catalog_asset_tags();
echo '<link rel="stylesheet" href="' . e(asset('css/reserve.css')) . '">';
?>
<main class="rv-wrap">
  <h1>My reservation list</h1>

  <?php if ($failed): ?>
    <div class="rv-alert rv-alert-error" role="alert">
      <strong>Your request was not submitted.</strong> These lines could not be reserved:
      <ul><?php foreach ($failed as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
      The rest of your list was kept. Fix or remove the lines above, then try again.
    </div>
  <?php endif; ?>

  <?php if (!$lines): ?>
    <div class="rv-card rv-empty">
      <p>Your list is empty.</p>
      <a class="rv-btn rv-btn-primary" href="<?= e(url('catalog.php')) ?>">Browse the catalog</a>
    </div>
  <?php else: ?>
    <form method="post" action="<?= e(url($self)) ?>" id="rv-basket">
      <?= csrf_field() ?>
      <div class="rv-table-wrap">
        <table class="rv-table">
          <thead><tr><th>Item</th><th>Size</th><th class="num">Unit price</th><th>Qty</th><th class="num">Total</th><th><span class="rv-sr">Remove</span></th></tr></thead>
          <tbody>
          <?php foreach ($lines as $vid => $l): ?>
            <tr data-vid="<?= (int)$vid ?>" data-price="<?= (int)round($l['unit_price'] * 100) ?>" class="<?= $l['error'] ? 'rv-row-bad' : '' ?>">
              <td data-label="Item">
                <?php if ($l['item_id']): ?><a href="<?= e(catalog_item_url($l['item_id'])) ?>"><?= e($l['item_name']) ?></a><?php else: ?><?= e($l['item_name']) ?><?php endif; ?>
                <?php if (!$l['error']): ?>
                  <small class="rv-tag"><?= $l['mode'] === 'auto' ? 'Reserved right away' : 'Needs staff approval' ?></small>
                <?php else: ?>
                  <small class="rv-err" role="alert"><?= e($l['error']) ?>
                    <?php if ($l['kind'] === 'toga'): ?> <a href="<?= e(url('toga_request.php', ['variant' => $vid])) ?>">Go to Toga Rental</a><?php endif; ?></small>
                <?php endif; ?>
                <small class="rv-err rv-live" role="alert"></small>
              </td>
              <td data-label="Size"><?= e($l['size_label']) ?></td>
              <td data-label="Unit price" class="num"><?= e(money($l['unit_price'])) ?></td>
              <td data-label="Qty">
                <input class="rv-qty" type="number" inputmode="numeric" min="0" max="<?= (int)RES_MAX_QTY_INPUT ?>"
                       name="qty[<?= (int)$vid ?>]" value="<?= (int)$l['qty'] ?>" aria-label="Quantity for <?= e($l['item_name']) ?>">
              </td>
              <td data-label="Total" class="num rv-line"><?= e(money($l['line_cents'] / 100)) ?></td>
              <td><button class="rv-link-btn" type="submit" form="rm-<?= (int)$vid ?>" name="remove" value="<?= (int)$vid ?>">Remove</button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr><td colspan="4" class="num"><strong>Estimated total</strong></td><td class="num"><strong id="rv-total"><?= e(money($ev['total_cents'] / 100)) ?></strong></td><td></td></tr></tfoot>
        </table>
      </div>
      <p class="rv-muted">Set a quantity to 0 to remove a line. Prices are confirmed on your order slip. You pay at the Cashier, not on this website.</p>
      <p class="rv-muted" id="rv-status" role="status"></p>
      <div class="rv-actions">
        <noscript><button class="rv-btn" type="submit" name="action" value="update">Update quantities</button></noscript>
        <a class="rv-btn" href="<?= e(url('catalog.php')) ?>">Add more items</a>
        <a class="rv-btn rv-btn-primary<?= $ev['ok'] ? '' : ' rv-disabled' ?>" id="rv-checkout" href="<?= e(url('checkout.php')) ?>"
           aria-disabled="<?= $ev['ok'] ? 'false' : 'true' ?>">Continue to checkout</a>
      </div>
    </form>

    <?php foreach (array_keys($lines) as $vid): ?>
      <form id="rm-<?= (int)$vid ?>" method="post" action="<?= e(url($self)) ?>"><?= csrf_field() ?></form>
    <?php endforeach; ?>

    <form method="post" action="<?= e(url($self)) ?>" class="rv-inline">
      <?= csrf_field() ?><input type="hidden" name="action" value="empty">
      <button class="rv-link-btn" type="submit" onclick="return confirm('Empty your reservation list?');">Empty list</button>
    </form>
  <?php endif; ?>
</main>
<script src="<?= e(asset('js/reserve.js')) ?>"></script>
<script>
(function () {
  var form = document.getElementById('rv-basket');
  if (!form) { return; }
  var status = document.getElementById('rv-status');
  var checkout = document.getElementById('rv-checkout');
  var timer, version = 0, queue = Promise.resolve();
  var peso = function (cents) { return '₱' + (cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var lock = function (on) { checkout.classList.toggle('rv-disabled', on); checkout.setAttribute('aria-disabled', on); };
  checkout.addEventListener('click', function (ev) { if (checkout.getAttribute('aria-disabled') === 'true') { ev.preventDefault(); } });
  form.addEventListener('submit', function (ev) { ev.preventDefault(); });

  function preview() {   // instant totals, before the server replies
    var sum = 0;
    form.querySelectorAll('tr[data-vid]').forEach(function (row) {
      var cents = (parseInt(row.querySelector('.rv-qty').value, 10) || 0) * row.dataset.price;
      row.querySelector('.rv-line').textContent = peso(cents);
      sum += cents;
    });
    document.getElementById('rv-total').textContent = peso(sum);
  }

  function apply(data) {
    var rows = form.querySelectorAll('tr[data-vid]');
    rows.forEach(function (row) {
      var line = data.lines[row.dataset.vid];
      if (!line) { row.remove(); return; }
      var box = row.querySelector('.rv-qty');
      box.value = box.defaultValue = line.qty;   // puts the old number back if rejected
      row.querySelector('.rv-line').textContent = line.total;
      row.querySelector('.rv-live').textContent = line.error || '';
      var first = row.querySelector('.rv-err:not(.rv-live)');
      if (first) { first.remove(); }
      row.classList.toggle('rv-row-bad', !!line.error);
    });
    if (!Object.keys(data.lines).length) { location.reload(); return; }
    document.getElementById('rv-total').textContent = data.total;
    var badge = document.querySelector('.basket-link__count');
    if (badge) { badge.textContent = data.count > 99 ? '99+' : data.count; }
    var icon = document.querySelector('.basket-link');
    if (icon) {
      var label = 'Basket, ' + data.count + (data.count === 1 ? ' item' : ' items');
      icon.setAttribute('aria-label', label); icon.title = label;
    }
    status.textContent = data.message || 'Saved.';
    lock(!data.ok);
  }

  function save(mine) {
    if (mine !== version) { return; }   // a newer change is on the way
    var body = new FormData(form);
    body.set('action', 'update');
    body.set('ajax', '1');
    return fetch(form.action, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
      .then(function (data) { if (mine === version) { apply(data); } })
      .catch(function () { status.textContent = 'Your change was not saved. Reload the page and try again.'; });
  }

  form.addEventListener('input', function (ev) {
    if (!ev.target.classList.contains('rv-qty')) { return; }
    clearTimeout(timer);
    var mine = ++version;
    lock(true);                          // no checkout until the change is saved
    if (ev.target.value === '') { status.textContent = 'Enter a quantity.'; return; }
    preview();
    status.textContent = 'Saving…';
    timer = setTimeout(function () { queue = queue.then(function () { return save(mine); }); }, 500);
  });
  form.addEventListener('focusout', function (ev) {   // left the box empty: restore the saved number
    if (ev.target.classList.contains('rv-qty') && ev.target.value === '') {
      ev.target.value = ev.target.defaultValue;
      ev.target.dispatchEvent(new Event('input', { bubbles: true }));
    }
  });
})();
</script>
<?php require CATALOG_FOOTER;

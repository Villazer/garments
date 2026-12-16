<?php
/**
 * Two shop-wide switches stored in the settings table:
 *   online_requests_open     1 = online reservations, toga requests and waitlist are open (default)
 *                            0 = view-only mode: the public site still shows catalog, stock, prices,
 *                                tracking and the restock schedule, but takes no new requests
 *   require_manager_signoff  0 = clerk may claim an order without the OIC-Manager (default)
 *                            1 = an order cannot be marked claimed until oic_manager_id is set
 * Needs get_setting() (Session 1). online_closed_page() also needs the catalog bootstrap (CATALOG_HEADER).
 */

if (!function_exists('shop_flag')) {

/** Read a 0/1 setting. get_setting() returns bool for bool-typed rows and strings elsewhere. */
function shop_flag(string $key, bool $default): bool
{
    $v = get_setting($key, $default ? 1 : 0);
    if (is_bool($v)) {
        return $v;
    }
    return !in_array(strtolower(trim((string) $v)), ['', '0', 'false', 'off', 'no'], true);
}

function online_requests_open(): bool
{
    return shop_flag('online_requests_open', true);
}

function manager_signoff_required(): bool
{
    return shop_flag('require_manager_signoff', false);
}

/**
 * Message when an order cannot be claimed because the sign-off is missing, else null.
 * $oic_id = the OIC-Manager id the claim would save (form value, or the one already on the slip).
 */
function manager_signoff_problem(?int $oic_id): ?string
{
    if (manager_signoff_required() && $oic_id === null) {
        return 'Manager sign-off is required before an order can be claimed. Choose the OIC-Manager (a manager or admin) who signed the slip.';
    }
    return null;
}

/** Text for the "please visit the shop" notice. */
function online_closed_text(): string
{
    $addr  = (string) config('shop.address', 'the Garment Shop');
    $hours = (string) config('shop.hours', '');
    return 'Online requests are closed for now, so reservations, toga requests and the waitlist cannot be used on this website. '
        . 'Please visit the shop at ' . $addr . ($hours !== '' ? ' (' . $hours . ')' : '') . '. '
        . 'You can still look at the catalog, stock and prices, and track an existing order.';
}

/**
 * Put this right after the catalog bootstrap require in a public page that takes requests
 * (reserve.php, checkout.php, toga_request.php, waitlist.php). When closed it shows the notice
 * INSTEAD of the form and stops; when open it does nothing.
 */
function online_guard_page(string $title = 'Online requests are closed'): void
{
    if (online_requests_open()) {
        return;
    }
    $page_title = $title;
    $nav_active = 'catalog';
    require CATALOG_HEADER;
    echo function_exists('catalog_asset_tags') ? catalog_asset_tags() : '';
    echo '<div class="cat-page"><div class="cat-note" role="status"><h2>Please visit the shop</h2><p>'
        . e(online_closed_text()) . '</p></div>'
        . '<p><a class="cat-btn cat-btn--primary" href="' . e(url('catalog.php')) . '">Back to the catalog</a> '
        . '<a class="cat-btn" href="' . e(url('track.php')) . '">Track an order</a></p></div>';
    require CATALOG_FOOTER;
    exit;
}

/** Same idea for POST-only endpoints (reserve_add.php): flash message and go back to the catalog. */
function online_guard_post(): void
{
    if (online_requests_open()) {
        return;
    }
    flash_set('info', online_closed_text());
    redirect('catalog.php');
}

}

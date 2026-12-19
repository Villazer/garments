<?php
require dirname(__DIR__) . '/includes/catalog_bootstrap.php';
require_once CATALOG_ROOT . '/includes/json_api.php';
require_once CATALOG_ROOT . '/includes/reserve_lib.php';
require_once CATALOG_ROOT . '/includes/public5_common.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$allow = 'GET, HEAD, POST, OPTIONS';
if ($method === 'OPTIONS') {
    json_api_options($allow);
}
if ($method === 'GET' || $method === 'HEAD') {
    json_api_send(200, ['csrf_token' => csrf_token(), 'methods' => ['GET', 'HEAD', 'POST', 'OPTIONS']]);
}
if ($method !== 'POST') {
    json_api_method_not_allowed($allow);
}

json_api_require_csrf();
if (!shop_reservations_open()) {
    json_api_send(409, ['error' => shop_closed_message()]);
}
$body = json_api_input();
if (trim((string) ($body['website'] ?? '')) !== '') {
    json_api_send(422, ['error' => 'Invalid order request.']);
}
if (!is_array($body['lines'] ?? null) || !$body['lines']) {
    json_api_send(422, ['error' => 'Add at least one line to the order.']);
}

$lines = [];
foreach ($body['lines'] as $line) {
    if (!is_array($line)) {
        json_api_send(422, ['error' => 'Each line must contain variant_id and quantity.']);
    }
    $variant_id = filter_var($line['variant_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);
    if (!$variant_id || $variant_id < 1 || !$quantity || $quantity < 1 || $quantity > RES_MAX_QTY_INPUT) {
        json_api_send(422, ['error' => 'Each line needs a valid variant_id and quantity from 1 to ' . RES_MAX_QTY_INPUT . '.']);
    }
    if (isset($lines[$variant_id])) {
        json_api_send(422, ['error' => 'A variant may appear only once in lines.']);
    }
    $lines[$variant_id] = $quantity;
}
if (count($lines) > RES_MAX_LINES) {
    json_api_send(422, ['error' => 'At most ' . RES_MAX_LINES . ' order lines are allowed.']);
}

try {
    [$customer, $errors] = res_validate_customer($body);
    if ($errors) {
        json_api_send(422, ['error' => 'Validation failed.', 'fields' => $errors]);
    }
    // Same per-device limit and counter as checkout.php (0 = no limit).
    $ip_key = s5_rate_key('ip', s5_client_ip());
    $ip_max = (int) get_setting('public_orders_per_ip_hour', 10);
    if ($ip_max > 0 && s5_rate_count('reserve_submit', $ip_key, 60) >= $ip_max) {
        json_api_send(429, ['error' => 'Too many requests were sent from this device. Please try again later or visit the Garment Shop.']);
    }
    $result = res_submit($lines, $customer);
    if (!$result['ok']) {
        json_api_send(409, [
            'error' => $result['error'] ?? 'The reservation could not be placed.',
            'problems' => $result['problems'] ?? [],
        ]);
    }
    s5_rate_hit('reserve_submit', $ip_key);
    json_api_send(201, [
        'order_id' => $result['order_id'],
        'reference' => $result['ref'],
        'status' => $result['status'],
        'expires_at' => $result['expires_at'],
    ]);
} catch (PDOException $ex) {
    error_log('Orders API create failed: ' . $ex->getMessage());
    json_api_send(500, ['error' => 'The reservation could not be saved. Nothing was changed.']);
}

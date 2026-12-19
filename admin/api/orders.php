<?php
require dirname(__DIR__) . '/_init.php';
require_once AUTH_ROOT . '/includes/json_api.php';
require_once AUTH_ROOT . '/includes/orders.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$allow = 'GET, HEAD, PATCH, DELETE, OPTIONS';
if ($method === 'OPTIONS') {
    json_api_options($allow);
}
if (!in_array($method, ['GET', 'HEAD', 'PATCH', 'DELETE'], true)) {
    json_api_method_not_allowed($allow);
}

$user = json_api_require_user(['orders.view']);
$order_id = max(0, (int) ($_GET['id'] ?? 0));
if ($method === 'GET' || $method === 'HEAD') {
    try {
        if ($order_id > 0) {
            $order = ord_fetch($order_id);
            if (!$order) {
                json_api_send(404, ['error' => 'Order not found.']);
            }
            json_api_send(200, [
                'order' => $order,
                'lines' => ord_lines($order_id),
                'payments' => ord_payments($order_id),
            ]);
        }
        $filters = ord_read_filters($_GET);
        $page = min(1000000, max(1, (int) ($_GET['page'] ?? 1)));
        $limit = ord_page_size();
        json_api_send(200, [
            'orders' => ord_list($filters, ($page - 1) * $limit, $limit),
            'total' => ord_count($filters),
            'page' => $page,
            'per_page' => $limit,
        ]);
    } catch (PDOException $ex) {
        error_log('Orders API read failed: ' . $ex->getMessage());
        json_api_send(500, ['error' => 'The order request could not be completed.']);
    }
}

if (!can('orders.process', $user['role']) && !can('orders.override', $user['role'])) {
    json_api_send(403, ['error' => 'Not allowed.']);
}
if ($order_id < 1) {
    json_api_send(400, ['error' => 'An order id is required.']);
}
json_api_require_csrf();
$body = json_api_input();

if ($method === 'PATCH') {
    $status = clean_str($body['status'] ?? '');
    if ($status === '') {
        json_api_send(422, ['error' => 'A target status is required.']);
    }
    $result = transition_order($order_id, $status, (int) $user['user_id'], $body);
    if (!$result['ok']) {
        $status_code = ($result['message'] ?? '') === 'Order not found.' ? 404 : 409;
        json_api_send($status_code, ['error' => $result['message'], 'code' => $result['code'] ?? 'rule']);
    }
    $order = ord_fetch($order_id);
    json_api_send(200, ['order' => $order, 'transition' => $result]);
}

if ($method === 'DELETE') {
    $reason = clean_str($body['reason'] ?? '');
    $result = transition_order($order_id, 'cancelled', (int) $user['user_id'], ['reason' => $reason]);
    if (!$result['ok']) {
        $status_code = ($result['message'] ?? '') === 'Order not found.' ? 404 : 409;
        json_api_send($status_code, ['error' => $result['message'], 'code' => $result['code'] ?? 'rule']);
    }
    json_api_send(200, [
        'order_id' => $order_id,
        'cancelled' => true,
        'hard_deleted' => false,
        'transition' => $result,
    ]);
}

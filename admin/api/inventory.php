<?php
require dirname(__DIR__) . '/_init.php';
require_once AUTH_ROOT . '/includes/json_api.php';
require_once AUTH_ROOT . '/includes/inventory.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$allow = 'GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS';
if ($method === 'OPTIONS') {
    json_api_options($allow);
}
if (!in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    json_api_method_not_allowed($allow);
}

$resource = (string) ($_GET['resource'] ?? '');
$item_id = max(0, (int) ($_GET['item_id'] ?? $_GET['id'] ?? 0));
$variant_id = max(0, (int) ($_GET['variant_id'] ?? $_GET['id'] ?? 0));
$user = json_api_require_user(['inventory.view']);

if (($method === 'POST' || $method === 'PUT' || $method === 'PATCH' || $method === 'DELETE')
    && !in_array($user['role'], inv_catalog_roles(), true)) {
    json_api_send(403, ['error' => 'Only managers and administrators can change catalog items and sizes.']);
}
if (($problem = inv_migration_problem()) !== null) {
    json_api_send(503, ['error' => 'Inventory is unavailable until required database migrations are applied.']);
}

if ($method === 'GET' || $method === 'HEAD') {
    try {
        if ($resource === 'lookups') {
            json_api_send(200, [
                'categories' => inv_categories(),
                'education_levels' => inv_levels(),
                'courses' => inv_courses(),
            ]);
        }
        if ($resource === 'items') {
            if ($item_id > 0) {
                $item = inv_item_find($item_id);
                if (!$item) {
                    json_api_send(404, ['error' => 'Item not found.']);
                }
                json_api_send(200, ['item' => $item, 'variants' => inv_variants($item_id)]);
            }
            $filters = inv_items_filters($_GET);
            $page = $filters['page'];
            $limit = 50;
            json_api_send(200, [
                'items' => inv_items_rows($filters, ($page - 1) * $limit, $limit),
                'total' => inv_items_count($filters),
                'page' => $page,
                'per_page' => $limit,
            ]);
        }
        if ($resource === 'variants') {
            if ($variant_id > 0) {
                $variant = inv_variant_find($variant_id);
                if (!$variant) {
                    json_api_send(404, ['error' => 'Size not found.']);
                }
                json_api_send(200, ['variant' => $variant]);
            }
            if ($item_id < 1 || !inv_item_find($item_id)) {
                json_api_send(404, ['error' => 'Provide an existing item_id to list its sizes.']);
            }
            json_api_send(200, ['variants' => inv_variants($item_id)]);
        }
        json_api_send(400, ['error' => 'resource must be lookups, items, or variants.']);
    } catch (PDOException $ex) {
        error_log('Inventory API read failed: ' . $ex->getMessage());
        json_api_send(500, ['error' => 'The inventory request could not be completed.']);
    }
}

json_api_require_csrf();
$body = json_api_input();
if (array_key_exists('is_active', $body)) {
    // Accept true/false, 1/0 and their text forms; anything else is an error, not "on".
    $active = is_scalar($body['is_active'])
        ? filter_var($body['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
        : null;
    if ($active === null) {
        json_api_send(422, ['error' => 'Validation failed.', 'fields' => ['is_active' => 'is_active must be true or false.']]);
    }
    $body['is_active'] = $active ? 1 : 0;
}
$uid = (int) $user['user_id'];

try {
    if ($resource === 'items') {
        if ($method === 'POST') {
            [$clean, $errors] = inv_item_validate($body, null);
            if ($errors) {
                json_api_send(422, ['error' => 'Validation failed.', 'fields' => $errors]);
            }
            $id = inv_item_create($clean, $uid);
            json_api_send(201, ['item' => inv_item_find($id), 'variants' => []]);
        }
        if ($method === 'PUT' || $method === 'PATCH') {
            if ($item_id < 1) {
                json_api_send(400, ['error' => 'An item id is required.']);
            }
            $existing = inv_item_find($item_id);
            if (!$existing) {
                json_api_send(404, ['error' => 'Item not found.']);
            }
            $fields = [
                'name' => $existing['name'],
                'description' => $existing['description'],
                'item_code' => $existing['item_code'],
                'item_type' => $existing['item_type'],
                'category_id' => $existing['category_id'],
                'education_level_id' => $existing['education_level_id'],
                'course_id' => $existing['course_id'],
                'reservation_mode' => $existing['reservation_mode'],
                'max_qty_per_request' => $existing['max_qty_per_request'],
                'is_active' => $existing['is_active'],
            ];
            if ($method === 'PUT') {
                foreach (['name', 'description', 'category_id', 'education_level_id', 'course_id',
                    'reservation_mode', 'max_qty_per_request', 'is_active'] as $required) {
                    if (!array_key_exists($required, $body)) {
                        json_api_send(422, ['error' => 'PUT requires all mutable item fields.', 'missing' => $required]);
                    }
                }
            }
            [$clean, $errors] = inv_item_validate(array_merge($fields, $body), $existing);
            if ($errors) {
                json_api_send(422, ['error' => 'Validation failed.', 'fields' => $errors]);
            }
            inv_item_update($item_id, $clean, $uid);
            json_api_send(200, ['item' => inv_item_find($item_id), 'variants' => inv_variants($item_id)]);
        }
        if ($method === 'DELETE') {
            if ($item_id < 1 || !inv_item_find($item_id)) {
                json_api_send(404, ['error' => 'Item not found.']);
            }
            $open = inv_item_set_active($item_id, false, $uid);
            json_api_send(200, ['item_id' => $item_id, 'archived' => true, 'open_orders' => $open]);
        }
    }

    if ($resource === 'variants') {
        if ($method === 'POST') {
            $parent_id = (int) ($body['item_id'] ?? 0);
            $item = $parent_id > 0 ? inv_item_find($parent_id) : null;
            if (!$item) {
                json_api_send(404, ['error' => 'Parent item not found.']);
            }
            [$clean, $errors] = inv_variant_validate($body, $item, 0);
            $opening = 0;
            if (array_key_exists('opening_qty', $body)) {
                $opening = inv_int($body['opening_qty'], 0, INV_MAX_QTY);
                if ($opening === null) {
                    $errors[] = 'Opening stock must be a whole number from 0 to ' . INV_MAX_QTY . '.';
                }
            }
            if ($errors) {
                json_api_send(422, ['error' => 'Validation failed.', 'fields' => $errors]);
            }
            $id = inv_variant_create($item, $clean, $opening, $uid);
            json_api_send(201, ['variant' => inv_variant_find($id)]);
        }
        if ($method === 'PUT' || $method === 'PATCH') {
            if ($variant_id < 1) {
                json_api_send(400, ['error' => 'A variant_id is required.']);
            }
            $existing = inv_variant_find($variant_id);
            if (!$existing) {
                json_api_send(404, ['error' => 'Size not found.']);
            }
            if ($method === 'PUT') {
                foreach (['size_label', 'sku', 'unit_price', 'low_stock_threshold'] as $required) {
                    if (!array_key_exists($required, $body)) {
                        json_api_send(422, ['error' => 'PUT requires all mutable size fields.', 'missing' => $required]);
                    }
                }
            }
            $fields = [
                'size_label' => $existing['size_label'],
                'sku' => $existing['sku'],
                'unit_price' => $existing['unit_price'],
                'low_stock_threshold' => $existing['low_stock_threshold'],
            ];
            $item = inv_item_find((int) $existing['item_id']);
            [$clean, $errors] = inv_variant_validate(array_merge($fields, $body), $item, $variant_id);
            if ($errors) {
                json_api_send(422, ['error' => 'Validation failed.', 'fields' => $errors]);
            }
            inv_tx(function () use ($variant_id, $clean, $uid, $body, $existing) {
                inv_variant_update($variant_id, $clean, $uid);
                if (isset($body['is_active']) && $body['is_active'] !== (int) $existing['is_active']) {
                    inv_variant_set_active($variant_id, $body['is_active'] === 1, $uid);
                }
            });
            json_api_send(200, ['variant' => inv_variant_find($variant_id)]);
        }
        if ($method === 'DELETE') {
            if ($variant_id < 1 || !inv_variant_find($variant_id)) {
                json_api_send(404, ['error' => 'Size not found.']);
            }
            inv_variant_set_active($variant_id, false, $uid);
            json_api_send(200, ['variant_id' => $variant_id, 'active' => false]);
        }
    }
    json_api_send(400, ['error' => 'resource must be items or variants for this method.']);
} catch (DomainException $ex) {
    json_api_send(409, ['error' => $ex->getMessage()]);
} catch (PDOException $ex) {
    error_log('Inventory API write failed: ' . $ex->getMessage());
    json_api_send(500, ['error' => 'The inventory change could not be completed.']);
}

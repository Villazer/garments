<?php
declare(strict_types=1);

function json_api_send(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD' && $status !== 204) {
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

function json_api_options(string $allow): void
{
    http_response_code(204);
    header('Allow: ' . $allow);
    header('Access-Control-Allow-Methods: ' . $allow);
    header('Cache-Control: no-store');
    exit;
}

function json_api_method_not_allowed(string $allow): void
{
    header('Allow: ' . $allow);
    json_api_send(405, ['error' => 'Method not allowed.']);
}

function json_api_input(): array
{
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') {
        json_api_send(415, ['error' => 'Content-Type must be application/json.']);
    }
    $raw = file_get_contents('php://input');
    $body = json_decode((string) $raw);
    if (json_last_error() !== JSON_ERROR_NONE || !($body instanceof stdClass)) {
        json_api_send(400, ['error' => 'Request body must be a valid JSON object.']);
    }
    return json_decode((string) $raw, true);
}

function json_api_require_csrf(): void
{
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!csrf_verify($token)) {
        json_api_send(403, ['error' => 'Your session expired or the CSRF token is invalid. Reload the API and try again.']);
    }
}

function json_api_require_user(array $permissions = []): array
{
    $user = current_user();
    if (!$user) {
        json_api_send(401, ['error' => 'Please sign in again.']);
    }
    foreach ($permissions as $permission) {
        if (can($permission, $user['role'])) {
            return $user;
        }
    }
    if (!$permissions) {
        return $user;
    }
    json_api_send(403, ['error' => 'Not allowed.']);
    return [];
}

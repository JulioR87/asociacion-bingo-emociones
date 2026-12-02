<?php
declare(strict_types=1);

function iniciar_sesion_api(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function obtener_csrf_token(): string
{
    iniciar_sesion_api();
    return (string) $_SESSION['csrf_token'];
}

function responder_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function leer_json_cuerpo(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        responder_json(422, [
            'ok' => false,
            'error' => [
                'code' => 'INVALID_JSON',
                'message' => 'El cuerpo de la petición debe ser un JSON válido.',
            ],
        ]);
    }
    return $data;
}

function usuario_actual_id(): ?int
{
    iniciar_sesion_api();
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    $id = (int) $_SESSION['user_id'];
    return $id > 0 ? $id : null;
}

function exigir_usuario_autenticado(): int
{
    $userId = usuario_actual_id();
    if ($userId === null) {
        responder_json(401, [
            'ok' => false,
            'error' => [
                'code' => 'UNAUTHORIZED',
                'message' => 'Debes iniciar sesión para acceder a este recurso.',
            ],
        ]);
    }
    return $userId;
}

function exigir_csrf_valido(array $payload = []): void
{
    iniciar_sesion_api();
    $esperado = (string) ($_SESSION['csrf_token'] ?? '');
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $bodyToken = is_string($payload['csrf_token'] ?? null) ? $payload['csrf_token'] : '';
    $enviado = is_string($headerToken) && $headerToken !== '' ? trim($headerToken) : trim($bodyToken);

    if ($esperado === '' || $enviado === '' || !hash_equals($esperado, $enviado)) {
        responder_json(403, [
            'ok' => false,
            'error' => [
                'code' => 'INVALID_CSRF',
                'message' => 'Token CSRF inválido o ausente.',
            ],
        ]);
    }
}
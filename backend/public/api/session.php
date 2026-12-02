<?php
declare(strict_types=1);

require_once '/var/www/lib/db.php';
require_once '/var/www/lib/auth.php';

iniciar_sesion_api();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_json(405, [
        'ok' => false,
        'error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Solo se permite GET.'],
    ]);
}

$userId = usuario_actual_id();
if ($userId === null) {
    responder_json(200, [
        'ok' => true,
        'data' => [
            'authenticated' => false,
            'usuario' => null,
            'csrf_token' => obtener_csrf_token(),
        ],
    ]);
}

try {
    $db = obtener_pdo();
    $stmt = $db->prepare('SELECT id, nombre, email FROM usuarios WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        $_SESSION = [];
        responder_json(200, [
            'ok' => true,
            'data' => [
                'authenticated' => false,
                'usuario' => null,
                'csrf_token' => obtener_csrf_token(),
            ],
        ]);
    }

    responder_json(200, [
        'ok' => true,
        'data' => [
            'authenticated' => true,
            'usuario' => [
                'id' => (int) $usuario['id'],
                'nombre' => (string) $usuario['nombre'],
                'email' => (string) $usuario['email'],
            ],
            'csrf_token' => obtener_csrf_token(),
        ],
    ]);
} catch (Throwable $e) {
    responder_json(500, [
        'ok' => false,
        'error' => ['code' => 'SESSION_ERROR', 'message' => 'No se pudo consultar la sesión.'],
    ]);
}
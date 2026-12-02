<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once '/var/www/lib/db.php';
require_once '/var/www/lib/persistencia.php';
require_once '/var/www/lib/auth.php';

iniciar_sesion_api();
$usuarioId = exigir_usuario_autenticado();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Solo se permite GET.'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = obtener_pdo();
    $partidas = listar_partidas_usuario($db, $usuarioId);
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'data' => [
            'partidas' => $partidas,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'LIST_ERROR', 'message' => 'No se pudo cargar el historial de partidas.'],
    ], JSON_UNESCAPED_UNICODE);
}
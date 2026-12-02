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

$idRaw = $_GET['id'] ?? null;
if (!is_string($idRaw) && !is_int($idRaw)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'INVALID_ID', 'message' => 'Debes indicar un parámetro id válido.'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$idStr = (string) $idRaw;
if (!ctype_digit($idStr) || (int) $idStr <= 0) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'INVALID_ID', 'message' => 'El parámetro id debe ser un entero positivo.'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$partidaId = (int) $idStr;

try {
    $db = obtener_pdo();
    $partida = cargar_partida_desde_bd($db, $partidaId);

    if ($partida === null) {
        http_response_code(404);
        echo json_encode([
            'ok' => false,
            'error' => ['code' => 'GAME_NOT_FOUND', 'message' => 'Partida no encontrada.'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ((int) $partida['usuario_id'] !== $usuarioId) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'error' => ['code' => 'FORBIDDEN_GAME', 'message' => 'No tienes permiso para ver esta partida.'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $_SESSION['partida_bingo'] = $partida;

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'data' => $partida,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'READ_ERROR', 'message' => 'No se pudo leer la partida.'],
    ], JSON_UNESCAPED_UNICODE);
}
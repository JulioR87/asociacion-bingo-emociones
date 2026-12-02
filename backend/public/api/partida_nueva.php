<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once '/var/www/lib/db.php';
require_once '/var/www/lib/supabase.php';
require_once '/var/www/lib/juego.php';
require_once '/var/www/lib/persistencia.php';
require_once '/var/www/lib/auth.php';

iniciar_sesion_api();
$usuarioId = exigir_usuario_autenticado();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Solo se permite el método POST en /api/partida_nueva.php',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '', true);

if (!is_array($payload)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'INVALID_JSON',
            'message' => 'El cuerpo de la petición debe ser un JSON válido.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

exigir_csrf_valido($payload);

$modo = isset($payload['modo']) && is_string($payload['modo'])
    ? strtolower(trim($payload['modo']))
    : 'normal';

if (!in_array($modo, ['normal', 'mix'], true)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'INVALID_MODE',
            'message' => 'El modo debe ser "normal" o "mix".',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawEmocionA = $payload['emocionA'] ?? ($payload['emotion'] ?? ($payload['emocion'] ?? null));
$emocionA = (is_string($rawEmocionA) && trim($rawEmocionA) !== '')
    ? strtolower(trim($rawEmocionA))
    : null;

$rawEmocionB = $payload['emocionB'] ?? null;
$emocionB = (is_string($rawEmocionB) && trim($rawEmocionB) !== '')
    ? strtolower(trim($rawEmocionB))
    : null;

$tema = null;
if (isset($payload['tema']) && is_string($payload['tema']) && trim($payload['tema']) !== '') {
    $tema = trim($payload['tema']);
} elseif (isset($payload['themes']) && is_array($payload['themes']) && isset($payload['themes'][0]) && is_string($payload['themes'][0])) {
    $tema = trim($payload['themes'][0]);
}

try {
    $db = obtener_pdo();
    $requestIdCliente = isset($payload['request_id']) && is_string($payload['request_id'])
        ? trim($payload['request_id'])
        : '';
    $requestId = $requestIdCliente !== '' ? $requestIdCliente : bin2hex(random_bytes(16));

    if ($requestIdCliente !== '') {
        $existente = buscar_partida_por_request_id($db, $requestIdCliente, $usuarioId);
        if (is_array($existente) && !empty($existente['__forbidden__'])) {
            http_response_code(403);
            echo json_encode([
                'ok' => false,
                'error' => [
                    'code' => 'FORBIDDEN_REQUEST_ID',
                    'message' => 'Ese request_id pertenece a una partida de otro usuario.',
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (is_array($existente) && !empty($existente['bd_id'])) {
            $_SESSION['partida_bingo'] = $existente;
            http_response_code(200);
            echo json_encode([
                'ok' => true,
                'deduplicated' => true,
                'data' => [
                    'partida_id' => $existente['bd_id'],
                    'version' => $existente['version'],
                    'modo' => $existente['modo'],
                    'ronda' => $existente['ronda'],
                    'linea_cantada' => $existente['linea_cantada'],
                    'bingo' => $existente['bingo'],
                    'finalizada' => $existente['finalizada'],
                    'carton' => $existente['carton'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $canciones = array_values(array_filter(
        obtener_canciones_supabase(),
        static fn(array $c): bool => ($c['activa'] ?? true) === true
    ));

    $partida = iniciar_partida_memoria($canciones, $modo, $emocionA, $emocionB, $tema);
    $partida['emocionA'] = $emocionA;
    $partida['emocionB'] = $emocionB;
    $partida['tema'] = $tema;
    $partida['usuario_id'] = $usuarioId;

    $partidaId = guardar_partida_nueva($db, $partida, $requestId, $usuarioId);
    $partida['bd_id'] = $partidaId;
    $partida['version'] = 1;

    $_SESSION['partida_bingo'] = $partida;

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'data' => [
            'partida_id' => $partidaId,
            'version' => $partida['version'],
            'modo' => $partida['modo'],
            'ronda' => $partida['ronda'],
            'linea_cantada' => $partida['linea_cantada'],
            'bingo' => $partida['bingo'],
            'finalizada' => $partida['finalizada'],
            'carton' => $partida['carton'],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'GAME_INIT_ERROR',
            'message' => $e->getMessage(),
        ],
    ], JSON_UNESCAPED_UNICODE);
}
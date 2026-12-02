<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once '/var/www/lib/juego.php';
require_once '/var/www/lib/db.php';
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
            'message' => 'Solo se permite el método POST en /api/marcar.php',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['partida_bingo']) || !is_array($_SESSION['partida_bingo'])) {
    http_response_code(409);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'NO_ACTIVE_GAME',
            'message' => 'No hay ninguna partida activa. Crea una primero en /api/partida_nueva.php',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$partidaSesion = $_SESSION['partida_bingo'];
if (isset($partidaSesion['usuario_id']) && (int) $partidaSesion['usuario_id'] !== $usuarioId) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'FORBIDDEN_GAME',
            'message' => 'No tienes permiso para operar sobre una partida de otro usuario.',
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

$posicionRaw = $payload['posicion'] ?? null;
if (!is_int($posicionRaw) && !(is_string($posicionRaw) && ctype_digit($posicionRaw))) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'INVALID_POSITION',
            'message' => 'El campo "posicion" debe ser un entero entre 0 y 8.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$posicion = (int) $posicionRaw;
$versionCliente = isset($payload['version']) && is_int($payload['version']) ? $payload['version'] : null;

try {
    $db = null;
    $versionActual = (int) ($partidaSesion['version'] ?? 1);

    if (!empty($partidaSesion['bd_id'])) {
        $db = obtener_pdo();
        $stmtOwner = $db->prepare('SELECT usuario_id, version FROM partidas WHERE id = :id LIMIT 1');
        $stmtOwner->execute([':id' => (int) $partidaSesion['bd_id']]);
        $rowPartida = $stmtOwner->fetch();

        if (!$rowPartida) {
            http_response_code(404);
            echo json_encode([
                'ok' => false,
                'error' => [
                    'code' => 'GAME_NOT_FOUND',
                    'message' => 'La partida no existe en base de datos.',
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ((int) $rowPartida['usuario_id'] !== $usuarioId) {
            http_response_code(403);
            echo json_encode([
                'ok' => false,
                'error' => [
                    'code' => 'FORBIDDEN_GAME',
                    'message' => 'No tienes permiso para operar sobre una partida de otro usuario.',
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $versionActual = (int) $rowPartida['version'];
        if ($versionCliente !== null && $versionCliente !== $versionActual) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => [
                    'code' => 'VERSION_CONFLICT',
                    'message' => 'La versión de la partida está desactualizada. Recarga el estado actual.',
                    'version_actual' => $versionActual,
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $estadoEvaluado = marcar_casilla($_SESSION['partida_bingo'], $posicion);
    $nuevaVersion = $versionActual + 1;
    $_SESSION['partida_bingo']['usuario_id'] = $usuarioId;
    $_SESSION['partida_bingo']['version'] = $nuevaVersion;
    $partida = $_SESSION['partida_bingo'];

    if (!empty($partida['bd_id'])) {
        $db = $db ?? obtener_pdo();
        registrar_marca_bd(
            $db,
            (int) $partida['bd_id'],
            $posicion,
            (bool) $estadoEvaluado['linea'],
            (bool) $estadoEvaluado['bingo'],
            (bool) $estadoEvaluado['finalizada']
        );
    }

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'data' => [
            'version' => $nuevaVersion,
            'posicion' => $posicion,
            'linea' => $estadoEvaluado['linea'],
            'bingo' => $estadoEvaluado['bingo'],
            'finalizada' => $estadoEvaluado['finalizada'],
            'marcadas' => $estadoEvaluado['marcadas'],
            'carton' => $partida['carton'],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'MARK_ERROR',
            'message' => $e->getMessage(),
        ],
    ], JSON_UNESCAPED_UNICODE);
}
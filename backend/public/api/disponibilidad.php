<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Solo se permite el método POST en /api/disponibilidad.php',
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

// Emociones permitidas en esta etapa (luego se ampliarán a 12 emociones)
$emocionesValidas = [
    'calma',
    'alegria',
    'nostalgia',
    'energia',
];

$emotion = $payload['emotion'] ?? null;
$themes = $payload['themes'] ?? [];

if (!is_string($emotion) || trim($emotion) === '') {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'MISSING_EMOTION',
            'message' => 'Debes indicar una emoción válida.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$emotionNormalizada = strtolower(trim($emotion));

if (!in_array($emotionNormalizada, $emocionesValidas, true)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'UNKNOWN_EMOTION',
            'message' => "La emoción '{$emotion}' no está reconocida.",
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_array($themes)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'INVALID_THEMES',
            'message' => 'El campo themes debe ser un array.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

foreach ($themes as $theme) {
    if (!is_string($theme) || trim($theme) === '') {
        http_response_code(422);
        echo json_encode([
            'ok' => false,
            'error' => [
                'code' => 'INVALID_THEME_ITEM',
                'message' => 'Cada tema dentro de themes debe ser un texto no vacío.',
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

http_response_code(200);
echo json_encode([
    'ok' => true,
    'data' => [
        'available' => true,
        'emotion' => $emotionNormalizada,
        'themes' => array_values(array_map(static fn(string $t): string => trim($t), $themes)),
    ],
], JSON_UNESCAPED_UNICODE);
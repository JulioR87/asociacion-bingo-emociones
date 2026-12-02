<?php
declare(strict_types=1);

require_once '/var/www/lib/supabase.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Solo se permite el método GET en /api/catalogo.php',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $canciones = obtener_canciones_supabase();
    echo json_encode([
        'ok' => true,
        'data' => $canciones,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Error en /api/catalogo.php: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => [
            'code' => 'CATALOG_UNAVAILABLE',
            'message' => 'No se pudo obtener el catálogo de canciones en este momento.',
        ],
    ], JSON_UNESCAPED_UNICODE);
}
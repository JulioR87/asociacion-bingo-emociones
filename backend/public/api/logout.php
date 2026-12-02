<?php
declare(strict_types=1);

require_once '/var/www/lib/auth.php';

iniciar_sesion_api();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_json(405, [
        'ok' => false,
        'error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Solo se permite POST.'],
    ]);
}

$raw = file_get_contents('php://input');
$data = ($raw !== '' && $raw !== false) ? (json_decode($raw, true) ?: []) : [];
exigir_csrf_valido(is_array($data) ? $data : []);

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?: '/',
        $params['domain'] ?: '',
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

responder_json(200, [
    'ok' => true,
    'data' => [
        'logged_out' => true,
    ],
]);